<?php

/**
 * DemoSeedAccountsTest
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

use OCA\LaunchPad\Service\DemoSeedAccounts;
use OCP\Accounts\IAccount;
use OCP\Accounts\IAccountManager;
use OCP\Accounts\IAccountProperty;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Demo users and groups are created once and kept in the seeded shape.
 */
#[CoversClass(\OCA\LaunchPad\Service\DemoSeedAccounts::class)]
#[UsesClass(\OCA\LaunchPad\Support\WidgetTexts::class)]
class DemoSeedAccountsTest extends TestCase {
	/** @var array<string, IUser> */
	private array $users = [];

	/** @var array<string, IGroup> */
	private array $groups = [];

	/** @var array<string, array<string, true>> Group id => member ids. */
	private array $members = [];

	/** @var DemoSeedAccounts The helper under test. */
	private DemoSeedAccounts $accounts;

	/**
	 * Set up.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$userManager = $this->createMock(originalClassName: IUserManager::class);
		$userManager->method('get')->willReturnCallback(fn (string $uid): ?IUser => $this->users[$uid] ?? null);
		$userManager->method('userExists')->willReturnCallback(fn (string $uid): bool => isset($this->users[$uid]));
		$userManager->method('createUser')->willReturnCallback(function (string $uid): IUser {
			$user = $this->createMock(originalClassName: IUser::class);
			$user->method('getUID')->willReturn($uid);
			$this->users[$uid] = $user;
			return $user;
		});

		$groupManager = $this->createMock(originalClassName: IGroupManager::class);
		$groupManager->method('get')->willReturnCallback(fn (string $gid): ?IGroup => $this->groups[$gid] ?? null);
		$groupManager->method('groupExists')->willReturnCallback(fn (string $gid): bool => isset($this->groups[$gid]));
		$groupManager->method('createGroup')->willReturnCallback(fn (string $gid): IGroup => $this->group(gid: $gid));

		$this->accounts = new DemoSeedAccounts(userManager: $userManager, groupManager: $groupManager);
	}//end setUp()

	/**
	 * Users and groups are created once with their memberships.
	 *
	 * @return void
	 */
	public function testUsersAndGroupsAreCreatedOnceWithTheirMemberships(): void {
		$groups = [['id' => 'vergunningen', 'name' => 'Team Vergunningen'], ['id' => 'medewerkers', 'name' => 'Medewerkers']];
		$users  = [
			['id' => 'pieter', 'displayName' => 'Pieter Jansen', 'groups' => ['vergunningen', 'medewerkers']],
			['id' => 'nieuw', 'displayName' => 'Noor Nieuw', 'groups' => []],
		];

		$this->assertSame(expected: ['vergunningen', 'medewerkers'], actual: $this->accounts->ensureGroups(groups: $groups));
		$seed = ['groups' => $groups, 'users' => $users];
		$this->assertSame(expected: ['pieter', 'nieuw'], actual: $this->accounts->ensureUsers(seed: $seed, password: 'pw'));

		$this->members['medewerkers']['nieuw'] = true;

		$this->assertSame(expected: [], actual: $this->accounts->ensureGroups(groups: $groups));
		$this->assertSame(expected: [], actual: $this->accounts->ensureUsers(seed: $seed, password: 'pw'));
		$this->assertSame(expected: ['pieter' => true], actual: $this->members['vergunningen']);
		$this->assertSame(expected: ['pieter' => true], actual: $this->members['medewerkers']);
	}//end testUsersAndGroupsAreCreatedOnceWithTheirMemberships()

	/**
	 * A seed user's profile writes role, organisation and headline to the
	 * account, in the run's language, keeping each field's scope; an
	 * unchanged profile writes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-demo-seed-user-profile/specs/demo-data-showcases/spec.md
	 */
	public function testAUsersProfileFieldsAreWrittenToTheAccount(): void {
		$stored  = [];
		$updates = 0;
		$account = $this->createMock(originalClassName: IAccount::class);
		$account->method('getProperty')->willReturnCallback(function (string $property) use (&$stored): IAccountProperty {
			$prop = $this->createMock(originalClassName: IAccountProperty::class);
			$prop->method('getValue')->willReturn($stored[$property]['value'] ?? '');
			$prop->method('getScope')->willReturn(IAccountManager::SCOPE_LOCAL);
			$prop->method('getVerified')->willReturn(IAccountManager::NOT_VERIFIED);
			return $prop;
		});
		$account->method('setProperty')->willReturnCallback(function (string $property, string $value, string $scope) use (&$stored, $account): IAccount {
			$stored[$property] = ['value' => $value, 'scope' => $scope];
			return $account;
		});
		$manager = $this->createMock(originalClassName: IAccountManager::class);
		$manager->method('getAccount')->willReturn($account);
		$manager->method('updateAccount')->willReturnCallback(function () use (&$updates): void {
			$updates++;
		});

		$userManager = $this->createMock(originalClassName: IUserManager::class);
		$user        = $this->createMock(originalClassName: IUser::class);
		$userManager->method('get')->willReturn($user);
		$accounts = new DemoSeedAccounts(
			userManager: $userManager,
			groupManager: $this->createMock(originalClassName: IGroupManager::class),
			accountManager: $manager
		);

		$seed = ['users' => [[
			'id'      => 'yasmina',
			'profile' => ['role' => ['en' => 'Permits adviser', 'nl' => 'Adviseur vergunningen'], 'organisation' => 'Permits team'],
		]]];
		$accounts->ensureUsers(seed: $seed, password: 'pw', language: 'nl');

		$this->assertSame(expected: ['value' => 'Adviseur vergunningen', 'scope' => IAccountManager::SCOPE_LOCAL], actual: $stored[IAccountManager::PROPERTY_ROLE]);
		$this->assertSame(expected: 'Permits team', actual: $stored[IAccountManager::PROPERTY_ORGANISATION]['value']);
		$this->assertArrayNotHasKey(key: IAccountManager::PROPERTY_HEADLINE, array: $stored);
		$this->assertSame(expected: 1, actual: $updates);

		$accounts->ensureUsers(seed: $seed, password: 'pw', language: 'nl');
		$this->assertSame(expected: 1, actual: $updates);

		$accounts->ensureUsers(seed: $seed, password: 'pw');
		$this->assertSame(expected: 'Permits adviser', actual: $stored[IAccountManager::PROPERTY_ROLE]['value']);
		$this->assertSame(expected: 2, actual: $updates);
	}//end testAUsersProfileFieldsAreWrittenToTheAccount()

