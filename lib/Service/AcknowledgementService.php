<?php

/**
 * AcknowledgementService
 *
 * Service that mediates every read and write against the local
 * `oc_launchpad_acknowledgements` receipt table and computes the
 * forced-delivery / read-receipt state for mandatory-read announcements.
 * Owns idempotent acknowledgement writes, outstanding-item resolution,
 * re-acknowledge-on-change handling, and the audience-scoped admin report.
 * REQ-ACK-002..006.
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

use OCA\LaunchPad\Activity\ActivityPublisher;
use OCA\LaunchPad\Activity\ActivityRow;
use OCA\LaunchPad\Activity\ActivitySubject;
use OCA\LaunchPad\Activity\Extension;
use OCA\LaunchPad\Db\Acknowledgement;
use OCA\LaunchPad\Db\AcknowledgementMapper;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardShare;
use OCA\LaunchPad\Db\DashboardShareMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Kernel\Contracts\AcknowledgementServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\Exception as DbException;
use OCP\IGroupManager;

/**
 * Service for mandatory-read acknowledgements and read receipts.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Receipts, placements, dashboards
 *                                                 and the activity row it writes.
 * @SuppressWarnings(PHPMD.TooManyMethods)         One small step per rule of the
 *                                                 audience and the pending list.
 *
 * @spec openspec/changes/dashboard-acknowledgements/specs/dashboard-acknowledgements/spec.md
 */
class AcknowledgementService implements AcknowledgementServiceInterface {

	/**
	 * Resolves who an announcement is addressed to.
	 *
	 * @var PlacementAudience
	 */
	private readonly PlacementAudience $audience;

	/**
	 * The shared and group dashboards a user reaches.
	 *
	 * @var UserDashboards
	 */
	private readonly UserDashboards $userDashboards;

	/**
	 * Which placement of an announcement counts for whom.
	 *
	 * @var PlacementChoice
	 */
	private readonly PlacementChoice $placementChoice;

	/**
	 * Which announcements address a user, for many keys at once.
	 *
	 * @var AddressedAnnouncements
	 */
	private readonly AddressedAnnouncements $addressed;

	/**
	 * The title a placement shows in the report.
	 *
	 * @var PlacementTitle
	 */
	private readonly PlacementTitle $titles;

	/**
	 * Constructor
	 *
	 * @param AcknowledgementMapper $ackMapper The receipt mapper.
	 * @param WidgetPlacementMapper $placementMapper Placement lookups by
	 *                                               announcement key.
	 * @param DashboardMapper $dashboardMapper Dashboard lookups
	 *                                         (template routing,
	 *                                         recipient dashboards).
	 * @param IGroupManager $groupManager Live audience
	 *                                    resolution (design D5).
	 * @param ActivityPublisher $activityPublisher Activity emission on
	 *                                             first acknowledgement.
	 * @param DashboardShareMapper $shareMapper Shares of personal dashboards,
	 *                                          whose recipients are in the
	 *                                          audience.
	 * @param AdminTemplateService $adminTemplateService The groups of a
	 *                                                   share recipient.
	 * @param AcknowledgementRequestStore|null $requests Keeps the resolved audience of each
	 *                                                   announcement version in the register.
	 * @param AcknowledgementReceiptStore|null $receipts Writes each new receipt into the register too.
	 */
	public function __construct(
		private readonly AcknowledgementMapper $ackMapper,
		private readonly WidgetPlacementMapper $placementMapper,
		private readonly DashboardMapper $dashboardMapper,
		private readonly IGroupManager $groupManager,
		private readonly ActivityPublisher $activityPublisher,
		private readonly DashboardShareMapper $shareMapper,
		private readonly AdminTemplateService $adminTemplateService,
		private readonly ?AcknowledgementRequestStore $requests=null,
		private readonly ?AcknowledgementReceiptStore $receipts=null,
	) {
		$this->audience = new PlacementAudience(groupManager: $this->groupManager, shareMapper: $this->shareMapper);
		$this->userDashboards  = $this->newUserDashboards();
		$this->placementChoice = new PlacementChoice(dashboardMapper: $this->dashboardMapper, userDashboards: $this->userDashboards);
		$this->titles          = new PlacementTitle();
		$this->addressed       = $this->newAddressedAnnouncements();
	}//end __construct()

