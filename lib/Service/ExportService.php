<?php

/**
 * ExportService
 *
 * Builds a versioned ZIP archive containing one or more dashboards,
 * their widget placements, referenced metadata field definitions, and
 * any associated assets (icons, widget uploads). The container format
 * is `launchpad-export-v1.zip` — see `dashboard-export-import` capability
 * spec REQ-EXIM-001..003 / REQ-EXIM-009 / REQ-EXIM-011.
 *
 * The downstream `confluence-html-import` capability consumes the same
 * ZIP shape, so the manifest schema (`schemaVersion: 1`) is treated as
 * stable.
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

use DateTimeImmutable;
use DateTimeZone;
use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\MetadataFieldMapper;
use OCA\LaunchPad\Db\MetadataValueMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Kernel\Contracts\ExportServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\StreamResponse;
use OCP\IGroupManager;
use Psr\Log\LoggerInterface;
use RuntimeException;
use ZipArchive;

/**
 * Builds versioned LaunchPad export ZIP archives.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 *      Mirrors injected dependencies.
 * @SuppressWarnings(PHPMD.ErrorControlOperator)
 *      The single remaining `@` guards `unlink()` in a shutdown handler that
 *      deletes the streamed temp ZIP. `unlink()` raises E_WARNING on failure
 *      whether or not its return value is inspected, so no explicit check can
 *      replace the operator, and the preceding `file_exists()` test is
 *      inherently racy — another request's cleanup may win. Cleanup is
 *      best-effort by design, so the warning is noise.
 */
class ExportService implements ExportServiceInterface {
	/**
	 * Manifest schema version emitted by this exporter (REQ-EXIM-001).
	 *
	 * Bump the constant alongside a documented migration path when the
	 * archive format changes; importers refuse anything else.
	 *
	 * @var integer
	 */
	public const SCHEMA_VERSION = 1;

	/**
	 * Asset directory inside the archive for dashboard icons.
	 *
	 * @var string
	 */
	public const ASSET_ICONS_DIR = 'assets/icons';

	/**
	 * Asset directory inside the archive for widget uploads.
	 *
	 * @var string
	 */
	public const ASSET_WIDGETS_DIR = 'assets/widgets';

	/**
	 * The field collector of the archive being built, reset at the start of every export.
	 *
	 * @var MetadataFieldExport|null
	 */
	private ?MetadataFieldExport $archiveFields = null;

	/**
	 * Constructor.
	 *
	 * @param DashboardMapper $dashboardMapper Dashboard data mapper.
	 * @param WidgetPlacementMapper $placementMapper Widget placement mapper.
	 * @param IGroupManager $groupManager Nextcloud group manager.
	 * @param LoggerInterface $logger PSR-3 logger.
	 * @param MetadataFieldMapper|null $fieldMapper Metadata field definitions; without it the export carries no fields.
	 * @param MetadataValueMapper|null $valueMapper Metadata values per dashboard; without it the export carries no fields.
	 * @param DashboardAssetExport|null $assets Bundles the referenced icons and widget files; without it the archive carries none.
	 */
	public function __construct(
		private readonly DashboardMapper $dashboardMapper,
		private readonly WidgetPlacementMapper $placementMapper,
		private readonly IGroupManager $groupManager,
		private readonly LoggerInterface $logger,
		private readonly ?MetadataFieldMapper $fieldMapper = null,
		private readonly ?MetadataValueMapper $valueMapper = null,
		private readonly ?DashboardAssetExport $assets = null,
	) {
	}//end __construct()

	/**
	 * Export a single dashboard as a streaming ZIP response.
	 *
	 * Caller MUST already have validated admin / owner permissions.
	 *
	 * @param string $dashboardUuid The dashboard UUID.
	 * @param string $currentUserId The current user ID (for manifest).
	 *
	 * @return StreamResponse The streaming ZIP response.
	 *
	 * @throws DoesNotExistException When the dashboard cannot be found.
	 *
	 * @spec openspec/specs/dashboard-export-import/spec.md
	 */
	#[\Override]
	public function exportDashboard(
		string $dashboardUuid,
		string $currentUserId,
	): StreamResponse {
		$dashboard = $this->dashboardMapper->findByUuid(uuid: $dashboardUuid);

		$tempPath = $this->buildArchive(
			dashboards: [$dashboard],
			scope: 'dashboard',
			currentUserId: $currentUserId
		);

		return $this->streamZipResponse(
			zipPath: $tempPath,
			filename: 'launchpad-export-' . $dashboardUuid . '.zip'
		);
	}//end exportDashboard()

