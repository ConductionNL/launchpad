<?php

/**
 * AcknowledgementServiceTest
 *
 * Unit tests for AcknowledgementService covering the dashboard-acknowledgements
 * capability — idempotent receipt writes (REQ-ACK-003), outstanding /
 * re-acknowledge-on-change resolution (REQ-ACK-002 / REQ-ACK-005), the
 * audience-scoped read-receipt report resolved live via IGroupManager
 * (REQ-ACK-004), and single-shot activity emission (REQ-ACK-006).
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Activity\ActivityPublisher;
use OCA\LaunchPad\Activity\ActivityRow;
use OCA\LaunchPad\Activity\Extension;
use OCA\LaunchPad\Db\Acknowledgement;
use OCA\LaunchPad\Db\AcknowledgementMapper;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardShare;
use OCA\LaunchPad\Db\DashboardShareMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\AcknowledgementReceiptStore;
use OCA\LaunchPad\Service\AcknowledgementRegisterCopy;
use OCA\LaunchPad\Service\AcknowledgementRequestDraft;
use OCA\LaunchPad\Service\AcknowledgementRequestStore;
use OCA\LaunchPad\Service\AcknowledgementService;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\Exception as DbException;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for AcknowledgementService.
 */
class AcknowledgementServiceTest extends TestCase {
	/**
	 * Receipt mapper double.
	 *
	 * @var AcknowledgementMapper&MockObject
	 */
	private AcknowledgementMapper&MockObject $ackMapper;

	/**
	 * Placement mapper double.
	 *
	 * @var WidgetPlacementMapper&MockObject
	 */
	private WidgetPlacementMapper&MockObject $placementMapper;

	/**
	 * Dashboard mapper double.
	 *
	 * @var DashboardMapper&MockObject
	 */
	private DashboardMapper&MockObject $dashboardMapper;

	/**
	 * Group manager double.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager&MockObject $groupManager;

	/**
	 * Activity publisher double.
	 *
	 * @var ActivityPublisher&MockObject
	 */
	private ActivityPublisher&MockObject $activityPublisher;

	/**
	 * Dashboard share mapper double.
	 *
	 * @var DashboardShareMapper&MockObject
	 */
	private DashboardShareMapper&MockObject $shareMapper;

	/**
	 * Admin template service double (a user's groups).
	 *
	 * @var AdminTemplateService&MockObject
	 */
	private AdminTemplateService&MockObject $adminTemplateService;

	/**
	 * The service under test.
	 *
	 * @var AcknowledgementService
	 */
	private AcknowledgementService $service;

	/**
	 * Build the service over fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->ackMapper = $this->createMock(AcknowledgementMapper::class);
		$this->placementMapper = $this->createMock(WidgetPlacementMapper::class);
		$this->dashboardMapper = $this->createMock(DashboardMapper::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->activityPublisher = $this->createMock(ActivityPublisher::class);
		$this->shareMapper = $this->createMock(DashboardShareMapper::class);
		$this->adminTemplateService = $this->createMock(AdminTemplateService::class);

		$this->service = new AcknowledgementService(
			ackMapper: $this->ackMapper,
			placementMapper: $this->placementMapper,
			dashboardMapper: $this->dashboardMapper,
			groupManager: $this->groupManager,
			activityPublisher: $this->activityPublisher,
			shareMapper: $this->shareMapper,
			adminTemplateService: $this->adminTemplateService,
		);
		$this->batchedReadsFollowTheRowReads();
	}

	/**
	 * The batched reads answer from the per-row stubs each test sets up, so a
	 * fixture describes its data once for both. The batching itself is pinned
	 * in AcknowledgementPendingReadsTest.
	 *
	 * @return void
	 */
	private function batchedReadsFollowTheRowReads(): void {
		$this->dashboardMapper->method('findByIds')->willReturnCallback(function (array $ids): array {
			$found = [];
			foreach (array_unique($ids) as $id) {
				try {
					$found[] = $this->dashboardMapper->find(id: $id);
				} catch (DoesNotExistException) {
					continue;
				}
			}

			return $found;
		});
		$shares = fn (int $id): array => $this->shareMapper->findByDashboardId(dashboardId: $id);
		$this->shareMapper->method('findByDashboardIds')->willReturnCallback(
			static fn (array $ids): array => array_merge([], ...array_map($shares, $ids))
		);
		$placements = fn (string $key): array => $this->placementMapper->findByAnnouncementKey(announcementKey: $key);
		$this->placementMapper->method('findByAnnouncementKeys')->willReturnCallback(
			static fn (array $keys): array => array_merge([], ...array_map($placements, $keys))
		);
		$this->ackMapper->method('findByUserForAnnouncements')->willReturnCallback(
			fn (string $userId, array $keys): array => array_merge(
				[],
				...array_map(fn (string $key): array => $this->ackMapper->findByUserForAnnouncement(announcementKey: $key, userId: $userId), $keys)
			)
		);
	}//end batchedReadsFollowTheRowReads()

	/**
	 * Build a receipt.
	 *
	 * @param string $key     The announcement key.
	 * @param string $userId  The acknowledging user.
	 * @param int    $version The content version.
	 * @param string $at      The acknowledgement time.
	 *
	 * @return Acknowledgement The receipt.
	 */
	private function makeReceipt(string $key, string $userId, int $version, string $at = '2026-07-07 09:00:00'): Acknowledgement {
		$receipt = new Acknowledgement();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$receipt->setAnnouncementKey($key);
		$receipt->setUserId($userId);
		$receipt->setContentVersion($version);
		$receipt->setAcknowledgedAt(new \DateTime($at));
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		return $receipt;
	}

	/**
	 * Build a mandatory-read placement.
	 *
	 * @param string $key         The announcement key.
	 * @param int    $dashboardId The dashboard holding it.
	 * @param int    $version     The content version.
	 * @param int    $reack       The re-acknowledge-on-change flag.
	 *
	 * @return WidgetPlacement The placement.
	 */
	private function makePlacement(string $key, int $dashboardId, int $version = 1, int $reack = 0): WidgetPlacement {
		$placement = new WidgetPlacement();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$placement->setId($dashboardId * 10);
		$placement->setDashboardId($dashboardId);
		$placement->setWidgetId('launchpad_header');
		$placement->setRequiresAcknowledgement(1);
		$placement->setAnnouncementKey($key);
		$placement->setAcknowledgementContentVersion($version);
		$placement->setReacknowledgeOnChange($reack);
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		return $placement;
	}

	/**
	 * Build a user double.
	 *
	 * @param string $uid The user id.
	 *
	 * @return IUser&MockObject The user.
	 */
	private function makeUser(string $uid): IUser&MockObject {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		return $user;
	}