	/**
	 * The reader of the shared and group dashboards a user reaches.
	 *
	 * @return UserDashboards The reader.
	 */
	private function newUserDashboards(): UserDashboards {
		return new UserDashboards(
			dashboardMapper: $this->dashboardMapper,
			shareMapper: $this->shareMapper,
			adminTemplateService: $this->adminTemplateService
		);
	}//end newUserDashboards()

	/**
	 * The reader of which announcements address a user.
	 *
	 * @return AddressedAnnouncements The reader.
	 */
	private function newAddressedAnnouncements(): AddressedAnnouncements {
		return new AddressedAnnouncements(
			placementMapper: $this->placementMapper,
			dashboardMapper: $this->dashboardMapper,
			shareMapper: $this->shareMapper,
			audience: $this->audience
		);
	}//end newAddressedAnnouncements()

	/**
	 * Record an acknowledgement receipt for `$userId` at `$contentVersion`.
	 * Idempotent (REQ-ACK-003): a repeated acknowledgement of the same
	 * `(announcementKey, userId, contentVersion)` never inserts a second
	 * row and returns the original receipt. An activity event is emitted
	 * for the first insert only (REQ-ACK-006).
	 *
	 * The caller (controller) is responsible for enforcing that `$userId`
	 * is the authenticated user — this service never derives the acting
	 * user itself (ADR-005, no IDOR).
	 *
	 * @param string $announcementKey The announcement identity.
	 * @param string $userId The acknowledging user ID.
	 * @param int $contentVersion The content version being acknowledged.
	 *
	 * @return Acknowledgement The stored (or pre-existing) receipt.
	 *
	 * @spec openspec/changes/dashboard-acknowledgements/specs/dashboard-acknowledgements/spec.md
	 */
	#[\Override]
	public function acknowledge(
		string $announcementKey,
		string $userId,
		int $contentVersion,
	): Acknowledgement {
		$existing = $this->ackMapper->findOneFor(
			announcementKey: $announcementKey,
			userId: $userId,
			contentVersion: $contentVersion
		);
		if ($existing !== null) {
			return $existing;
		}

		try {
			$receipt = $this->ackMapper->record(
				announcementKey: $announcementKey,
				userId: $userId,
				contentVersion: $contentVersion
			);
		} catch (DbException $exception) {
			return $this->receiptThatWon(exception: $exception, announcementKey: $announcementKey, userId: $userId, contentVersion: $contentVersion);
		}//end try

		$this->storeReceipt(receipt: $receipt);
		$this->emitAcknowledgedActivity(receipt: $receipt);

		return $receipt;
	}//end acknowledge()

	/**
	 * The receipt that won a race with a concurrent identical write.
	 *
	 * The unique index enforced idempotency, so the row that won is returned
	 * and NO second activity event is emitted. Any other database failure,
	 * and a winner that vanished between the failed insert and this read
	 * (extremely unlikely), re-raise the original exception.
	 *
	 * @param DbException $exception       The failed insert.
	 * @param string      $announcementKey The announcement identity.
	 * @param string      $userId          The acknowledging user ID.
	 * @param int         $contentVersion  The content version being acknowledged.
	 *
	 * @return Acknowledgement The winning receipt.
	 *
	 * @throws DbException When the failure is not a lost race, or the winner is gone.
	 */
	private function receiptThatWon(DbException $exception, string $announcementKey, string $userId, int $contentVersion): Acknowledgement {
		if ($exception->getReason() !== DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
			throw $exception;
		}

		$winner = $this->ackMapper->findOneFor(
			announcementKey: $announcementKey,
			userId: $userId,
			contentVersion: $contentVersion
		);
		if ($winner === null) {
			throw $exception;
		}

		return $winner;
	}//end receiptThatWon()

	/**
	 * Whether a user may acknowledge an announcement: only its live
	 * audience may, that is the members of the groups its template routes
	 * to, or, without group routing, the recipients holding a copy, and in
	 * both cases the recipients of a share of a personal dashboard holding
	 * it. An unknown announcement has no audience. Backs the acknowledge
	 * guard (REQ-ACK-003, ADR-005).
	 *
	 * @param string $announcementKey The announcement identity.
	 * @param string $userId          The user to look for.
	 *
	 * @return bool True when the user is in the audience.
	 *
	 * @spec openspec/changes/dashboard-acknowledgements/specs/dashboard-acknowledgements/spec.md
	 */
	#[\Override]
	public function isAllowedToAcknowledge(string $announcementKey, string $userId): bool {
		$placements = $this->placementMapper->findByAnnouncementKey(
			announcementKey: $announcementKey
		);
		if (empty($placements) === true) {
			return false;
		}

		return in_array(needle: $userId, haystack: $this->resolveAudience(placements: $placements), strict: true);
	}//end isAllowedToAcknowledge()

