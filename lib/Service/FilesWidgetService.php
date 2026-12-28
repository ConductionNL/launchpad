<?php

/**
 * FilesWidgetService
 *
 * Implements the files-widget capability: inline Nextcloud Files browser
 * with permission-aware listing, upload, and delete (REQ-FLS-001..011).
 *
 * The service operates view-time: every request is evaluated against the
 * VIEWING user's permissions. Files and folders the viewer cannot read
 * are silently absent from the response (REQ-FLS-004). Upload and delete
 * are dual-gated by both placement config (`allowUpload` / `allowDelete`)
 * AND per-viewer permission on the underlying folder (REQ-FLS-007,
 * REQ-FLS-008).
 *
 * Folder resolution prefers `fileId` over `folderPath` because the file
 * id survives renames and moves (REQ-FLS-002 design D5). When the
 * configured folder is gone the service throws a typed
 * `FolderNotFoundException` so the controller can map it to HTTP 404
 * with `{error: "folder_not_found"}` instead of leaking a 500
 * (REQ-FLS-009).
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Exception\FolderNotFoundException;
use OCA\LaunchPad\Exception\NoAccessException;
use OCP\Constants;
use OCP\Files\Cache\IFileAccess;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\IPreview;
use OCP\IURLGenerator;
use RuntimeException;
use Throwable;

/**
 * Permission-aware folder browser used by the files widget.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Filesystem + URL
 *                                                 generation are both
 *                                                 unavoidable for this
 *                                                 capability.
 * @spec                                           openspec/specs/files-widget/spec.md
 * @SuppressWarnings(PHPMD.ExcessiveClassLength) The listing, paths and previews of one widget belong together.
 */
class FilesWidgetService {
	/**
	 * Default page size when the caller does not specify one
	 * (REQ-FLS-003 design D3).
	 *
	 * @var integer
	 */
	public const DEFAULT_LIMIT = 50;

	/**
	 * Hard ceiling on page size — even when the caller asks for more
	 * we cap here so that a malicious or buggy client cannot force
	 * the backend to read an unbounded directory.
	 *
	 * @var integer
	 */
	public const MAX_LIMIT = 200;

	/**
	 * Maximum allowed upload size per file in bytes (50 MB).
	 *
	 * Rejects individual files larger than this before they reach
	 * Nextcloud's storage layer (M3 DoS / resource-exhaustion guard).
	 *
	 * @var integer
	 */
	public const MAX_UPLOAD_BYTES = 52428800;

	/**
	 * Resolves the configured folder and the paths below it.
	 *
	 * @var FilesWidgetFolders
	 */
	private readonly FilesWidgetFolders $folders;

	/**
	 * Normalises and applies the placement's MIME type filter.
	 *
	 * @var FilesWidgetMimeFilter
	 */
	private readonly FilesWidgetMimeFilter $mimeFilter;

	/**
	 * Tells whether a node lies inside the configured folder.
	 *
	 * @var FilesWidgetNodeAncestry
	 */
	private readonly FilesWidgetNodeAncestry $ancestry;

	/**
	 * Constructor.
	 *
	 * @param IRootFolder $rootFolder Filesystem root accessor.
	 * @param IURLGenerator $urlGenerator URL builder for thumbnails and
	 *                                    deep links into the Files app.
	 * @param IPreview $previewManager Decides which files have a
	 *                                 previewable thumbnail.
	 * @param IFileAccess|null $fileAccess File cache lookup that tells a
	 *                                     folder the viewer cannot see
	 *                                     from one that is gone.
	 */
	public function __construct(
		private readonly IRootFolder $rootFolder,
		private readonly IURLGenerator $urlGenerator,
		private readonly IPreview $previewManager,
		?IFileAccess $fileAccess=null,
	) {
		$this->folders    = new FilesWidgetFolders(rootFolder: $rootFolder, fileAccess: $fileAccess);
		$this->mimeFilter = new FilesWidgetMimeFilter();
		$this->ancestry   = new FilesWidgetNodeAncestry();
	}//end __construct()

