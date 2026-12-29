<?php

/**
 * ImportManifestValidator
 *
 * Reads and checks the manifest of a dashboard export archive.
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
 * @spec openspec/specs/dashboard-export-import/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use InvalidArgumentException;
use ZipArchive;

/**
 * Validates an archive's manifest: it must decode, carry its required fields
 * and name the supported schema version.
 *
 * @spec openspec/specs/dashboard-export-import/spec.md
 */
class ImportManifestValidator {
	/**
	 * Validate the manifest and return its decoded payload.
	 *
	 * @param ZipArchive $zip The opened archive.
	 *
	 * @return array<string, mixed> The decoded manifest.
	 *
	 * @throws InvalidArgumentException When the manifest is missing or invalid.
	 *
	 * @spec openspec/specs/dashboard-export-import/spec.md
	 */
	public function validate(ZipArchive $zip): array {
		$decoded = $this->decodeManifest(zip: $zip);
		$this->assertManifestFields(manifest: $decoded);
		$this->assertSchemaVersion(version: $decoded['schemaVersion']);

		return $decoded;
	}//end validate()

	/**
	 * Read and decode the archive's manifest.json.
	 *
	 * @param ZipArchive $zip The open archive.
	 *
	 * @return array<string, mixed> The decoded manifest.
	 *
	 * @throws InvalidArgumentException When it is missing or not a JSON object.
	 */
	private function decodeManifest(ZipArchive $zip): array {
		$raw = $zip->getFromName(name: 'manifest.json');
		if ($raw === false) {
			throw new InvalidArgumentException(
				message: 'manifest.json not found in archive'
			);
		}

		$decoded = json_decode(json: $raw, associative: true);
		if (is_array($decoded) === false) {
			throw new InvalidArgumentException(
				message: 'manifest.json is not valid JSON'
			);
		}

		return $decoded;
	}//end decodeManifest()

	/**
	 * Refuse a manifest without schemaVersion or scope.
	 *
	 * @param array<string, mixed> $manifest The decoded manifest.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException Naming every missing field.
	 */
	private function assertManifestFields(array $manifest): void {
		$missing = [];
		foreach (['schemaVersion', 'scope'] as $field) {
			if (array_key_exists(key: $field, array: $manifest) === false) {
				$missing[] = $field;
			}
		}

		if ($missing !== []) {
			throw new InvalidArgumentException(
				message: 'Manifest missing required field(s): ' . implode(separator: ', ', array: $missing)
			);
		}
	}//end assertManifestFields()

	/**
	 * Refuse a schema version other than {@see ExportService::SCHEMA_VERSION}.
	 *
	 * @param mixed $version The manifest's schemaVersion.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException With upgrade advice for a newer version.
	 */
	private function assertSchemaVersion(mixed $version): void {
		if (is_int($version) === false || $version !== ExportService::SCHEMA_VERSION) {
			throw new InvalidArgumentException(message: $this->unsupportedVersionMessage(version: $version));
		}
	}//end assertSchemaVersion()

	/**
	 * The refusal message of an unsupported schema version. An archive from
	 * a NEWER LaunchPad is the one case the admin can act on, and
	 * REQ-EXIM-009 asks for them to be told how. A version below 1 is not an
	 * older format, it is a broken manifest, so it gets no such advice.
	 *
	 * @param mixed $version The manifest's schemaVersion.
	 *
	 * @return string The message.
	 */
	private function unsupportedVersionMessage(mixed $version): string {
		$head = 'Unsupported manifest schema version: ' . (string)$version . '.';
		$tail = ' Only version ' . (string)ExportService::SCHEMA_VERSION . ' is supported.';
		if (is_int($version) === true && $version > ExportService::SCHEMA_VERSION) {
			$tail .= ' Upgrade Launchpad to import archives of version ' . (string)$version . '.';
		}

		return $head . $tail;
	}//end unsupportedVersionMessage()
}//end class