	/**
	 * Whether a mandatory placement is still outstanding, given the content
	 * versions the user holds a receipt for on its announcement. With
	 * `reacknowledgeOnChange = 1` only the current version satisfies; with
	 * `0` a receipt at any version does.
	 *
	 * @param WidgetPlacement $placement A placement that requires an acknowledgement.
	 * @param list<int>       $versions  The versions the user acknowledged.
	 *
	 * @return bool True when the item is outstanding.
	 *
	 * @spec openspec/specs/dashboard-acknowledgements/spec.md
	 */
	private static function outstandingGiven(WidgetPlacement $placement, array $versions): bool {
		if ($placement->getReacknowledgeOnChange() === 1) {
			return in_array(needle: $placement->getAcknowledgementContentVersion(), haystack: $versions, strict: true) === false;
		}

		return $versions === [];
	}//end outstandingGiven()

	/**
	 * The content versions the user acknowledged, per announcement key, in
	 * one query for all keys.
	 *
	 * @param string       $userId The user.
	 * @param list<string> $keys   The announcement keys.
	 *
	 * @return array<string, list<int>> The versions per key; a key without receipts is absent.
	 *
	 * @spec openspec/specs/dashboard-acknowledgements/spec.md
	 */
	private function confirmedVersions(string $userId, array $keys): array {
		$versions = [];
		foreach ($this->ackMapper->findByUserForAnnouncements(userId: $userId, announcementKeys: $keys) as $receipt) {
			$versions[(string)$receipt->getAnnouncementKey()][] = (int)$receipt->getContentVersion();
		}

		return $versions;
	}//end confirmedVersions()

	/**
	 * Return the current user's outstanding mandatory items across their
	 * own dashboards and the personal dashboards shared with them, one per
	 * announcement, limited to announcements still addressed to them: a
	 * copy kept after leaving the audience cannot be acknowledged, so it is
	 * not pending. REQ-ACK-002 (outstanding-count indicator), REQ-ACK-003.
	 *
	 * @param string $userId The current user ID.
	 *
	 * @return array{count: int, items: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/dashboard-acknowledgements/spec.md
	 */
	#[\Override]
	public function getPending(string $userId): array {
		$dashboards = array_merge(
			$this->dashboardMapper->findByUserId(userId: $userId),
			$this->userDashboards->sharedWith(userId: $userId),
			$this->userDashboards->groupDashboardsOf(userId: $userId)
		);
		$items = [];

		// One read for the placements that ask for an acknowledgement on all of
		// these dashboards, instead of every placement of each dashboard (this
		// runs on every Workspace render).
		[$byDashboard, $keys] = $this->acknowledgeablePlacements(dashboards: $dashboards);

		// The receipts of all these announcements in one read; the first
		// outstanding placement of each announcement is the one it names.
		$versions = $this->confirmedVersions(userId: $userId, keys: $keys);
		$first    = $this->firstOutstanding(dashboards: $dashboards, byDashboard: $byDashboard, versions: $versions);

		$addressed = $this->addressed->among(keys: array_map('strval', array_keys($first)), userId: $userId);
		foreach ($first as $key => [$dashboard, $placement]) {
			if (($addressed[$key] ?? false) === true) {
				$items[] = $this->pendingItem(dashboard: $dashboard, placement: $placement);
			}
		}

		return [
			'count' => count($items),
			'items' => $items,
		];
	}//end getPending()

	/**
	 * The placements that ask for an acknowledgement, grouped per dashboard in placement order.
	 *
	 * @param array<int, Dashboard> $dashboards The dashboards.
	 *
	 * @return array{0: array<int, array<int, WidgetPlacement>>, 1: list<string>} The placements per dashboard id and the announcement keys.
	 */
	private function acknowledgeablePlacements(array $dashboards): array {
		$byDashboard  = [];
		$dashboardIds = array_map(static fn (Dashboard $dashboard): int => (int)$dashboard->getId(), $dashboards);
		$keys         = [];
		foreach ($this->placementMapper->findAcknowledgeableByDashboardIds(dashboardIds: $dashboardIds) as $placement) {
			$byDashboard[(int)$placement->getDashboardId()][] = $placement;
			$keys[(string)$placement->getAnnouncementKey()]   = true;
		}

		return [$byDashboard, array_map('strval', array_keys($keys))];
	}//end acknowledgeablePlacements()

