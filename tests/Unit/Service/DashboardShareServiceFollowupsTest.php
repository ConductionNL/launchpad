<?php

/**
 * DashboardShareServiceFollowupsTest
 *
 * Unit tests for DashboardShareService follow-up methods:
 * replaceShares (REQ-SHARE-009) and revokeAllForRecipient (REQ-SHARE-010).
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use Exception;
use InvalidArgumentException;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardShare;
use OCA\LaunchPad\Db\DashboardShareMapper;
use OCA\LaunchPad\Db\OwnerShareRecipient;
use OCA\LaunchPad\Service\DashboardShareService;
use OCA\LaunchPad\Service\ShareNotifier;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for DashboardShareService follow-up methods.
 *
 * @SuppressWarnings(PHPMD.TooManyMethods)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class DashboardShareServiceFollowupsTest extends TestCase {

	/** @var DashboardShareMapper&MockObject */
	private $shareMapper;
	/** @var DashboardMapper&MockObject */
	private $dashboardMapper;
	/** @var IGroupManager&MockObject */
	private $groupManager;
	/** @var INotificationManager&MockObject */
	private $notificationManager;
	/** @var IDBConnection&MockObject */
	private $db;

	private DashboardShareService $service;

	/**
	 * Set up fresh mocks for each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->shareMapper = $this->createMock(DashboardShareMapper::class);
		$this->dashboardMapper = $this->createMock(DashboardMapper::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->notificationManager = $this->createMock(INotificationManager::class);
		$this->db = $this->createMock(IDBConnection::class);

		$this->db->method('beginTransaction');
		$this->db->method('commit');

		$this->service = new DashboardShareService(
			shareMapper: $this->shareMapper,
			dashboardMapper: $this->dashboardMapper,
			db: $this->db,
			notifier: new ShareNotifier(
				notificationManager: $this->notificationManager,
				groupManager: $this->groupManager,
				logger: $this->createMock(LoggerInterface::class)
			),
		);
	}//end setUp()

	// =========================================================================
	// Helpers
	// =========================================================================

	/**
	 * Create a Dashboard mock owned by the given user.
	 *
	 * @param int $id Dashboard ID.
	 * @param string $userId Owner.
	 * @param string $name Dashboard name.
	 *
	 * @return Dashboard&MockObject
	 */
	private function makeDashboard(
		int $id,
		string $userId,
		string $name = 'Test',
	): Dashboard {
		$d = new Dashboard();
		$d->setId($id);
		$d->setUserId($userId);
		$d->setName($name);
		return $d;
	}//end makeDashboard()

	/**
	 * Create a DashboardShare mock.
	 *
	 * @param int $id Share ID.
	 * @param int $dashboardId Dashboard ID.
	 * @param string $shareType Share type.
	 * @param string $shareWith Recipient.
	 * @param string $permissionLevel Permission level.
	 *
	 * @return DashboardShare&MockObject
	 */
	private function makeShare(
		int $id,
		int $dashboardId,
		string $shareType,
		string $shareWith,
		string $permissionLevel = 'view_only',
	): DashboardShare {
		$s = $this->getMockBuilder(DashboardShare::class)
			->onlyMethods(['jsonSerialize'])
			->getMock();
		$s->setId($id);
		$s->setDashboardId($dashboardId);
		$s->setShareType($shareType);
		$s->setShareWith($shareWith);
		$s->setPermissionLevel($permissionLevel);
		$s->method('jsonSerialize')->willReturn([
			'id' => $id,
			'dashboardId' => $dashboardId,
			'shareType' => $shareType,
			'shareWith' => $shareWith,
			'permissionLevel' => $permissionLevel,
		]);
		return $s;
	}//end makeShare()

	/**
	 * Create an INotification mock.
	 *
	 * @return INotification&MockObject
	 */
	private function makeNotification(): INotification {
		$n = $this->createMock(INotification::class);
		$n->method('setApp')->willReturnSelf();
		$n->method('setUser')->willReturnSelf();
		$n->method('setDateTime')->willReturnSelf();
		$n->method('setObject')->willReturnSelf();
		$n->method('setSubject')->willReturnSelf();
		return $n;
	}//end makeNotification()

	// =========================================================================
	// replaceShares tests
	// =========================================================================

	/**
	 * replaceShares returns 403 when caller is not owner.
	 *
	 * @return void
	 */
	public function testReplaceSharesForbiddenWhenNotOwner(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Access denied');

		$dashboard = $this->makeDashboard(5, 'alice');
		$this->dashboardMapper->method('find')->willReturn($dashboard);

		$this->service->replaceShares(
			dashboardId: 5,
			shares: [],
			userId: 'bob'
		);
	}//end testReplaceSharesForbiddenWhenNotOwner()

	/**
	 * replaceShares runs in a single transaction and deletes shares not in payload.
	 *
	 * @return void
	 */
	public function testReplaceSharesIsAtomic(): void {
		$dashboard = $this->makeDashboard(5, 'alice');
		$this->dashboardMapper->method('find')->willReturn($dashboard);

		// Existing shares: bob (view_only), carol (view_only), group:sales.
		$this->shareMapper->method('findShare')->willReturn(null);
		$this->shareMapper->expects($this->once())
			->method('deleteNotIn')
			->with(5, ['user:bob', 'user:dave']);

		// Verify transaction usage.
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('commit');

		// Insert returns new shares.
		$bobShare = $this->makeShare(1, 5, 'user', 'bob', 'full');
		$daveShare = $this->makeShare(2, 5, 'user', 'dave', 'view_only');
		$this->shareMapper->method('insert')
			->willReturnOnConsecutiveCalls($bobShare, $daveShare);

		// findByDashboardId returns new list.
		$this->shareMapper->method('findByDashboardId')
			->willReturn([$bobShare, $daveShare]);

		$result = $this->service->replaceShares(
			dashboardId: 5,
			shares: [
				['shareType' => 'user', 'shareWith' => 'bob', 'permissionLevel' => 'full'],
				['shareType' => 'user', 'shareWith' => 'dave', 'permissionLevel' => 'view_only'],
			],
			userId: 'alice'
		);

		$this->assertCount(2, $result);
	}//end testReplaceSharesIsAtomic()

	/**
	 * Idempotent replaceShares publishes no notifications.
	 *
	 * @return void
	 */
	public function testIdempotentReplacePublishesNoNotifications(): void {
		$dashboard = $this->makeDashboard(5, 'alice');
		$this->dashboardMapper->method('find')->willReturn($dashboard);

		$existingBob = $this->makeShare(1, 5, 'user', 'bob', 'full');

		// findShare returns existing share (no-op path).
		$this->shareMapper->method('findShare')
			->willReturn($existingBob);

		$this->shareMapper->method('deleteNotIn');
		$this->shareMapper->method('findByDashboardId')
			->willReturn([$existingBob]);

		// No notifications should be published.
		$this->notificationManager->expects($this->never())
			->method('notify');

		$this->service->replaceShares(
			dashboardId: 5,
			shares: [
				['shareType' => 'user', 'shareWith' => 'bob', 'permissionLevel' => 'full'],
			],
			userId: 'alice'
		);
	}//end testIdempotentReplacePublishesNoNotifications()

	/**
	 * replaceShares notifies newly added and upgraded recipients only.
	 *
	 * @return void
	 */
	public function testReplaceSharesNotifiesNewAndUpgraded(): void {
		$dashboard = $this->makeDashboard(5, 'alice', 'Board');
		$this->dashboardMapper->method('find')->willReturn($dashboard);

		// bob: upgrade from view_only to full.
		$existingBob = $this->makeShare(1, 5, 'user', 'bob', 'view_only');
		// dave: new share.
		// carol: same level (no-op) — not in payload anymore (removed).

		$this->shareMapper->method('findShare')
			->willReturnCallback(function ($dashId, $type, $with) use ($existingBob) {
				if ($type === 'user' && $with === 'bob') {
					return $existingBob;
				}

				return null;
			});

		$this->shareMapper->method('deleteNotIn');

		// Update bob (upgrade), insert dave.
		$upgradedBob = $this->makeShare(1, 5, 'user', 'bob', 'full');
		$newDave = $this->makeShare(2, 5, 'user', 'dave', 'view_only');
		$this->shareMapper->method('update')->willReturn($upgradedBob);
		$this->shareMapper->method('insert')->willReturn($newDave);
		$this->shareMapper->method('findByDashboardId')
			->willReturn([$upgradedBob, $newDave]);

		// Expect exactly 2 notifications (bob upgrade + dave new).
		$notification = $this->makeNotification();
		$this->notificationManager->method('createNotification')
			->willReturn($notification);
		$this->notificationManager->expects($this->exactly(2))
			->method('notify');

		$this->service->replaceShares(
			dashboardId: 5,
			shares: [
				['shareType' => 'user', 'shareWith' => 'bob', 'permissionLevel' => 'full'],
				['shareType' => 'user', 'shareWith' => 'dave', 'permissionLevel' => 'view_only'],
			],
			userId: 'alice'
		);
	}//end testReplaceSharesNotifiesNewAndUpgraded()

	/**
	 * replaceShares rejects invalid shareType.
	 *
	 * @return void
	 */
	public function testReplaceSharesRejectsInvalidShareType(): void {
		$this->expectException(InvalidArgumentException::class);

		$dashboard = $this->makeDashboard(5, 'alice');
		$this->dashboardMapper->method('find')->willReturn($dashboard);

		$this->service->replaceShares(
			dashboardId: 5,
			shares: [
				['shareType' => 'invalid', 'shareWith' => 'bob', 'permissionLevel' => 'full'],
			],
			userId: 'alice'
		);
	}//end testReplaceSharesRejectsInvalidShareType()

	/**
	 * Removing a share answers the dashboard it was on.
	 *
	 * @return void
	 */
	public function testRemoveShareAnswersItsDashboard(): void {
		$share = $this->makeShare(id: 3, dashboardId: 7, shareType: 'user', shareWith: 'bob');
		$this->shareMapper->method('find')->with(3)->willReturn($share);
		$this->dashboardMapper->method('find')->with(7)->willReturn($this->makeDashboard(id: 7, userId: 'alice'));
		$this->shareMapper->expects($this->once())->method('delete')->with($share);

		$this->assertSame(7, $this->service->removeShare(shareId: 3, callerId: 'alice'));
	}//end testRemoveShareAnswersItsDashboard()

	// =========================================================================
	// revokeAllForRecipient tests
	// =========================================================================

	/**
	 * revokeAllForRecipient removes only the caller's owned shares.
	 *
	 * @return void
	 */
	public function testRevokeAllForRecipientRemovesOnlyCallerOwnedShares(): void {
		$this->shareMapper->expects($this->once())
			->method('findDashboardIdsByOwnerAndRecipient')
			->with(new OwnerShareRecipient(ownerId: 'alice', shareType: 'user', shareWith: 'bob'))
			->willReturn([4, 9]);
		$this->shareMapper->expects($this->once())
			->method('deleteByOwnerAndRecipient')
			->with(new OwnerShareRecipient(ownerId: 'alice', shareType: 'user', shareWith: 'bob'))
			->willReturn(2);

		$dashboardIds = $this->service->revokeAllForRecipient(
			shareType: 'user',
			shareWith: 'bob',
			callerId: 'alice'
		);

		$this->assertSame([4, 9], $dashboardIds);
	}//end testRevokeAllForRecipientRemovesOnlyCallerOwnedShares()

	/**
	 * revokeAllForRecipient throws on invalid shareType.
	 *
	 * @return void
	 */
	public function testRevokeAllForRecipientRejectsInvalidType(): void {
		$this->expectException(InvalidArgumentException::class);

		$this->service->revokeAllForRecipient(
			shareType: 'invalid',
			shareWith: 'bob',
			callerId: 'alice'
		);
	}//end testRevokeAllForRecipientRejectsInvalidType()

	/**
	 * revokeAllForRecipient works with group type.
	 *
	 * @return void
	 */
	public function testRevokeAllForRecipientWorksForGroupType(): void {
		$this->shareMapper->method('findDashboardIdsByOwnerAndRecipient')
			->with(new OwnerShareRecipient(ownerId: 'alice', shareType: 'group', shareWith: 'marketing'))
			->willReturn([4, 5, 6]);
		$this->shareMapper->expects($this->once())
			->method('deleteByOwnerAndRecipient')
			->with(new OwnerShareRecipient(ownerId: 'alice', shareType: 'group', shareWith: 'marketing'))
			->willReturn(3);

		$dashboardIds = $this->service->revokeAllForRecipient(
			shareType: 'group',
			shareWith: 'marketing',
			callerId: 'alice'
		);

		$this->assertSame([4, 5, 6], $dashboardIds);
	}//end testRevokeAllForRecipientWorksForGroupType()

	/**
	 * A recipient with no share on the caller's dashboards deletes nothing.
	 *
	 * @return void
	 */
	public function testRevokeAllForRecipientWithoutSharesDeletesNothing(): void {
		$this->shareMapper->method('findDashboardIdsByOwnerAndRecipient')->willReturn([]);
		$this->shareMapper->expects($this->never())->method('deleteByOwnerAndRecipient');

		$this->assertSame([], $this->service->revokeAllForRecipient(shareType: 'user', shareWith: 'bob', callerId: 'alice'));
	}//end testRevokeAllForRecipientWithoutSharesDeletesNothing()

	// =========================================================================
	// resolveSharedDashboards / ownership tests
	// =========================================================================

	/**
	 * When a recipient is reached by several shares the most permissive level wins, per dashboard.
	 *
	 * @return void
	 */
	public function testResolveSharedDashboardsKeepsTheMostPermissiveLevel(): void {
		$this->shareMapper->expects($this->once())
			->method('findForRecipient')
			->with('bob', ['staff'])
			->willReturn([
				$this->makeShare(1, 5, 'user', 'bob', 'add_only'),
				$this->makeShare(2, 5, 'group', 'staff', 'full'),
				$this->makeShare(3, 5, 'group', 'staff', 'view_only'),
				$this->makeShare(4, 8, 'group', 'staff', 'view_only'),
				$this->makeShare(5, 9, 'user', 'bob', 'unknown'),
			]);

		$resolved = $this->service->resolveSharedDashboards(userId: 'bob', groupIds: ['staff']);

		$this->assertSame(expected: [5 => 'full', 8 => 'view_only', 9 => 'unknown'], actual: $resolved);
	}//end testResolveSharedDashboardsKeepsTheMostPermissiveLevel()

	/**
	 * Transferring ownership re-owns and stamps the dashboard and drops the new owner's share.
	 *
	 * @return void
	 */
	public function testTransferOwnershipReownsAndDropsTheNewOwnersShare(): void {
		$dashboard = new Dashboard();
		$dashboard->setUserId('alice');
		$share = $this->makeShare(7, 5, 'user', 'bob');

		$this->dashboardMapper->expects($this->once())->method('find')->with(5)->willReturn($dashboard);
		$this->dashboardMapper->expects($this->once())
			->method('update')
			->with($this->callback(static fn (Dashboard $d): bool => $d->getUserId() === 'bob'
				&& preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string)$d->getUpdatedAt()) === 1))
			->willReturnArgument(0);
		$this->shareMapper->expects($this->once())
			->method('findShare')
			->with(5, DashboardShare::SHARE_TYPE_USER, 'bob')
			->willReturn($share);
		$this->shareMapper->expects($this->once())->method('delete')->with($share);

		$this->service->transferOwnership(dashboardId: 5, newUserId: 'bob');

		$this->assertSame(expected: 'bob', actual: $dashboard->getUserId());
	}//end testTransferOwnershipReownsAndDropsTheNewOwnersShare()

	/**
	 * Without a share for the new owner nothing is deleted.
	 *
	 * @return void
	 */
	public function testTransferOwnershipWithoutAShareDeletesNothing(): void {
		$dashboard = new Dashboard();
		$this->dashboardMapper->method('find')->willReturn($dashboard);
		$this->dashboardMapper->expects($this->once())->method('update')->willReturnArgument(0);
		$this->shareMapper->method('findShare')->willReturn(null);
		$this->shareMapper->expects($this->never())->method('delete');

		$this->service->transferOwnership(dashboardId: 5, newUserId: 'carol');

		$this->assertSame(expected: 'carol', actual: $dashboard->getUserId());
	}//end testTransferOwnershipWithoutAShareDeletesNothing()

	/**
	 * The owned dashboards are the mapper's dashboards of that user.
	 *
	 * @return void
	 */
	public function testOwnedDashboardsAreTheUsersDashboards(): void {
		$owned = [$this->makeDashboard(1, 'alice'), $this->makeDashboard(2, 'alice')];
		$this->dashboardMapper->expects($this->once())->method('findByUserId')->with('alice')->willReturn($owned);

		$this->assertSame(expected: $owned, actual: $this->service->ownedDashboards(userId: 'alice'));
	}//end testOwnedDashboardsAreTheUsersDashboards()

	/**
	 * The ownership notification goes to the new owner, about the dashboard, with its name.
	 *
	 * @return void
	 */
	public function testNotifyOwnershipTransferredNotifiesTheNewOwner(): void {
		$notification = $this->makeNotification();
		$notification->expects($this->once())->method('setUser')->with('bob')->willReturnSelf();
		$notification->expects($this->once())->method('setObject')->with('dashboard', '5')->willReturnSelf();
		$notification->expects($this->once())
			->method('setSubject')
			->with('dashboard_ownership_transferred', ['Team board'])
			->willReturnSelf();
		$this->notificationManager->method('createNotification')->willReturn($notification);
		$this->notificationManager->expects($this->once())->method('notify')->with($notification);

		$this->service->notifyOwnershipTransferred(newOwnerId: 'bob', dashboardId: 5, dashboardName: 'Team board');
	}//end testNotifyOwnershipTransferredNotifiesTheNewOwner()
}//end class
