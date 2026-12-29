<?php
/**
 * MapPublicationOntoVersions
 *
 * Repair step: publication is a version. Every dashboard gets a version to
 * point at, and the old publication status becomes the published or the
 * scheduled pointer (REQ-PUB-006).
 *
 * @category Repair
 * @package  OCA\LaunchPad\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Repair;

use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardVersion;
use OCA\LaunchPad\Service\DashboardVersionService;
use OCA\LaunchPad\Service\VersionStores;
use RuntimeException;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Runs once (marker {@see self::DONE_KEY}): after it, the old columns are
 * read by nothing, so a second run would undo what publishing did since.
 *
 * Per dashboard:
 *  - a dashboard without a version gets one from its working copy, note
 *    "Saved at upgrade", by its owner;
 *  - a `published` or `scheduled` dashboard gets that version even when it has
 *    older ones, so the version readers get is its working copy byte for
 *    byte (an automatic version is the state before a save, and the debounce
 *    can skip one, so the newest stored version is not always the working
 *    copy);
 *  - `published` points published_version_id at the newest version, with the
 *    old published_at (or updated_at) and unpublish_at on that version;
 *  - `scheduled` points scheduled_version_id at it, with the old publish_at
 *    and unpublish_at on that version;
 *  - `draft` sets no pointer: the newest version is the draft.
 * Nothing is deleted; the old columns keep the old state until a later
 * migration drops them.
 *
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-upgrade-keeps-every-dashboard-as-readers-saw-it-req-pub-006
 */
class MapPublicationOntoVersions implements IRepairStep {

	public const DONE_KEY = 'publication_mapped_onto_versions';

	public const NOTE = 'Saved at upgrade';

