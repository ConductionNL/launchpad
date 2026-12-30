<?php

/**
 * ShareNotifierRecipientsTest
 *
 * A written share tells its recipients: a user share tells that user, a group
 * share tells every member except the sharer, and a group that is gone tells
 * nobody.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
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

namespace Unit\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardShare;
use OCA\LaunchPad\Service\ShareNotifier;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/specs/dashboard-sharing/spec.md
 */
#[CoversClass(ShareNotifier::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Db\DashboardShare::class)]
class ShareNotifierRecipientsTest extends TestCase {
	/**
	 * The recipient and subject of every notification that was sent.
	 *
	 * @var array<int, array{user: string, subject: string, parameters: array}>
	 */
	private array $sent = [];

	/**
	 * The user a notification being built addresses.
	 *
	 * @var string
	 */
	private string $addressed = '';

	/**
	 * Builds the notifier over a notification manager that records what it sends.
	 *
	 * @param IGroupManager $groups The group manager double.
	 *
	 * @return ShareNotifier The notifier.
	 */
	private function notifier(IGroupManager $groups): ShareNotifier {
		$manager = $this->createStub(type: INotificationManager::class);
		$manager->method('createNotification')->willReturnCallback(
			function (): INotification {
				$notification = $this->createStub(type: INotification::class);
				$notification->method('setApp')->willReturnSelf();
				$notification->method('setDateTime')->willReturnSelf();
				$notification->method('setObject')->willReturnSelf();
				$notification->method('setUser')->willReturnCallback(
					function (string $user) use ($notification): INotification {
						$this->addressed = $user;
						return $notification;
					}
				);
				$notification->method('setSubject')->willReturnCallback(
					function (string $subject, array $parameters) use ($notification): INotification {
						$this->sent[] = ['user' => $this->addressed, 'subject' => $subject, 'parameters' => $parameters];
						return $notification;
					}
				);

				return $notification;
			}
		);

		return new ShareNotifier(
			notificationManager: $manager,
			groupManager: $groups,
			logger: $this->createStub(type: LoggerInterface::class)
		);
	}//end notifier()

	/**
	 * Builds a share of the given type and recipient.
	 *
	 * @param string $type The share type.
	 * @param string $with The recipient user or group id.
	 *
	 * @return DashboardShare The share.
	 */
	private function share(string $type, string $with): DashboardShare {
		$share = new DashboardShare();
		$share->setShareType($type);
		$share->setShareWith($with);
		$share->setPermissionLevel('view_only');
		$share->setDashboardId(7);

		return $share;
	}//end share()

	/**
	 * Builds the shared dashboard.
	 *
	 * @return Dashboard The dashboard.
	 */
	private function dashboard(): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setName('Sales');

		return $dashboard;
	}//end dashboard()

	/**
	 * A user share tells that user the sharer, dashboard name and permission level.
	 *
	 * @return void
	 */
	public function testUserShareNotifiesTheRecipientWithTheShareDetails(): void {
		$notifier = $this->notifier(groups: $this->createStub(type: IGroupManager::class));

		$notifier->shared(share: $this->share(type: DashboardShare::SHARE_TYPE_USER, with: 'bob'), sharerUserId: 'ana', dashboard: $this->dashboard());

		$this->assertSame(
			expected: [['user' => 'bob', 'subject' => 'dashboard_shared', 'parameters' => ['ana', 'Sales', 'view_only']]],
			actual: $this->sent
		);
	}//end testUserShareNotifiesTheRecipientWithTheShareDetails()

	/**
	 * Sharing with yourself tells nobody.
	 *
	 * @return void
	 */
	public function testSharerIsNotNotifiedOfTheirOwnUserShare(): void {
		$notifier = $this->notifier(groups: $this->createStub(type: IGroupManager::class));

		$notifier->shared(share: $this->share(type: DashboardShare::SHARE_TYPE_USER, with: 'ana'), sharerUserId: 'ana', dashboard: $this->dashboard());

		$this->assertSame(expected: [], actual: $this->sent);
	}//end testSharerIsNotNotifiedOfTheirOwnUserShare()

	/**
	 * A group share tells every member except the sharer.
	 *
	 * @return void
	 */
	public function testGroupShareNotifiesEveryMemberExceptTheSharer(): void {
		$members = [];
		foreach (['ana', 'bob', 'cas'] as $uid) {
			$member = $this->createStub(type: IUser::class);
			$member->method('getUID')->willReturn($uid);
			$members[] = $member;
		}

		$group = $this->createStub(type: IGroup::class);
		$group->method('getUsers')->willReturn($members);
		$groups = $this->createStub(type: IGroupManager::class);
		$groups->method('get')->willReturn($group);

		$this->notifier(groups: $groups)->shared(
			share: $this->share(type: DashboardShare::SHARE_TYPE_GROUP, with: 'sales'),
			sharerUserId: 'ana',
			dashboard: $this->dashboard()
		);

		$this->assertSame(expected: ['bob', 'cas'], actual: array_column(array: $this->sent, column_key: 'user'));
	}//end testGroupShareNotifiesEveryMemberExceptTheSharer()

	/**
	 * A group that no longer exists tells nobody.
	 *
	 * @return void
	 */
	public function testMissingGroupNotifiesNobody(): void {
		$groups = $this->createStub(type: IGroupManager::class);
		$groups->method('get')->willReturn(null);

		$this->notifier(groups: $groups)->shared(
			share: $this->share(type: DashboardShare::SHARE_TYPE_GROUP, with: 'gone'),
			sharerUserId: 'ana',
			dashboard: $this->dashboard()
		);

		$this->assertSame(expected: [], actual: $this->sent);
	}//end testMissingGroupNotifiesNobody()
}//end class
