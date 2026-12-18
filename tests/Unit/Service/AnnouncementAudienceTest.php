<?php

/**
 * AnnouncementAudience test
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

use OCA\LaunchPad\Db\Announcement;
use OCA\LaunchPad\Service\AnnouncementAudience;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

/**
 * The audience of an announcement: everyone seen when it targets no group,
 * otherwise the members of its groups, deduplicated and sorted.
 *
 * @covers \OCA\LaunchPad\Service\AnnouncementAudience
 * @uses   \OCA\LaunchPad\Db\Announcement
 */
class AnnouncementAudienceTest extends TestCase {

	/**
	 * A user double.
	 *
	 * @param string $uid The user id.
	 *
	 * @return IUser
	 */
	private function user(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);

		return $user;
	}//end user()

	/**
	 * An announcement for nobody in particular reaches every seen user.
	 *
	 * @return void
	 */
	public function testAnAnnouncementWithoutGroupsReachesEverySeenUser(): void {
		$users = $this->createMock(IUserManager::class);
		$users->expects($this->once())->method('callForSeenUsers')->willReturnCallback(
			function (callable $callback): void {
				foreach (['carol', 'alice', 'bob'] as $uid) {
					$this->assertTrue(condition: $callback($this->user(uid: $uid)));
				}
			}
		);
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->never())->method('get');

		$audience = (new AnnouncementAudience(groupManager: $groups, userManager: $users))->members(announcement: new Announcement());

		$this->assertSame(expected: ['alice', 'bob', 'carol'], actual: $audience);
	}//end testAnAnnouncementWithoutGroupsReachesEverySeenUser()

	/**
	 * A targeted announcement reaches the members of its groups once each;
	 * a group that no longer exists adds nobody.
	 *
	 * @return void
	 */
	public function testATargetedAnnouncementReachesItsGroupsMembersOnce(): void {
		$sales = $this->createMock(IGroup::class);
		$sales->method('getUsers')->willReturn([$this->user(uid: 'dave'), $this->user(uid: 'alice')]);
		$hr = $this->createMock(IGroup::class);
		$hr->method('getUsers')->willReturn([$this->user(uid: 'alice'), $this->user(uid: '42')]);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('get')->willReturnMap([['sales', $sales], ['hr', $hr], ['gone', null]]);
		$users = $this->createMock(IUserManager::class);
		$users->expects($this->never())->method('callForSeenUsers');

		$announcement = new Announcement();
		$announcement->setTargetGroups(json_encode(['sales', 'hr', 'gone']));

		$audience = (new AnnouncementAudience(groupManager: $groups, userManager: $users))->members(announcement: $announcement);

		$this->assertSame(expected: ['42', 'alice', 'dave'], actual: $audience);
	}//end testATargetedAnnouncementReachesItsGroupsMembersOnce()
}//end class