	/**
	 * Export every dashboard in the instance as a streaming ZIP.
	 *
	 * Caller MUST already have validated Nextcloud-admin permission.
	 *
	 * @param string $currentUserId The current user ID (for manifest).
	 *
	 * @return StreamResponse The streaming ZIP response.
	 *
	 * @spec openspec/specs/dashboard-export-import/spec.md
	 */
	#[\Override]
	public function exportSite(string $currentUserId): StreamResponse {
		$dashboards = $this->collectAllDashboards();

		$tempPath = $this->buildArchive(
			dashboards: $dashboards,
			scope: 'site',
			currentUserId: $currentUserId
		);

		return $this->streamZipResponse(
			zipPath: $tempPath,
			filename: 'launchpad-export-site-' . gmdate(format: 'Ymd-His') . '.zip'
		);
	}//end exportSite()

	/**
	 * Build a manifest array for the archive root (REQ-EXIM-001).
	 *
	 * @param string $scope Either 'dashboard' or 'site'.
	 * @param int $dashboardCount Number of dashboards in the archive.
	 * @param string $currentUserId The exporting user's UID.
	 *
	 * @return array<string, mixed> The manifest data.
	 *
	 * @spec openspec/specs/dashboard-export-import/spec.md
	 */
	#[\Override]
	public function buildManifest(
		string $scope,
		int $dashboardCount,
		string $currentUserId,
	): array {
		$now = new DateTimeImmutable(
			datetime: 'now',
			timezone: new DateTimeZone(timezone: 'UTC')
		);

		return [
			'schemaVersion' => self::SCHEMA_VERSION,
			'exportedAt' => $now->format(format: 'Y-m-d\TH:i:s\Z'),
			'exportedBy' => $currentUserId,
			'launchpadVersion' => Application::APP_ID . '/v1',
			'scope' => $scope,
			'dashboardCount' => $dashboardCount,
			'includedAssets' => ['icons', 'widgetUploads', 'metadataFields'],
		];
	}//end buildManifest()

	/**
	 * Serialize a dashboard with its widget placements (REQ-EXIM-002).
	 *
	 * @param Dashboard $dashboard The dashboard entity.
	 *
	 * @return array<string, mixed> The serialized dashboard payload.
	 *
	 * @spec openspec/specs/dashboard-export-import/spec.md
	 */
	#[\Override]
	public function serializeDashboard(Dashboard $dashboard): array {
		$widgets = [];
		$dashId = $dashboard->getId();
		if ($dashId !== null) {
			$placements = $this->placementMapper->findByDashboardId(
				dashboardId: $dashId
			);
			foreach ($placements as $placement) {
				$widgets[] = $this->serializePlacement(placement: $placement);
			}
		}

		$payload = $dashboard->jsonSerialize();
		// Strip database primary key — the importer assigns a fresh row.
		unset($payload['id']);
		$payload['widgets'] = $widgets;
		$payload['metadataFieldAssignments'] = [];

		return $payload;
	}//end serializeDashboard()

	/**
	 * Build the temp ZIP file containing the manifest and dashboards.
	 *
	 * @param Dashboard[] $dashboards The dashboards to include.
	 * @param string $scope Scope label for the manifest.
	 * @param string $currentUserId The exporting user's UID.
	 *
	 * @return string Path to the temporary ZIP file.
	 */
	private function buildArchive(
		array $dashboards,
		string $scope,
		string $currentUserId,
	): string {
		[$zip, $tempPath] = $this->openArchive();

		$manifest = $this->buildManifest(scope: $scope, dashboardCount: count($dashboards), currentUserId: $currentUserId);

		$zip->addFromString(
			name: 'manifest.json',
			content: $this->encodeJson(payload: $manifest)
		);

		$this->archiveFields = $this->metadataFieldExport();
		$assetsAdded = $this->addDashboards(zip: $zip, dashboards: $dashboards);
		$this->closeArchive(zip: $zip, assetsAdded: $assetsAdded);

		return $tempPath;
	}//end buildArchive()

	/**
	 * Allocate the temporary file and open it as a new ZIP archive.
	 *
	 * @return array{0: ZipArchive, 1: string} The open archive and its path.
	 *
	 * @throws RuntimeException When the file or the archive cannot be opened.
	 */
	private function openArchive(): array {
		$tempPath = tempnam(directory: sys_get_temp_dir(), prefix: 'launchpad-export-');
		if ($tempPath === false) {
			throw new RuntimeException(
				message: 'Could not allocate temporary file for export.'
			);
		}

		$zip = new ZipArchive();
		if ($zip->open(filename: $tempPath, flags: ZipArchive::OVERWRITE) !== true) {
			unlink(filename: $tempPath);
			throw new RuntimeException(message: 'Could not open ZIP archive for writing.');
		}

		return [$zip, $tempPath];
	}//end openArchive()

