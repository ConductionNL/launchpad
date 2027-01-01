<?php

/**
 * FilesWidgetFolders
 *
 * Finds the folder a Files widget placement shows, the subfolder a user
 * browses to below it, and whether a node lies inside it. Split from
 * FilesWidgetService, which lists, uploads and deletes the files.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Exception\FolderNotFoundException;
use OCA\LaunchPad\Exception\NoAccessException;
use OCP\Files\Cache\IFileAccess;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use Throwable;

/**
 * The configured folder of a Files widget placement and the paths below it.
 *
 * @spec openspec/specs/files-widget/spec.md
 */
class FilesWidgetFolders {
	/**
	 * Constructor.
	 *
	 * @param IRootFolder      $rootFolder Nextcloud root folder.
	 * @param IFileAccess|null $fileAccess File cache lookup, to tell "not shared with you" from "gone".
	 */
	public function __construct(
		private readonly IRootFolder $rootFolder,
		private readonly ?IFileAccess $fileAccess=null,
	) {
	}//end __construct()

	/**
	 * Resolve the placement's configured folder for the given user.
	 *
	 * Prefers `fileId` (stable across renames) and falls back to
	 * `folderPath` (REQ-FLS-002 / design D5).
	 *
	 * @param string $userId Viewing user's UID.
	 * @param array $config Placement config.
	 *
	 * @return Folder
	 *
	 * @throws FolderNotFoundException When neither identifier resolves.
	 * @throws NoAccessException When the resolved folder is
	 *                           unreadable.
	 *
	 * @spec openspec/specs/files-widget/spec.md
	 */
	public function resolveConfiguredFolder(string $userId, array $config): Folder {
		$node = $this->configuredNode(userFolder: $this->userFolderOf(userId: $userId), config: $config);
		if ($node === null) {
			throw $this->missingFolder(config: $config);
		}

		if ($node->isReadable() === false) {
			throw new NoAccessException();
		}

		return $node;
	}//end resolveConfiguredFolder()

	/**
	 * The viewing user's root folder.
	 *
	 * @param string $userId Viewing user's UID.
	 *
	 * @return Folder
	 *
	 * @throws FolderNotFoundException When the user has no folder.
	 */
	private function userFolderOf(string $userId): Folder {
		try {
			return $this->rootFolder->getUserFolder(userId: $userId);
		} catch (Throwable $e) {
			throw new FolderNotFoundException();
		}
	}//end userFolderOf()

	/**
	 * The refusal for a configured folder the viewer cannot resolve: no
	 * access when it exists elsewhere, not found otherwise.
	 *
	 * @param array $config Placement config.
	 *
	 * @return Throwable
	 */
	private function missingFolder(array $config): Throwable {
		if ($this->existsOutsideViewer(fileId: $this->extractFileId(config: $config)) === true) {
			return new NoAccessException();
		}

		return new FolderNotFoundException();
	}//end missingFolder()

	/**
	 * Whether a folder id the viewer cannot resolve still exists in
	 * someone's files: then the viewer lacks access, rather than the
	 * folder being gone. A trashed folder counts as gone.
	 *
	 * @param integer|null $fileId The configured folder id.
	 *
	 * @return bool True when the folder exists outside the viewer's view.
	 *
	 * @spec openspec/specs/files-widget/spec.md
	 */
	private function existsOutsideViewer(?int $fileId): bool {
		if ($fileId === null || $this->fileAccess === null) {
			return false;
		}

		try {
			$entry = $this->fileAccess->getByFileId(fileId: $fileId);
		} catch (Throwable $e) {
			return false;
		}

		return $entry !== null && str_starts_with(haystack: $entry->getPath(), needle: 'files/') === true;
	}//end existsOutsideViewer()

	/**
	 * The folder a placement config names: by `fileId` first, else by
	 * `folderPath`, else — for an unconfigured placement — the home folder.
	 *
	 * @param Folder $userFolder The viewer's home folder.
	 * @param array  $config     Placement config.
	 *
	 * @return Folder|null The folder, or null when the configured one is gone.
	 */
	private function configuredNode(Folder $userFolder, array $config): ?Folder {
		$fileId = $this->extractFileId(config: $config);
		$folderPath = (string)($config['folderPath'] ?? '');

		$node = $this->resolveByFileId(userFolder: $userFolder, fileId: $fileId);
		if ($node !== null) {
			return $node;
		}

		if ($folderPath !== '') {
			return $this->resolveByPath(userFolder: $userFolder, folderPath: $folderPath);
		}

		// Unconfigured placement (neither a fileId nor a folderPath set):
		// default to the user's home folder rather than erroring, so a
		// freshly-added or seeded files widget shows something usable until a
		// folder is chosen. A configured-but-missing folder still yields null.
		return $this->homeWhenUnconfigured(userFolder: $userFolder, fileId: $fileId);
	}//end configuredNode()

	/**
	 * The home folder for a placement without a `fileId`; null for one
	 * whose `fileId` no longer resolves.
	 *
	 * @param Folder       $userFolder The viewer's home folder.
	 * @param integer|null $fileId     Configured file id, or null.
	 *
	 * @return Folder|null The home folder, or null.
	 */
	private function homeWhenUnconfigured(Folder $userFolder, ?int $fileId): ?Folder {
		if ($fileId === null) {
			return $userFolder;
		}

		return null;
	}//end homeWhenUnconfigured()

