<?php

/**
 * Dashboard asset export
 *
 * Writes the launchpad resources a dashboard references (its icon, images in
 * its widget configuration) into the archive under `assets/icons/` and
 * `assets/widgets/<dashboard uuid>/`, and points the exported payload at those
 * archive paths, so an import on another instance can restore them
 * (REQ-EXIM-001, REQ-EXIM-007).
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
 * @spec openspec/specs/dashboard-export-import/spec.md#requirement-req-exim-001-zip-format-definition
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Kernel\Contracts\ResourceServeServiceInterface;
use Throwable;
use ZipArchive;

/**
 * Bundles a dashboard's resource files into the export archive.
 *
 * @spec openspec/specs/dashboard-export-import/spec.md#requirement-req-exim-001-zip-format-definition
 */
final class DashboardAssetExport {

	/**
	 * Build the exporter.
	 *
	 * @param ResourceServeServiceInterface $resources Reads the stored resource files.
	 */
	public function __construct(
		private readonly ResourceServeServiceInterface $resources,
	) {
	}//end __construct()

	/**
	 * Add the resources a dashboard payload references and point it at them.
	 *
	 * The top-level icon goes to `assets/icons/`, every other reference to
	 * `assets/widgets/<dashboard uuid>/`. A reference whose file is gone stays
	 * as it was.
	 *
	 * @param ZipArchive          $zip     The open archive.
	 * @param array<string,mixed> $payload The serialised dashboard, with its `uuid`.
	 *
	 * @return array<string,mixed> The payload with archive paths for its bundled resources.
	 *
	 * @spec openspec/specs/dashboard-export-import/spec.md#requirement-req-exim-001-zip-format-definition
	 */
	public function bundle(ZipArchive $zip, array $payload): array {
		if (is_string($payload['icon'] ?? null) === true) {
			$payload['icon'] = $this->bundleOne(zip: $zip, reference: new AssetReference(value: $payload['icon'], folder: ExportService::ASSET_ICONS_DIR));
		}

		$folder = ExportService::ASSET_WIDGETS_DIR . '/' . (string)($payload['uuid'] ?? '');
		array_walk_recursive(
			$payload,
			function (mixed &$value) use ($zip, $folder): void {
				if (is_string($value) === true) {
					$value = $this->bundleOne(zip: $zip, reference: new AssetReference(value: $value, folder: $folder));
				}
			}
		);

		return $payload;
	}//end bundle()

	/**
	 * Add one referenced resource to the archive.
	 *
	 * @param ZipArchive     $zip       The open archive.
	 * @param AssetReference $reference The value that may name a resource, and the folder it goes to.
	 *
	 * @return string The archive path, or the value unchanged when it names no readable stored resource.
	 */
	private function bundleOne(ZipArchive $zip, AssetReference $reference): string {
		$name    = $this->resourceName(reference: $reference->value);
		$content = $this->contentOf(name: $name);
		if ($name === null || $content === null) {
			return $reference->value;
		}

		$path = $reference->folder . '/' . $name;
		if ($zip->locateName(name: $path) === false) {
			$zip->addFromString(name: $path, content: $content);
		}

		return $path;
	}//end bundleOne()

	/**
	 * The bytes of a stored resource.
	 *
	 * @param string|null $name The resource file name.
	 *
	 * @return string|null The bytes, or null when there is no such readable file.
	 */
	private function contentOf(?string $name): ?string {
		$file = null;
		if ($name !== null) {
			$file = $this->resources->findFile(filename: $name);
		}

		try {
			return $file?->getContent();
		} catch (Throwable) {
			return null;
		}
	}//end contentOf()

	/**
	 * The resource file name a value points at, if it is a resource URL.
	 *
	 * @param string $reference The candidate value.
	 *
	 * @return string|null The leaf file name, or null for anything else.
	 */
	private function resourceName(string $reference): ?string {
		$prefix = '/apps/' . Application::APP_ID . '/resource/';
		if (str_starts_with(haystack: $reference, needle: $prefix) === false) {
			return null;
		}

		$name = substr(string: $reference, offset: strlen(string: $prefix));
		if ($name === '' || preg_match(pattern: '/^[A-Za-z0-9._-]+$/', subject: $name) !== 1 || str_contains(haystack: $name, needle: '..') === true) {
			return null;
		}

		return $name;
	}//end resourceName()
}//end class
