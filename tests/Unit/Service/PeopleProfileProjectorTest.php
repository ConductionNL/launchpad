<?php

/**
 * PeopleProfileProjectorTest
 *
 * The profile card of one person: base fields, the account fields the
 * viewer may see, birthdate normalisation and the days to a visible birthday.
 *
 * @category  Test
 * @package   Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use Exception;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\PeopleProfileProjector;
use OCA\LaunchPad\Service\ProfileAudience;
use OCA\LaunchPad\Service\ProfileFieldService;
use OCP\Accounts\IAccount;
use OCP\Accounts\IAccountManager;
use OCP\Accounts\IAccountProperty;
use OCP\IURLGenerator;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for PeopleProfileProjector.
 */
class PeopleProfileProjectorTest extends TestCase {

	/**
	 * Build the projector over one account whose properties are given.
	 *
	 * @param array<string, array{0: string, 1: string}>|null $properties Property => [value, scope]; null: the account cannot be read.
	 * @param string[]                                        $hiddenFrom Scopes the viewer may not see.
	 *
	 * @return PeopleProfileProjector
	 */
	private function projector(?array $properties, array $hiddenFrom = []): PeopleProfileProjector {
		$accounts = $this->createStub(IAccountManager::class);
		if ($properties === null) {
			$accounts->method('getAccount')->willThrowException(new Exception('no account'));
		} else {
			$account = $this->createStub(IAccount::class);
			$account->method('getProperty')->willReturnCallback(
				function (string $property) use ($properties): IAccountProperty {
					if (isset($properties[$property]) === false) {
						throw new Exception('unknown property');
					}

					$prop = $this->createStub(IAccountProperty::class);
					$prop->method('getValue')->willReturn($properties[$property][0]);
					$prop->method('getScope')->willReturn($properties[$property][1]);
					return $prop;
				}
			);
			$accounts->method('getAccount')->willReturn($account);
		}

		$urls = $this->createStub(IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturnCallback(
			static fn (string $route, array $args = []): string => 'https://example.test/' . $route . '?' . http_build_query($args)
		);

		$templates = $this->createStub(AdminTemplateService::class);
		$templates->method('getUserGroupIdsFor')->willReturn([3 => 'sales', 7 => 'admin']);

		$fields = $this->createStub(ProfileFieldService::class);
		$fields->method('scopeAllows')->willReturnCallback(
			static fn (?string $scope, ?string $viewerId, string $ownerId): bool => in_array($scope, $hiddenFrom, true) === false || $viewerId === $ownerId
		);

		return new PeopleProfileProjector(
			accountManager: $accounts,
			urlGenerator: $urls,
			adminTemplateService: $templates,
			profileFields: $fields
		);
	}//end projector()

	/**
	 * A user with the given id, display name and email.
	 *
	 * @param string $uid   User id.
	 * @param string $email Email address, '' for none.
	 *
	 * @return IUser
	 */
	private function user(string $uid, string $email = ''): IUser {
		$user = $this->createStub(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$user->method('getDisplayName')->willReturn(ucfirst($uid));
		$user->method('getEMailAddress')->willReturn($email);
		return $user;
	}//end user()

	/**
	 * The card carries the id, name, avatar URL, groups, email and the
	 * visible account fields; a private field shows to its owner only.
	 *
	 * @return void
	 */
	public function testProfileHoldsBaseAndVisibleFields(): void {
		$projector = $this->projector(
			[
				IAccountManager::PROPERTY_PHONE => ['+31 6 1234', 'private'],
				IAccountManager::PROPERTY_ROLE => ['Developer', 'contacts'],
				IAccountManager::PROPERTY_ADDRESS => ['', 'contacts'],
			],
			['private']
		);

		$profile = $projector->buildUserProfile(user: $this->user('anna', 'anna@example.test'), audience: new ProfileAudience(showBirthdays: true, viewerId: 'bob'));

		$this->assertSame('anna', $profile['uid']);
		$this->assertSame('Anna', $profile['displayName']);
		$this->assertSame('https://example.test/core.avatar.getAvatar?userId=anna&size=128', $profile['avatarUrl']);
		$this->assertSame(['sales', 'admin'], $profile['groups']);
		$this->assertSame('anna@example.test', $profile['email']);
		$this->assertSame('Developer', $profile[IAccountManager::PROPERTY_ROLE]);
		$this->assertArrayNotHasKey(IAccountManager::PROPERTY_PHONE, $profile);
		$this->assertArrayNotHasKey(IAccountManager::PROPERTY_ADDRESS, $profile);

		$own = $projector->buildUserProfile(user: $this->user('anna'), audience: new ProfileAudience(showBirthdays: true, viewerId: 'anna'));
		$this->assertSame('+31 6 1234', $own[IAccountManager::PROPERTY_PHONE]);
		$this->assertArrayNotHasKey('email', $own);
	}//end testProfileHoldsBaseAndVisibleFields()

	/**
	 * The birthdate shows as ISO only when birthdays are on, and an
	 * unparsable one is left out.
	 *
	 * @return void
	 */
	public function testBirthdateIsNormalisedAndFollowsTheSwitch(): void {
		$projector = $this->projector([IAccountManager::PROPERTY_BIRTHDATE => ['10-06-1990', 'contacts']]);

		$on = $projector->buildUserProfile(user: $this->user('anna'), audience: new ProfileAudience(showBirthdays: true, viewerId: 'bob'));
		$this->assertSame('1990-06-10', $on['birthdate']);

		$off = $projector->buildUserProfile(user: $this->user('anna'), audience: new ProfileAudience(showBirthdays: false, viewerId: 'bob'));
		$this->assertArrayNotHasKey('birthdate', $off);

		$bad = $this->projector([IAccountManager::PROPERTY_BIRTHDATE => ['not a date', 'contacts']]);
		$this->assertArrayNotHasKey('birthdate', $bad->buildUserProfile(user: $this->user('anna'), audience: new ProfileAudience(showBirthdays: true, viewerId: 'bob')));
	}//end testBirthdateIsNormalisedAndFollowsTheSwitch()

	/**
	 * An unreadable account gives the base card without account fields.
	 *
	 * @return void
	 */
	public function testUnreadableAccountGivesBaseCardOnly(): void {
		$profile = $this->projector(null)->buildUserProfile(user: $this->user('anna'), audience: new ProfileAudience(showBirthdays: true, viewerId: 'bob'));

		$this->assertSame(['uid', 'displayName', 'avatarUrl', 'groups'], array_keys($profile));
	}//end testUnreadableAccountGivesBaseCardOnly()

	/**
	 * Days to a birthday count only when the viewer may see the birthdate.
	 *
	 * @return void
	 */
	public function testDaysToVisibleBirthday(): void {
		$today = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
		$birthdate = '1980-' . $today->format('m-d');

		$visible = $this->projector([IAccountManager::PROPERTY_BIRTHDATE => [$birthdate, 'contacts']], ['private']);
		$this->assertSame(0, $visible->daysToVisibleBirthday(user: $this->user('anna'), viewerId: 'bob'));

		$hidden = $this->projector([IAccountManager::PROPERTY_BIRTHDATE => [$birthdate, 'private']], ['private']);
		$this->assertNull($hidden->daysToVisibleBirthday(user: $this->user('anna'), viewerId: 'bob'));
		$this->assertSame(0, $hidden->daysToVisibleBirthday(user: $this->user('anna'), viewerId: 'anna'));

		$this->assertNull($this->projector(null)->daysToVisibleBirthday(user: $this->user('anna'), viewerId: 'bob'));
	}//end testDaysToVisibleBirthday()
}//end class
