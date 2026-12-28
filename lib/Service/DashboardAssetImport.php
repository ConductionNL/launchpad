<?php

/**
 * Dashboard asset import
 *
 * Restores the icons and widget uploads an archive carries under
 * `assets/icons/` and `assets/widgets/` as launchpad resources, and points
 * every dashboard reference at the stored copy (REQ-EXIM-007). Each file is
 * stored under a fresh name, so an existing file is never overwritten.
 *
 * @category Service
 * @package  OCA\LaunchPad\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dashboard-export-import/spec.md#requirement-req-exim-007-asset-import-and-collision-handling
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Stores an archive's assets and rewrites the dashboard references to them.
 *
 * @spec openspec/specs/dashboard-export-import/spec.md#requirement-req-exim-007-asset-import-and-collision-handling
 */
final class DashboardAssetImport {

	/**
	 * Archive folders whose files are assets.
	 *
	 * @var array<int,string>
	 */
	private const ASSET_PREFIXES = [
		ExportService::ASSET_ICONS_DIR . '/',
		ExportService::ASSET_WIDGETS_DIR . '/',
	];

	/**
	 * The largest asset entry read into memory; a bigger one is refused from its listed size.
	 *
	 * @var int
	 */
	public const MAX_ENTRY_BYTES = (5 * 1024 * 1024);

	/**
	 * Build the importer.
	 *
	 * @param ResourceService $resources Validates and stores the bytes.
	 * @param LoggerInterface $logger    Records assets that could not be restored.
	 */
	public function __construct(
		private readonly ResourceService $resources,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Store the asset files of the archive that the importable dashboards use.
	 *
	 * A file that fails validation (not an allowed image, too large, an
	 * invalid SVG) is logged and left out; the import goes on. An entry above
	 * MAX_ENTRY_BYTES is refused from its listed size, before it is read.
	 *
	 * @param ZipArchive              $zip  The open archive.
	 * @param array<int,string>|null $only The archive paths to store; null stores every asset file.
	 *
	 * @return array<string,string> Archive path to the stored resource URL.
	 *
	 * @spec openspec/specs/dashboard-export-import/spec.md#requirement-req-exim-007-asset-import-and-collision-handling
	 */
	public function store(ZipArchive $zip, ?array $only = null): array {
		$stored = [];
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$path = (string)$zip->getNameIndex(index: $i);
			if ($this->isWanted(path: $path, only: $only) === false) {
				continue;
			}

			$url = $this->storeOne(path: $path, bytes: $this->bytesOf(zip: $zip, index: $i));
			if ($url !== null) {
				$stored[$path] = $url;
			}
		}

		return $stored;
	}//end store()

	/**
	 * The asset paths that dashboards refer to.
	 *
	 * @param array<int,array<string,mixed>> $payloads The decoded dashboards.
	 *
	 * @return array<int,string> The distinct archive paths under an asset folder.
	 *
	 * @spec openspec/specs/dashboard-export-import/spec.md#requirement-req-exim-007-asset-import-and-collision-handling
	 */
	public function referencedPaths(array $payloads): array {
		$paths = [];
		array_walk_recursive(
			$payloads,
			function (mixed $value) use (&$paths): void {
				if (is_string($value) === true && $this->isAssetPath(path: $value) === true) {
					$paths[$value] = $value;
				}
			}
		);

		return array_values($paths);
	}//end referencedPaths()

	/**
	 * Whether an archive entry is an asset file that should be stored.
	 *
	 * @param string                  $path The entry name.
	 * @param array<int,string>|null $only The paths to keep; null keeps every asset file.
	 *
	 * @return bool True when it is stored.
	 */
	private function isWanted(string $path, ?array $only): bool {
		return $this->isAssetFile(path: $path) === true && ($only === null || in_array($path, $only, true) === true);
	}//end isWanted()

	/**
	 * One entry's bytes, or false when it is above the size limit (never read) or unreadable.
	 *
	 * @param ZipArchive $zip   The open archive.
	 * @param int        $index The entry's index.
	 *
	 * @return string|false The contents.
	 */
	private function bytesOf(ZipArchive $zip, int $index): string|false {
		$size = ($zip->statIndex(index: $index)['size'] ?? 0);
		if ($size > self::MAX_ENTRY_BYTES) {
			$this->logger->warning('Asset not imported, above ' . self::MAX_ENTRY_BYTES . ' bytes: ' . (string)$zip->getNameIndex(index: $index));
			return false;
		}

		return $zip->getFromIndex(index: $index);
	}//end bytesOf()

	/**
	 * Point every asset reference in a dashboard payload at its stored copy.
	 *
	 * A reference to an asset the archive does not carry stays as it is,
	 * with a warning, and does not stop the import.
	 *
	 * @param array<string,mixed>  $payload The decoded dashboard.
	 * @param array<string,string> $stored  Archive path to resource URL, from store().
	 *
	 * @return array<string,mixed> The payload with its references rewritten.
	 *
	 * @spec openspec/specs/dashboard-export-import/spec.md#requirement-req-exim-007-asset-import-and-collision-handling
	 */
	public function rewrite(array $payload, array $stored): array {
		array_walk_recursive(
			$payload,
			function (mixed &$value) use ($stored): void {
				$value = $this->rewriteOne(value: $value, stored: $stored);
			}
		);

		return $payload;
	}//end rewrite()

	/**
	 * One payload value, pointed at its stored copy when it names an archive asset.
	 *
	 * @param mixed                $value  The value.
	 * @param array<string,string> $stored Archive path to resource URL.
	 *
	 * @return mixed The stored copy's URL, or the value as it was.
	 */
	private function rewriteOne(mixed $value, array $stored): mixed {
		if (is_string($value) === false || $this->isAssetPath(path: $value) === false) {
			return $value;
		}

		if (isset($stored[$value]) === false) {
			$this->logger->warning('Asset not found in ZIP: ' . $value);
		}

		return ($stored[$value] ?? $value);
	}//end rewriteOne()

	/**
	 * Validate and store one asset file.
	 *
	 * @param string       $path  Its path inside the archive.
	 * @param string|false $bytes Its contents, false when unreadable.
	 *
	 * @return string|null The stored resource URL, or null when it was refused.
	 */
	private function storeOne(string $path, string|false $bytes): ?string {
		try {
			if ($bytes === false) {
				throw new RuntimeException(message: 'unreadable');
			}

			$type = strtolower(string: pathinfo($path, PATHINFO_EXTENSION));
			return $this->resources->uploadRaw(bytes: $bytes, declaredType: $type)['url'];
		} catch (Throwable $e) {
			$this->logger->warning('Asset not imported: ' . $path, ['exception' => $e]);
			return null;
		}
	}//end storeOne()

	/**
	 * Whether an archive entry is an asset file (not a directory).
	 *
	 * @param string $path The entry name.
	 *
	 * @return bool True for a file under an asset folder.
	 */
	private function isAssetFile(string $path): bool {
		return str_ends_with(haystack: $path, needle: '/') === false && $this->isAssetPath(path: $path);
	}//end isAssetFile()

	/**
	 * Whether a string names a path under one of the asset folders.
	 *
	 * @param string $path The candidate.
	 *
	 * @return bool True when it starts with an asset folder.
	 */
	private function isAssetPath(string $path): bool {
		foreach (self::ASSET_PREFIXES as $prefix) {
			if (str_starts_with(haystack: $path, needle: $prefix) === true && $path !== $prefix) {
				return true;
			}
		}

		return false;
	}//end isAssetPath()
}//end class
