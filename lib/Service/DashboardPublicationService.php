<?php
/**
 * DashboardPublicationService
 *
 * Publication is a version: a dashboard points at one published and at
 * most one scheduled version of its own (publication-is-a-version).
 *
 * @category Service
 * @package  OCA\LaunchPad\Service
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

namespace OCA\LaunchPad\Service;

use DateTime;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardVersion;
use OCA\LaunchPad\Db\DashboardVersionMapper;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Publishes, takes offline, schedules and materialises the version
 * pointers, and describes them for the dashboard payload. The old
 * publication columns are kept as a mirror of the pointers for one
 * release, so readers that still filter on them see the same state.
 *
 * Entity setters resolve through Entity::__call, which reads $args[0]:
 * they are called positionally.
 *
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-exactly-one-version-of-a-dashboard-is-published-req-pub-001
 */
class DashboardPublicationService {

	/**
	 * Note on the version written when a dashboard without versions is published.
	 *
	 * @var string
	 */
	public const NOTE_FIRST = 'Saved at upgrade';

	/**
	 * Constructor.
	 *
	 * @param DashboardMapper         $dashboards The dashboard rows.
	 * @param DashboardVersionMapper  $versions   The version rows.
	 * @param DashboardVersionService $versioning Writes a version when a dashboard has none.
	 * @param DashboardPublicationGuard $guard    Who may publish.
	 * @param DashboardAudience       $audience   Whether the dashboard has readers.
	 * @param PublicationPayload      $payload    Words versions and people for the payload.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-exactly-one-version-of-a-dashboard-is-published-req-pub-001
	 */
	public function __construct(
		private readonly DashboardMapper $dashboards,
		private readonly DashboardVersionMapper $versions,
		private readonly DashboardVersionService $versioning,
		public readonly DashboardPublicationGuard $guard,
		private readonly DashboardAudience $audience,
		private readonly PublicationPayload $payload,
	) {
	}//end __construct()

	/**
	 * Make the newest version the published version, stamped with now and the
	 * actor, and clear any schedule. Idempotent when the newest is published.
	 *
	 * @param Dashboard   $dashboard   The dashboard.
	 * @param string      $userId      The actor (already checked by the guard).
	 * @param string|null $unpublishAt When the dashboard comes down, or null.
	 *
	 * @return Dashboard The stored dashboard.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-req-dash-032-publish-action
	 */
	public function publish(Dashboard $dashboard, string $userId, ?string $unpublishAt=null): Dashboard {
		$newest = $this->ensureNewest(dashboard: $dashboard, userId: $userId);
		if ($newest === null) {
			return $dashboard;
		}

		$this->clearSchedule(dashboard: $dashboard);
		$alreadyLive = (int)$dashboard->getPublishedVersionId() === (int)$newest->getId();
		if ($alreadyLive === false) {
			// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$newest->setPublishedAt($this->now());
			$newest->setPublishedBy($userId);
			$newest->setPublishAt(null);
			$dashboard->setPublishedVersionId($newest->getId());
		}

		if ($alreadyLive === false || $unpublishAt !== null) {
			$newest->setUnpublishAt($unpublishAt);
			// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$this->versions->update(entity: $newest);
		}

		return $this->store(dashboard: $dashboard);
	}//end publish()

	/**
	 * Take the dashboard offline: no published version and no schedule. The
	 * version keeps its published_at for the history.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 *
	 * @return Dashboard The stored dashboard.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-manager-can-publish-unpublish-and-schedule-a-dashboard-req-schedui-001
	 */
	public function unpublish(Dashboard $dashboard): Dashboard {
		// Already a draft, with nothing live and nothing scheduled: no state
		// change, not even updatedAt (REQ-DASH-033 "Unpublish is idempotent").
		if ($this->publishedVersion(dashboard: $dashboard) === null && $this->scheduledVersion(dashboard: $dashboard) === null) {
			return $dashboard;
		}

		$this->clearSchedule(dashboard: $dashboard);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setPublishedVersionId(null);

		return $this->store(dashboard: $dashboard);
	}//end unpublish()

	/**
	 * Schedule the newest version to go live at $publishAt, or, with only
	 * $unpublishAt, set when the live version comes down. Both are parsed and
	 * checked by the caller.
	 *
	 * @param Dashboard   $dashboard   The dashboard.
	 * @param string      $userId      The actor.
	 * @param string|null $publishAt   When the draft goes live, or null.
	 * @param string|null $unpublishAt When it comes down, or null.
	 *
	 * @return Dashboard The stored dashboard.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-publishing-can-be-scheduled-on-the-draft-req-pub-004
	 */
	public function schedule(Dashboard $dashboard, string $userId, ?string $publishAt, ?string $unpublishAt): Dashboard {
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		if ($publishAt === null) {
			$live = $this->publishedVersion(dashboard: $dashboard);
			if ($live !== null) {
				$live->setUnpublishAt($unpublishAt);
				$this->versions->update(entity: $live);
			}

			return $this->store(dashboard: $dashboard);
		}

		$newest = $this->ensureNewest(dashboard: $dashboard, userId: $userId);
		if ($newest === null) {
			return $dashboard;
		}

		$this->clearSchedule(dashboard: $dashboard);
		$newest->setPublishAt($publishAt);
		$newest->setUnpublishAt($unpublishAt);
		$this->versions->update(entity: $newest);
		$dashboard->setScheduledVersionId($newest->getId());
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters

		return $this->store(dashboard: $dashboard);
	}//end schedule()

