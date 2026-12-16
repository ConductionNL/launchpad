<?php

/**
 * ShippedTemplateArchive
 *
 * Wraps one dashboard in a `launchpad-export-v1` archive so the importer reads
 * a shipped template the way it reads an uploaded export.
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
 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-018
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use RuntimeException;
use ZipArchive;

/**
 * Writes the archive of a shipped template.
 *
 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-018
 */
class ShippedTemplateArchive {

	/**
	 * Write a one-dashboard `launchpad-export-v1` archive to a temp file.
	 *
	 * @param array<string, mixed> $dashboard The dashboard payload.
	 *
	 * @return string Path of the archive.
	 *
	 * @throws RuntimeException When the archive cannot be written.
	 *
	 * @spec openspec/specs/admin-templates/spec.md#req-tmpl-018
	 */
	public function write(array $dashboard): string {
		$zipPath = tempnam(directory: sys_get_temp_dir(), prefix: 'launchpad-template-');
		$zip = new ZipArchive();
		if ($zipPath === false || $zip->open(filename: $zipPath, flags: ZipArchive::OVERWRITE) !== true) {
			throw new RuntimeException(message: 'Could not write the template archive.');
		}

		$flags = (JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		$zip->addFromString(
			name: 'manifest.json',
			content: (string)json_encode(
				value: ['schemaVersion' => 1, 'scope' => 'dashboard', 'dashboardCount' => 1],
				flags: $flags
			)
		);
		$zip->addFromString(
			name: 'dashboards/' . $dashboard['uuid'] . '.json',
			content: (string)json_encode(value: $dashboard, flags: $flags)
		);
		$zip->close();

		return $zipPath;
	}//end write()
}//end class