	/**
	 * Resolve the placement's configured folder for a user. See
	 * {@see FilesWidgetFolders::resolveConfiguredFolder()}.
	 *
	 * @param string $userId The user whose files are shown.
	 * @param array  $config The placement configuration.
	 *
	 * @return Folder The configured folder.
	 *
	 * @throws FolderNotFoundException When the folder is not configured or not found.
	 * @throws NoAccessException       When the folder exists but the user cannot see it.
	 *
	 * @spec openspec/specs/files-widget/spec.md
	 */
	public function resolveConfiguredFolder(string $userId, array $config): Folder {
		return $this->folders->resolveConfiguredFolder(userId: $userId, config: $config);
	}//end resolveConfiguredFolder()

	/**
	 * List the visible contents of the placement's configured folder (or a
	 * sub-path of it) for the viewing user (REQ-FLS-003, REQ-FLS-004).
	 *
	 * @param string $userId Viewing user's UID.
	 * @param array $config Placement config (`fileId`, `folderPath`,
	 *                      `mimeTypeFilter`, `sortBy`, `sortDescending`).
	 * @param array $page Optional `currentSubPath` (sub-path relative to the
	 *                    configured folder, set when the user navigates into
	 *                    a subfolder; null for the folder itself), `limit`
	 *                    (page size) and `cursor` (opaque offset string
	 *                    supplied by the previous response).
	 *
	 * @return array{items: list<array<string,mixed>>, nextCursor: ?string}
	 *
	 * @throws FolderNotFoundException When the configured folder no
	 *                                 longer exists.
	 * @throws NoAccessException When the viewer cannot read the
	 *                           configured folder.
	 *
	 * @spec openspec/specs/files-widget/spec.md
	 */
	public function getContentsForPlacement(string $userId, array $config, array $page=[]): array {
		$page          += ['currentSubPath' => null, 'limit' => self::DEFAULT_LIMIT, 'cursor' => ''];
		$limit          = (int)$page['limit'];
		$cursor         = (string)$page['cursor'];
		$rootFolder = $this->resolveConfiguredFolder(userId: $userId, config: $config);
		$target     = $this->folders->descendInto(root: $rootFolder, subPath: ($page['currentSubPath'] ?? '/'));

		if ($target->isReadable() === false) {
			throw new NoAccessException();
		}

		$items = $this->listVisibleItems(folder: $target, config: $config, root: $rootFolder);

		return $this->paginate(items: $items, limit: $this->clampLimit(limit: $limit), cursor: $cursor);
	}//end getContentsForPlacement()

	/**
	 * The folder's children the viewer may read and the placement's MIME
	 * filter lets through (folders always pass), as metadata, sorted per
	 * the placement config.
	 *
	 * @param Folder $folder The readable folder being listed.
	 * @param array  $config Placement config.
	 * @param Folder $root   The widget's configured root folder.
	 *
	 * @return list<array<string,mixed>> The sorted item metadata.
	 */
	private function listVisibleItems(Folder $folder, array $config, Folder $root): array {
		$children = $folder->getDirectoryListing();
		$mimeFilter = $this->mimeFilter->normaliseMimeFilter(filter: ($config['mimeTypeFilter'] ?? []));

		$items = [];
		foreach ($children as $child) {
			if ($this->isListed(node: $child, mimeFilter: $mimeFilter) === true) {
				$items[] = $this->buildFileMetadata(node: $child, root: $root);
			}
		}

		return $this->sortItems(
			items: $items,
			sortBy: ($config['sortBy'] ?? 'name'),
			sortDescending: (bool)($config['sortDescending'] ?? false)
		);
	}//end listVisibleItems()