	/**
	 * Seeded birthdays are written as birthdates counted from today, the
	 * year only setting the age; an unknown user is skipped.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-people-birthday-sort/specs/people-widget/spec.md
	 */
	public function testBirthdaysAreWrittenFromToday(): void {
		$stored  = [];
		$account = $this->createMock(originalClassName: IAccount::class);
		$account->method('getProperty')->willReturnCallback(function (string $property) use (&$stored): IAccountProperty {
			$prop = $this->createMock(originalClassName: IAccountProperty::class);
			$prop->method('getValue')->willReturn($stored[$property] ?? '');
			$prop->method('getScope')->willReturn(IAccountManager::SCOPE_LOCAL);
			$prop->method('getVerified')->willReturn(IAccountManager::NOT_VERIFIED);
			return $prop;
		});
		$account->method('setProperty')->willReturnCallback(function (string $property, string $value) use (&$stored, $account): IAccount {
			$stored[$property] = $value;
			return $account;
		});
		$manager = $this->createMock(originalClassName: IAccountManager::class);
		$manager->method('getAccount')->willReturn($account);

		$userManager = $this->createMock(originalClassName: IUserManager::class);
		$userManager->method('get')->willReturnCallback(fn (string $uid): ?IUser => $uid === 'ghost' ? null : $this->createMock(originalClassName: IUser::class));
		$accounts = new DemoSeedAccounts(
			userManager: $userManager,
			groupManager: $this->createMock(originalClassName: IGroupManager::class),
			accountManager: $manager
		);

		$written = $accounts->seedBirthdays(entry: ['year' => 1985, 'offsets' => ['sanne' => 0, 'kees' => 1, 'leap' => 1, 'ghost' => 2]], today: '2027-12-31');
		$this->assertSame(expected: ['sanne' => '1985-12-31', 'kees' => '1985-01-01', 'leap' => '1985-01-01'], actual: $written);

		$written = $accounts->seedBirthdays(entry: ['offsets' => ['sanne' => 1]], today: '2028-02-28');
		$this->assertSame(expected: ['sanne' => '1984-02-29'], actual: $written);
		$this->assertSame(expected: '1984-02-29', actual: $stored[IAccountManager::PROPERTY_BIRTHDATE]);
	}//end testBirthdaysAreWrittenFromToday()

	/**
	 * A group double that records its members.
	 *
	 * @param string $gid The group id.
	 *
	 * @return IGroup The group.
	 */
	private function group(string $gid): IGroup {
		$this->members[$gid] = [];
		$group = $this->createMock(originalClassName: IGroup::class);
		$group->method('getDisplayName')->willReturn($gid);
		$group->method('inGroup')->willReturnCallback(fn (IUser $u): bool => isset($this->members[$gid][$u->getUID()]));
		$group->method('addUser')->willReturnCallback(function (IUser $u) use ($gid): void {
			$this->members[$gid][$u->getUID()] = true;
		});
		$group->method('removeUser')->willReturnCallback(function (IUser $u) use ($gid): void {
			unset($this->members[$gid][$u->getUID()]);
		});
		$this->groups[$gid] = $group;
		return $group;
	}//end group()
	/**
	 * Missing names the users and groups that do not exist, and creates none.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/demo-seed-from-data-folder/specs/demo-data-showcases/spec.md
	 */
	public function testMissingNamesWhatDoesNotExist(): void {
		$seed = ['groups' => [['id' => 'team'], ['id' => 'absent-group']], 'users' => [['id' => 'present'], ['id' => 'absent']]];
		$this->users['present'] = $this->createMock(originalClassName: IUser::class);
		$this->groups['team']   = $this->createMock(originalClassName: IGroup::class);

		$this->assertSame(expected: ['user:absent', 'group:absent-group'], actual: $this->accounts->missing(seed: $seed));
		$this->assertSame(expected: ['present'], actual: array_keys($this->users));
	}//end testMissingNamesWhatDoesNotExist()

