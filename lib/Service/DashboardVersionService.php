<?php

/**
 * DashboardVersionService
 *
 * Service backing the `dashboard-versioning` capability
 * (REQ-VERS-001..009). Owns:
 *   - automatic snapshot capture on dashboard PUT (debounced 60 s);
 *   - explicit snapshot creation with optional note;
 *   - version listing, fetching, and restore;
 *   - per-dashboard retention enforcement (50 row limit);
 *   - permission gating via {@see PermissionService::canEditDashboardMetadata}
 *     and the owner-or-admin guard.
 *
 * The service is backend-agnostic at the API boundary
 * (REQ-VERS-008) but only the database backend is exercised here. The
 * groupfolder backend that delegates to `\OCP\IVersionManager` lives in
 * a sibling spec that is currently DEFERRED — until that backend lands,
 * every dashboard is treated as database-backed and the service falls
 * back to local snapshots. The contentBackend dispatch hook is wired
 * via {@see self::isGroupfolderBacked()} so wiring the strategy later
 * is a one-line change.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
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
use Exception;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardVersion;
use OCA\LaunchPad\Db\DashboardVersionMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Service\Versions\SnapshotChangeDescriber;
use OCA\LaunchPad\Service\Versions\SnapshotDebounce;
use OCA\LaunchPad\Service\Versions\SnapshotPlacements;
use OCA\LaunchPad\Service\Versions\VersionAccess;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\ICacheFactory;
use OCP\IGroupManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Service for dashboard version snapshots, restore, and retention.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Strategy entry point
 *  for both DB and (future) groupfolder backends naturally pulls in the
 *  three mappers + cache + logger + group manager.
 * @spec                                           openspec/specs/dashboard-versioning/spec.md
 */
class DashboardVersionService {

	/**
	 * Default per-dashboard retention limit (REQ-VERS-006).
	 *
	 * @var integer
	 */
	public const RETENTION_LIMIT = DashboardVersionMapper::DEFAULT_RETENTION;

	/**
	 * Debounce window for automatic snapshots, in seconds (REQ-VERS-001).
	 *
	 * @var integer
	 */
	public const DEBOUNCE_SECONDS = 60;

	/**
	 * Cache namespace used for the per-dashboard debounce key.
	 *
	 * @var string
	 */
	public const CACHE_NAMESPACE = 'launchpad_versioning';

	/**
	 * Sentinel error message returned by the permission guard.
	 *
	 * @var string
	 */
	public const ERR_FORBIDDEN_NOT_OWNER_OR_ADMIN = 'Forbidden: owner or admin only';

	/**
	 * Sentinel error message returned when GroupFolder versioning is
	 * unavailable for a non-DB-backed dashboard. Callers MUST catch and
	 * convert to the soft-fail response described in REQ-VERS-009.
	 *
	 * @var string
	 */
	public const ERR_VERSIONING_UNAVAILABLE = 'Versioning backend unavailable';

	/**
	 * The automatic-snapshot debounce window (REQ-VERS-001).
	 *
	 * @var SnapshotDebounce
	 */
	private readonly SnapshotDebounce $debounce;

	/**
	 * Reads placements into a snapshot and writes them back on a restore.
	 *
	 * @var SnapshotPlacements
	 */
	private readonly SnapshotPlacements $placements;

	/**
	 * Who may open the versions, and whether the backend keeps any.
	 *
	 * @var VersionAccess
	 */
	private readonly VersionAccess $access;