	/**
	 * Constructor.
	 *
	 * @param VersionStores           $stores     The dashboards, their versions and the database.
	 * @param DashboardVersionService $versioning Writes a version from a working copy.
	 * @param IAppConfig              $appConfig  The run-once marker.
	 * @param LoggerInterface         $logger     PSR-3 logger.
	 */
	public function __construct(
		private readonly VersionStores $stores,
		private readonly DashboardVersionService $versioning,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Return the human-readable name of this repair step.
	 *
	 * @return string The step name.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-upgrade-keeps-every-dashboard-as-readers-saw-it-req-pub-006
	 */
	#[\Override]
	public function getName(): string {
		return 'Tie the publication of every dashboard to a version';
	}//end getName()

	/**
	 * Run the step once. A failing dashboard is a warning and does not stop the
	 * others; the marker is only set when every dashboard was mapped.
	 *
	 * @param IOutput $output Migration output stream.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-upgrade-keeps-every-dashboard-as-readers-saw-it-req-pub-006
	 */
	#[\Override]
	public function run(IOutput $output): void {
		if ($this->appConfig->getValueString(app: Application::APP_ID, key: self::DONE_KEY, default: '') === '1') {
			return;
		}

		try {
			$all = $this->dashboardIds();
		} catch (Throwable $e) {
			$this->logger->warning(message: '[MapPublicationOntoVersions] could not read the dashboards: ' . $e->getMessage());
			$output->warning(message: 'Publication was not tied to versions: ' . $e->getMessage());
			return;
		}

		$failed = 0;
		foreach ($all as $id) {
			try {
				$this->mapDashboard(dashboard: $this->stores->dashboardMapper->find(id: $id));
			} catch (Throwable $e) {
				$failed++;
				$this->logger->warning(
					message: '[MapPublicationOntoVersions] dashboard {id}: ' . $e->getMessage(),
					context: ['id' => $id]
				);
			}
		}

		if ($failed > 0) {
			$output->warning(message: $failed . ' dashboard(s) could not be tied to a version; the step runs again on the next upgrade.');
			return;
		}

		$this->appConfig->setValueString(app: Application::APP_ID, key: self::DONE_KEY, value: '1');
	}//end run()

	/**
	 * Give one dashboard its version and its pointer.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-upgrade-keeps-every-dashboard-as-readers-saw-it-req-pub-006
	 */
	public function mapDashboard(Dashboard $dashboard): void {
		$uuid = (string)$dashboard->getUuid();
		if ($uuid === '') {
			return;
		}

		// A rerun after a partial failure leaves dashboards that were mapped,
		// or published since, as they are: the old columns no longer follow them.
		if ($dashboard->getPublishedVersionId() !== null || $dashboard->getScheduledVersionId() !== null) {
			return;
		}

		$status = $dashboard->getPublicationStatus();
		$live   = in_array($status, [Dashboard::STATUS_PUBLISHED, Dashboard::STATUS_SCHEDULED], true);
		$newest = $this->newestVersion(uuid: $uuid);
		if ($newest === null || $live === true) {
			$newest = $this->versioning->captureSnapshot(
				dashboard: $dashboard,
				createdBy: (string)($dashboard->getUserId() ?? ''),
				options: ['note' => self::NOTE, 'explicit' => true]
			);
		}

		if ($newest === null || $live === false) {
			return;
		}

		$this->pointAtVersion(dashboard: $dashboard, version: $newest, status: (string)$status);
	}//end mapDashboard()

	/**
	 * Point a live dashboard at its version: a published dashboard at its
	 * published version, a scheduled one at its scheduled version, with the
	 * old columns' times carried onto the version. Both are stored.
	 *
	 * @param Dashboard        $dashboard The published or scheduled dashboard.
	 * @param DashboardVersion $version   The version that holds what readers see.
	 * @param string           $status    The dashboard's publication status.
	 *
	 * @return void
	 */
	private function pointAtVersion(Dashboard $dashboard, DashboardVersion $version, string $status): void {
		// Entity setters resolve via __call which uses $args[0]; named args
		// would break the magic forwarding.
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$version->setUnpublishAt($dashboard->getUnpublishAt());
		$version->setPublishAt($dashboard->getPublishAt());
		$dashboard->setScheduledVersionId($version->getId());
		if ($status === Dashboard::STATUS_PUBLISHED) {
			$version->setPublishAt(null);
			$version->setPublishedAt($dashboard->getPublishedAt() ?? $dashboard->getUpdatedAt());
			$version->setPublishedBy($dashboard->getUserId());
			$dashboard->setScheduledVersionId(null);
			$dashboard->setPublishedVersionId($version->getId());
		}

		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$this->stores->versionMapper->update(entity: $version);
		$this->stores->dashboardMapper->update(entity: $dashboard);
	}//end pointAtVersion()

	/**
	 * The newest stored version of a dashboard.
	 *
	 * @param string $uuid The dashboard UUID.
	 *
	 * @return DashboardVersion|null The version, or null when it has none.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-upgrade-keeps-every-dashboard-as-readers-saw-it-req-pub-006
	 */
	private function newestVersion(string $uuid): ?DashboardVersion {
		$rows = $this->stores->versionMapper->findLatestByDashboard(dashboardUuid: $uuid, limit: 1);
		if ($rows === []) {
			return null;
		}

		return $rows[0];
	}//end newestVersion()

	/**
	 * The id of every dashboard, oldest first.
	 *
	 * @return array<int, int> The ids.
	 *
	 * @throws RuntimeException When there is no database to read.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-upgrade-keeps-every-dashboard-as-readers-saw-it-req-pub-006
	 */
	private function dashboardIds(): array {
		$db = $this->stores->db;
		if ($db === null) {
			throw new RuntimeException(message: 'no database');
		}

		$qb = $db->getQueryBuilder();
		$qb->select('id')->from(from: 'launchpad_dashboards')->orderBy(sort: 'id', order: 'ASC');
		$result = $qb->executeQuery();
		$rows   = $result->fetchAll();
		$result->closeCursor();

		return array_map(intval(...), array_column($rows, 'id'));
	}//end dashboardIds()
}//end class
