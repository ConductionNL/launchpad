<?php

/**
 * ImportService
 *
 * Validates and restores a `launchpad-export-v1.zip` archive produced by
 * {@see ExportService}. Implements UUID and asset collision handling,
 * per-dashboard transactional import, and metadata-field reconciliation
 * as defined by the `dashboard-export-import` capability spec
 * (REQ-EXIM-004 through REQ-EXIM-008, REQ-EXIM-011).
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Db\DashboardMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use ZipArchive;

/**
 * Imports LaunchPad export ZIP archives.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 *      Validation + remap + transactional restore is intentionally cohesive.
 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
 *      An importer must reject every malformed archive shape it can be
 *      handed. The branches are per-field validation guards over untrusted
 *      ZIP input, each a flat early return, so the count reflects the number
 *      of things checked rather than nested control flow.
 * @SuppressWarnings(PHPMD.NPathComplexity)
 *      Same guards seen multiplicatively: independent optional fields
 *      combine into many acyclic paths without adding nesting depth.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) UuidV4 is a stateless generator with no instance form.
 */
class ImportService {
	/**
	 * Maximum manifest schema version this service can read.
	 *
	 * @var integer
	 */
	public const SCHEMA_VERSION = ExportService::SCHEMA_VERSION;

	/**
	 * Public marker for a UUID-collision result so the controller can
	 * map it to HTTP 409.
	 *
	 * @var string
	 */
	public const ERR_UUID_COLLISION = 'uuidCollision';

	/**
	 * Public marker for a metadata-field type mismatch.
	 *
	 * @var string
	 */
	public const ERR_FIELD_TYPE_MISMATCH = 'metadataFieldTypeMismatch';

	/**
	 * Public marker for an invalid dashboard payload.
	 *
	 * @var string
	 */
	public const ERR_INVALID_DASHBOARD = 'invalidDashboard';

	/**
	 * Mints the uuid of a new dashboard.
	 *
	 * @var UuidV4
	 */
	private readonly UuidV4 $uuids;

	/**
	 * Constructor.
	 *
	 * @param DashboardMapper           $dashboardMapper Dashboard data mapper.
	 * @param ImportedDashboardWriter   $writer          Validates and stores the dashboards of an archive.
	 * @param DashboardAssetImport|null $assets          Stores the archive's icons and widget uploads (REQ-EXIM-007).
	 */
	public function __construct(
		private readonly DashboardMapper $dashboardMapper,
		private readonly ImportedDashboardWriter $writer,
		private readonly ?DashboardAssetImport $assets = null,
	) {
		$this->uuids = new UuidV4();
	}//end __construct()

	/**
	 * Import a ZIP archive.
	 *
	 * @param string $zipPath Path to the uploaded ZIP file.
	 * @param bool $preserveUuids When true, fail on UUID collision.
	 * @param string $currentUserId The importing user's UID.
	 *
	 * @return array{importedDashboardCount:int, skippedDashboardCount:int,
	 *               errors:array<int, array<string,mixed>>,
	 *               dashboards:array<int, array{sourceUuid:string, uuid:string, id:int}>,
	 *               manifest:array<string,mixed>,
	 *               status:string}
	 *
	 * @throws InvalidArgumentException When the archive is invalid or the
	 *                                  schema version is unsupported.
	 *
	 * @spec openspec/specs/dashboard-export-import/spec.md
	 */
	public function import(
		string $zipPath,
		bool $preserveUuids,
		string $currentUserId,
	): array {
		$zip = $this->openArchive(zipPath: $zipPath);

		try {
			return $this->importArchive(
				zip: $zip,
				run: new DashboardImportRun(currentUserId: $currentUserId, preserveUuids: $preserveUuids)
			);
		} finally {
			$zip->close();
		}
	}//end import()