	/**
	 * Constructor
	 *
	 * @param VersionStores   $stores The version, dashboard and placement mappers and the database.
	 * @param IGroupManager   $groupManager Group manager — used exclusively for the owner-or-admin permission
	 *                                      guard (no group-membership lookups).
	 * @param ICacheFactory   $cacheFactory NC cache factory supplying the debounce backing store.
	 * @param LoggerInterface $logger PSR logger.
	 * @param SnapshotChangeDescriber $changeDescriber Writes the "What changed" note of automatic snapshots.
	 * @param TitlePlacementService|null $titles Gives a new dashboard its title widget (REQ-TTL-002).
	 * @param VersionStates   $states The state of a version in the list and the fields a restore puts back.
	 * @param PermissionService|null $permissions Lets a person who may change the dashboard open its versions.
	 */
	public function __construct(
		private readonly VersionStores $stores,
		IGroupManager $groupManager,
		ICacheFactory $cacheFactory,
		private readonly LoggerInterface $logger,
		private readonly SnapshotChangeDescriber $changeDescriber=new SnapshotChangeDescriber(),
		private readonly ?TitlePlacementService $titles = null,
		private readonly VersionStates $states=new VersionStates(),
		?PermissionService $permissions=null,
	) {
		$this->placements = new SnapshotPlacements(stores: $stores, logger: $logger);
		$this->access = new VersionAccess(groupManager: $groupManager, permissions: $permissions);
		$this->debounce = new SnapshotDebounce(
			cacheFactory: $cacheFactory,
			logger: $logger,
			namespace: self::CACHE_NAMESPACE,
			seconds: self::DEBOUNCE_SECONDS
		);
	}//end __construct()

	/**
	 * Capture a snapshot of a dashboard's content (REQ-VERS-001 / -002).
	 *
	 * Behaviour:
	 *  - Automatic snapshots (`$explicit = false`) are debounced — at
	 *    most one per `DEBOUNCE_SECONDS` per dashboard. Suppressed
	 *    snapshots return `null` without writing to the table.
	 *  - Explicit snapshots (`$explicit = true`) ALWAYS persist and
	 *    bypass the debounce.
	 *  - The next versionNumber is allocated as `max(existing) + 1`,
	 *    starting at 1 for the first snapshot. Pruning never renumbers
	 *    survivors (REQ-VERS-006).
	 *  - After a successful insert the retention limit is enforced
	 *    inline so the table stays bounded.
	 *
	 * Snapshot payload composition is deliberately the caller's
	 * responsibility — pass the JSON-encoded content directly. When
	 * `$snapshotJson` is empty the service derives a default payload
	 * from the dashboard + its widget placements via
	 * {@see SnapshotPlacements::snapshotJson()} so the API stays usable from
	 * controllers that don't yet pass an explicit body.
	 *
	 * @param Dashboard $dashboard The dashboard being snapshotted.
	 * @param string    $createdBy The acting user ID.
	 * @param array     $options   Optional `snapshotJson` (pre-built
	 *                             snapshot JSON; null or empty to
	 *                             auto-build from the live state), `note`
	 *                             (kept on explicit snapshots only; an
	 *                             automatic snapshot notes what changed
	 *                             since the previous version) and
	 *                             `explicit` (bypass the debounce; false).
	 *
	 * @return DashboardVersion|null The persisted version row, or null
	 *                               when an automatic snapshot was
	 *                               suppressed by the debounce window.
	 *
	 * @spec openspec/specs/dashboard-versioning/spec.md
	 * @spec openspec/changes/archive/2026-11-24-version-change-notes/specs/dashboard-versioning/spec.md#requirement-each-automatic-version-says-what-changed-req-versui-004
	 */
	public function captureSnapshot(Dashboard $dashboard, string $createdBy, array $options=[]): ?DashboardVersion {
		$options += ['snapshotJson' => null, 'note' => null, 'explicit' => false];
		$uuid     = (string)$dashboard->getUuid();
		if ($uuid === '') {
			// Defensive — without a UUID we have nothing to key the
			// snapshot to. Refuse silently rather than throw because
			// legacy rows may not yet have a UUID.
			return null;
		}

		if ($options['explicit'] === false && $this->debounce->isActive(uuid: $uuid) === true) {
			return null;
		}

		$entity = $this->newVersion(dashboard: $dashboard, options: $options);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$entity->setCreatedBy($createdBy);

		return $this->insertVersion(entity: $entity);
	}//end captureSnapshot()

	/**
	 * The stored dashboard and its snapshot payload, built before an update so
	 * the automatic snapshot holds the state the update replaces, placements
	 * included (REQ-VERS-001). Pass both to captureSnapshot() once the update
	 * succeeded.
	 *
	 * @param int $dashboardId The dashboard about to be updated.
	 *
	 * @return array{dashboard: Dashboard, snapshotJson: string}|null The state, or null when the dashboard does not exist.
	 *
	 * @spec openspec/specs/dashboard-versioning/spec.md
	 */
	public function stateBeforeUpdate(int $dashboardId): ?array {
		try {
			$dashboard = $this->stores->dashboardMapper->find(id: $dashboardId);
		} catch (DoesNotExistException) {
			return null;
		}

		return ['dashboard' => $dashboard, 'snapshotJson' => $this->placements->snapshotJson(dashboard: $dashboard)];
	}//end stateBeforeUpdate()