	/**
	 * REQ-ACK-003: the first acknowledgement writes exactly one receipt and
	 * emits exactly one activity event.
	 *
	 * @return void
	 */
	public function testFirstAcknowledgeRecordsAndEmitsActivity(): void {
		$this->ackMapper->method('findOneFor')->willReturn(null);
		$this->ackMapper->expects($this->once())
			->method('record')
			->with('ak-1', 'alice', 1)
			->willReturn($this->makeReceipt(key: 'ak-1', userId: 'alice', version: 1));

		// Activity emission resolves the announcement's dashboard.
		$this->placementMapper->method('findByAnnouncementKey')->willReturn([]);
		$this->activityPublisher->expects($this->once())
			->method('publish')
			->with(
				$this->callback(callback: static fn (ActivityRow $row): bool => $row->type === Extension::EVENT_ACKNOWLEDGED && $row->actorUserId === 'alice'),
				'alice'
			);

		$receipt = $this->service->acknowledge(
			announcementKey: 'ak-1',
			userId: 'alice',
			contentVersion: 1
		);

		$this->assertSame(expected: 'alice', actual: $receipt->getUserId());
	}

	/**
	 * A new receipt is written into the register as well; a failing register write does not fail the acknowledgement.
	 *
	 * @return void
	 */
	public function testANewReceiptIsWrittenToTheRegisterAndAFailedWriteIsIgnored(): void {
		$recorded = $this->makeReceipt(key: 'ak-1', userId: 'alice', version: 1);
		$this->ackMapper->method('findOneFor')->willReturn(null);
		$this->ackMapper->method('record')->willReturn($recorded);
		$this->placementMapper->method('findByAnnouncementKey')->willReturn([]);

		$receipts = $this->createMock(AcknowledgementReceiptStore::class);
		$receipts->expects($this->once())->method('recordNew')->with($recorded)
			->willThrowException(new \RuntimeException('register unavailable'));
		$service = new AcknowledgementService(
			ackMapper: $this->ackMapper,
			placementMapper: $this->placementMapper,
			dashboardMapper: $this->dashboardMapper,
			groupManager: $this->groupManager,
			activityPublisher: $this->activityPublisher,
			shareMapper: $this->shareMapper,
			adminTemplateService: $this->adminTemplateService,
			registerCopy: new AcknowledgementRegisterCopy(requests: $this->createMock(AcknowledgementRequestStore::class), receipts: $receipts),
		);

		$this->assertSame(expected: $recorded, actual: $service->acknowledge(announcementKey: 'ak-1', userId: 'alice', contentVersion: 1));
	}

	/**
	 * A repeated acknowledgement writes nothing new into the register.
	 *
	 * @return void
	 */
	public function testARepeatedAcknowledgementWritesNothingToTheRegister(): void {
		$this->ackMapper->method('findOneFor')->willReturn($this->makeReceipt(key: 'ak-1', userId: 'alice', version: 1));
		$receipts = $this->createMock(AcknowledgementReceiptStore::class);
		$receipts->expects($this->never())->method('recordNew');
		$service = new AcknowledgementService(
			ackMapper: $this->ackMapper,
			placementMapper: $this->placementMapper,
			dashboardMapper: $this->dashboardMapper,
			groupManager: $this->groupManager,
			activityPublisher: $this->activityPublisher,
			shareMapper: $this->shareMapper,
			adminTemplateService: $this->adminTemplateService,
			registerCopy: new AcknowledgementRegisterCopy(requests: $this->createMock(AcknowledgementRequestStore::class), receipts: $receipts),
		);

		$service->acknowledge(announcementKey: 'ak-1', userId: 'alice', contentVersion: 1);
	}

	/**
	 * REQ-ACK-003: a repeated acknowledgement is idempotent — no second
	 * insert, no second activity event, original timestamp preserved.
	 *
	 * @return void
	 */
	public function testRepeatedAcknowledgeIsIdempotent(): void {
		$existing = $this->makeReceipt(key: 'ak-1', userId: 'alice', version: 1, at: '2026-07-01 08:00:00');
		$this->ackMapper->method('findOneFor')->willReturn($existing);
		$this->ackMapper->expects($this->never())->method('record');
		$this->activityPublisher->expects($this->never())->method('publish');

		$receipt = $this->service->acknowledge(
			announcementKey: 'ak-1',
			userId: 'alice',
			contentVersion: 1
		);

		$this->assertSame(
			expected: '2026-07-01 08:00:00',
			actual: $receipt->getAcknowledgedAtFormatted()
		);
	}

	/**
	 * REQ-ACK-003: a race that hits the unique index is swallowed — the
	 * winning row is returned and no duplicate activity is emitted.
	 *
	 * @return void
	 */
	public function testAcknowledgeRaceReturnsWinnerWithoutActivity(): void {
		$winner = $this->makeReceipt(key: 'ak-1', userId: 'alice', version: 1);
		// First lookup: none; after the failed insert: the winner.
		$this->ackMapper->method('findOneFor')
			->willReturnOnConsecutiveCalls(null, $winner);

		$dbException = $this->createMock(DbException::class);
		$dbException->method('getReason')
			->willReturn(DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION);
		$this->ackMapper->method('record')->willThrowException($dbException);

		$this->activityPublisher->expects($this->never())->method('publish');

		$receipt = $this->service->acknowledge(
			announcementKey: 'ak-1',
			userId: 'alice',
			contentVersion: 1
		);

		$this->assertSame(expected: 'alice', actual: $receipt->getUserId());
	}

	/**
	 * The announcement keys getPending lists for alice when her own dashboard
	 * 5 carries the placement and the receipt read answers $receipts, in turn.
	 *
	 * @param WidgetPlacement           $placement The placement on dashboard 5.
	 * @param list<list<Acknowledgement>> $receipts  Per getPending call, alice's receipts.
	 *
	 * @return list<list<string>> Per call, the pending announcement keys.
	 */
	private function pendingKeysOfOwnPlacement(WidgetPlacement $placement, array $receipts): array {
		$this->dashboards(specs: [5 => [Dashboard::TYPE_USER, 'alice', []]]);
		$this->dashboardMapper->method('findByUserId')->with('alice')->willReturn([$this->dashboardMapper->find(id: 5)]);
		$this->acknowledgeablePlacements(byDashboard: [5 => [$placement]]);
		$this->placementMapper->method('findByAnnouncementKey')->willReturn([$placement]);
		$this->ackMapper->method('findByUserForAnnouncement')->willReturnOnConsecutiveCalls(...$receipts);

		$keys = [];
		foreach ($receipts as $ignored) {
			$keys[] = array_column($this->service->getPending(userId: 'alice')['items'], 'announcementKey');
		}

		return $keys;
	}