	/**
	 * The first outstanding placement of each announcement, so the first dashboard to carry a key still names it.
	 *
	 * @param array<int, Dashboard>                         $dashboards  The dashboards, in order.
	 * @param array<int, array<int, WidgetPlacement>>    $byDashboard The placements per dashboard id.
	 * @param array<string, array<int, int>>                $versions    The confirmed versions per key.
	 *
	 * @return array<string, array{0: Dashboard, 1: WidgetPlacement}> Per key, the dashboard and placement.
	 */
	private function firstOutstanding(array $dashboards, array $byDashboard, array $versions): array {
		$first = [];
		foreach ($dashboards as $dashboard) {
			foreach (($byDashboard[(int)$dashboard->getId()] ?? []) as $placement) {
				$key = (string)$placement->getAnnouncementKey();
				if (array_key_exists($key, $first) === true
					|| self::outstandingGiven(placement: $placement, versions: ($versions[$key] ?? [])) === false
				) {
					continue;
				}

				$first[$key] = [$dashboard, $placement];
			}
		}

		return $first;
	}//end firstOutstanding()

	/**
	 * The current content version of an announcement for a user: the
	 * version on its template placement, or, when the announcement has no
	 * template (any more), the version on the user's own copy, else on a
	 * personal dashboard shared with the user. Null when no placement
	 * carries the key.
	 *
	 * @param string $announcementKey The announcement identity.
	 * @param string $userId          The user whose copy counts without a template.
	 *
	 * @return int|null The current content version, or null.
	 *
	 * @spec openspec/specs/dashboard-acknowledgements/spec.md
	 */
	#[\Override]
	public function currentContentVersion(string $announcementKey, string $userId): ?int {
		$placements = $this->placementMapper->findByAnnouncementKey(announcementKey: $announcementKey);
		$placement = $this->placementChoice->templatePlacement(placements: $placements)
			?? $this->placementChoice->ownCopy(placements: $placements, userId: $userId)
			?? $this->placementChoice->sharedCopy(placements: $placements, userId: $userId)
			?? ($placements[0] ?? null);
		if ($placement === null) {
			return null;
		}

		return $placement->getAcknowledgementContentVersion();
	}//end currentContentVersion()

	/**
	 * Build the pending-list entry for an outstanding placement.
	 *
	 * @param Dashboard       $dashboard The dashboard holding the placement.
	 * @param WidgetPlacement $placement The outstanding placement.
	 *
	 * @return array<string, mixed> The pending item.
	 */
	private function pendingItem(Dashboard $dashboard, WidgetPlacement $placement): array {
		return [
			'placementId' => $placement->getId(),
			'dashboardUuid' => $dashboard->getUuid(),
			'announcementKey' => $placement->getAnnouncementKey(),
			'prompt' => $placement->getAcknowledgementPrompt(),
			'deadline' => $placement->getAcknowledgementDeadline(),
			'contentVersion' => $placement->getAcknowledgementContentVersion(),
		];
	}//end pendingItem()

	/**
	 * Build the audience-scoped read-receipt report for an announcement.
	 * The audience is resolved LIVE from the source template's group
	 * routing via {@see IGroupManager} (design D5) so newly added members
	 * automatically appear as pending. Pending is computed as
	 * `audience − acknowledged(currentVersion)`. REQ-ACK-004.
	 *
	 * @param string $announcementKey The announcement identity.
	 *
	 * @return array{
	 *   announcementKey: string,
	 *   contentVersion: int,
	 *   deadline: string|null,
	 *   overdue: bool,
	 *   acknowledgedCount: int,
	 *   pendingCount: int,
	 *   pending: array<int, string>,
	 *   acknowledged: array<int, array{userId: string, acknowledgedAt: string|null}>,
	 *   rows: array<int, array{userId: string, status: string, acknowledgedAt: string|null}>
	 * }
	 *
	 * @throws DoesNotExistException When no placement carries the key.
	 *
	 * @spec openspec/changes/dashboard-acknowledgements/specs/dashboard-acknowledgements/spec.md
	 */
	#[\Override]
	public function report(string $announcementKey): array {
		$placements = $this->placementMapper->findByAnnouncementKey(
			announcementKey: $announcementKey
		);
		if (empty($placements) === true) {
			throw new DoesNotExistException(
				msg: 'Unknown announcement key'
			);
		}

		$blueprint = $this->placementChoice->blueprint(placements: $placements);
		$contentVersion = $blueprint->getAcknowledgementContentVersion();
		$deadline = $blueprint->getAcknowledgementDeadline();

		$audience = $this->resolveAudience(placements: $placements);
		$this->storeRequest(announcementKey: $announcementKey, contentVersion: $contentVersion, audience: $audience, deadline: $deadline);

		$ackMap = $this->acknowledgedAtByUser(announcementKey: $announcementKey, contentVersion: $contentVersion);
		$report = new AcknowledgementReport();
		$rows   = $report->rows(audience: $audience, ackMap: $ackMap);

		return $report->payload(
			announcementKey: $announcementKey,
			contentVersion: $contentVersion,
			deadline: $deadline,
			rows: $rows
		);
	}//end report()