	/**
	 * Whether a child is listed: the viewer can read it, and it is a
	 * folder or a file that passes the MIME filter.
	 *
	 * @param Node         $node       The child node.
	 * @param list<string> $mimeFilter Normalised filter list.
	 *
	 * @return bool True when the child is listed.
	 */
	private function isListed(Node $node, array $mimeFilter): bool {
		return $node->isReadable() === true
			&& (($node instanceof File) === false || $this->mimeFilter->matchesMimeFilter(node: $node, filter: $mimeFilter) === true);
	}//end isListed()

	/**
	 * Upload one or more files into the configured folder (or a
	 * sub-path of it), enforcing the dual gate of placement allow-flag
	 * AND viewer write permission on the target folder.
	 *
	 * @param string $userId Viewing user's UID.
	 * @param array $config Placement config.
	 * @param string|null $currentSubPath Sub-path inside the
	 *                                    configured folder.
	 * @param array<int, array{name:string, tmp_name:string, size:int, error:int}> $uploadedFiles Normalised
	 *                                                                                            $_FILES
	 *                                                                                            entries.
	 *
	 * @return array{uploaded: list<array<string,mixed>>, errors: list<array<string,mixed>>}
	 *
	 * @throws FolderNotFoundException When the configured folder is gone.
	 * @throws NoAccessException When upload is not allowed for
	 *                           this placement / viewer combination.
	 *
	 * @spec openspec/specs/files-widget/spec.md
	 */
	public function uploadFiles(
		string $userId,
		array $config,
		?string $currentSubPath,
		array $uploadedFiles,
	): array {
		if ((bool)($config['allowUpload'] ?? false) === false) {
			throw new NoAccessException();
		}

		$root = $this->resolveConfiguredFolder(userId: $userId, config: $config);
		$target = $this->writableFolder(root: $root, subPath: $currentSubPath);

		return $this->storeUploads(target: $this->uploadTarget(folder: $target, config: $config, root: $root), uploadedFiles: $uploadedFiles);
	}//end uploadFiles()

	/**
	 * The sub-path folder an upload writes into, refused when the viewer
	 * may not write to it.
	 *
	 * @param Folder      $root    The configured root folder.
	 * @param string|null $subPath Sub-path inside the configured folder.
	 *
	 * @return Folder The writable folder.
	 *
	 * @throws FolderNotFoundException When the sub-path does not resolve.
	 * @throws NoAccessException When the folder is not writable.
	 */
	private function writableFolder(Folder $root, ?string $subPath): Folder {
		$target = $this->folders->descendInto(root: $root, subPath: ($subPath ?? '/'));
		if ($target->isUpdateable() === false) {
			throw new NoAccessException();
		}

		return $target;
	}//end writableFolder()

	/**
	 * The upload destination with the placement's MIME filter.
	 *
	 * @param Folder $folder The writable destination folder.
	 * @param array  $config Placement config.
	 * @param Folder $root   The widget's configured root folder.
	 *
	 * @return FilesWidgetUploadTarget The destination.
	 */
	private function uploadTarget(Folder $folder, array $config, Folder $root): FilesWidgetUploadTarget {
		// M3: normalise the placement's MIME type filter so we can gate
		// uploads against it (same filter already enforced on reads).
		$mimeFilter = $this->mimeFilter->normaliseMimeFilter(
			filter: ($config['mimeTypeFilter'] ?? [])
		);

		return new FilesWidgetUploadTarget(folder: $folder, mimeFilter: $mimeFilter, root: $root);
	}//end uploadTarget()

	/**
	 * Store each uploaded entry, collecting the stored files' metadata and
	 * the per-entry errors, in upload order.
	 *
	 * @param FilesWidgetUploadTarget $target        The destination.
	 * @param array                   $uploadedFiles Normalised `$_FILES` entries.
	 *
	 * @return array{uploaded: list<array<string,mixed>>, errors: list<array<string,mixed>>}
	 */
	private function storeUploads(FilesWidgetUploadTarget $target, array $uploadedFiles): array {
		$uploaded = [];
		$errors = [];
		foreach ($uploadedFiles as $entry) {
			$outcome = $this->storeUpload(target: $target, entry: $entry);
			if (is_string($outcome) === true) {
				$errors[] = ['name' => (string)$entry['name'], 'error' => $outcome];
				continue;
			}

			$uploaded[] = $outcome;
		}

		return ['uploaded' => $uploaded, 'errors' => $errors];
	}//end storeUploads()