	/**
	 * Run a save and write its version in one transaction (REQ-VERS-010,
	 * REQ-VERS-011).
	 *
	 * Every successful save of edit mode or of the dashboard settings makes
	 * exactly one automatic version of the whole dashboard as it is after the
	 * save, with no debounce. A dashboard without versions first gets a
	 * version of the state before the save, so there is always something to
	 * restore. When the save or the version write fails, both are rolled
	 * back: a refused or failed save leaves no version.
	 *
	 * @param int           $dashboardId  The dashboard being saved.
	 * @param string        $createdBy    The acting user ID.
	 * @param \Closure      $save         Runs the save and returns the saved Dashboard.
	 * @param \Closure|null $afterVersion Runs in the same transaction with the saved Dashboard and the
	 *                                    version written (publication-is-a-version: publish on save).
	 *
	 * @return Dashboard The saved dashboard.
	 *
	 * @throws Throwable The save's or the version write's failure, after the rollback.
	 *
	 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/dashboard-versioning/spec.md#requirement-every-save-makes-one-version-of-the-whole-dashboard-req-vers-010
	 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/dashboard-versioning/spec.md#requirement-the-first-version-keeps-the-state-before-the-change-req-vers-011
	 */
	public function saveWithVersion(int $dashboardId, string $createdBy, \Closure $save, ?\Closure $afterVersion=null): Dashboard {
		$before = $this->stateBeforeUpdate(dashboardId: $dashboardId);

		$this->stores->db?->beginTransaction();
		try {
			$after   = $save();
			$version = $this->captureSaved(after: $after, before: $before, createdBy: $createdBy);
			if ($version !== null && $afterVersion !== null) {
				$afterVersion($after, $version);
			}

			$this->stores->db?->commit();
		} catch (Throwable $t) {
			$this->stores->db?->rollBack();
			throw $t;
		}

		return $after;
	}//end saveWithVersion()

	/**
	 * Write the versions of one save: the state before it when the dashboard
	 * has no versions yet, then the state after it. Neither is debounced.
	 *
	 * @param Dashboard  $after     The dashboard as saved.
	 * @param array|null $before    {@see self::stateBeforeUpdate()} of the dashboard, or null.
	 * @param string     $createdBy The acting user ID.
	 *
	 * @return DashboardVersion|null The version of the state after the save, or null when none is kept.
	 *
	 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/dashboard-versioning/spec.md#requirement-the-first-version-keeps-the-state-before-the-change-req-vers-011
	 */
	private function captureSaved(Dashboard $after, ?array $before, string $createdBy): ?DashboardVersion {
		$uuid = (string)$after->getUuid();
		if ($uuid === '' || $this->access->isGroupfolderBacked(dashboard: $after) === true) {
			return null;
		}

		$automatic = ['note' => null, 'explicit' => false];
		if ($before !== null && $this->stores->versionMapper->findMaxVersionNumber(dashboardUuid: $uuid) === 0) {
			$first = $this->newVersion(
				dashboard: $before['dashboard'],
				options: $automatic + ['snapshotJson' => $before['snapshotJson']]
			);
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$first->setCreatedBy($createdBy);
			$this->insertVersion(entity: $first);
		}

		$version = $this->newVersion(dashboard: $after, options: $automatic + ['snapshotJson' => null]);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$version->setCreatedBy($createdBy);
		return $this->insertVersion(entity: $version);
	}//end captureSaved()

