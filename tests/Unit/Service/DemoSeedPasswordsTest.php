<?php

/**
 * Tests for DemoSeedPasswords: a changed demo password reaches the seed's existing users.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 * @spec      openspec/changes/demo-seed-hook/specs/demo-data-showcases/spec.md#requirement-an-example-set-loads-a-demo-seed-through-the-seed-hook
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\DemoSeedPasswords;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

class DemoSeedPasswordsTest extends TestCase {

	/**
	 * Only existing users whose password differs get the new one; others and unnamed users are left alone.
	 *
	 * @return void
	 */
	public function testOnlyExistingSeedUsersWithAnotherPasswordAreChanged(): void {
		$hanneke = $this->createMock(originalClassName: IUser::class);
		$hanneke->expects($this->once())->method('setPassword')->with('New-2027!')->willReturn(true);
		$pieter = $this->createMock(originalClassName: IUser::class);
		$pieter->expects($this->never())->method('setPassword');

		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('get')->willReturnMap([['hanneke', $hanneke], ['pieter', $pieter], ['gone', null]]);
		$users->method('checkPassword')->willReturnCallback(
			static fn (string $loginName, string $password): IUser|false => ($loginName === 'pieter' ? $pieter : false)
		);

		$changed = (new DemoSeedPasswords(users: $users))->follow(
			seed: ['users' => [['id' => 'hanneke'], ['id' => 'pieter'], ['id' => 'gone']]],
			password: 'New-2027!'
		);

		$this->assertSame(['hanneke'], $changed);
	}//end testOnlyExistingSeedUsersWithAnotherPasswordAreChanged()

	/**
	 * An empty password changes nothing.
	 *
	 * @return void
	 */
	public function testAnEmptyPasswordChangesNothing(): void {
		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->expects($this->never())->method('get');

		$this->assertSame([], (new DemoSeedPasswords(users: $users))->follow(seed: ['users' => [['id' => 'hanneke']]], password: ''));
	}//end testAnEmptyPasswordChangesNothing()
}//end class