	/**
	 * REQ-ACK-005: with reacknowledgeOnChange = 1, an item is outstanding
	 * unless the user holds a receipt for the CURRENT version.
	 *
	 * @return void
	 */
	public function testPendingReackOnChangeChecksCurrentVersion(): void {
		$placement = $this->makePlacement(key: 'ak-1', dashboardId: 5, version: 2, reack: 1);

		// Only a receipt at version 1 → outstanding; one at version 2 → not.
		$this->assertSame(
			expected: [['ak-1'], []],
			actual: $this->pendingKeysOfOwnPlacement(
				placement: $placement,
				receipts: [
					[$this->makeReceipt(key: 'ak-1', userId: 'alice', version: 1)],
					[$this->makeReceipt(key: 'ak-1', userId: 'alice', version: 2)],
				]
			)
		);
	}

	/**
	 * REQ-ACK-005: with reacknowledgeOnChange = 0, ANY prior receipt for the
	 * announcement satisfies the requirement even after a version bump; no
	 * receipt at all leaves it outstanding.
	 *
	 * @return void
	 */
	public function testPendingNoReackAnyReceiptSatisfies(): void {
		$placement = $this->makePlacement(key: 'ak-1', dashboardId: 5, version: 2, reack: 0);

		$this->assertSame(
			expected: [[], ['ak-1']],
			actual: $this->pendingKeysOfOwnPlacement(
				placement: $placement,
				receipts: [[$this->makeReceipt(key: 'ak-1', userId: 'alice', version: 1)], []]
			)
		);
	}

	/**
	 * REQ-ACK-002: a placement with requiresAcknowledgement = 0 is never
	 * outstanding (no regression to non-acknowledgement placements).
	 *
	 * @return void
	 */
	public function testPendingSkipsAPlacementWithTheRequirementOff(): void {
		$placement = $this->makePlacement(key: 'ak-1', dashboardId: 5);
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$placement->setRequiresAcknowledgement(0);
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters

		$this->assertSame(expected: [[]], actual: $this->pendingKeysOfOwnPlacement(placement: $placement, receipts: [[]]));
	}

	/**
	 * REQ-ACK-004: the report separates acknowledged from pending against
	 * the live group audience resolved via IGroupManager.
	 *
	 * @return void
	 */
	public function testReportSeparatesAcknowledgedFromPending(): void {
		// Template dashboard (id 1) routing to group "sociaal-domein".
		$template = new Dashboard();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$template->setId(1);
		$template->setUuid('tmpl-uuid');
		$template->setName('HR 2026');
		$template->setType(Dashboard::TYPE_ADMIN_TEMPLATE);
		$template->setTargetGroups(json_encode(['sociaal-domein']));
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters

		$blueprint = $this->makePlacement(key: 'ak-1', dashboardId: 1, version: 1);

		$this->placementMapper->method('findByAnnouncementKey')
			->with('ak-1')->willReturn([$blueprint]);
		$this->dashboardMapper->method('find')->with(1)->willReturn($template);

		// Live audience {alice, bob, carol}.
		$group = $this->createMock(IGroup::class);
		$group->method('getUsers')->willReturn([
			$this->makeUser(uid: 'alice'),
			$this->makeUser(uid: 'bob'),
			$this->makeUser(uid: 'carol'),
		]);
		$this->groupManager->method('get')->with('sociaal-domein')->willReturn($group);

		// Alice and carol acknowledged version 1.
		$this->ackMapper->method('findByAnnouncement')
			->with('ak-1', 1)
			->willReturn([
				$this->makeReceipt(key: 'ak-1', userId: 'alice', version: 1),
				$this->makeReceipt(key: 'ak-1', userId: 'carol', version: 1),
			]);

		$report = $this->service->report(announcementKey: 'ak-1');

		$this->assertSame(expected: 2, actual: $report['acknowledgedCount']);
		$this->assertSame(expected: 1, actual: $report['pendingCount']);
		$this->assertSame(expected: ['bob'], actual: $report['pending']);
		$this->assertCount(expectedCount: 3, haystack: $report['rows']);
	}

	/**
	 * The report keeps the audience it resolved in the register, and a failing save does not stop the report.
	 *
	 * @return void
	 */
	public function testReportKeepsTheResolvedAudienceInTheRegister(): void {
		$template = new Dashboard();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$template->setId(1);
		$template->setUuid('tmpl-uuid');
		$template->setName('HR 2026');
		$template->setType(Dashboard::TYPE_ADMIN_TEMPLATE);
		$template->setTargetGroups(json_encode(['sociaal-domein']));
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters

		$this->placementMapper->method('findByAnnouncementKey')
			->with('ak-1')->willReturn([$this->makePlacement(key: 'ak-1', dashboardId: 1, version: 2)]);
		$this->dashboardMapper->method('find')->with(1)->willReturn($template);
		$group = $this->createMock(IGroup::class);
		$group->method('getUsers')->willReturn([$this->makeUser(uid: 'bob'), $this->makeUser(uid: 'alice')]);
		$this->groupManager->method('get')->with('sociaal-domein')->willReturn($group);
		$this->ackMapper->method('findByAnnouncement')->with('ak-1', 2)->willReturn([]);

		$saved = [];
		$store = $this->createMock(AcknowledgementRequestStore::class);
		$store->expects($this->once())->method('save')->willReturnCallback(
			function (string $uuid, array $object) use (&$saved): void {
				$saved = [$uuid, $object];
				throw new \RuntimeException('register unavailable');
			}
		);
		$service = new AcknowledgementService(
			ackMapper: $this->ackMapper,
			placementMapper: $this->placementMapper,
			dashboardMapper: $this->dashboardMapper,
			groupManager: $this->groupManager,
			activityPublisher: $this->activityPublisher,
			shareMapper: $this->shareMapper,
			adminTemplateService: $this->adminTemplateService,
			registerCopy: new AcknowledgementRegisterCopy(requests: $store, receipts: $this->createMock(AcknowledgementReceiptStore::class)),
		);

		$report = $service->report(announcementKey: 'ak-1');

		$this->assertSame(expected: 2, actual: $report['pendingCount']);
		$this->assertSame(expected: ['alice', 'bob'], actual: $saved[1]['audience']);
		$this->assertSame(expected: 2, actual: $saved[1]['contentVersion']);
		$this->assertSame(expected: 'ak-1', actual: $saved[1]['announcementKey']);
		$this->assertSame(
			expected: AcknowledgementRequestStore::requestOf(new AcknowledgementRequestDraft('ak-1', 2, [], null), 'x')['uuid'],
			actual: $saved[0]
		);
	}

	/**
	 * REQ-ACK-004: report throws for an unknown announcement key.
	 *
	 * @return void
	 */
	public function testReportThrowsForUnknownAnnouncement(): void {
		$this->placementMapper->method('findByAnnouncementKey')->willReturn([]);

		$this->expectException(exception: DoesNotExistException::class);
		$this->service->report(announcementKey: 'nope');
	}