	/**
	 * The next version row of a dashboard, not yet persisted and without
	 * its author.
	 *
	 * @param Dashboard $dashboard The dashboard being snapshotted (it has a UUID).
	 * @param array     $options   `snapshotJson`, `note` and `explicit` as
	 *                             {@see self::captureSnapshot()} takes them.
	 *
	 * @return DashboardVersion The unsaved row.
	 *
	 * @spec openspec/changes/archive/2026-11-24-version-change-notes/specs/dashboard-versioning/spec.md#requirement-each-automatic-version-says-what-changed-req-versui-004
	 */
	private function newVersion(Dashboard $dashboard, array $options): DashboardVersion {
		$uuid         = (string)$dashboard->getUuid();
		$snapshotJson = $options['snapshotJson'];
		$note         = $options['note'];
		// Auto-build the payload when the caller hands us nothing —
		// this keeps the integration with `DashboardService` simple.
		if ($snapshotJson === null || $snapshotJson === '') {
			$snapshotJson = $this->placements->snapshotJson(dashboard: $dashboard);
		}

		$coercedNote = null;
		if ($options['explicit'] === true && $note !== null && $note !== '') {
			$coercedNote = $note;
		}

		if ($options['explicit'] === false) {
			$coercedNote = $this->describeChange(dashboardUuid: $uuid, snapshotJson: $snapshotJson);
		}

		$next = ($this->stores->versionMapper->findMaxVersionNumber(
			dashboardUuid: $uuid
		) + 1);

		$entity = new DashboardVersion();
		// Entity setters resolve via __call which uses $args[0]; named
		// args would break the magic forwarding (see project memory).
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$entity->setDashboardUuid($uuid);
		$entity->setVersionNumber($next);
		$entity->setSnapshotJson($snapshotJson);
		$entity->setCreatedAt(
			(new DateTime())->format(format: 'Y-m-d H:i:s')
		);
		$entity->setNote($coercedNote);
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters

		return $entity;
	}//end newVersion()

	/**
	 * What changed between a dashboard's newest stored version and a new
	 * snapshot, for the note of an automatic snapshot.
	 *
	 * @param string $dashboardUuid The dashboard UUID.
	 * @param string $snapshotJson  The new snapshot.
	 *
	 * @return string|null The description, or null when there is no previous
	 *                     version, nothing differs or the lookup fails.
	 *
	 * @spec openspec/changes/archive/2026-11-24-version-change-notes/specs/dashboard-versioning/spec.md#requirement-each-automatic-version-says-what-changed-req-versui-004
	 */
	private function describeChange(string $dashboardUuid, string $snapshotJson): ?string {
		try {
			$latest = $this->stores->versionMapper->findLatestByDashboard(dashboardUuid: $dashboardUuid, limit: 1);
			if ($latest === []) {
				return null;
			}

			return $this->changeDescriber->describe(previousJson: (string)$latest[0]->getSnapshotJson(), currentJson: $snapshotJson);
		} catch (Throwable $t) {
			$this->logger->debug(message: 'launchpad: failed to describe the snapshot change', context: ['exception' => $t]);
			return null;
		}
	}//end describeChange()

	/**
	 * Persist a version row, prune past the retention limit and refresh
	 * the debounce key.
	 *
	 * @param DashboardVersion $entity The row to insert.
	 *
	 * @return DashboardVersion The persisted row.
	 */
	private function insertVersion(DashboardVersion $entity): DashboardVersion {
		$uuid      = (string)$entity->getDashboardUuid();
		$persisted = $this->stores->versionMapper->insert(entity: $entity);

		// REQ-VERS-006: prune inline so the table never exceeds the
		// retention limit by more than the single in-flight insert.
		$this->stores->versionMapper->pruneOldVersions(
			dashboardUuid: $uuid,
			keepCount: self::RETENTION_LIMIT,
			protectedIds: $this->stores->protectedVersionIds(uuid: $uuid)
		);

		// Refresh the debounce key on EVERY successful insert (explicit
		// or automatic) so a flurry of explicit POSTs followed by an
		// automatic PUT still yields at most one auto snapshot per
		// window.
		$this->debounce->start(uuid: $uuid);

		return $persisted;
	}//end insertVersion()