	/**
	 * Keep the audience of one announcement version in the register, so the report template can subtract the receipts from it.
	 *
	 * A failed save never stops the report: the register copy is refreshed the next time the audience is resolved.
	 *
	 * @param string            $announcementKey The announcement identity.
	 * @param int               $contentVersion  The version of the announcement's text.
	 * @param array<int,string> $audience        The user ids who must confirm it.
	 * @param string|null       $deadline        The deadline, or null for none.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/acknowledgements-report-template/proposal.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AcknowledgementRequestStore::requestOf is a pure function over the resolved audience.
	 */
	private function storeRequest(string $announcementKey, int $contentVersion, array $audience, ?string $deadline): void {
		if ($this->requests === null) {
			return;
		}

		$request = AcknowledgementRequestStore::requestOf(
			announcementKey: $announcementKey,
			contentVersion: $contentVersion,
			audience: $audience,
			deadline: $deadline,
			resolvedAt: gmdate(format: \DATE_ATOM)
		);

		try {
			$this->requests->save(uuid: $request['uuid'], object: $request['object']);
		} catch (\RuntimeException) {
			return;
		}
	}//end storeRequest()

	/**
	 * Write a new receipt into the register as well, so the report template counts it.
	 *
	 * A failed write never fails the acknowledgement: the table row is the record until
	 * the report reads the register.
	 *
	 * @param Acknowledgement $receipt The receipt just recorded.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/acknowledgements-report-template/specs/dashboard-acknowledgements/spec.md#req-ack-014
	 */
	private function storeReceipt(Acknowledgement $receipt): void {
		if ($this->receipts === null) {
			return;
		}

		try {
			$this->receipts->recordNew(row: $receipt);
		} catch (\RuntimeException) {
			return;
		}
	}//end storeReceipt()

	/**
	 * The "Widgets that ask for confirmation" list (REQ-ACK-008): one row
	 * per announcement key, from its blueprint placement and dashboard, with
	 * the counts and deadline of its report. A key whose report cannot be
	 * built is left out.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/dashboard-acknowledgements/spec.md#requirement-an-editor-can-see-who-has-confirmed-req-ack-008
	 */
	#[\Override]
	public function listAcknowledged(): array {
		$byKey = [];
		foreach ($this->placementMapper->findAcknowledged(which: WidgetPlacementMapper::KEYED) as $placement) {
			$byKey[(string)$placement->getAnnouncementKey()][] = $placement;
		}

		$rows = [];
		foreach ($byKey as $key => $placements) {
			try {
				$report = $this->report(announcementKey: (string)$key);
			} catch (DoesNotExistException) {
				continue;
			}

			$blueprint = $this->placementChoice->blueprint(placements: $placements);
			$rows[]    = [
				'announcementKey'   => (string)$key,
				'title'             => $this->titles->titleOf(placement: $blueprint),
				'dashboard'         => (string)($this->resolveDashboard(placement: $blueprint)?->getName() ?? ''),
				'deadline'          => $report['deadline'],
				'overdue'           => $report['overdue'],
				'acknowledgedCount' => $report['acknowledgedCount'],
				'pendingCount'      => $report['pendingCount'],
			];
		}

		return $rows;
	}//end listAcknowledged()

	/**
	 * Map userId => acknowledgedAt for the current version.
	 *
	 * @param string $announcementKey The announcement key.
	 * @param int    $contentVersion  The current content version.
	 *
	 * @return array<string, string|null>
	 */
	private function acknowledgedAtByUser(string $announcementKey, int $contentVersion): array {
		$ackMap = [];
		$receipts = $this->ackMapper->findByAnnouncement(
			announcementKey: $announcementKey,
			contentVersion: $contentVersion
		);
		foreach ($receipts as $receipt) {
			$rid = (string)$receipt->getUserId();
			$ackMap[$rid] = $receipt->getAcknowledgedAtFormatted();
		}

		return $ackMap;
	}//end acknowledgedAtByUser()