	/**
	 * REQ-ACK-008: the widgets that ask for confirmation, one row per key
	 * from the template's placement, with the report's counts; a key whose
	 * placements are gone by the time of the report is left out.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/dashboard-acknowledgements/spec.md#requirement-an-editor-can-see-who-has-confirmed-req-ack-008
	 */
	public function testListAcknowledgedHasOneRowPerKey(): void {
		$template = new Dashboard();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$template->setId(1);
		$template->setName('Intranet Zuiddrecht');
		$template->setType(Dashboard::TYPE_ADMIN_TEMPLATE);
		$template->setTargetGroups(json_encode(['team']));
		$blueprint = $this->makePlacement(key: 'ak-1', dashboardId: 1);
		$blueprint->setCustomTitle('New expense rules');
		$copy = $this->makePlacement(key: 'ak-1', dashboardId: 2);
		$copy->setCustomTitle('Copy');
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$gone = $this->makePlacement(key: 'ak-gone', dashboardId: 9);

		$this->placementMapper->method('findAcknowledged')->with('keyed')->willReturn([$copy, $blueprint, $gone]);
		$this->placementMapper->method('findByAnnouncementKey')->willReturnMap(
			[
				['ak-1', [$blueprint, $copy]],
				['ak-gone', []],
			]
		);
		$this->dashboardMapper->method('find')->willReturnCallback(
			static function (int $id) use ($template): Dashboard {
				if ($id !== 1) {
					throw new DoesNotExistException('gone');
				}

				return $template;
			}
		);
		$group = $this->createMock(IGroup::class);
		$group->method('getUsers')->willReturn([$this->makeUser(uid: 'alice'), $this->makeUser(uid: 'bob')]);
		$this->groupManager->method('get')->willReturn($group);
		$this->ackMapper->method('findByAnnouncement')->willReturn([$this->makeReceipt(key: 'ak-1', userId: 'alice', version: 1)]);

		$rows = $this->service->listAcknowledged();

		$this->assertCount(expectedCount: 1, haystack: $rows);
		$this->assertSame(expected: 'ak-1', actual: $rows[0]['announcementKey']);
		$this->assertSame(expected: 'New expense rules', actual: $rows[0]['title']);
		$this->assertSame(expected: 'Intranet Zuiddrecht', actual: $rows[0]['dashboard']);
		$this->assertSame(expected: 1, actual: $rows[0]['acknowledgedCount']);
	}

	/**
	 * Route announcement ak-1 through a template that targets one group of
	 * the given members.
	 *
	 * @param array<int, string> $members The group members.
	 *
	 * @return void
	 */
	private function routeToGroup(array $members): void {
		$template = new Dashboard();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$template->setId(1);
		$template->setType(Dashboard::TYPE_ADMIN_TEMPLATE);
		$template->setTargetGroups(json_encode(['sociaal-domein']));
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$this->placementMapper->method('findByAnnouncementKey')->willReturnMap([
			['ak-1', [$this->makePlacement(key: 'ak-1', dashboardId: 1)]],
			['nope', []],
		]);
		$this->dashboardMapper->method('find')->with(1)->willReturn($template);
		$group = $this->createMock(IGroup::class);
		$group->method('getUsers')->willReturn(array_map(fn (string $uid): IUser => $this->makeUser(uid: $uid), $members));
		$this->groupManager->method('get')->with('sociaal-domein')->willReturn($group);
	}

	/**
	 * REQ-ACK-003: only a member of the announcement's live audience is in
	 * its audience; an unknown announcement has nobody in it.
	 *
	 * @return void
	 */
	public function testIsInAudienceFollowsTheGroupRouting(): void {
		$this->routeToGroup(members: ['alice', 'carol']);

		$this->assertTrue(condition: $this->service->isAllowedToAcknowledge(announcementKey: 'ak-1', userId: 'alice'));
		$this->assertTrue(condition: $this->service->isAllowedToAcknowledge(announcementKey: 'ak-1', userId: 'carol'));
		$this->assertFalse(condition: $this->service->isAllowedToAcknowledge(announcementKey: 'ak-1', userId: 'mallory'));
		$this->assertFalse(condition: $this->service->isAllowedToAcknowledge(announcementKey: 'ak-1', userId: ''));
		$this->assertFalse(condition: $this->service->isAllowedToAcknowledge(announcementKey: 'nope', userId: 'alice'));
	}

	/**
	 * REQ-ACK-003: without group routing the audience is the recipients that
	 * hold a copy of the announcement.
	 *
	 * @return void
	 */
	public function testIsInAudienceFallsBackToTheRecipients(): void {
		$template = new Dashboard();
		$copy = new Dashboard();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$template->setId(1);
		$template->setType(Dashboard::TYPE_ADMIN_TEMPLATE);
		$copy->setId(2);
		$copy->setType(Dashboard::TYPE_USER);
		$copy->setUserId('bob');
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$this->placementMapper->method('findByAnnouncementKey')->willReturn([
			$this->makePlacement(key: 'ak-2', dashboardId: 1),
			$this->makePlacement(key: 'ak-2', dashboardId: 2),
		]);
		$this->dashboardMapper->method('find')->willReturnMap([[1, $template], [2, $copy]]);

		$this->assertTrue(condition: $this->service->isAllowedToAcknowledge(announcementKey: 'ak-2', userId: 'bob'));
		$this->assertFalse(condition: $this->service->isAllowedToAcknowledge(announcementKey: 'ak-2', userId: 'alice'));
	}

	/**
	 * A numeric user id is matched as the same string, and never loosely:
	 * "1e1" is not user "10".
	 *
	 * @return void
	 */
	public function testIsInAudienceMatchesNumericUserIdsExactly(): void {
		$this->routeToGroup(members: ['10']);

		$this->assertTrue(condition: $this->service->isAllowedToAcknowledge(announcementKey: 'ak-1', userId: '10'));
		$this->assertFalse(condition: $this->service->isAllowedToAcknowledge(announcementKey: 'ak-1', userId: '1e1'));
	}

	/**
	 * Give alice one user dashboard holding ak-in (routed to a group she is
	 * in) and ak-out (routed to a group she has left), neither acknowledged.
	 *
	 * @return void
	 */
	private function giveAliceTwoAnnouncements(): void {
		$own = new Dashboard();
		$inTemplate = new Dashboard();
		$outTemplate = new Dashboard();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$own->setId(2);
		$own->setUuid('d-2');
		$own->setType(Dashboard::TYPE_USER);
		$own->setUserId('alice');
		$inTemplate->setId(1);
		$inTemplate->setType(Dashboard::TYPE_ADMIN_TEMPLATE);
		$inTemplate->setTargetGroups(json_encode(['g-in']));
		$outTemplate->setId(3);
		$outTemplate->setType(Dashboard::TYPE_ADMIN_TEMPLATE);
		$outTemplate->setTargetGroups(json_encode(['g-out']));
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$inCopy = $this->makePlacement(key: 'ak-in', dashboardId: 2, version: 4);
		$outCopy = $this->makePlacement(key: 'ak-out', dashboardId: 2);
		$this->dashboardMapper->method('findByUserId')->with('alice')->willReturn([$own]);
		$this->placementMapper->method('findByDashboardId')->with(2)->willReturn([$inCopy, $outCopy]);
		$this->acknowledgeablePlacements(byDashboard: [2 => [$inCopy, $outCopy]]);
		$this->placementMapper->method('findByAnnouncementKey')->willReturnMap([
			['ak-in', [$this->makePlacement(key: 'ak-in', dashboardId: 1, version: 4), $inCopy]],
			['ak-out', [$this->makePlacement(key: 'ak-out', dashboardId: 3), $outCopy]],
		]);
		$this->dashboardMapper->method('find')->willReturnMap([[1, $inTemplate], [2, $own], [3, $outTemplate]]);
		$this->ackMapper->method('findByUserForAnnouncement')->willReturn([]);
		$member = $this->createMock(IGroup::class);
		$member->method('getUsers')->willReturn([$this->makeUser(uid: 'alice')]);
		$left = $this->createMock(IGroup::class);
		$left->method('getUsers')->willReturn([$this->makeUser(uid: 'bob')]);
		$this->groupManager->method('get')->willReturnMap([['g-in', $member], ['g-out', $left]]);
	}