	/**
	 * Open an uploaded archive read-only.
	 *
	 * @param string $zipPath Path to the uploaded ZIP file.
	 *
	 * @return ZipArchive The open archive.
	 *
	 * @throws InvalidArgumentException When it is missing or not a ZIP.
	 */
	private function openArchive(string $zipPath): ZipArchive {
		if (file_exists(filename: $zipPath) === false) {
			throw new InvalidArgumentException(
				message: 'Uploaded file is not a valid ZIP archive'
			);
		}

		$zip = new ZipArchive();
		if ($zip->open(filename: $zipPath, flags: ZipArchive::RDONLY) !== true) {
			throw new InvalidArgumentException(
				message: 'Uploaded file is not a valid ZIP archive'
			);
		}

		return $zip;
	}//end openArchive()

	/**
	 * Validate an open archive and import its dashboards, unless kept UUIDs
	 * collide with existing ones.
	 *
	 * @param ZipArchive         $zip The open archive.
	 * @param DashboardImportRun $run The batch.
	 *
	 * @return array<string, mixed> The import result.
	 */
	private function importArchive(ZipArchive $zip, DashboardImportRun $run): array {
		$manifest = $this->validateZipStructure(zip: $zip);
		$dashboards = $this->readDashboards(zip: $zip);
		$collisions = $this->detectUuidCollisions(dashboards: $dashboards);

		if ($run->preserveUuids === true && $collisions !== []) {
			return $this->collisionResult(manifest: $manifest, collisions: $collisions);
		}

		$remapped = $this->remapUuids(dashboards: $dashboards, preserveUuids: $run->preserveUuids);
		$run->fieldDefinitions = $this->readFieldDefinitions(zip: $zip);
		$remapped = $this->restoreAssets(zip: $zip, dashboards: $remapped);

		return ['status' => 'ok', 'manifest' => $manifest] + $this->writer->importBatch(dashboards: $remapped, run: $run);
	}//end importArchive()

	/**
	 * Store the archive's assets and point the dashboards at the stored copies.
	 *
	 * @param ZipArchive                       $zip        The open archive.
	 * @param array<int, array<string, mixed>> $dashboards The decoded dashboards.
	 *
	 * @return array<int, array<string, mixed>> The dashboards with their asset references rewritten.
	 */
	private function restoreAssets(ZipArchive $zip, array $dashboards): array {
		if ($this->assets === null) {
			return $dashboards;
		}

		// A dashboard that will be skipped leaves no files behind.
		$importable = array_values(array_filter($dashboards, fn (array $payload): bool => $this->writer->skipReason(payload: $payload) === null));
		$stored = $this->assets->store(zip: $zip, only: $this->assets->referencedPaths(payloads: $importable));

		return array_map(
			fn (array $payload): array => $this->assets->rewrite(payload: $payload, stored: $stored),
			$dashboards
		);
	}//end restoreAssets()

	/**
	 * The result of an import refused because kept UUIDs collide.
	 *
	 * @param array<string, mixed>             $manifest   The validated manifest.
	 * @param array<int, array<string, mixed>> $collisions The collision errors.
	 *
	 * @return array<string, mixed> The import result.
	 */
	private function collisionResult(array $manifest, array $collisions): array {
		return [
			'status' => self::ERR_UUID_COLLISION,
			'manifest' => $manifest,
			'importedDashboardCount' => 0,
			'skippedDashboardCount' => 0,
			'errors' => $collisions,
			'dashboards' => [],
		];
	}//end collisionResult()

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
	public function validateZipStructure(ZipArchive $zip): array {
		return (new ImportManifestValidator())->validate(zip: $zip);
	}//end validateZipStructure()

