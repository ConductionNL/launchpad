<?php

/**
 * LaunchPadAdminDelegation test
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\LaunchPadAdminDelegation;
use OCA\LaunchPad\Db\SettingDelegations;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Settings\LaunchPadAdmin;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Who holds Launchpad's admin setting: an administrator, or a member of a
 * group it was delegated to; nobody unknown.
 */
#[CoversClass(\OCA\LaunchPad\Controller\LaunchPadAdminDelegation::class)]
class LaunchPadAdminDelegationTest extends TestCase {

	/**
	 * The check over a known `ann` (admin) and `bob` (in group `beheer`).
	 *
	 * @param bool $delegated Whether the setting was delegated to bob's group.
	 *
	 * @return LaunchPadAdminDelegation
	 */
	private function delegation(bool $delegated): LaunchPadAdminDelegation {
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(
			fn (string $uid): ?IUser => in_array($uid, ['ann', 'bob'], true) ? $this->createMock(IUser::class) : null
		);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => $uid === 'ann');
		$userGroups = $this->createMock(AdminTemplateService::class);
		$userGroups->method('getUserGroupIdsFor')->willReturnCallback(static fn (string $uid): array => ['bob' => ['beheer']][$uid] ?? []);
		$delegations = $this->createMock(SettingDelegations::class);
		$delegations->method('anyGiven')->willReturnCallback(
			static fn (array $groupIds, array $classes): bool => $delegated && $groupIds === ['beheer'] && $classes === [LaunchPadAdmin::class]
		);

		return new LaunchPadAdminDelegation(userManager: $users, groupManager: $groups, userGroups: $userGroups, delegations: $delegations);
	}//end delegation()

	/**
	 * An unknown user holds nothing; an administrator holds the setting.
	 *
	 * @return void
	 */
	public function testAnUnknownUserIsNotAndAnAdministratorIsDelegated(): void {
		$this->assertFalse($this->delegation(delegated: true)->isDelegated(userId: 'ghost'));
		$this->assertTrue($this->delegation(delegated: false)->isDelegated(userId: 'ann'));
	}//end testAnUnknownUserIsNotAndAnAdministratorIsDelegated()

	/**
	 * Anyone else holds it through a delegation to one of their groups.
	 *
	 * @return void
	 */
	public function testAGroupDelegationDecidesForEveryoneElse(): void {
		$this->assertTrue($this->delegation(delegated: true)->isDelegated(userId: 'bob'));
		$this->assertFalse($this->delegation(delegated: false)->isDelegated(userId: 'bob'));
	}//end testAGroupDelegationDecidesForEveryoneElse()
}//end class