	/**
	 * REQ-ACK-002: a copy of an announcement the user is no longer addressed
	 * by is not pending, since it can never be acknowledged.
	 *
	 * @return void
	 */
	public function testPendingListsOnlyAnnouncementsStillAddressedToTheUser(): void {
		$this->giveAliceTwoAnnouncements();

		$this->assertSame(
			expected: [
				'count' => 1,
				'items' => [
					[
						'placementId' => 20,
						'dashboardUuid' => 'd-2',
						'announcementKey' => 'ak-in',
						'prompt' => null,
						'deadline' => null,
						'contentVersion' => 4,
					],
				],
			],
			actual: $this->service->getPending(userId: 'alice')
		);
	}

	/**
	 * The current content version is the blueprint's, not a copy's; an
	 * unknown announcement has none.
	 *
	 * @return void
	 */
	public function testCurrentContentVersionIsTheBlueprintVersion(): void {
		$template = new Dashboard();
		$copy = new Dashboard();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$template->setId(1);
		$template->setType(Dashboard::TYPE_ADMIN_TEMPLATE);
		$copy->setId(2);
		$copy->setType(Dashboard::TYPE_USER);
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$this->placementMapper->method('findByAnnouncementKey')->willReturnMap([
			['ak-1', [$this->makePlacement(key: 'ak-1', dashboardId: 2, version: 2), $this->makePlacement(key: 'ak-1', dashboardId: 1, version: 3)]],
			['nope', []],
		]);
		$this->dashboardMapper->method('find')->willReturnMap([[1, $template], [2, $copy]]);

		$this->assertSame(expected: 3, actual: $this->service->currentContentVersion(announcementKey: 'ak-1', userId: 'alice'));
		$this->assertNull(actual: $this->service->currentContentVersion(announcementKey: 'nope', userId: 'alice'));
	}

	/**
	 * Build dashboards (id => [type, owner, target groups]) for the find() stub.
	 *
	 * @param array<int, array{0: string, 1: string|null, 2: array<int, string>}> $specs The dashboards.
	 *
	 * @return void
	 */
	private function dashboards(array $specs): void {
		$map = [];
		foreach ($specs as $id => [$type, $owner, $groups]) {
			$dashboard = new Dashboard();
			// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$dashboard->setId($id);
			$dashboard->setUuid('d-' . $id);
			$dashboard->setType($type);
			$dashboard->setUserId($owner);
			$dashboard->setTargetGroups(json_encode($groups));
			// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$map[$id] = $dashboard;
		}

		$this->dashboardMapper->method('find')->willReturnCallback(static function (int $id) use ($map): Dashboard {
			if (isset($map[$id]) === false) {
				throw new DoesNotExistException(msg: 'none');
			}

			return $map[$id];
		});
	}

	/**
	 * REQ-ACK-002: every announcement still addressed to the user is
	 * pending, also after one that is not, and an acknowledged one is not.
	 *
	 * @return void
	 */
	public function testPendingListsEveryAddressedAnnouncement(): void {
		$this->dashboards(specs: [
			1 => [Dashboard::TYPE_ADMIN_TEMPLATE, 'tom', ['g-left']],
			2 => [Dashboard::TYPE_USER, 'alice', []],
			3 => [Dashboard::TYPE_ADMIN_TEMPLATE, 'tom', ['g-in']],
			4 => [Dashboard::TYPE_ADMIN_TEMPLATE, 'tom', ['g-other']],
			5 => [Dashboard::TYPE_ADMIN_TEMPLATE, 'tom', ['g-in']],
		]);
		$own = new Dashboard();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$own->setId(2);
		$own->setUuid('d-2');
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$copies = [];
		foreach (['ak-out' => 1, 'ak-a' => 3, 'ak-b' => 4, 'ak-done' => 5] as $key => $templateId) {
			$copies[$key] = [$this->makePlacement(key: $key, dashboardId: $templateId), $this->makePlacement(key: $key, dashboardId: 2)];
		}

		$this->dashboardMapper->method('findByUserId')->with('alice')->willReturn([$own]);
		$ownCopies = array_map(static fn (array $pair): WidgetPlacement => $pair[1], array_values($copies));
		$this->placementMapper->method('findByDashboardId')->with(2)->willReturn($ownCopies);
		$this->acknowledgeablePlacements(byDashboard: [2 => $ownCopies]);
		$this->placementMapper->method('findByAnnouncementKey')->willReturnCallback(static fn (string $key): array => $copies[$key] ?? []);
		$done = [$this->makeReceipt(key: 'ak-done', userId: 'alice', version: 1)];
		$this->ackMapper->method('findByUserForAnnouncement')->willReturnMap([
			['ak-out', 'alice', []],
			['ak-a', 'alice', []],
			['ak-b', 'alice', []],
			['ak-done', 'alice', $done],
		]);
		$groups = [];
		foreach (['g-left' => 'bob', 'g-in' => 'alice', 'g-other' => 'alice'] as $gid => $member) {
			$group = $this->createMock(IGroup::class);
			$group->method('getUsers')->willReturn([$this->makeUser(uid: $member)]);
			$groups[] = [$gid, $group];
		}

		$this->groupManager->method('get')->willReturnMap($groups);

		$pending = $this->service->getPending(userId: 'alice');

		$this->assertSame(expected: ['ak-a', 'ak-b'], actual: array_column($pending['items'], 'announcementKey'));
		$this->assertSame(expected: 2, actual: $pending['count']);
	}