	/**
	 * Cancel the schedule; the draft stays a draft and the published version stays.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 *
	 * @return Dashboard The stored dashboard.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-publishing-can-be-scheduled-on-the-draft-req-pub-004
	 */
	public function cancelSchedule(Dashboard $dashboard): Dashboard {
		$this->clearSchedule(dashboard: $dashboard);

		return $this->store(dashboard: $dashboard);
	}//end cancelSchedule()

	/**
	 * Apply what time decided: a scheduled version whose moment passed becomes
	 * the published version, and a live version whose take-down passed goes
	 * offline. Correctness never depends on cron (REQ-DASH-034).
	 *
	 * @param Dashboard     $dashboard The dashboard.
	 * @param DateTime|null $now       The moment, for tests.
	 *
	 * @return bool True when the scheduled version went live.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-publishing-can-be-scheduled-on-the-draft-req-pub-004
	 */
	public function materialise(Dashboard $dashboard, ?DateTime $now=null): bool {
		$moment    = ($now ?? new DateTime())->format(format: 'Y-m-d H:i:s');
		$changed   = false;
		$wentLive  = false;
		$scheduled = $this->scheduledVersion(dashboard: $dashboard);
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		if ($scheduled !== null && $this->isPassed(stamp: $scheduled->getPublishAt(), now: $moment) === true) {
			$scheduled->setPublishedAt($scheduled->getPublishAt());
			$scheduled->setPublishedBy($dashboard->getUserId());
			$scheduled->setPublishAt(null);
			$this->versions->update(entity: $scheduled);
			$dashboard->setPublishedVersionId($scheduled->getId());
			$dashboard->setScheduledVersionId(null);
			$changed  = true;
			$wentLive = true;
		}

		$live = $this->publishedVersion(dashboard: $dashboard);
		if ($live !== null && $this->isPassed(stamp: $live->getUnpublishAt(), now: $moment) === true) {
			$dashboard->setPublishedVersionId(null);
			$changed = true;
		}

		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		if ($changed === true) {
			$this->store(dashboard: $dashboard);
		}

		return $wentLive;
	}//end materialise()

	/**
	 * Materialise every dashboard with a scheduled version (the cron and
	 * visibility-read path).
	 *
	 * @return Dashboard[] The dashboards whose scheduled version went live.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-publishing-can-be-scheduled-on-the-draft-req-pub-004
	 */
	public function materialiseDue(): array {
		$live = [];
		foreach ($this->dashboards->findWithScheduledVersion() as $dashboard) {
			if ($this->materialise(dashboard: $dashboard) === true) {
				$live[] = $dashboard;
			}
		}

		return $live;
	}//end materialiseDue()

	/**
	 * After a save wrote its version: a dashboard without readers, or a save
	 * asked to publish, makes that version the published version.
	 *
	 * @param Dashboard        $dashboard The saved dashboard.
	 * @param DashboardVersion $version   The version the save wrote.
	 * @param string           $userId    The actor.
	 * @param bool             $publish   Whether the save asked to publish (checked by the caller).
	 *
	 * @return Dashboard The stored dashboard.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-a-dashboard-nobody-else-can-see-publishes-on-save-req-pub-002
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-draft-bar-says-what-colleagues-see-req-pub-007
	 */
	public function afterSave(Dashboard $dashboard, DashboardVersion $version, string $userId, bool $publish): Dashboard {
		if ($publish === false && $this->audience->hasReaders(dashboard: $dashboard) === true) {
			return $dashboard;
		}

		return $this->publish(dashboard: $dashboard, userId: $userId);
	}//end afterSave()

	/**
	 * The publication fields of the dashboard payload, after materialising.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 * @param string    $viewerId  Who reads the payload.
	 *
	 * @return array<string, mixed> publicationStatus, publishedVersion, draftVersion, scheduledVersion,
	 *                              unpublishAt, hasDraft, hasReaders, canPublish, ownerDisplayName.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-exactly-one-version-of-a-dashboard-is-published-req-pub-001
	 */
	public function describe(Dashboard $dashboard, string $viewerId): array {
		$this->materialise(dashboard: $dashboard);
		$published = $this->publishedVersion(dashboard: $dashboard);
		$scheduled = $this->scheduledVersion(dashboard: $dashboard);
		$newest    = $this->newestVersion(dashboard: $dashboard);
		$draft     = null;
		if ($newest !== null && ($published === null || (int)$newest->getId() !== (int)$published->getId())) {
			$draft = $newest;
		}

		$hasReaders = $this->audience->hasReaders(dashboard: $dashboard);

		return [
			'publicationStatus' => $this->payload->status(published: $published, scheduled: $scheduled),
			'publishedVersion'  => $this->payload->summary(version: $published),
			'draftVersion'      => $this->payload->summary(version: $draft),
			'scheduledVersion'  => $this->payload->summary(version: $scheduled),
			'unpublishAt'       => $published?->getUnpublishAt(),
			'hasDraft'          => $draft !== null && $hasReaders === true,
			'hasReaders'        => $hasReaders,
			'canPublish'        => $this->guard->mayPublish(dashboard: $dashboard, actorUserId: $viewerId),
			'ownerDisplayName'  => $this->payload->displayName(userId: (string)$dashboard->getUserId()),
		];
	}//end describe()