	/**
	 * List the versions available for a dashboard, newest-first
	 * (REQ-VERS-003).
	 *
	 * Returns metadata only; callers MUST hit
	 * {@see self::fetchSnapshot()} for the body. The response shape
	 * mirrors the soft-fail contract in REQ-VERS-009 — `modeSupported`
	 * is true for database-backed dashboards (always available), false
	 * when a groupfolder-backed dashboard's versioning store is missing.
	 *
	 * @param Dashboard $dashboard The dashboard to list versions for.
	 * @param string $requestingUser The acting user ID.
	 *
	 * @return array{versions: array<int, array<string, mixed>>, modeSupported: bool}
	 *
	 * @throws Exception When the actor is neither owner nor admin.
	 *
	 * @spec openspec/specs/dashboard-versioning/spec.md
	 */
	public function listVersions(
		Dashboard $dashboard,
		string $requestingUser,
	): array {
		$this->access->assertMayOpen(
			dashboard: $dashboard,
			actorUserId: $requestingUser
		);

		if ($this->access->isGroupfolderBacked(dashboard: $dashboard) === true) {
			// REQ-VERS-009: groupfolder backend not yet wired; return
			// the soft-fail envelope so the UI can hide the version
			// list cleanly.
			return [
				'versions' => [],
				'modeSupported' => false,
			];
		}

		$rows = $this->stores->versionMapper->findLatestByDashboard(
			dashboardUuid: (string)$dashboard->getUuid(),
			limit: self::RETENTION_LIMIT
		);
		$versions = [];
		foreach ($rows as $index => $row) {
			$versions[] = $row->jsonSerialize() + ['state' => $this->states->stateOf(dashboard: $dashboard, version: $row, newest: $index === 0)];
		}

		return [
			'versions' => $versions,
			'modeSupported' => true,
		];
	}//end listVersions()

	/**
	 * Fetch the full snapshot body for a single version (REQ-VERS-004).
	 *
	 * @param Dashboard $dashboard The dashboard.
	 * @param integer $versionNumber The version number to retrieve.
	 * @param string $requestingUser The acting user ID.
	 *
	 * @return DashboardVersion The version row including snapshot body.
	 *
	 * @throws Exception When the actor is neither owner nor admin.
	 * @throws DoesNotExistException When the version does not exist.
	 *
	 * @spec openspec/specs/dashboard-versioning/spec.md
	 */
	public function fetchSnapshot(
		Dashboard $dashboard,
		int $versionNumber,
		string $requestingUser,
	): DashboardVersion {
		$this->access->assertMayOpen(
			dashboard: $dashboard,
			actorUserId: $requestingUser
		);

		if ($this->access->isGroupfolderBacked(dashboard: $dashboard) === true) {
			throw new DoesNotExistException(
				msg: 'Version not found'
			);
		}

		return $this->stores->versionMapper->findByDashboardAndVersion(
			dashboardUuid: (string)$dashboard->getUuid(),
			versionNumber: $versionNumber
		);
	}//end fetchSnapshot()

	/**
	 * What a restore would keep (board LpRestoreVersion): the number the
	 * current state stays as, and its placements for the "What changes" list.
	 * The number is the newest version's when that one holds the current
	 * placements (restoreVersion makes no pre-restore copy then), else the
	 * next number.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 *
	 * @return array{keptAs: integer, placements: list<array<string, mixed>>} The preview.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-restoring-asks-first-and-can-be-undone-req-versui-003
	 */
	public function restorePreview(Dashboard $dashboard): array {
		// Serialised as the snapshot stores them (no JSON round trip, which turns {} into []).
		$placements = $this->placements->current(dashboard: $dashboard);
		$uuid       = (string)$dashboard->getUuid();
		$newest = $this->stores->versionMapper->findLatestByDashboard(dashboardUuid: $uuid, limit: 1)[0] ?? null;
		if ($newest !== null && $this->holdsCurrentPlacements(dashboard: $dashboard, target: $newest) === true) {
			return ['keptAs' => (int)$newest->getVersionNumber(), 'placements' => $placements];
		}

		$next = ($this->stores->versionMapper->findMaxVersionNumber(dashboardUuid: $uuid) + 1);
		return ['keptAs' => $next, 'placements' => $placements];
	}//end restorePreview()

