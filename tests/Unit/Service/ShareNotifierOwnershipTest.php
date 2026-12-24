<?php

/**
 * ShareNotifier ownership-transfer test
 *
 * Pins the `dashboard_ownership_transferred` notification: addressed to the
 * new owner, about the dashboard, naming it.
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

use DateTime;
use OCA\LaunchPad\Service\ShareNotifier;
use OCP\IGroupManager;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\LaunchPad\Service\ShareNotifier::class)]
class ShareNotifierOwnershipTest extends TestCase {

	public function testTheNewOwnerIsToldWhichDashboardTheyNowOwn(): void {
		$set          = [];
		$notification = $this->createMock(originalClassName: INotification::class);
		foreach (['setApp', 'setUser', 'setDateTime', 'setObject', 'setSubject'] as $setter) {
			$notification->method($setter)->willReturnCallback(
				function (mixed ...$args) use (&$set, $setter, $notification): INotification {
					$set[$setter] = $args;
					return $notification;
				}
			);
		}

		$manager = $this->createMock(originalClassName: INotificationManager::class);
		$manager->method('createNotification')->willReturn($notification);
		$manager->expects($this->once())->method('notify')->with($notification);
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->expects($this->never())->method($this->anything());

		(new ShareNotifier(
			notificationManager: $manager,
			groupManager: $groups,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		))->ownershipTransferred(newOwnerId: 'bob', dashboardId: 12, dashboardName: 'Sales');

		$this->assertSame(expected: ['launchpad'], actual: $set['setApp']);
		$this->assertSame(expected: ['bob'], actual: $set['setUser']);
		$this->assertInstanceOf(expected: DateTime::class, actual: $set['setDateTime'][0]);
		$this->assertSame(expected: ['dashboard', '12'], actual: $set['setObject']);
		$this->assertSame(expected: ['dashboard_ownership_transferred', ['Sales']], actual: $set['setSubject']);
	}//end testTheNewOwnerIsToldWhichDashboardTheyNowOwn()
}//end class