	/**
	 * Screen and store one uploaded entry under a collision-free name.
	 *
	 * @param FilesWidgetUploadTarget $target The destination.
	 * @param array                   $entry  One normalised `$_FILES` entry.
	 *
	 * @return array<string,mixed>|string The stored file's metadata, or the
	 *                                    client-facing error code.
	 */
	private function storeUpload(FilesWidgetUploadTarget $target, array $entry): array|string {
		$rejection = $this->rejectUpload(entry: $entry, mimeFilter: $target->mimeFilter);
		if ($rejection !== null) {
			return $rejection;
		}

		return $this->writeUpload(target: $target, entry: $entry);
	}//end storeUpload()

	/**
	 * Write a screened upload under a collision-free name.
	 *
	 * @param FilesWidgetUploadTarget $target The destination.
	 * @param array                   $entry  One screened `$_FILES` entry.
	 *
	 * @return array<string,mixed>|string The stored file's metadata,
	 *                                    `insufficient_storage` or
	 *                                    `storage_failed`.
	 */
	private function writeUpload(FilesWidgetUploadTarget $target, array $entry): array|string {
		$free = $target->folder->getFreeSpace();
		if (is_numeric(value: $free) === true && $free >= 0 && (int)$entry['size'] > $free) {
			return 'insufficient_storage';
		}

		$safeName = (new UploadNamePicker())->availableName(folder: $target->folder, desired: (string)$entry['name']);
		try {
			$file = $this->streamToNewFile(
				target: $target->folder,
				tmp: (string)$entry['tmp_name'],
				safeName: $safeName
			);
			return $this->buildFileMetadata(node: $file, root: $target->root);
		} catch (Throwable $e) {
			return 'storage_failed';
		}
	}//end writeUpload()