	/**
	 * Re-map UUIDs across dashboards when `preserveUuids=false`.
	 *
	 * @param array<int, array<string, mixed>> $dashboards The dashboards.
	 * @param bool $preserveUuids Preserve flag.
	 *
	 * @return array<int, array<string, mixed>> The (possibly remapped) dashboards.
	 *
	 * @spec openspec/specs/dashboard-export-import/spec.md
	 */
	public function remapUuids(array $dashboards, bool $preserveUuids): array {
		if ($preserveUuids === true) {
			return $dashboards;
		}

		$uuidMap = [];
		foreach ($dashboards as $dashboard) {
			$original = (string)($dashboard['uuid'] ?? '');
			if ($original === '') {
				continue;
			}

			$uuidMap[$original] = $this->uuids->mint();
		}

		$result = [];
		foreach ($dashboards as $dashboard) {
			$original = (string)($dashboard['uuid'] ?? '');
			if ($original !== '' && isset($uuidMap[$original]) === true) {
				$dashboard['uuid'] = $uuidMap[$original];
				// Keep the UUID the archive used. A dashboard that is then
				// SKIPPED never exists under the new one, so reporting the new
				// UUID names a row nobody can look up and a file the admin
				// cannot find. The source UUID is the file's own name.
				$dashboard[ImportedDashboardWriter::KEY_SOURCE_UUID] = $original;
			}

			$parent = $dashboard['parentUuid'] ?? null;
			if (is_string($parent) === true && isset($uuidMap[$parent]) === true) {
				$dashboard['parentUuid'] = $uuidMap[$parent];
			}

			$result[] = $dashboard;
		}

		return $result;
	}//end remapUuids()

	/**
	 * The field definitions of the archive's `metadata-fields.json`.
	 *
	 * @param ZipArchive $zip The open archive.
	 *
	 * @return array<int, array<string, mixed>> The definitions, empty when the file is missing or malformed.
	 */
	private function readFieldDefinitions(ZipArchive $zip): array {
		$raw = $zip->getFromName(name: 'metadata-fields.json');
		if ($raw === false) {
			return [];
		}

		$decoded = json_decode(json: $raw, associative: true);
		if (is_array($decoded) === false) {
			return [];
		}

		return array_values(array_filter($decoded, 'is_array'));
	}//end readFieldDefinitions()

	/**
	 * Read decoded dashboards from the archive.
	 *
	 * @param ZipArchive $zip The open archive.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function readDashboards(ZipArchive $zip): array {
		$dashboards = [];
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$name = (string)$zip->getNameIndex(index: $i);
			if ($this->isDashboardEntry(name: $name) === false) {
				continue;
			}

			$raw = $zip->getFromIndex(index: $i);
			if ($raw === false) {
				continue;
			}

			$decoded = json_decode(json: $raw, associative: true);
			if (is_array($decoded) === false) {
				$dashboards[] = [
					'__corrupt__' => true,
					'__entry__' => $name,
				];
				continue;
			}

			$dashboards[] = $decoded;
		}//end for

		return $dashboards;
	}//end readDashboards()

	/**
	 * Detect UUID collisions against the live database.
	 *
	 * @param array<int, array<string, mixed>> $dashboards Decoded dashboards.
	 *
	 * @return array<int, array<string, mixed>> Collisions formatted for the response.
	 */
	private function detectUuidCollisions(array $dashboards): array {
		$collisions = [];
		foreach ($dashboards as $dashboard) {
			$uuid = (string)($dashboard['uuid'] ?? '');
			if ($uuid === '') {
				continue;
			}

			try {
				$this->dashboardMapper->findByUuid(uuid: $uuid);
				$msg = 'Dashboard with UUID ' . $uuid . ' already exists. Use preserveUuids=false to assign new UUIDs.';
				$collisions[] = [
					'type' => self::ERR_UUID_COLLISION,
					'dashboard' => $uuid,
					'message' => $msg,
				];
			} catch (DoesNotExistException) {
				// No collision — happy path.
				continue;
			}
		}

		return $collisions;
	}//end detectUuidCollisions()

	/**
	 * Determine whether a ZIP entry is a per-dashboard JSON file.
	 *
	 * Rejects entries with directory-traversal segments to satisfy the
	 * REQ-EXIM-005 / non-functional security requirement.
	 *
	 * @param string $name The ZIP entry name.
	 *
	 * @return bool True when the entry is a dashboard JSON file.
	 */
	private function isDashboardEntry(string $name): bool {
		if (str_starts_with(haystack: $name, needle: 'dashboards/') === false) {
			return false;
		}

		if (str_ends_with(haystack: $name, needle: '.json') === false) {
			return false;
		}

		if (str_contains(haystack: $name, needle: '..') === true) {
			return false;
		}

		return true;
	}//end isDashboardEntry()
}//end class