	/**
	 * Create an explicit snapshot via the POST /versions endpoint
	 * (REQ-VERS-002). Bypasses the debounce window.
	 *
	 * @param Dashboard $dashboard The dashboard to snapshot.
	 * @param string $requestingUser The acting user ID.
	 * @param string|null $note Optional note; empty becomes NULL.
	 *
	 * @return DashboardVersion The newly persisted version row.
	 *
	 * @throws Exception When the actor is neither owner nor admin or
	 *                   the groupfolder backend is selected (currently
	 *                   unsupported).
	 *
	 * @spec openspec/specs/dashboard-versioning/spec.md
	 */
	public function createExplicitSnapshot(
		Dashboard $dashboard,
		string $requestingUser,
		?string $note = null,
	): DashboardVersion {
		$this->access->assertMayOpen(
			dashboard: $dashboard,
			actorUserId: $requestingUser
		);

		if ($this->access->isGroupfolderBacked(dashboard: $dashboard) === true) {
			throw new Exception(
				message: self::ERR_VERSIONING_UNAVAILABLE
			);
		}

		$persisted = $this->captureSnapshot(
			dashboard: $dashboard,
			createdBy: $requestingUser,
			options: ['note' => $note, 'explicit' => true]
		);

		if ($persisted === null) {
			// Should not happen — explicit captures are guaranteed to
			// persist. Defensive programming for future strategy
			// implementations that may opt to throw.
			throw new Exception(
				message: self::ERR_VERSIONING_UNAVAILABLE
			);
		}

		return $persisted;
	}//end createExplicitSnapshot()

	/**
	 * Restore a dashboard's content from a historical snapshot
	 * (REQ-VERS-005). The current state is captured as a NEW snapshot
	 * BEFORE the restore overwrites the body so the operation is
	 * itself reversible.
	 *
	 * Restoring the latest version while it holds the dashboard's current
	 * placements is a no-op: no new snapshot, the dashboard untouched
	 * ("restore to current is a no-op" in REQ-VERS-005). A latest version
	 * that differs, such as a pre-restore snapshot, is restored normally
	 * ("restore is reversible").
	 *
	 * @param Dashboard $dashboard The dashboard.
	 * @param integer $versionNumber The target version number.
	 * @param string $restoringUser The acting user ID.
	 *
	 * @return array{snapshot: string, version: DashboardVersion}
	 *                                                            The restored snapshot body + the row that was applied.
	 *
	 * @throws Exception When the actor is neither owner nor admin.
	 * @throws DoesNotExistException When the version does not exist.
	 *
	 * @spec openspec/specs/dashboard-versioning/spec.md
	 */
	public function restoreVersion(
		Dashboard $dashboard,
		int $versionNumber,
		string $restoringUser,
	): array {
		$this->access->assertMayOpen(dashboard: $dashboard, actorUserId: $restoringUser);
		$this->access->assertAvailable(dashboard: $dashboard);

		$uuid   = (string)$dashboard->getUuid();
		$target = $this->stores->versionMapper->findByDashboardAndVersion(dashboardUuid: $uuid, versionNumber: $versionNumber);
		$latest = $this->stores->versionMapper->findMaxVersionNumber(dashboardUuid: $uuid);

		if ($latest === $versionNumber && $this->holdsCurrentPlacements(dashboard: $dashboard, target: $target) === true) {
			// REQ-VERS-005: restoring to the current version is a no-op.
			return ['snapshot' => (string)$target->getSnapshotJson(), 'version' => $target];
		}

		$snapshotJson = $this->placements->inTransaction(
			restore: fn (): string => $this->applyRestore(
				dashboard: $dashboard,
				target: $target,
				restoringUser: $restoringUser,
				versionNumber: $versionNumber
			)
		);

		return ['snapshot' => $snapshotJson, 'version' => $target];
	}//end restoreVersion()

	/**
	 * Keep the working copy, apply a version and record the restore, inside the restore transaction.
	 *
	 * @param Dashboard        $dashboard     The dashboard.
	 * @param DashboardVersion $target        The version to restore.
	 * @param string           $restoringUser The acting user ID.
	 * @param int              $versionNumber The version number being restored.
	 *
	 * @return string The restored snapshot body.
	 */
	private function applyRestore(Dashboard $dashboard, DashboardVersion $target, string $restoringUser, int $versionNumber): string {
		$this->keepWorkingCopy(dashboard: $dashboard, restoringUser: $restoringUser);

		$snapshot = $this->applyVersion(dashboard: $dashboard, target: $target);
		// REQ-TTL-002: a version from before the title widget gets one.
		$this->titles?->ensure(dashboardId: (int)$dashboard->getId(), subline: TitlePlacementService::SUBLINE_DESCRIPTION);
		$restored = ['note' => 'Restored version ' . $versionNumber, 'explicit' => true];
		$this->captureSnapshot(dashboard: $dashboard, createdBy: $restoringUser, options: $restored);

		return $snapshot;
	}//end applyRestore()