	/**
	 * Screen one uploaded entry before it is written to storage.
	 *
	 * Applies, in order: a size refusal by PHP (`file_too_large`), the
	 * transport-level `$_FILES` error, the M3
	 * genuine-upload assertion (a crafted `tmp_name` would otherwise give
	 * local-file inclusion), the hard size cap, and the placement's MIME
	 * type filter so an upload cannot bypass a restrict-to-images config.
	 *
	 * @param array $entry One normalised `$_FILES` entry with keys
	 *                     `name`, `tmp_name`, `size` and `error`.
	 * @param array $mimeFilter Normalised MIME filter; `[]` means allow all.
	 *
	 * @return string|null Client-facing error code, or null when the
	 *                     entry may be stored.
	 *
	 * @spec openspec/specs/files-widget/spec.md
	 */
	private function rejectUpload(array $entry, array $mimeFilter): ?string {
		// PHP refused the file for its size (upload_max_filesize or the form's MAX_FILE_SIZE).
		if (in_array((int)$entry['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) === true) {
			return 'file_too_large';
		}

		if ($this->isGenuineUpload(entry: $entry) === false) {
			return 'upload_failed';
		}

		// M3: reject files that exceed the hard size cap.
		if ((int)$entry['size'] > self::MAX_UPLOAD_BYTES) {
			return 'file_too_large';
		}

		return $this->rejectUploadType(tmp: (string)$entry['tmp_name'], mimeFilter: $mimeFilter);
	}//end rejectUpload()

	/**
	 * Whether an entry is a complete upload: named, without a transport
	 * error, and with a temp file that came through a real PHP upload
	 * (M3: prevents local-file inclusion via a crafted `tmp_name`).
	 *
	 * @param array $entry One normalised `$_FILES` entry.
	 *
	 * @return bool True when the entry may be screened further.
	 */
	private function isGenuineUpload(array $entry): bool {
		$tmp = (string)$entry['tmp_name'];

		return (string)$entry['name'] !== ''
			&& (int)$entry['error'] === UPLOAD_ERR_OK
			&& $tmp !== ''
			&& is_uploaded_file(filename: $tmp) === true;
	}//end isGenuineUpload()

	/**
	 * M3: honour the placement MIME type filter on writes.
	 *
	 * @param string $tmp        Path of the PHP temporary upload file.
	 * @param array  $mimeFilter Normalised MIME filter; `[]` means allow all.
	 *
	 * @return string|null `file_type_not_allowed`, or null when allowed.
	 */
	private function rejectUploadType(string $tmp, array $mimeFilter): ?string {
		if ($mimeFilter === []) {
			return null;
		}

		$detectedMime = $this->mimeFilter->detectMimeType(path: $tmp);
		if ($this->mimeFilter->mimeMatchesFilter(mime: $detectedMime, filter: $mimeFilter) === false) {
			return 'file_type_not_allowed';
		}

		return null;
	}//end rejectUploadType()

	/**
	 * Stream a temporary upload into a new file under `$target`.
	 *
	 * M3: streamed rather than read whole so an upload is never fully
	 * materialised in memory before reaching Nextcloud's storage layer.
	 *
	 * @param Folder $target Destination folder.
	 * @param string $tmp Path of the PHP temporary upload file.
	 * @param string $safeName Collision-free name for the new file.
	 *
	 * @return File The newly written file.
	 *
	 * @throws RuntimeException When either the source or the destination
	 *                          stream cannot be opened.
	 *
	 * @spec openspec/specs/files-widget/spec.md
	 */
	private function streamToNewFile(Folder $target, string $tmp, string $safeName): File {
		$handle = fopen(filename: $tmp, mode: 'rb');
		if ($handle === false) {
			throw new RuntimeException('Cannot open temporary file');
		}

		$file = $target->newFile(path: $safeName);
		$outHandle = $file->fopen(mode: 'w');
		if ($outHandle === false) {
			fclose($handle);
			throw new RuntimeException('Cannot open destination file');
		}

		$copied = stream_copy_to_stream(from: $handle, to: $outHandle);
		fclose($handle);
		fclose($outHandle);

		// A quota or storage limit can cut the write short without an error:
		// a partly written file is removed rather than listed.
		if ($copied !== filesize(filename: $tmp)) {
			$file->delete();
			throw new RuntimeException('Short write to destination file');
		}

		return $file;
	}//end streamToNewFile()

	/**
	 * Delete a single file inside the configured folder (or a sub-path
	 * of it). Dual-gated: placement `allowDelete` + viewer delete
	 * permission on the file.
	 *
	 * @param string $userId Viewing user's UID.
	 * @param array $config Placement config.
	 * @param integer $fileId The file ID to delete.
	 *
	 * @return array{status: string, fileId: int}
	 *
	 * @throws FolderNotFoundException When the file is not found.
	 * @throws NoAccessException When delete is not allowed.
	 *
	 * @spec openspec/specs/files-widget/spec.md
	 */
	public function deleteFile(string $userId, array $config, int $fileId): array {
		if ((bool)($config['allowDelete'] ?? false) === false) {
			throw new NoAccessException();
		}

		$root = $this->resolveConfiguredFolder(userId: $userId, config: $config);
		$node = $this->userNodeById(userId: $userId, fileId: $fileId);
		$this->assertDeletableWithin(root: $root, node: $node);
		$this->deleteNode(node: $node);

		return [
			'status' => 'success',
			'fileId' => $fileId,
		];
	}//end deleteFile()

	/**
	 * Find a node by id inside the viewer's own Files area. The id
	 * search is scoped to the user folder so we do not have to worry
	 * about cross-storage leaks.
	 *
	 * @param string  $userId Viewing user's UID.
	 * @param integer $fileId The file ID.
	 *
	 * @return Node The first match.
	 *
	 * @throws FolderNotFoundException When the lookup fails or finds nothing.
	 */
	private function userNodeById(string $userId, int $fileId): Node {
		try {
			$userFolder = $this->rootFolder->getUserFolder(userId: $userId);
			$matches = $userFolder->getById(id: $fileId);
		} catch (Throwable $e) {
			throw new FolderNotFoundException();
		}

		if (count($matches) === 0) {
			throw new FolderNotFoundException();
		}

		return $matches[0];
	}//end userNodeById()

	/**
	 * Refuse a delete of a node outside the configured root folder or one
	 * the viewer may not delete.
	 *
	 * @param Folder $root The configured root folder.
	 * @param Node   $node The node to delete.
	 *
	 * @return void
	 *
	 * @throws NoAccessException When the delete is not allowed.
	 */
	private function assertDeletableWithin(Folder $root, Node $node): void {
		// Defence-in-depth: the resolved node must live inside the
		// configured root folder. Otherwise a viewer with both
		// placements could pass an arbitrary fileId from a different
		// folder and have it deleted via this endpoint.
		if ($this->ancestry->isDescendantOf(parent: $root, candidate: $node) === false) {
			throw new NoAccessException();
		}

		if ($node->isDeletable() === false) {
			throw new NoAccessException();
		}
	}//end assertDeletableWithin()

	/**
	 * Delete a node, answering any storage failure as no access.
	 *
	 * @param Node $node The node to delete.
	 *
	 * @return void
	 *
	 * @throws NoAccessException When the storage refuses the delete.
	 */
	private function deleteNode(Node $node): void {
		try {
			$node->delete();
		} catch (Throwable $e) {
			throw new NoAccessException();
		}
	}//end deleteNode()

	/**
	 * Build the normalised JSON-friendly file metadata blob the
	 * frontend renderer consumes (REQ-FLS-003).
	 *
	 * @param Node        $node A file or folder node.
	 * @param Folder|null $root The widget's configured root folder, which `path` is relative to.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/files-widget/spec.md
	 */
	public function buildFileMetadata(Node $node, ?Folder $root=null): array {
		$isFolder = $node instanceof Folder;

		$thumbnailUrl = $this->thumbnailUrl(node: $node);

		$permissions = $node->getPermissions();
		$canEdit = ($permissions & Constants::PERMISSION_UPDATE) === Constants::PERMISSION_UPDATE;
		$canDelete = ($permissions & Constants::PERMISSION_DELETE) === Constants::PERMISSION_DELETE;

		return [
			'fileId' => (int)$node->getId(),
			'name' => $node->getName(),
			'path' => $this->pathWithinRoot(node: $node, root: $root),
			'mimeType' => $node->getMimetype(),
			'size' => (int)$node->getSize(),
			'modifiedAt' => $this->formatTimestamp(timestamp: $node->getMTime()),
			'isFolder' => $isFolder,
			'thumbnailUrl' => $thumbnailUrl,
			'canEdit' => $canEdit,
			'canDelete' => $canDelete,
		];
	}//end buildFileMetadata()

	/**
	 * A preview URL for any file Nextcloud can render a thumbnail for (images, PDFs,
	 * videos, ...), or null for a folder and for a file no preview provider handles.
	 * `isAvailable` gates on a registered provider, so the client never gets a URL that 404s.
	 *
	 * @param Node $node The listed node.
	 *
	 * @return string|null The absolute preview URL.
	 */
	private function thumbnailUrl(Node $node): ?string {
		if (($node instanceof File) === false || $this->previewManager->isAvailable(file: $node) === false) {
			return null;
		}

		return $this->urlGenerator->linkToRouteAbsolute(
			routeName: 'core.Preview.getPreviewByFileId',
			arguments: [
				'fileId' => $node->getId(),
				'x' => 256,
				'y' => 256,
				'a' => 1,
			]
		);
	}//end thumbnailUrl()

	/**
	 * A node's path relative to the widget's root folder, with a leading
	 * slash; just `/<name>` when no root is known or the node is outside it.
	 *
	 * @param Node        $node The listed node.
	 * @param Folder|null $root The widget's configured root folder.
	 *
	 * @return string The root-relative path.
	 */
	private function pathWithinRoot(Node $node, ?Folder $root): string {
		$relative = $root?->getRelativePath(path: $node->getPath());
		if (is_string($relative) === true && $relative !== '') {
			return $relative;
		}

		return '/' . $node->getName();
	}//end pathWithinRoot()

















	/**
	 * Sort an item list according to the placement config.
	 *
	 * @param list<array<string,mixed>> $items Items to sort.
	 * @param string $sortBy Sort field.
	 * @param boolean $sortDescending Direction.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function sortItems(array $items, string $sortBy, bool $sortDescending): array {
		usort(array: $items, callback: self::itemComparator(sortBy: $sortBy));

		if ($sortDescending === true) {
			$items = array_reverse(array: $items);
		}

		return array_values(array: $items);
	}//end sortItems()

	/**
	 * The comparator for a sort field: `modified`, `size` or `type`, and
	 * natural case-insensitive name order for `name` or any other value.
	 *
	 * @param string $sortBy Sort field.
	 *
	 * @return callable(array<string,mixed>, array<string,mixed>): int The comparator.
	 */
	private static function itemComparator(string $sortBy): callable {
		return match ($sortBy) {
			'modified' => static fn (array $a, array $b): int => strcmp(string1: (string)($a['modifiedAt'] ?? ''), string2: (string)($b['modifiedAt'] ?? '')),
			'size' => static fn (array $a, array $b): int => ((int)($a['size'] ?? 0)) <=> ((int)($b['size'] ?? 0)),
			'type' => static fn (array $a, array $b): int => strcmp(string1: (string)($a['mimeType'] ?? ''), string2: (string)($b['mimeType'] ?? '')),
			default => static fn (array $a, array $b): int => strnatcasecmp(string1: (string)($a['name'] ?? ''), string2: (string)($b['name'] ?? '')),
		};
	}//end itemComparator()

	/**
	 * Slice the sorted item list into a single page using an opaque
	 * offset cursor (REQ-FLS-003 design D3).
	 *
	 * @param list<array<string,mixed>> $items Items to paginate.
	 * @param integer $limit Page size.
	 * @param string $cursor Numeric offset (or empty).
	 *
	 * @return array{items: list<array<string,mixed>>, nextCursor: ?string}
	 */
	private function paginate(array $items, int $limit, string $cursor): array {
		$offset = 0;
		if ($cursor !== '' && ctype_digit($cursor) === true) {
			$offset = (int)$cursor;
		}

		if ($offset < 0) {
			$offset = 0;
		}

		$page = array_slice(array: $items, offset: $offset, length: $limit);
		$next = ($offset + count($page));
		$nextCursor = null;
		if ($next < count($items)) {
			$nextCursor = (string)$next;
		}

		return [
			'items' => array_values(array: $page),
			'nextCursor' => $nextCursor,
		];
	}//end paginate()

	/**
	 * Clamp a caller-supplied limit into the supported range.
	 *
	 * @param integer $limit Requested limit.
	 *
	 * @return integer
	 */
	private function clampLimit(int $limit): int {
		if ($limit < 1) {
			return self::DEFAULT_LIMIT;
		}

		if ($limit > self::MAX_LIMIT) {
			return self::MAX_LIMIT;
		}

		return $limit;
	}//end clampLimit()

	/**
	 * Render a Unix timestamp as ISO 8601 in UTC (REQ-FLS-003).
	 *
	 * @param integer $timestamp The mtime.
	 *
	 * @return string
	 */
	private function formatTimestamp(int $timestamp): string {
		return gmdate(format: 'Y-m-d\\TH:i:s\\Z', timestamp: $timestamp);
	}//end formatTimestamp()



}//end class