	/**
	 * REQ-ACK-005: without a template the current version is the one on the
	 * user's own copy; with a template it is the template's.
	 *
	 * @return void
	 */
	public function testCurrentContentVersionWithoutATemplateIsTheUsersCopy(): void {
		$this->dashboards(specs: [
			1 => [Dashboard::TYPE_ADMIN_TEMPLATE, 'tom', []],
			2 => [Dashboard::TYPE_USER, 'bob', []],
			3 => [Dashboard::TYPE_USER, 'alice', []],
		]);
		$this->placementMapper->method('findByAnnouncementKey')->willReturnMap([
			[
				'orphaned',
				[$this->makePlacement(key: 'orphaned', dashboardId: 2, version: 1), $this->makePlacement(key: 'orphaned', dashboardId: 3, version: 2)],
			],
			[
				'templated',
				[$this->makePlacement(key: 'templated', dashboardId: 3, version: 5), $this->makePlacement(key: 'templated', dashboardId: 1, version: 4)],
			],
		]);

		$this->assertSame(expected: 2, actual: $this->service->currentContentVersion(announcementKey: 'orphaned', userId: 'alice'));
		$this->assertSame(expected: 1, actual: $this->service->currentContentVersion(announcementKey: 'orphaned', userId: 'bob'));
		$this->assertSame(expected: 1, actual: $this->service->currentContentVersion(announcementKey: 'orphaned', userId: 'carol'));
		$this->assertSame(expected: 4, actual: $this->service->currentContentVersion(announcementKey: 'templated', userId: 'alice'));
	}

	/**
	 * REQ-ACK-004: the owner is the template's owner even when a copy comes
	 * first; without a template it is the first placement's owner.
	 *
	 * @return void
	 */
	public function testResolveOwnerUserIdIsTheTemplateOwner(): void {
		$this->dashboards(specs: [
			1 => [Dashboard::TYPE_ADMIN_TEMPLATE, 'tom', []],
			2 => [Dashboard::TYPE_USER, 'bob', []],
			3 => [Dashboard::TYPE_USER, '', []],
		]);
		$this->placementMapper->method('findByAnnouncementKey')->willReturnMap([
			['templated', [$this->makePlacement(key: 'templated', dashboardId: 2), $this->makePlacement(key: 'templated', dashboardId: 1)]],
			['personal', [$this->makePlacement(key: 'personal', dashboardId: 2)]],
			['ownerless', [$this->makePlacement(key: 'ownerless', dashboardId: 3)]],
			['gone', [$this->makePlacement(key: 'gone', dashboardId: 9)]],
			['nope', []],
		]);

		$this->assertSame(expected: 'tom', actual: $this->service->resolveOwnerUserId(announcementKey: 'templated'));
		$this->assertSame(expected: 'bob', actual: $this->service->resolveOwnerUserId(announcementKey: 'personal'));
		$this->assertNull(actual: $this->service->resolveOwnerUserId(announcementKey: 'ownerless'));
		$this->assertNull(actual: $this->service->resolveOwnerUserId(announcementKey: 'gone'));
		$this->assertNull(actual: $this->service->resolveOwnerUserId(announcementKey: 'nope'));
	}

	/**
	 * REQ-ACK-006: the activity line names the acknowledged version.
	 *
	 * @return void
	 */
	public function testActivityNamesTheAcknowledgedVersion(): void {
		$this->ackMapper->method('findOneFor')->willReturn(null);
		$this->ackMapper->method('record')->willReturn($this->makeReceipt(key: 'ak-1', userId: 'alice', version: 2));
		$this->placementMapper->method('findByAnnouncementKey')->willReturn([]);
		$this->activityPublisher->expects($this->once())->method('publish')->with(
			$this->callback(callback: static fn (ActivityRow $row): bool => $row->extraParams === ['self' => true, 'version' => 2]),
			'alice'
		);

		$this->service->acknowledge(announcementKey: 'ak-1', userId: 'alice', contentVersion: 2);
	}