	/**
	 * A seed on existing accounts is recognised, and refused while one is missing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/demo-seed-from-data-folder/specs/demo-data-showcases/spec.md
	 */
	public function testUsesExistingChecksTheAccounts(): void {
		$seed = ['seedId' => 's', 'accounts' => DemoSeedAccounts::ACCOUNTS_EXISTING, 'groups' => [['id' => 'team']], 'users' => [['id' => 'present']]];
		$this->assertFalse(condition: $this->accounts->usesExisting(seed: ['groups' => [], 'users' => []]));

		try {
			$this->accounts->usesExisting(seed: $seed);
			$this->fail(message: 'A missing account must refuse the seed');
		} catch (\RuntimeException $e) {
			$this->assertStringContainsString(needle: 'user:present, group:team', haystack: $e->getMessage());
		}

		$this->users['present'] = $this->createMock(originalClassName: IUser::class);
		$this->groups['team']   = $this->createMock(originalClassName: IGroup::class);
		$this->assertTrue(condition: $this->accounts->usesExisting(seed: $seed));
	}//end testUsesExistingChecksTheAccounts()

	/**
	 * A user Nextcloud refuses to create stops the run with its id.
	 *
	 * @return void
	 */
	public function testARefusedUserStopsTheRun(): void {
		$userManager = $this->createMock(originalClassName: IUserManager::class);
		$userManager->method('get')->willReturn(null);
		$userManager->expects($this->once())->method('createUser')->with('pieter', 'pw')->willReturn(false);
		$accounts = new DemoSeedAccounts(userManager: $userManager, groupManager: $this->createMock(originalClassName: IGroupManager::class));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Could not create demo user pieter');
		$accounts->ensureUsers(seed: ['users' => [['id' => 'pieter']]], password: 'pw');
	}//end testARefusedUserStopsTheRun()

	/**
	 * A seeded e-mail address is written when it differs, and kept when it matches.
	 *
	 * @return void
	 */
	public function testTheSeededEmailIsWrittenOnlyWhenItDiffers(): void {
		$this->users['pieter'] = $this->createMock(originalClassName: IUser::class);
		$this->users['pieter']->method('getSystemEMailAddress')->willReturn(null);
		$this->users['pieter']->expects($this->once())->method('setSystemEMailAddress')->with('pieter@example.nl');
		$this->users['kees'] = $this->createMock(originalClassName: IUser::class);
		$this->users['kees']->method('getSystemEMailAddress')->willReturn('kees@example.nl');
		$this->users['kees']->expects($this->never())->method('setSystemEMailAddress');

		$seed = ['users' => [['id' => 'pieter', 'email' => 'pieter@example.nl'], ['id' => 'kees', 'email' => 'kees@example.nl']]];
		$this->assertSame(expected: [], actual: $this->accounts->ensureUsers(seed: $seed, password: 'pw'));
	}//end testTheSeededEmailIsWrittenOnlyWhenItDiffers()

	/**
	 * A profile whose fields are all empty never opens the account.
	 *
	 * @return void
	 */
	public function testAnEmptyProfileDoesNotTouchTheAccount(): void {
		$manager = $this->createMock(originalClassName: IAccountManager::class);
		$manager->expects($this->never())->method('getAccount');
		$userManager = $this->createMock(originalClassName: IUserManager::class);
		$userManager->method('get')->willReturn($this->createMock(originalClassName: IUser::class));
		$accounts = new DemoSeedAccounts(
			userManager: $userManager,
			groupManager: $this->createMock(originalClassName: IGroupManager::class),
			accountManager: $manager
		);

		$this->assertSame(expected: [], actual: $accounts->ensureUsers(seed: ['users' => [['id' => 'pieter', 'profile' => ['headline' => '']]]], password: 'pw'));
	}//end testAnEmptyProfileDoesNotTouchTheAccount()

	/**
	 * Without an account manager, or without offsets, no birthday is written.
	 *
	 * @return void
	 */
	public function testBirthdaysNeedAnAccountManagerAndOffsets(): void {
		$this->assertSame(expected: [], actual: $this->accounts->seedBirthdays(entry: ['offsets' => ['sanne' => 0]], today: '2027-12-31'));

		$manager = $this->createMock(originalClassName: IAccountManager::class);
		$manager->expects($this->never())->method('getAccount');
		$accounts = new DemoSeedAccounts(
			userManager: $this->createMock(originalClassName: IUserManager::class),
			groupManager: $this->createMock(originalClassName: IGroupManager::class),
			accountManager: $manager
		);
		$this->assertSame(expected: [], actual: $accounts->seedBirthdays(entry: ['offsets' => []], today: '2027-12-31'));
	}//end testBirthdaysNeedAnAccountManagerAndOffsets()
}//end class