	/**
	 * Snapshot the working copy first, unless the newest version already is it (REQ-VERS-005 D3).
	 *
	 * @param Dashboard $dashboard     The dashboard.
	 * @param string    $restoringUser The acting user ID.
	 *
	 * @return void
	 */
	private function keepWorkingCopy(Dashboard $dashboard, string $restoringUser): void {
		$newest = $this->stores->versionMapper->findLatestByDashboard(dashboardUuid: (string)$dashboard->getUuid(), limit: 1)[0] ?? null;
		if ($newest !== null && $this->holdsCurrentPlacements(dashboard: $dashboard, target: $newest) === true) {
			return;
		}

		$preRestore = ['snapshotJson' => $this->placements->snapshotJson(dashboard: $dashboard), 'note' => 'pre-restore', 'explicit' => true];
		$this->captureSnapshot(dashboard: $dashboard, createdBy: $restoringUser, options: $preRestore);
	}//end keepWorkingCopy()

	/**
	 * Whether a version holds the same placements as the dashboard now,
	 * ignoring the row ids and timestamps a restore does not keep.
	 *
	 * @param Dashboard        $dashboard The dashboard.
	 * @param DashboardVersion $target    The version to compare.
	 *
	 * @return boolean True when restoring the version would change no placement.
	 */
	private function holdsCurrentPlacements(Dashboard $dashboard, DashboardVersion $target): bool {
		$current = json_decode($this->placements->snapshotJson(dashboard: $dashboard), associative: true);
		$stored  = json_decode((string)$target->getSnapshotJson(), associative: true);

		return $this->states->comparablePlacements(payload: $current) === $this->states->comparablePlacements(payload: $stored);
	}//end holdsCurrentPlacements()

	/**
	 * Apply a stored version to the dashboard and stamp its modification time.
	 *
	 * C3 fix: the target snapshot is decoded and applied to the DB so the
	 * restore is a real state change, not a no-op. The dashboard's
	 * updatedAt is stamped so callers that listen on metadata see the
	 * restore (REQ-VERS-005 scenario "restore updates the modified timestamp").
	 *
	 * @param Dashboard        $dashboard The dashboard to restore.
	 * @param DashboardVersion $target    The version to restore to.
	 *
	 * @return string The applied snapshot JSON.
	 */
	private function applyVersion(Dashboard $dashboard, DashboardVersion $target): string {
		$snapshotJson = (string)$target->getSnapshotJson();
		$payload = json_decode($snapshotJson, associative: true);
		if (is_array($payload) === true) {
			$this->placements->restore(
				dashboard: $dashboard,
				payload: $payload
			);
			$this->states->applyFields(dashboard: $dashboard, stored: $payload['dashboard'] ?? null, stores: $this->stores, payload: $payload);
		}

		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setUpdatedAt(
			(new DateTime())->format(format: 'Y-m-d H:i:s')
		);
		$this->stores->dashboardMapper->update(entity: $dashboard);

		return $snapshotJson;
	}//end applyVersion()

	/*
	 * NO CASCADE-DELETE WRAPPER HERE.
	 *
	 * This service used to carry `deleteVersionsForDashboard()`, a literal
	 * pass-through to `DashboardVersionMapper::deleteByDashboardUuid()`. It
	 * never had a caller: the live cascade path is `VersionsListener`, which
	 * is registered against `DashboardDeletedEvent` in `Application.php`
	 * (REQ-CSC-002) and calls the mapper directly, inside the
	 * log-and-continue envelope REQ-CSC-006 requires. Routing that listener
	 * through a second wrapper would add a hop and nothing else.
	 */

	/**
	 * Build one WidgetPlacement from a snapshot entry.
	 *
	 * @param array<string, mixed> $placementData One entry from the snapshot's `placements` list.
	 * @param int                  $dashboardId   The dashboard being restored.
	 *
	 * @return WidgetPlacement|null The hydrated entity, or null when the entry must be skipped.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-readers-always-get-the-published-version-req-pub-003
	 */
	public function hydratePlacement(array $placementData, int $dashboardId): ?WidgetPlacement {
		return $this->placements->hydrate(placementData: $placementData, dashboardId: $dashboardId);
	}//end hydratePlacement()
}//end class
