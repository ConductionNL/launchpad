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
	 * @param ZipArchive          $zip           The open archive.
	 * @param array<string,mixed> $payload       The serialised dashboard.
	 * @param string              $dashboardUuid The dashboard's uuid.
	 *
	 * @return array<string,mixed> The payload with archive paths for its bundled resources.
	 *
	 * @spec openspec/specs/dashboard-export-import/spec.md#requirement-req-exim-001-zip-format-definition
	 */
	public function bundle(ZipArchive $zip, array $payload, string $dashboardUuid): array {
		$icon = ($payload['icon'] ?? null);
		if (is_string($icon) === true) {
			$payload['icon'] = $this->bundleOne(zip: $zip, reference: $icon, folder: ExportService::ASSET_ICONS_DIR);
		}

		$folder = ExportService::ASSET_WIDGETS_DIR . '/' . $dashboardUuid;
		array_walk_recursive(
			$payload,
			function (mixed &$value) use ($zip, $folder): void {
				if (is_string($value) === true) {
					$value = $this->bundleOne(zip: $zip, reference: $value, folder: $folder);
				}
			}
		);

		return $payload;
	}//end bundle()

	/**
	 * Add one referenced resource to the archive.
	 *
	 * @param ZipArchive $zip       The open archive.
	 * @param string     $reference The value that may name a resource.
	 * @param string     $folder    The archive folder to write it to.
	 *
	 * @return string The archive path, or the reference unchanged when it names no stored resource.
	 */
	private function bundleOne(ZipArchive $zip, string $reference, string $folder): string {
		$name = $this->resourceName(reference: $reference);
		if ($name === null) {
			return $reference;
		}

		$file = $this->resources->findFile(filename: $name);
		if ($file === null) {
			return $reference;
		}

		try {
			$content = $file->getContent();
		} catch (Throwable) {
			return $reference;
		}

		$path = $folder . '/' . $name;
		if ($zip->locateName(name: $path) === false) {
			$zip->addFromString(name: $path, content: $content);
		}

		return $path;
	}//end bundleOne()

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
