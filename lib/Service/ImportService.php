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

use DateTime;
use InvalidArgumentException;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use Throwable;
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
	 * Internal payload key holding the UUID an archive gave a dashboard.
	 *
	 * Set by {@see self::remapUuids()} when it mints a fresh UUID, and read
	 * only when reporting an error, so the admin is told which file in their
	 * archive went wrong rather than a UUID this import invented.
	 *
	 * @var string
	 */
	private const KEY_SOURCE_UUID = '__sourceUuid__';

	/**
	 * Builds placements from their exported form; see PlacementPayloadHydrator
	 * for which fields travel and why this is one builder and not two. It
	 * holds no state and has no dependencies, so it is constructed here rather
	 * than injected.
	 *
	 * @var PlacementPayloadHydrator
	 */
	private readonly PlacementPayloadHydrator $placementHydrator;

	/**
	 * Constructor.
	 *
	 * @param DashboardMapper $dashboardMapper Dashboard data mapper.
	 * @param WidgetPlacementMapper $placementMapper Widget placement mapper.
	 * @param IDBConnection $db Database connection.
	 * @param LoggerInterface $logger PSR-3 logger.
	 * @param TitlePlacementService|null $titles Gives a new dashboard its title widget (REQ-TTL-002).
	 * @param MetadataFieldImport|null $fields Matches, creates and assigns metadata fields (REQ-EXIM-006).
	 * @param DashboardAssetImport|null $assets Stores the archive's icons and widget uploads (REQ-EXIM-007).
	 */
	public function __construct(
		private readonly DashboardMapper $dashboardMapper,
		private readonly WidgetPlacementMapper $placementMapper,
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
		private readonly ?TitlePlacementService $titles = null,
		private readonly ?MetadataFieldImport $fields = null,
		private readonly ?DashboardAssetImport $assets = null,
	) {
		$this->placementHydrator = new PlacementPayloadHydrator();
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

		return ['status' => 'ok', 'manifest' => $manifest] + $this->importDashboardBatch(dashboards: $remapped, run: $run);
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

		$stored = $this->assets->store(zip: $zip);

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
		$decoded = $this->decodeManifest(zip: $zip);
		$this->assertManifestFields(manifest: $decoded);
		$this->assertSchemaVersion(version: $decoded['schemaVersion']);

		return $decoded;
	}//end validateZipStructure()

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
	 * Refuse a schema version other than {@see self::SCHEMA_VERSION}.
	 *
	 * @param mixed $version The manifest's schemaVersion.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException With upgrade advice for a newer version.
	 */
	private function assertSchemaVersion(mixed $version): void {
		if (is_int($version) === false || $version !== self::SCHEMA_VERSION) {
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
		$tail = ' Only version ' . (string)self::SCHEMA_VERSION . ' is supported.';
		if (is_int($version) === true && $version > self::SCHEMA_VERSION) {
			$tail .= ' Upgrade Launchpad to import archives of version ' . (string)$version . '.';
		}

		return $head . $tail;
	}//end unsupportedVersionMessage()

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

			$uuidMap[$original] = UuidV4::generate();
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
				$dashboard[self::KEY_SOURCE_UUID] = $original;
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
	 * Persist a batch of remapped dashboards.
	 *
	 * Each dashboard runs in its own DB transaction so a single bad
	 * record cannot poison the batch (REQ-EXIM-011).
	 *
	 * @param array<int, array<string, mixed>> $dashboards Decoded dashboards.
	 * @param DashboardImportRun               $run        The batch: importing UID, preserve flag, tally.
	 *
	 * @return array{importedDashboardCount:int, skippedDashboardCount:int,
	 *               errors:array<int, array<string,mixed>>,
	 *               dashboards:array<int, array{sourceUuid:string, uuid:string, id:int}>}
	 */
	private function importDashboardBatch(array $dashboards, DashboardImportRun $run): array {
		foreach ($dashboards as $payload) {
			$this->importOneDashboard(run: $run, payload: $payload);
		}

		return $run->summary();
	}//end importDashboardBatch()

	/**
	 * Import one dashboard of the batch, or record why it was skipped.
	 *
	 * @param DashboardImportRun   $run     The batch.
	 * @param array<string, mixed> $payload The decoded dashboard.
	 *
	 * @return void
	 */
	private function importOneDashboard(DashboardImportRun $run, array $payload): void {
		$skipped = $this->skipReason(payload: $payload);
		if ($skipped !== null) {
			$run->recordSkipped(error: $skipped);
			return;
		}

		$this->persistInTransaction(run: $run, payload: $payload);
	}//end importOneDashboard()

	/**
	 * Why a dashboard of the batch cannot be imported, or null when it can.
	 *
	 * @param array<string, mixed> $payload The decoded dashboard.
	 *
	 * @return array<string, mixed>|null The skip error.
	 */
	private function skipReason(array $payload): ?array {
		$missing = $this->validateDashboardPayload(payload: $payload);
		if ($missing !== null) {
			return $this->invalidDashboardError(payload: $payload, missing: $missing);
		}

		$mismatch = $this->fields?->typeMismatch(assignments: $this->assignmentsOf(payload: $payload));
		if ($mismatch !== null) {
			return $this->fieldTypeMismatchError(uuid: $this->reportableUuid(payload: $payload), fieldKey: $mismatch);
		}

		return null;
	}//end skipReason()

	/**
	 * Insert one dashboard in its own transaction, and record the outcome.
	 *
	 * @param DashboardImportRun   $run     The batch.
	 * @param array<string, mixed> $payload The decoded dashboard.
	 *
	 * @return void
	 */
	private function persistInTransaction(DashboardImportRun $run, array $payload): void {
		// The archive's UUID, not the one a remap may have minted: it is
		// what the admin can find in their file.
		$uuid = $this->reportableUuid(payload: $payload);
		$this->db->beginTransaction();
		try {
			$persisted = $this->persistDashboard(run: $run, payload: $payload);
			$this->db->commit();
			$run->recordImported(sourceUuid: $uuid, persisted: $persisted);
		} catch (Throwable $e) {
			$this->db->rollBack();
			$run->recordSkipped(error: $this->failedDashboardError(payload: $payload, exception: $e));
		}
	}//end persistInTransaction()

	/**
	 * Insert one dashboard and its widget placements.
	 *
	 * @param DashboardImportRun   $run     The batch.
	 * @param array<string, mixed> $payload The decoded dashboard.
	 *
	 * @return Dashboard The inserted dashboard.
	 */
	private function persistDashboard(DashboardImportRun $run, array $payload): Dashboard {
		$dashboard = $this->buildEntity(payload: $payload, currentUserId: $run->currentUserId, preserveUuids: $run->preserveUuids);

		$persisted = $this->dashboardMapper->insert(entity: $dashboard);
		$this->insertPlacements(persisted: $persisted, widgets: ($payload['widgets'] ?? []));
		$this->titles?->ensure(dashboardId: (int)$persisted->getId());
		$this->fields?->forArchive(definitions: $run->fieldDefinitions)
			->assign(dashboardUuid: (string)$persisted->getUuid(), assignments: $this->assignmentsOf(payload: $payload));

		return $persisted;
	}//end persistDashboard()

	/**
	 * The metadata field assignments a dashboard payload carries.
	 *
	 * @param array<string, mixed> $payload The decoded dashboard.
	 *
	 * @return array<int, mixed> The assignments, empty when absent or malformed.
	 */
	private function assignmentsOf(array $payload): array {
		$assignments = ($payload['metadataFieldAssignments'] ?? []);
		if (is_array($assignments) === false) {
			return [];
		}

		return array_values($assignments);
	}//end assignmentsOf()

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
	 * The error for a dashboard whose field has another type here.
	 *
	 * @param string $uuid     The archive's dashboard UUID.
	 * @param string $fieldKey The conflicting field key.
	 *
	 * @return array<string, string> The entry for the `errors` array.
	 */
	private function fieldTypeMismatchError(string $uuid, string $fieldKey): array {
		return [
			'type' => self::ERR_FIELD_TYPE_MISMATCH,
			'uuid' => $uuid,
			'fieldKey' => $fieldKey,
			'message' => 'Metadata field "' . $fieldKey . '" exists here with another type',
		];
	}//end fieldTypeMismatchError()

	/**
	 * Insert a placement for every widget entry that is an object; other
	 * entries, and a widgets value that is not a list, are ignored.
	 *
	 * @param Dashboard $persisted The inserted dashboard.
	 * @param mixed     $widgets   The dashboard's widgets value.
	 *
	 * @return void
	 */
	private function insertPlacements(Dashboard $persisted, mixed $widgets): void {
		if (is_array($widgets) === false) {
			return;
		}

		foreach ($widgets as $widgetPayload) {
			if (is_array($widgetPayload) === false) {
				continue;
			}

			$placement = $this->placementHydrator->hydrate(
				dashboardId: (int)$persisted->getId(),
				payload: $widgetPayload,
				asTemplate: $persisted->getType() === Dashboard::TYPE_ADMIN_TEMPLATE
			);
			$this->placementMapper->insert(entity: $placement);
		}
	}//end insertPlacements()

	/**
	 * The error entry of a dashboard whose insert failed; logs the skip.
	 *
	 * @param array<string, mixed> $payload   The decoded dashboard.
	 * @param Throwable            $exception Why it failed.
	 *
	 * @return array<string, mixed> The error entry.
	 */
	private function failedDashboardError(array $payload, Throwable $exception): array {
		$uuid = $this->reportableUuid(payload: $payload);
		$error = [
			'type' => self::ERR_INVALID_DASHBOARD,
			'uuid' => $uuid,
			'message' => 'Failed to import dashboard: ' . $exception->getMessage(),
		];
		$this->logger->warning(
			message: 'Skipped dashboard during import',
			context: ['uuid' => $uuid, 'exception' => $exception]
		);

		return $error;
	}//end failedDashboardError()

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

	/**
	 * Validate that a dashboard payload has the minimum required fields.
	 *
	 * @param array<string, mixed> $payload The decoded payload.
	 *
	 * @return string|null The first missing field name, or NULL when valid.
	 */
	private function validateDashboardPayload(array $payload): ?string {
		if (isset($payload['__corrupt__']) === true) {
			return 'corrupt JSON payload';
		}

		foreach (['uuid', 'name', 'widgets'] as $required) {
			if (array_key_exists(key: $required, array: $payload) === false) {
				return $required;
			}
		}

		return null;
	}//end validateDashboardPayload()

	/**
	 * The error entry for a dashboard the import has to skip.
	 *
	 * A dashboard file that is not valid JSON has no `uuid` to report, so it
	 * used to come back as `uuid: ""` with the message "Missing required
	 * field: corrupt JSON payload", which names neither the file nor what is
	 * wrong with it. REQ-EXIM-004 asks for the corrupt dashboard to be
	 * identified; the archive entry name is the only identity it has, and the
	 * file name is the exported UUID.
	 *
	 * @param array<string, mixed> $payload The payload that failed validation.
	 * @param string               $missing What validation reported missing.
	 *
	 * @return array<string, string> The entry for the `errors` array.
	 */
	private function invalidDashboardError(array $payload, string $missing): array {
		if (isset($payload['__corrupt__']) === true) {
			$entry = (string)($payload['__entry__'] ?? '');
			return [
				'type' => self::ERR_INVALID_DASHBOARD,
				'uuid' => basename(path: $entry, suffix: '.json'),
				'entry' => $entry,
				'message' => $entry . ' is not valid JSON',
			];
		}

		return [
			'type' => self::ERR_INVALID_DASHBOARD,
			'uuid' => $this->reportableUuid(payload: $payload),
			'message' => 'Missing required field: ' . $missing,
		];
	}//end invalidDashboardError()

	/**
	 * The UUID to name in an error: the archive's, not the remapped one.
	 *
	 * @param array<string, mixed> $payload The dashboard payload.
	 *
	 * @return string The UUID the archive used, or the current one.
	 */
	private function reportableUuid(array $payload): string {
		$source = (string)($payload[self::KEY_SOURCE_UUID] ?? '');
		if ($source !== '') {
			return $source;
		}

		return (string)($payload['uuid'] ?? '');
	}//end reportableUuid()

	/**
	 * Hydrate a Dashboard entity from a payload.
	 *
	 * @param array<string, mixed> $payload The dashboard payload.
	 * @param string $currentUserId The importing user.
	 * @param bool $preserveUuids Preserve the source UUID.
	 *
	 * @return Dashboard The new entity (not yet persisted).
	 */
	private function buildEntity(
		array $payload,
		string $currentUserId,
		bool $preserveUuids,
	): Dashboard {
		$dashboard = new Dashboard();

		$this->applyEntityIdentity(dashboard: $dashboard, payload: $payload);
		$this->applyEntityOwnership(
			dashboard: $dashboard,
			payload: $payload,
			currentUserId: $currentUserId,
			preserveUuids: $preserveUuids
		);
		$this->applyEntityLayout(dashboard: $dashboard, payload: $payload);
		$this->applyEntityPlacement(dashboard: $dashboard, payload: $payload);

		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setIsActive(0);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setIsDefault(0);

		// `created_at` and `updated_at` are NOT NULL with no default
		// (DashboardTableBuilder). Nothing here set them, so on every database
		// that enforces NOT NULL the insert failed, the dashboard was reported
		// as skipped, and no import had landed a dashboard at all: measured on
		// PostgreSQL as SQLSTATE 23502 on created_at. The unit tests mock the
		// mapper, so none of them could see it. An import creates a new row,
		// so it gets the time of the import rather than the exported one.
		$now = (new DateTime())->format(format: 'Y-m-d H:i:s');
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setCreatedAt($now);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setUpdatedAt($now);

		return $dashboard;
	}//end buildEntity()

	/**
	 * Hydrate the dashboard's identity fields — uuid, name, description, icon.
	 *
	 * `uuid` and `name` are mandatory (already checked by
	 * {@see self::validateDashboardPayload()}); the other two are
	 * optional and accept an explicit null.
	 *
	 * @param Dashboard $dashboard The entity being hydrated.
	 * @param array<string, mixed> $payload The dashboard payload.
	 *
	 * @return void
	 */
	private function applyEntityIdentity(
		Dashboard $dashboard,
		array $payload,
	): void {
		$uuid = (string)$payload['uuid'];
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setUuid($uuid);

		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setName((string)$payload['name']);

		if (array_key_exists(key: 'description', array: $payload) === true) {
			$description = null;
			if ($payload['description'] !== null) {
				$description = (string)$payload['description'];
			}

			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$dashboard->setDescription($description);
		}

		if (array_key_exists(key: 'icon', array: $payload) === true) {
			$icon = null;
			if ($payload['icon'] !== null) {
				$icon = (string)$payload['icon'];
			}

			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$dashboard->setIcon($icon);
		}
	}//end applyEntityIdentity()

	/**
	 * Hydrate the dashboard's type and owning user.
	 *
	 * Imported personal dashboards are owned by the current user unless
	 * we are preserving identity for a same-instance restore.
	 *
	 * @param Dashboard $dashboard The entity being hydrated.
	 * @param array<string, mixed> $payload The dashboard payload.
	 * @param string $currentUserId The importing user.
	 * @param bool $preserveUuids Preserve the source identity.
	 *
	 * @return void
	 */
	private function applyEntityOwnership(
		Dashboard $dashboard,
		array $payload,
		string $currentUserId,
		bool $preserveUuids,
	): void {
		$type = (string)($payload['type'] ?? Dashboard::TYPE_USER);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setType($type);

		// Imported personal dashboards are owned by the current user
		// unless we are preserving identity for a same-instance restore.
		$userId = (string)($payload['userId'] ?? $currentUserId);
		if ($preserveUuids === false && $type === Dashboard::TYPE_USER) {
			$userId = $currentUserId;
		}

		// An admin template belongs to nobody (admin-templates data model:
		// `userId` is null). The fallback above would hand an imported
		// template to whoever ran the import.
		if ($type === Dashboard::TYPE_ADMIN_TEMPLATE) {
			$userId = null;
		}

		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setUserId($userId);
	}//end applyEntityOwnership()

	/**
	 * Hydrate the grid and access-control fields.
	 *
	 * `targetGroups` is only applied when it really is an array — a
	 * malformed export must not blow up the whole import.
	 *
	 * @param Dashboard $dashboard The entity being hydrated.
	 * @param array<string, mixed> $payload The dashboard payload.
	 *
	 * @return void
	 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/specs/cross-widget-filter/spec.md#requirement-req-cwf-011-a-dashboard-stores-its-hierarchies
	 */
	private function applyEntityLayout(
		Dashboard $dashboard,
		array $payload,
	): void {
		if (array_key_exists(key: 'gridColumns', array: $payload) === true) {
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$dashboard->setGridColumns((int)$payload['gridColumns']);
		}

		if (array_key_exists(key: 'permissionLevel', array: $payload) === true) {
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$dashboard->setPermissionLevel((string)$payload['permissionLevel']);
		}

		if (array_key_exists(key: 'targetGroups', array: $payload) === true
			&& is_array($payload['targetGroups']) === true
		) {
			$dashboard->setTargetGroupsArray(groups: $payload['targetGroups']);
		}

		$this->applyEntityHierarchies(dashboard: $dashboard, payload: $payload);

		// What a template is filed under and how it is described in the
		// gallery is part of the template, so it travels with it (REQ-EXIM-012).
		foreach (['templateCategory', 'templateDescription'] as $field) {
			if (isset($payload[$field]) === true) {
				// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
				$dashboard->{'set' . ucfirst($field)}((string)$payload[$field]);
			}
		}
	}//end applyEntityLayout()

	/**
	 * Hydrate the hierarchy descriptors of the filter bus (REQ-CWF-011).
	 *
	 * Validated like an API update. A malformed list is left out with a
	 * warning, so one bad field does not cost the whole dashboard.
	 *
	 * @param Dashboard            $dashboard The entity being hydrated.
	 * @param array<string, mixed> $payload   The dashboard payload.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DashboardHierarchies is a stateless validator.
	 *
	 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/specs/cross-widget-filter/spec.md#requirement-req-cwf-011-a-dashboard-stores-its-hierarchies
	 */
	private function applyEntityHierarchies(Dashboard $dashboard, array $payload): void {
		if (array_key_exists(key: 'hierarchies', array: $payload) === false) {
			return;
		}

		try {
			$dashboard->setHierarchiesArray(DashboardHierarchies::validated(value: $payload['hierarchies']));
		} catch (InvalidArgumentException $e) {
			$this->logger->warning(
				message: 'LaunchPad import: hierarchies left out of dashboard {name}: {reason}',
				context: ['name' => (string)$dashboard->getName(), 'reason' => $e->getMessage()]
			);
		}
	}//end applyEntityHierarchies()

	/**
	 * Hydrate the tree-placement and publication fields.
	 *
	 * @param Dashboard $dashboard The entity being hydrated.
	 * @param array<string, mixed> $payload The dashboard payload.
	 *
	 * @return void
	 */
	private function applyEntityPlacement(
		Dashboard $dashboard,
		array $payload,
	): void {
		if (array_key_exists(key: 'parentUuid', array: $payload) === true) {
			$parent = null;
			if ($payload['parentUuid'] !== null) {
				$parent = (string)$payload['parentUuid'];
			}

			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$dashboard->setParentUuid($parent);
		}

		if (array_key_exists(key: 'slug', array: $payload) === true) {
			$slug = null;
			if ($payload['slug'] !== null) {
				$slug = (string)$payload['slug'];
			}

			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$dashboard->setSlug($slug);
		}

		if (array_key_exists(key: 'sortOrder', array: $payload) === true) {
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$dashboard->setSortOrder((int)$payload['sortOrder']);
		}

		if (array_key_exists(key: 'publicationStatus', array: $payload) === true) {
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$dashboard->setPublicationStatus((string)$payload['publicationStatus']);
		}
	}//end applyEntityPlacement()
}//end class