	/**
	 * Resolve the owning user id of the announcement's blueprint dashboard,
	 * used by the controller to authorize the requirement-setting and the
	 * read-receipt report to the template owner (REQ-ACK-004, ADR-005).
	 * Returns null when the announcement is unknown or its dashboard row
	 * is missing.
	 *
	 * @param string $announcementKey The announcement identity.
	 *
	 * @return string|null The owning user id, or null.
	 *
	 * @spec openspec/changes/dashboard-acknowledgements/specs/dashboard-acknowledgements/spec.md
	 */
	#[\Override]
	public function resolveOwnerUserId(string $announcementKey): ?string {
		$blueprint = $this->blueprintOf(announcementKey: $announcementKey);
		if ($blueprint === null) {
			return null;
		}

		$dashboard = $this->resolveDashboard(placement: $blueprint);
		if ($dashboard === null) {
			return null;
		}

		$owner = $dashboard->getUserId();
		if ($owner === null || $owner === '') {
			return null;
		}

		return $owner;
	}//end resolveOwnerUserId()

	/**
	 * The blueprint placement of an announcement, or null when no placement
	 * carries the key.
	 *
	 * @param string $announcementKey The announcement identity.
	 *
	 * @return WidgetPlacement|null The blueprint placement.
	 */
	private function blueprintOf(string $announcementKey): ?WidgetPlacement {
		$placements = $this->placementMapper->findByAnnouncementKey(
			announcementKey: $announcementKey
		);
		if (empty($placements) === true) {
			return null;
		}

		return $this->placementChoice->blueprint(placements: $placements);
	}//end blueprintOf()

	/**
	 * Resolve the dashboard that a placement belongs to, or null when the
	 * dashboard row has gone missing.
	 *
	 * @param WidgetPlacement $placement The placement.
	 *
	 * @return Dashboard|null The owning dashboard or null.
	 */
	private function resolveDashboard(WidgetPlacement $placement): ?Dashboard {
		return $this->placementChoice->findDashboard(id: (int)$placement->getDashboardId());
	}//end resolveDashboard()

	/**
	 * Resolve the current audience for an announcement, live ({@see PlacementAudience}).
	 *
	 * @param WidgetPlacement[] $placements The placements sharing the key.
	 *
	 * @return array<int, string> Sorted, de-duplicated user ids.
	 */
	private function resolveAudience(array $placements): array {
		$dashboards = array_map(
			fn (WidgetPlacement $placement): ?Dashboard => $this->resolveDashboard(placement: $placement),
			$placements
		);

		return $this->audience->resolve(dashboards: $dashboards);
	}//end resolveAudience()

	/**
	 * Emit exactly one `dashboard_acknowledged` activity row for the first
	 * (non-idempotent) acknowledgement. Best-effort: the publisher swallows
	 * and logs any failure so a broken Activity backend never rolls the
	 * receipt back (REQ-ACK-006, mirrors the cross-capability contract).
	 *
	 * @param Acknowledgement $receipt The new receipt; its content version is
	 *                                 part of the activity line.
	 *
	 * @return void
	 */
	private function emitAcknowledgedActivity(Acknowledgement $receipt): void {
		$announcementKey = (string)$receipt->getAnnouncementKey();
		$userId = (string)$receipt->getUserId();
		$dashboardUuid = $announcementKey;
		$dashboardName = $announcementKey;

		$placements = $this->placementMapper->findByAnnouncementKey(
			announcementKey: $announcementKey
		);
		if (empty($placements) === false) {
			$blueprint = $this->placementChoice->blueprint(placements: $placements);
			$dashboard = $this->resolveDashboard(placement: $blueprint);
			if ($dashboard !== null) {
				$dashboardUuid = (string)$dashboard->getUuid();
				$dashboardName = (string)($dashboard->getName() ?? $announcementKey);
			}
		}

		$row = new ActivityRow(
			type: Extension::EVENT_ACKNOWLEDGED,
			actorUserId: $userId,
			dashboard: new ActivitySubject(uuid: $dashboardUuid, name: $dashboardName),
			extraParams: ['self' => true, 'version' => (int)$receipt->getContentVersion()]
		);
		$this->activityPublisher->publish(row: $row, recipientUserId: $userId);
	}//end emitAcknowledgedActivity()
}//end class
