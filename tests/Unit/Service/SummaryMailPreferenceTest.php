<?php

/**
 * SummaryMailPreference test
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

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\LaunchPad\Service\SummaryMailPreference;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A person's summary mail choice (off, daily or weekly), when the last one
 * went out and which time zone it is read in.
 *
 * @spec openspec/changes/archive/2026-11-25-personal-settings-dialog/specs/personal-settings/spec.md
 */
#[CoversClass(SummaryMailPreference::class)]
class SummaryMailPreferenceTest extends TestCase {

	/**
	 * A user-value store in memory: user => app => key => value.
	 *
	 * @param array<string, array<string, array<string, string>>> $store The stored values.
	 *
	 * @return IConfig The config.
	 */
	private function configWith(array &$store): IConfig {
		$config = $this->createStub(IConfig::class);
		$config->method('getUserValue')->willReturnCallback(
			static function (string $user, string $app, string $key, string $default = '') use (&$store): string {
				return ($store[$user][$app][$key] ?? $default);
			}
		);
		$config->method('setUserValue')->willReturnCallback(
			static function (string $user, string $app, string $key, string $value) use (&$store): void {
				$store[$user][$app][$key] = $value;
			}
		);
		$config->method('getUsersForUserValue')->willReturnCallback(
			static function (string $app, string $key, string $value) use (&$store): array {
				$found = [];
				foreach ($store as $user => $apps) {
					if (($apps[$app][$key] ?? null) === $value) {
						$found[] = $user;
					}
				}

				return $found;
			}
		);

		return $config;
	}//end configWith()

	/**
	 * Nobody has summary mail until they choose it, and an unknown stored value reads as off.
	 *
	 * @return void
	 */
	public function testFrequencyDefaultsToOffAndIgnoresUnknownValues(): void {
		$store = ['bob' => ['launchpad' => [SummaryMailPreference::KEY_FREQUENCY => 'hourly']]];
		$prefs = new SummaryMailPreference(config: $this->configWith(store: $store));

		self::assertSame('off', $prefs->frequency(userId: 'alice'));
		self::assertSame('off', $prefs->frequency(userId: 'bob'));
	}//end testFrequencyDefaultsToOffAndIgnoresUnknownValues()

	/**
	 * A chosen frequency is stored, read back and found by the users with it.
	 *
	 * @return void
	 */
	public function testSetFrequencyStoresItAndListsTheUsersWithIt(): void {
		$store = [];
		$prefs = new SummaryMailPreference(config: $this->configWith(store: $store));

		self::assertSame('daily', $prefs->setFrequency(userId: 'alice', frequency: 'daily'));
		$prefs->setFrequency(userId: 'bob', frequency: 'weekly');
		$prefs->setFrequency(userId: 'carol', frequency: 'daily');

		self::assertSame('daily', $prefs->frequency(userId: 'alice'));
		self::assertSame(['alice', 'carol'], $prefs->usersWith(frequency: 'daily'));
		self::assertSame(['bob'], $prefs->usersWith(frequency: 'weekly'));
		self::assertSame([], $prefs->usersWith(frequency: 'off'));
	}//end testSetFrequencyStoresItAndListsTheUsersWithIt()

	/**
	 * A frequency outside off, daily and weekly is refused and nothing is stored.
	 *
	 * @return void
	 */
	public function testSetFrequencyRefusesAnUnknownOne(): void {
		$store = [];
		$prefs = new SummaryMailPreference(config: $this->configWith(store: $store));

		try {
			$prefs->setFrequency(userId: 'alice', frequency: 'hourly');
			self::fail('An unknown frequency must be refused.');
		} catch (InvalidArgumentException $error) {
			self::assertSame('Unknown summary frequency: hourly', $error->getMessage());
		}

		self::assertSame([], $store);
	}//end testSetFrequencyRefusesAnUnknownOne()

	/**
	 * The person's own time zone is used; an unknown or missing one falls back to the server's.
	 *
	 * @return void
	 */
	public function testTimeZoneIsThePersonsOwnOrTheServers(): void {
		$store = [
			'alice' => ['core' => ['timezone' => 'Europe/Amsterdam']],
			'bob'   => ['core' => ['timezone' => 'Mars/Olympus']],
		];
		$prefs = new SummaryMailPreference(config: $this->configWith(store: $store));

		self::assertSame('Europe/Amsterdam', $prefs->timeZoneOf(userId: 'alice')->getName());
		self::assertSame(date_default_timezone_get(), $prefs->timeZoneOf(userId: 'bob')->getName());
		self::assertSame(date_default_timezone_get(), $prefs->timeZoneOf(userId: 'carol')->getName());
	}//end testTimeZoneIsThePersonsOwnOrTheServers()

	/**
	 * The time the last summary went out is stored and read back, and a missing or broken one reads as never.
	 *
	 * @return void
	 */
	public function testLastSentRoundTripsAndReadsGarbageAsNever(): void {
		$store = ['bob' => ['launchpad' => [SummaryMailPreference::KEY_LAST_SENT => 'yesterday']]];
		$prefs = new SummaryMailPreference(config: $this->configWith(store: $store));

		self::assertNull($prefs->lastSent(userId: 'alice'));
		self::assertNull($prefs->lastSent(userId: 'bob'));

		$sentAt = new DateTimeImmutable('2026-12-28T07:30:00+01:00');
		$prefs->recordSent(userId: 'alice', sentAt: $sentAt);

		self::assertSame('2026-12-28T07:30:00+01:00', $store['alice']['launchpad'][SummaryMailPreference::KEY_LAST_SENT]);
		self::assertEquals($sentAt, $prefs->lastSent(userId: 'alice'));
	}//end testLastSentRoundTripsAndReadsGarbageAsNever()
}//end class
