<?php

/**
 * ShowcaseArchive
 *
 * Reads a demo showcase ZIP archive (REQ-DEMO-001): its manifest, and the
 * dashboard payload it carries. An unreadable archive or manifest reads as
 * no showcase; a missing or malformed payload refuses the install.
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
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use Psr\Log\LoggerInterface;
use RuntimeException;
use ZipArchive;

/**
 * The manifest and dashboard payload of a showcase archive.
 *
 * @spec openspec/specs/demo-data-showcases/spec.md
 */
class ShowcaseArchive {

	/**
	 * Constructor
	 *
	 * @param LoggerInterface $logger PSR logger.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Parse and return the manifest from a showcase ZIP archive.
	 *
	 * Returns `null` when the archive is unreadable or the manifest
	 * is malformed; callers treat `null` as "skip this entry"
	 * (REQ-DEMO-001 invalid-ZIP scenario).
	 *
	 * @param string $zipPath The ZIP path.
	 *
	 * @return array<string, mixed>|null The decoded manifest.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	public function manifest(string $zipPath): ?array {
		$zip = new ZipArchive();
		if ($zip->open(filename: $zipPath, flags: ZipArchive::RDONLY) !== true) {
			$this->logger->warning(
				message: 'Showcase ZIP could not be opened',
				context: ['path' => $zipPath]
			);
			return null;
		}

		try {
			$raw = $zip->getFromName(name: 'manifest.json');
			if ($raw === false) {
				return null;
			}

			$decoded = json_decode(json: $raw, associative: true);
			if (is_array($decoded) === false) {
				return null;
			}

			return $decoded;
		} finally {
			$zip->close();
		}
	}//end manifest()

	/**
	 * Load the dashboard payload from a showcase ZIP archive.
	 *
	 * Each showcase ZIP MUST contain exactly one `dashboards/{uuid}.json`
	 * entry (the showcase IS the dashboard).
	 *
	 * @param string $zipPath The ZIP path.
	 *
	 * @return array<string, mixed> The decoded dashboard payload.
	 *
	 * @throws RuntimeException When the dashboard payload is missing or
	 *                          malformed.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	public function dashboardPayload(string $zipPath): array {
		$zip = new ZipArchive();
		if ($zip->open(filename: $zipPath, flags: ZipArchive::RDONLY) !== true) {
			throw new RuntimeException(
				message: 'Could not open showcase archive: ' . $zipPath
			);
		}

		try {
			$payload = $this->firstDashboardEntry(zip: $zip);
		} finally {
			$zip->close();
		}

		if ($payload !== null) {
			return $payload;
		}

		throw new RuntimeException(
			message: 'Showcase archive contained no dashboard JSON entry.'
		);
	}//end dashboardPayload()

	/**
	 * The first `dashboards/*.json` entry of an open archive that decodes
	 * to a JSON object or list.
	 *
	 * @param ZipArchive $zip The open archive.
	 *
	 * @return array<string, mixed>|null The payload, or null when none decodes.
	 */
	private function firstDashboardEntry(ZipArchive $zip): ?array {
		for ($i = 0; $i < $zip->numFiles; $i++) {
			if ($this->isDashboardEntryName(name: (string)$zip->getNameIndex(index: $i)) === false) {
				continue;
			}

			$decoded = $this->decodeZipEntry(zip: $zip, index: $i);
			if ($decoded !== null) {
				return $decoded;
			}
		}

		return null;
	}//end firstDashboardEntry()

	/**
	 * Whether an archive entry name is a dashboard payload
	 * (`dashboards/*.json`).
	 *
	 * @param string $name The entry name.
	 *
	 * @return bool True for a dashboard payload entry.
	 */
	private function isDashboardEntryName(string $name): bool {
		return str_starts_with(haystack: $name, needle: 'dashboards/') === true
			&& str_ends_with(haystack: $name, needle: '.json') === true;
	}//end isDashboardEntryName()

	/**
	 * Decode one archive entry, null when it is unreadable or not a JSON
	 * object or list.
	 *
	 * @param ZipArchive $zip   The open archive.
	 * @param integer    $index The entry index.
	 *
	 * @return array<string, mixed>|null The decoded entry, or null.
	 */
	private function decodeZipEntry(ZipArchive $zip, int $index): ?array {
		$raw = $zip->getFromIndex(index: $index);
		if ($raw === false) {
			return null;
		}

		$decoded = json_decode(json: $raw, associative: true);
		if (is_array($decoded) === false) {
			return null;
		}

		return $decoded;
	}//end decodeZipEntry()
}//end class