	/**
	 * Write one JSON file per dashboard, with its asset placeholders.
	 *
	 * @param ZipArchive  $zip        The open archive.
	 * @param Dashboard[] $dashboards The dashboards to include.
	 *
	 * @return bool Whether any asset placeholder was added.
	 */
	private function addDashboards(ZipArchive $zip, array $dashboards): bool {
		$assetsAdded = false;
		foreach ($dashboards as $dashboard) {
			$uuid = (string)$dashboard->getUuid();
			if ($uuid === '') {
				continue;
			}

			$zip->addFromString(
				name: 'dashboards/' . $uuid . '.json',
				content: $this->encodeJson(payload: $this->dashboardPayload(zip: $zip, dashboard: $dashboard))
			);

			$assetsAdded = $this->addPlaceholderAssets(zip: $zip, dashboardUuid: $uuid) || $assetsAdded;
		}

		return $assetsAdded;
	}//end addDashboards()

	/**
	 * One dashboard's archive payload, with its field assignments and bundled assets.
	 *
	 * @param ZipArchive $zip       The open archive the assets are bundled into.
	 * @param Dashboard  $dashboard The dashboard.
	 *
	 * @return array<string,mixed> The payload to write.
	 */
	private function dashboardPayload(ZipArchive $zip, Dashboard $dashboard): array {
		$payload = $this->serializeDashboard(dashboard: $dashboard);
		if ($this->archiveFields !== null) {
			$payload['metadataFieldAssignments'] = $this->archiveFields->assignments(dashboardUuid: (string)$dashboard->getUuid());
		}

		if ($this->assets !== null) {
			$payload = $this->assets->bundle(zip: $zip, payload: $payload);
		}

		return $payload;
	}//end dashboardPayload()

	/**
	 * Write the metadata-fields file, reserve the asset directories when no
	 * asset was added, and close the archive.
	 *
	 * @param ZipArchive $zip         The open archive.
	 * @param bool       $assetsAdded Whether any asset placeholder was added.
	 *
	 * @return void
	 */
	private function closeArchive(ZipArchive $zip, bool $assetsAdded): void {
		// The metadata-fields.json is always emitted, an empty list when
		// no dashboard uses a field, so the downstream
		// `confluence-html-import` consumer never has to handle a missing file.
		$zip->addFromString(
			name: 'metadata-fields.json',
			content: $this->encodeJson(payload: ($this->archiveFields?->definitions() ?? []))
		);

		if ($assetsAdded === false) {
			// Reserve the asset directories so the format always shows
			// them — keeps tooling parsers happy.
			$zip->addEmptyDir(dirname: self::ASSET_ICONS_DIR . '/');
			$zip->addEmptyDir(dirname: self::ASSET_WIDGETS_DIR . '/');
		}

		$zip->close();
	}//end closeArchive()

	/**
	 * A fresh collector for one archive, or null without the field mappers.
	 *
	 * @return MetadataFieldExport|null The collector.
	 */
	private function metadataFieldExport(): ?MetadataFieldExport {
		if ($this->fieldMapper === null || $this->valueMapper === null) {
			return null;
		}

		return new MetadataFieldExport(fieldMapper: $this->fieldMapper, valueMapper: $this->valueMapper);
	}//end metadataFieldExport()

	/**
	 * Add icon / widget asset placeholders for a dashboard.
	 *
	 * The current implementation reserves the per-placement directories
	 * so the archive layout is stable for downstream consumers; the
	 * actual asset bytes are wired through once the
	 * `dashboard-icons` and `resource-uploads` capabilities expose a
	 * read-by-uuid API.
	 *
	 * @param ZipArchive $zip The open archive.
	 * @param string $dashboardUuid The dashboard UUID.
	 *
	 * @return bool True when at least one entry was added.
	 */
	private function addPlaceholderAssets(
		ZipArchive $zip,
		string $dashboardUuid,
	): bool {
		$zip->addEmptyDir(
			dirname: self::ASSET_WIDGETS_DIR . '/' . $dashboardUuid . '/'
		);
		return true;
	}//end addPlaceholderAssets()

	/**
	 * Serialize a single widget placement.
	 *
	 * @param WidgetPlacement $placement The placement entity.
	 *
	 * @return array<string, mixed> The serialized payload.
	 */
	private function serializePlacement(WidgetPlacement $placement): array {
		$payload = $placement->jsonSerialize();
		unset($payload['id'], $payload['dashboardId']);
		return $payload;
	}//end serializePlacement()

