<?php

/**
 * FilesWidgetUploads
 *
 * Checks and stores the files uploaded to a files widget: size and type
 * rejection, a collision-free name, and a streamed write that is removed
 * again when it comes up short (REQ-FLS-007).
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/files-widget/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCP\Files\File;
use OCP\Files\Folder;
use RuntimeException;
use Throwable;

/**
 * Stores the uploaded files of one request into a target folder.
 *
 * @spec openspec/specs/files-widget/spec.md
 */
final class FilesWidgetUploads {

	/**
	 * Constructor.
	 *
	 * @param FilesWidgetMimeFilter $mimeFilter Detects and matches MIME types.
	 * @param callable              $describe   Builds a stored file's metadata: (File $node, ?Folder $root): array.
	 */
	public function __construct(
		private readonly FilesWidgetMimeFilter $mimeFilter,
		private $describe,
	) {
	}//end __construct()


	/**
	 * Store each uploaded entry, collecting the stored files' metadata and
	 * the per-entry errors, in upload order.
	 *
	 * @param FilesWidgetUploadTarget $target        The destination.
	 * @param array                   $uploadedFiles Normalised `$_FILES` entries.
	 *
	 * @return array{uploaded: list<array<string,mixed>>, errors: list<array<string,mixed>>}
	 *
	 * @spec openspec/specs/files-widget/spec.md
	 */
	public function storeUploads(FilesWidgetUploadTarget $target, array $uploadedFiles): array {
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
			return ($this->describe)($file, $target->root);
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
		if ((int)$entry['size'] > FilesWidgetService::MAX_UPLOAD_BYTES) {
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
}//end class