	/**
	 * The published version, or null when nothing is published or it was pruned.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 *
	 * @return DashboardVersion|null
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-readers-always-get-the-published-version-req-pub-003
	 */
	public function publishedVersion(Dashboard $dashboard): ?DashboardVersion {
		return $this->versionById(id: $dashboard->getPublishedVersionId());
	}//end publishedVersion()

	/**
	 * The scheduled version, or null.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 *
	 * @return DashboardVersion|null
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-publishing-can-be-scheduled-on-the-draft-req-pub-004
	 */
	private function scheduledVersion(Dashboard $dashboard): ?DashboardVersion {
		return $this->versionById(id: $dashboard->getScheduledVersionId());
	}//end scheduledVersion()

	/**
	 * A version by id, or null for no id or a missing row.
	 *
	 * @param int|null $id The version id.
	 *
	 * @return DashboardVersion|null
	 */
	private function versionById(?int $id): ?DashboardVersion {
		if ($id === null) {
			return null;
		}

		try {
			return $this->versions->findById(id: $id);
		} catch (DoesNotExistException) {
			return null;
		}
	}//end versionById()

	/**
	 * The newest version of the dashboard, or null when it has none.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 *
	 * @return DashboardVersion|null
	 */
	private function newestVersion(Dashboard $dashboard): ?DashboardVersion {
		$rows = $this->versions->findLatestByDashboard(dashboardUuid: (string)$dashboard->getUuid(), limit: 1);

		return $rows[0] ?? null;
	}//end newestVersion()

	/**
	 * The newest version, written from the working copy when there is none.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 * @param string    $userId    The author of a version written here.
	 *
	 * @return DashboardVersion|null Null only for a dashboard without a uuid.
	 */
	private function ensureNewest(Dashboard $dashboard, string $userId): ?DashboardVersion {
		$newest = $this->newestVersion(dashboard: $dashboard);
		if ($newest !== null) {
			return $newest;
		}

		return $this->versioning->captureSnapshot(
			dashboard: $dashboard,
			createdBy: $userId,
			options: ['note' => self::NOTE_FIRST, 'explicit' => true]
		);
	}//end ensureNewest()

	/**
	 * Drop the scheduled pointer and the publish_at on the version it named.
	 *
	 * @param Dashboard $dashboard The dashboard (not stored here).
	 *
	 * @return void
	 */
	private function clearSchedule(Dashboard $dashboard): void {
		$scheduled = $this->scheduledVersion(dashboard: $dashboard);
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		if ($scheduled !== null) {
			$scheduled->setPublishAt(null);
			$this->versions->update(entity: $scheduled);
		}

		$dashboard->setScheduledVersionId(null);
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
	}//end clearSchedule()

	/**
	 * Store the dashboard with the old publication columns following the pointers.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 *
	 * @return Dashboard The stored dashboard.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-the-upgrade-keeps-every-dashboard-as-readers-saw-it-req-pub-006
	 */
	private function store(Dashboard $dashboard): Dashboard {
		$published = $this->publishedVersion(dashboard: $dashboard);
		$scheduled = $this->scheduledVersion(dashboard: $dashboard);
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setPublicationStatus($this->payload->status(published: $published, scheduled: $scheduled));
		if ($published !== null && $dashboard->getPublishedAt() === null) {
			$dashboard->setPublishedAt($published->getPublishedAt());
		}

		$dashboard->setPublishAt(null);
		$dashboard->setUnpublishAt($published?->getUnpublishAt());
		if ($published === null && $scheduled !== null) {
			$dashboard->setPublishAt($scheduled->getPublishAt());
			$dashboard->setUnpublishAt($scheduled->getUnpublishAt());
		}

		$dashboard->setUpdatedAt($this->now());
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters

		return $this->dashboards->update(entity: $dashboard);
	}//end store()



	/**
	 * Whether a stored moment is set and not after now.
	 *
	 * @param string|null $stamp The moment.
	 * @param string      $now   Now, as `Y-m-d H:i:s`.
	 *
	 * @return bool
	 */
	private function isPassed(?string $stamp, string $now): bool {
		return $stamp !== null && $stamp !== '' && $stamp <= $now;
	}//end isPassed()

	/**
	 * Now, as the columns store it.
	 *
	 * @return string
	 */
	private function now(): string {
		return (new DateTime())->format(format: 'Y-m-d H:i:s');
	}//end now()
}//end class
