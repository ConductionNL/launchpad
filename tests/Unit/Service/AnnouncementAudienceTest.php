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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The audience of an announcement: everyone seen when it targets no group,
 * otherwise the members of its groups, deduplicated and sorted.
 */
#[CoversClass(\OCA\LaunchPad\Service\AnnouncementAudience::class)]
#[UsesClass(\OCA\LaunchPad\Db\Announcement::class)]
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

	/**
	 * "Preview as" lists the people the targeting reaches, matched by name:
	 * everyone without target groups, only members with them, each once,
	 * sorted by name; a user without a display name shows the user id.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/announcement-form-explains-itself/specs/announcements/spec.md#requirement-authors-preview-before-publishing-req-ann-004
	 */
	public function testSearchFollowsTheTargeting(): void {
		$people = [
			'sanne'  => 'Sanne de Vries',
			'karin'  => 'Karin',
			'pieter' => '',
		];
		$named  = function (array $uids) use ($people): array {
			return array_map(function (string $uid) use ($people): IUser {
				$user = $this->createMock(IUser::class);
				$user->method('getUID')->willReturn($uid);
				$user->method('getDisplayName')->willReturn($people[$uid]);
				return $user;
			}, $uids);
		};
		$matching = static fn (array $uids, string $query): array => array_values(
			array_filter($uids, static fn (string $uid): bool => $query === '' || stripos(haystack: $uid, needle: $query) !== false)
		);

		$users = $this->createMock(IUserManager::class);
		$users->method('search')->willReturnCallback(
			fn (string $pattern, ?int $limit = null): array => $named($matching(array_keys($people), $pattern))
		);
		$staff = $this->createMock(IGroup::class);
		$staff->method('searchUsers')->willReturnCallback(
			fn (string $search, ?int $limit = null): array => $named($matching(['karin', 'pieter'], $search))
		);
		$front = $this->createMock(IGroup::class);
		$front->method('searchUsers')->willReturnCallback(
			fn (string $search, ?int $limit = null): array => $named($matching(['pieter'], $search))
		);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('get')->willReturnCallback(
			static fn (string $gid): ?IGroup => ['Medewerkers' => $staff, 'Burgerzaken' => $front][$gid] ?? null
		);

		$audience = new AnnouncementAudience(groupManager: $groups, userManager: $users);

		$this->assertSame(
			expected: [
				['id' => 'karin', 'displayName' => 'Karin'],
				['id' => 'pieter', 'displayName' => 'pieter'],
				['id' => 'sanne', 'displayName' => 'Sanne de Vries'],
			],
			actual: $audience->search(groups: [], query: '')
		);
		$this->assertSame(expected: ['sanne'], actual: array_column($audience->search(groups: [], query: 'san'), 'id'));
		$this->assertSame(
			expected: ['karin', 'pieter'],
			actual: array_column($audience->search(groups: ['Medewerkers', 'Burgerzaken', 'Bestaat-niet'], query: ''), 'id')
		);
		$this->assertSame(expected: [], actual: $audience->search(groups: ['Medewerkers'], query: 'sanne'));
	}//end testSearchFollowsTheTargeting()
}//end class