	/**
	 * Collect every dashboard in the instance for a site export.
	 *
	 * @return Dashboard[] All dashboards (personal + admin templates +
	 *                     group-shared).
	 */
	private function collectAllDashboards(): array {
		$all = [];
		$seenUuids = [];

		$this->appendUnseenDashboards(
			candidates: $this->dashboardMapper->findAdminTemplates(),
			all: $all,
			seenUuids: $seenUuids
		);

		foreach ($this->groupManager->search(search: '') as $group) {
			$this->appendUnseenDashboards(
				candidates: $this->dashboardMapper->findByGroup(groupId: $group->getGID()),
				all: $all,
				seenUuids: $seenUuids
			);
		}

		$this->appendPersonalDashboards(all: $all, seenUuids: $seenUuids);

		return $all;
	}//end collectAllDashboards()

	/**
	 * Append every candidate whose UUID has not been collected yet.
	 *
	 * Dashboards with an empty UUID are skipped — they cannot be
	 * addressed in the archive and cannot be deduplicated safely.
	 *
	 * @param iterable<Dashboard> $candidates The dashboards to consider.
	 * @param Dashboard[] $all The accumulator, appended in place.
	 * @param array<string, bool> $seenUuids The seen-UUID set, updated in place.
	 *
	 * @return void
	 */
	private function appendUnseenDashboards(
		iterable $candidates,
		array &$all,
		array &$seenUuids,
	): void {
		foreach ($candidates as $candidate) {
			$uuid = (string)$candidate->getUuid();
			if ($uuid === '' || isset($seenUuids[$uuid]) === true) {
				continue;
			}

			$seenUuids[$uuid] = true;
			$all[] = $candidate;
		}
	}//end appendUnseenDashboards()

	/**
	 * Walk every personal dashboard via the parent index — root-only
	 * call returns the top of every user tree, then descendants pull
	 * the rest. The empty-string lookup short-circuits via NULL.
	 *
	 * A root that was already collected (as an admin template or a
	 * group-shared dashboard) is skipped together with its descendants,
	 * matching the pre-refactor traversal exactly.
	 *
	 * @param Dashboard[] $all The accumulator, appended in place.
	 * @param array<string, bool> $seenUuids The seen-UUID set, updated in place.
	 *
	 * @return void
	 */
	private function appendPersonalDashboards(
		array &$all,
		array &$seenUuids,
	): void {
		foreach ($this->dashboardMapper->findByParent(parentUuid: null) as $root) {
			$uuid = (string)$root->getUuid();
			if ($uuid === '' || isset($seenUuids[$uuid]) === true) {
				continue;
			}

			$seenUuids[$uuid] = true;
			$all[] = $root;
			$this->appendUnseenDashboards(
				candidates: $this->dashboardMapper->findDescendants(ancestorUuid: $uuid),
				all: $all,
				seenUuids: $seenUuids
			);
		}
	}//end appendPersonalDashboards()

	/**
	 * Wrap a temp ZIP file in a streaming HTTP response.
	 *
	 * @param string $zipPath Path to the on-disk ZIP.
	 * @param string $filename The filename hint for the client.
	 *
	 * @return StreamResponse The streaming response.
	 */
	private function streamZipResponse(
		string $zipPath,
		string $filename,
	): StreamResponse {
		$headers = [
			'Content-Type' => 'application/zip',
			'Content-Disposition' => 'attachment; filename="' . $filename . '"',
		];

		$size = false;
		if (is_file(filename: $zipPath) === true) {
			$size = filesize(filename: $zipPath);
		}

		if ($size !== false) {
			$headers['Content-Length'] = (string)$size;
		}

		$response = new StreamResponse(
			filePath: $zipPath,
			status: Http::STATUS_OK,
			headers: $headers,
		);

		// Best-effort cleanup; Nextcloud streams the file before deletion
		// is observable on most filesystems.
		register_shutdown_function(
			callback: static function () use ($zipPath): void {
				if (file_exists(filename: $zipPath) === true) {
					@unlink(filename: $zipPath);
				}
			}
		);

		return $response;
	}//end streamZipResponse()

	/**
	 * Encode an array as pretty JSON for the archive.
	 *
	 * @param mixed $payload The data to encode.
	 *
	 * @return string The JSON string.
	 */
	private function encodeJson(mixed $payload): string {
		$encoded = json_encode(
			value: $payload,
			flags: (JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
		);

		if ($encoded === false) {
			$this->logger->error(
				message: 'Failed to encode export payload: ' . json_last_error_msg()
			);
			return '{}';
		}

		return $encoded;
	}//end encodeJson()
}//end class