	/**
	 * The full report: audience order, receipts, rows and counts.
	 *
	 * @return void
	 */
	public function testReportListsEveryRecipientInAudienceOrder(): void {
		// Template dashboard (id 1) routing to group "sociaal-domein".
		$template = new Dashboard();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$template->setId(1);
		$template->setUuid('tmpl-uuid');
		$template->setName('HR 2026');
		$template->setType(Dashboard::TYPE_ADMIN_TEMPLATE);
		$template->setTargetGroups(json_encode(['sociaal-domein']));
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters

		$blueprint = $this->makePlacement(key: 'ak-1', dashboardId: 1, version: 1);

		$this->placementMapper->method('findByAnnouncementKey')
			->with('ak-1')->willReturn([$blueprint]);
		$this->dashboardMapper->method('find')->with(1)->willReturn($template);

		// Live audience {alice, bob, carol}.
		$group = $this->createMock(IGroup::class);
		$group->method('getUsers')->willReturn([
			$this->makeUser(uid: 'alice'),
			$this->makeUser(uid: 'bob'),
			$this->makeUser(uid: 'carol'),
		]);
		$this->groupManager->method('get')->with('sociaal-domein')->willReturn($group);

		// Alice and carol acknowledged version 1.
		$this->ackMapper->method('findByAnnouncement')
			->with('ak-1', 1)
			->willReturn([
				$this->makeReceipt(key: 'ak-1', userId: 'alice', version: 1),
				$this->makeReceipt(key: 'ak-1', userId: 'carol', version: 1),
			]);

		$report = $this->service->report(announcementKey: 'ak-1');

		$fixture = __DIR__.'/fixtures/acknowledgement-report.json';
		$actual  = json_decode((string) json_encode($report), true);
		if (getenv('LAUNCHPAD_RECORD_GOLDEN') === '1') {
			file_put_contents($fixture, json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
		}

		$this->assertSame(json_decode((string) file_get_contents($fixture), true), $actual);
	}//end testReportListsEveryRecipientInAudienceOrder()

	/**
	 * Build a share of a dashboard.
	 *
	 * @param int    $dashboardId The shared dashboard.
	 * @param string $type        The share type.
	 * @param string $with        The recipient user or group.
	 *
	 * @return DashboardShare The share.
	 */
	private function makeShare(int $dashboardId, string $type, string $with): DashboardShare {
		$share = new DashboardShare();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$share->setDashboardId($dashboardId);
		$share->setShareType($type);
		$share->setShareWith($with);
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		return $share;
	}

	/**
	 * Tom's personal dashboard 2 holds ak-s and is shared with pieter and
	 * with group g-team (gina); alice's fork 4 holds a version-1 copy.
	 *
	 * @return void
	 */
	private function shareTomsAnnouncement(): void {
		$this->dashboards(specs: [
			2 => [Dashboard::TYPE_USER, 'tom', []],
			4 => [Dashboard::TYPE_USER, 'alice', []],
		]);
		$original = $this->makePlacement(key: 'ak-s', dashboardId: 2, version: 3);
		$this->placementMapper->method('findByAnnouncementKey')->willReturnMap([
			['ak-s', [$this->makePlacement(key: 'ak-s', dashboardId: 4), $original]],
		]);
		$onFour = $this->makePlacement(key: 'ak-s', dashboardId: 4);
		$this->placementMapper->method('findByDashboardId')->willReturnMap([
			[2, [$original]],
			[4, [$onFour]],
		]);
		$this->acknowledgeablePlacements(byDashboard: [2 => [$original], 4 => [$onFour]]);
		$toPieter = $this->makeShare(dashboardId: 2, type: DashboardShare::SHARE_TYPE_USER, with: 'pieter');
		$toTeam = $this->makeShare(dashboardId: 2, type: DashboardShare::SHARE_TYPE_GROUP, with: 'g-team');
		$this->shareMapper->method('findByDashboardId')->willReturnMap([
			[2, [$toPieter, $toTeam]],
			[4, []],
		]);
		$this->shareMapper->method('findForRecipient')->willReturnMap([
			['pieter', [], [$toPieter]],
		]);
		$this->adminTemplateService->method('getUserGroupIdsFor')->willReturn([]);
		$team = $this->createMock(IGroup::class);
		$team->method('getUsers')->willReturn([$this->makeUser(uid: 'gina')]);
		$this->groupManager->method('get')->willReturnMap([['g-team', $team]]);
		$this->ackMapper->method('findByUserForAnnouncement')->willReturn([]);
	}

	/**
	 * REQ-ACK-003: the recipients of a share of a personal dashboard holding
	 * the announcement, users and group members alike, are in its audience.
	 *
	 * @return void
	 */
	public function testShareRecipientsOfAPersonalDashboardAreInTheAudience(): void {
		$this->shareTomsAnnouncement();

		foreach (['tom', 'alice', 'pieter', 'gina'] as $member) {
			$this->assertTrue(condition: $this->service->isAllowedToAcknowledge(announcementKey: 'ak-s', userId: $member), message: $member);
		}

		$this->assertFalse(condition: $this->service->isAllowedToAcknowledge(announcementKey: 'ak-s', userId: 'mallory'));
	}

	/**
	 * REQ-ACK-003: an announcement on a personal dashboard shared with the
	 * user is pending for them, once, at the version of the shared copy.
	 *
	 * @return void
	 */
	public function testPendingListsAnAnnouncementOnADashboardSharedWithTheUser(): void {
		$this->shareTomsAnnouncement();
		$this->dashboardMapper->method('findByUserId')->willReturn([]);

		$pending = $this->service->getPending(userId: 'pieter');

		$this->assertSame(expected: 1, actual: $pending['count']);
		$this->assertSame(expected: 20, actual: $pending['items'][0]['placementId']);
		$this->assertSame(expected: 'd-2', actual: $pending['items'][0]['dashboardUuid']);
		$this->assertSame(expected: 3, actual: $this->service->currentContentVersion(announcementKey: 'ak-s', userId: 'pieter'));
	}

	/**
	 * REQ-ACK-002: a user who holds a copy and also sees the shared original
	 * is asked once for the announcement, on their own copy.
	 *
	 * @return void
	 */
	public function testPendingListsAnAnnouncementOnceAcrossOwnAndSharedDashboards(): void {
		$this->shareTomsAnnouncement();
		$fork = new Dashboard();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$fork->setId(4);
		$fork->setUuid('d-4');
		$fork->setType(Dashboard::TYPE_USER);
		$fork->setUserId('pieter');
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$this->dashboardMapper->method('findByUserId')->willReturn([$fork]);

		$pending = $this->service->getPending(userId: 'pieter');

		$this->assertSame(expected: 1, actual: $pending['count']);
		$this->assertSame(expected: 'd-4', actual: $pending['items'][0]['dashboardUuid']);
	}

	/**
	 * The intranet: group dashboard 7 of group medewerkers (pieter, anna)
	 * holds ak-g, as the demo seed's Woo announcement on LpIntranet.
	 *
	 * @return Dashboard The group dashboard.
	 */
	private function intranetAnnouncement(): Dashboard {
		$intranet = new Dashboard();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$intranet->setId(7);
		$intranet->setUuid('d-7');
		$intranet->setType(Dashboard::TYPE_GROUP_SHARED);
		$intranet->setGroupId('medewerkers');
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$this->dashboardMapper->method('find')->willReturnCallback(static function (int $id) use ($intranet): Dashboard {
			if ($id !== 7) {
				throw new DoesNotExistException(msg: 'none');
			}

			return $intranet;
		});
		$placement = $this->makePlacement(key: 'ak-g', dashboardId: 7);
		$this->placementMapper->method('findByAnnouncementKey')->willReturnMap([['ak-g', [$placement]]]);
		$this->acknowledgeablePlacements(byDashboard: [7 => [$placement]]);
		$staff = $this->createMock(IGroup::class);
		$staff->method('getUsers')->willReturn([$this->makeUser(uid: 'pieter'), $this->makeUser(uid: 'anna')]);
		$this->groupManager->method('get')->willReturnMap([['medewerkers', $staff]]);
		$this->shareMapper->method('findByDashboardId')->willReturn([]);
		$this->shareMapper->method('findForRecipient')->willReturn([]);
		$this->ackMapper->method('findByUserForAnnouncement')->willReturn([]);

		return $intranet;
	}

	/**
	 * REQ-ACK-003: the members of the group a group dashboard belongs to
	 * are the audience of an announcement on it; nobody else is.
	 *
	 * @return void
	 */
	public function testMembersOfAGroupDashboardAreInTheAudience(): void {
		$this->intranetAnnouncement();

		$this->assertTrue(condition: $this->service->isAllowedToAcknowledge(announcementKey: 'ak-g', userId: 'pieter'));
		$this->assertTrue(condition: $this->service->isAllowedToAcknowledge(announcementKey: 'ak-g', userId: 'anna'));
		$this->assertFalse(condition: $this->service->isAllowedToAcknowledge(announcementKey: 'ak-g', userId: 'mallory'));
	}

	/**
	 * REQ-ACK-003: the read-receipt report of an announcement on a group
	 * dashboard lists the members of its group, the one who confirmed as
	 * acknowledged and the other as pending, by name, and nobody outside the group.
	 *
	 * @return void
	 */
	public function testTheReportOfAGroupDashboardAnnouncementListsItsMembers(): void {
		$this->intranetAnnouncement();
		$this->ackMapper->method('findByAnnouncement')
			->with('ak-g', 1)
			->willReturn([$this->makeReceipt(key: 'ak-g', userId: 'pieter', version: 1)]);

		$report = $this->service->report(announcementKey: 'ak-g');

		$this->assertSame(expected: ['pieter'], actual: array_column($report['acknowledged'], 'userId'));
		$this->assertSame(expected: ['anna'], actual: $report['pending']);
		$this->assertSame(
			expected: [['anna', 'pending'], ['pieter', 'acknowledged']],
			actual: array_map(static fn (array $row): array => [$row['userId'], $row['status']], $report['rows'])
		);
	}

	/**
	 * REQ-ACK-002: an announcement on a group dashboard of the user's group
	 * is pending for a member who has not confirmed it.
	 *
	 * @return void
	 */
	public function testPendingListsAnAnnouncementOnAGroupDashboardOfTheUser(): void {
		$intranet = $this->intranetAnnouncement();
		$this->dashboardMapper->method('findByUserId')->willReturn([]);
		$this->adminTemplateService->method('getUserGroupIdsFor')->willReturnMap([['pieter', ['medewerkers']], ['mallory', []]]);
		$this->dashboardMapper->method('findVisibleToUser')->willReturn([['dashboard' => $intranet, 'source' => 'group']]);

		$pending = $this->service->getPending(userId: 'pieter');

		$this->assertSame(expected: 1, actual: $pending['count']);
		$this->assertSame(expected: 'd-7', actual: $pending['items'][0]['dashboardUuid']);
		$this->assertSame(expected: 0, actual: $this->service->getPending(userId: 'mallory')['count']);
	}

	/**
	 * The dashboard for every user (the default sentinel) adds no audience.
	 *
	 * @return void
	 */
	public function testTheDashboardForEveryUserAddsNoAudience(): void {
		$this->intranetAnnouncement()->setGroupId(Dashboard::DEFAULT_GROUP_ID);

		$this->assertFalse(condition: $this->service->isAllowedToAcknowledge(announcementKey: 'ak-g', userId: 'pieter'));
	}

	/**
	 * The mapper's read of the acknowledgeable placements of a set of
	 * dashboards, over the given placements per dashboard: those that require
	 * an acknowledgement and name their announcement, for the asked ids only.
	 *
	 * @param array<int, list<WidgetPlacement>> $byDashboard Placements per dashboard id.
	 *
	 * @return void
	 */
	private function acknowledgeablePlacements(array $byDashboard): void {
		$this->placementMapper->method('findAcknowledgeableByDashboardIds')->willReturnCallback(
			static function (array $dashboardIds) use ($byDashboard): array {
				$found = [];
				foreach ($dashboardIds as $id) {
					foreach (($byDashboard[$id] ?? []) as $placement) {
						if ($placement->getRequiresAcknowledgement() === 1 && (string)$placement->getAnnouncementKey() !== '') {
							$found[] = $placement;
						}
					}
				}
				return $found;
			}
		);
	}//end acknowledgeablePlacements()

	/**
	 * A database failure other than the unique index is not swallowed.
	 *
	 * @return void
	 */
	public function testAcknowledgeRethrowsAnyOtherDatabaseFailure(): void {
		// Only the existing-receipt check reads; a failure that is not a lost race looks for no winner.
		$this->ackMapper->expects($this->once())->method('findOneFor')->willReturn(null);
		$failure = $this->createMock(DbException::class);
		$failure->method('getReason')->willReturn(DbException::REASON_DRIVER);
		$this->ackMapper->method('record')->willThrowException($failure);
		$this->activityPublisher->expects($this->never())->method('publish');

		$this->expectException(exception: DbException::class);
		$this->service->acknowledge(announcementKey: 'ak-1', userId: 'alice', contentVersion: 1);
	}

	/**
	 * A lost race whose winning row cannot be read back re-raises the
	 * original failure.
	 *
	 * @return void
	 */
	public function testAcknowledgeRaceWithoutAWinnerRethrows(): void {
		$this->ackMapper->method('findOneFor')->willReturn(null);
		$failure = $this->createMock(DbException::class);
		$failure->method('getReason')->willReturn(DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION);
		$this->ackMapper->method('record')->willThrowException($failure);
		$this->activityPublisher->expects($this->never())->method('publish');

		try {
			$this->service->acknowledge(announcementKey: 'ak-1', userId: 'alice', contentVersion: 1);
			$this->fail(message: 'Expected the database failure');
		} catch (DbException $caught) {
			$this->assertSame(expected: $failure, actual: $caught);
		}
	}

	/**
	 * A mandatory-read placement without an announcement key is never
	 * outstanding.
	 *
	 * @return void
	 */
	public function testPendingSkipsAPlacementWithoutAnAnnouncementKey(): void {
		$placement = $this->makePlacement(key: '', dashboardId: 5);

		$this->assertSame(expected: [[]], actual: $this->pendingKeysOfOwnPlacement(placement: $placement, receipts: [[]]));
	}

	/**
	 * The acknowledged activity names the dashboard that holds the
	 * announcement.
	 *
	 * @return void
	 */
	public function testActivityNamesTheAnnouncementsDashboard(): void {
		$dashboard = new Dashboard();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setId(2);
		$dashboard->setUuid('d-2');
		$dashboard->setName('Team news');
		$dashboard->setType(Dashboard::TYPE_USER);
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$this->ackMapper->method('findOneFor')->willReturn(null);
		$this->ackMapper->method('record')->willReturn($this->makeReceipt(key: 'ak-1', userId: 'alice', version: 1));
		$this->placementMapper->method('findByAnnouncementKey')->willReturn([$this->makePlacement(key: 'ak-1', dashboardId: 2)]);
		$this->dashboardMapper->method('find')->willReturn($dashboard);
		$this->activityPublisher->expects($this->once())->method('publish')->with(
			$this->callback(
				callback: static fn (ActivityRow $row): bool => $row->dashboard->uuid === 'd-2' && $row->dashboard->name === 'Team news'
			),
			'alice'
		);

		$this->service->acknowledge(announcementKey: 'ak-1', userId: 'alice', contentVersion: 1);
	}

	/**
	 * A widget without a title or prompt is listed by its type, and a
	 * deadline in the past is overdue.
	 *
	 * @return void
	 */
	public function testAnUntitledWidgetIsListedByItsTypeAndAPastDeadlineIsOverdue(): void {
		$template = new Dashboard();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$template->setId(1);
		$template->setName('Intranet');
		$template->setType(Dashboard::TYPE_ADMIN_TEMPLATE);
		$template->setTargetGroups(json_encode(['team']));
		$blueprint = $this->makePlacement(key: 'ak-1', dashboardId: 1);
		$blueprint->setAcknowledgementDeadline('2000-01-01');
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$this->placementMapper->method('findAcknowledged')->willReturn([$blueprint]);
		$this->placementMapper->method('findByAnnouncementKey')->willReturn([$blueprint]);
		$this->dashboardMapper->method('find')->willReturn($template);
		$group = $this->createMock(IGroup::class);
		$group->method('getUsers')->willReturn([$this->makeUser(uid: 'alice')]);
		$this->groupManager->method('get')->willReturn($group);
		$this->ackMapper->method('findByAnnouncement')->willReturn([]);

		$rows = $this->service->listAcknowledged();

		$this->assertSame(expected: 'launchpad_header', actual: $rows[0]['title']);
		$this->assertSame(expected: '2000-01-01', actual: $rows[0]['deadline']);
		$this->assertTrue(condition: $rows[0]['overdue']);
	}
}