	/**
	 * Resolve the placement folder by its stable `fileId`.
	 *
	 * An id that resolves to nothing, or to a node that is not a folder,
	 * yields null so the caller can fall back to `folderPath`.
	 *
	 * @param Folder $userFolder The viewer's home folder.
	 * @param integer|null $fileId Configured file id, or null.
	 *
	 * @return Folder|null The resolved folder, or null.
	 *
	 * @spec openspec/specs/files-widget/spec.md
	 */
	private function resolveByFileId(Folder $userFolder, ?int $fileId): ?Folder {
		if ($fileId === null) {
			return null;
		}

		return $this->firstFolder(matches: $userFolder->getById(id: $fileId));
	}//end resolveByFileId()

	/**
	 * The first match when it is a folder.
	 *
	 * @param array<int, Node> $matches The id lookup's matches.
	 *
	 * @return Folder|null The folder, or null.
	 */
	private function firstFolder(array $matches): ?Folder {
		if (count($matches) > 0 && $matches[0] instanceof Folder) {
			return $matches[0];
		}

		return null;
	}//end firstFolder()

	/**
	 * Resolve the placement folder by its configured path.
	 *
	 * A path of `/` denotes the viewer's home folder itself. A missing
	 * path, or one naming a non-folder node, yields null so the caller
	 * can raise `FolderNotFoundException`.
	 *
	 * @param Folder $userFolder The viewer's home folder.
	 * @param string $folderPath Configured path, relative to the home folder.
	 *
	 * @return Folder|null The resolved folder, or null.
	 *
	 * @spec openspec/specs/files-widget/spec.md
	 */
	private function resolveByPath(Folder $userFolder, string $folderPath): ?Folder {
		$normalised = ('/' . trim(string: $folderPath, characters: '/'));
		try {
			$candidate = $userFolder;
			if ($normalised !== '/') {
				$candidate = $userFolder->get(path: $normalised);
			}

			if ($candidate instanceof Folder) {
				return $candidate;
			}
		} catch (NotFoundException $e) {
			// Caller falls through to its own not-found handling.
		}

		return null;
	}//end resolveByPath()

	/**
	 * Descend into a sub-path relative to a root folder. Each
	 * intermediate node must be a readable folder; otherwise a
	 * `FolderNotFoundException` is thrown (we do NOT distinguish
	 * between "missing" and "unreadable subfolder" — the API
	 * deliberately treats both the same so unauthorised paths are
	 * indistinguishable from invented ones, REQ-FLS-004).
	 *
	 * @param Folder $root The configured root folder.
	 * @param string $subPath The sub-path requested by the client.
	 *
	 * @return Folder
	 *
	 * @throws FolderNotFoundException When the sub-path does not
	 *                                 resolve to a readable folder.
	 *
	 * @spec openspec/specs/files-widget/spec.md
	 */
	public function descendInto(Folder $root, string $subPath): Folder {
		$clean = ('/' . trim(string: $subPath, characters: '/'));
		if ($clean === '/') {
			return $root;
		}

		// Reject path traversal attempts.
		if (str_contains(haystack: $clean, needle: '..') === true) {
			throw new FolderNotFoundException();
		}

		$node = $this->nodeBelow(root: $root, path: ltrim(string: $clean, characters: '/'));
		if (($node instanceof Folder) === false || $node->isReadable() === false) {
			throw new FolderNotFoundException();
		}

		return $node;
	}//end descendInto()

	/**
	 * The node at a relative path below a folder; missing and not
	 * permitted paths are both answered as not found.
	 *
	 * @param Folder $root The folder to look below.
	 * @param string $path The relative path.
	 *
	 * @return Node The node.
	 *
	 * @throws FolderNotFoundException When the path is missing or not permitted.
	 */
	private function nodeBelow(Folder $root, string $path): Node {
		try {
			return $root->get(path: $path);
		} catch (NotFoundException $e) {
			throw new FolderNotFoundException();
		} catch (NotPermittedException $e) {
			throw new FolderNotFoundException();
		}
	}//end nodeBelow()

	/**
	 * Coerce the placement's `fileId` config value into a positive
	 * integer or `null`.
	 *
	 * @param array $config Placement config.
	 *
	 * @return integer|null
	 */
	private function extractFileId(array $config): ?int {
		if (isset($config['fileId']) === false) {
			return null;
		}

		$value = $config['fileId'];
		if (is_int($value) === true && $value > 0) {
			return $value;
		}

		return $this->positiveIntFromDigits(value: $value);
	}//end extractFileId()

	/**
	 * A positive integer from a digit-only string; null for anything else.
	 *
	 * @param mixed $value The candidate value.
	 *
	 * @return integer|null The integer, or null.
	 */
	private function positiveIntFromDigits(mixed $value): ?int {
		if (is_string($value) === false || ctype_digit($value) === false) {
			return null;
		}

		$coerced = (int)$value;
		if ($coerced > 0) {
			return $coerced;
		}

		return null;
	}//end positiveIntFromDigits()
}//end class
