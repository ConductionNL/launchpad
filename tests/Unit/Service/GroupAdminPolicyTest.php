<?php

/**
 * GroupAdminPolicyTest
 *
 * Nextcloud's group-admin question by user and group ID (REQ-PERM-012):
 * an unknown user or group is never a group admin.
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

use OCA\LaunchPad\Service\GroupAdminPolicy;
use OCP\Group\ISubAdmin;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

class GroupAdminPolicyTest extends TestCase {
	/**
	 * A policy that knows user 'lead' and group 'team', with 'lead' a group
	 * admin of 'team' when $isSubAdmin says so.
	 *
	 * @param bool $isSubAdmin What Nextcloud answers for a known pair.
	 *
	 * @return GroupAdminPolicy
	 */
	private function policy(bool $isSubAdmin): GroupAdminPolicy {
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(
			fn (string $uid): ?IUser => ($uid === 'lead' ? $this->createMock(IUser::class) : null)
		);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('get')->willReturnCallback(
			fn (string $gid): ?IGroup => ($gid === 'team' ? $this->createMock(IGroup::class) : null)
		);
		$subAdmin = $this->createMock(ISubAdmin::class);
		$subAdmin->method('isSubAdminOfGroup')->willReturn($isSubAdmin);

		return new GroupAdminPolicy(userManager: $users, groupManager: $groups, subAdmin: $subAdmin);
	}//end policy()

	/**
	 * Nextcloud's answer is passed on for a known user and group.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/permissions/spec.md#requirement-group-dashboard-editing-by-admins-and-group-admins-req-perm-012
	 */
	public function testAKnownPairGetsNextcloudsAnswer(): void {
		$this->assertTrue(condition: $this->policy(isSubAdmin: true)->isGroupAdminOf(userId: 'lead', groupId: 'team'));
		$this->assertFalse(condition: $this->policy(isSubAdmin: false)->isGroupAdminOf(userId: 'lead', groupId: 'team'));
	}//end testAKnownPairGetsNextcloudsAnswer()

	/**
	 * An unknown user or an unknown group is never a group admin.
	 *
	 * @return void
	 */
	public function testAnUnknownUserOrGroupIsNotAGroupAdmin(): void {
		$policy = $this->policy(isSubAdmin: true);

		$this->assertFalse(condition: $policy->isGroupAdminOf(userId: 'ghost', groupId: 'team'));
		$this->assertFalse(condition: $policy->isGroupAdminOf(userId: 'lead', groupId: 'gone'));
	}//end testAnUnknownUserOrGroupIsNotAGroupAdmin()
}//end class
