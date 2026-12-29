<?php

/**
 * Tests for DemoSeedUserSettings: Nextcloud's own settings for a seed's accounts, written and put back.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 * @spec      openspec/changes/seed-accounts-share-cast-settings/specs/demo-data-showcases/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Service\DemoSeedUserSettings;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;

class DemoSeedUserSettingsTest extends TestCase {

	/**
	 * A user settings store kept in an array, keyed `user|app|key`.
	 *
	 * @param array<string, string> $store The store, by reference.
	 *
	 * @return IConfig
	 */
	private function config(array &$store): IConfig {
		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturnCallback(
			static function (string $userId, string $appName, string $key, $default='') use (&$store) {
				return ($store[$userId.'|'.$appName.'|'.$key] ?? $default);
			}
		);
		$config->method('setUserValue')->willReturnCallback(
			static function (string $userId, string $appName, string $key, $value) use (&$store): void {
				$store[$userId.'|'.$appName.'|'.$key] = (string)$value;
			}
		);
		$config->method('deleteUserValue')->willReturnCallback(
			static function (string $userId, string $appName, string $key) use (&$store): void {
				unset($store[$userId.'|'.$appName.'|'.$key]);
			}
		);
		return $config;
	}//end config()

	public function testEverySeedAccountGetsEachListedSettingAndRevertPutsTheOldValuesBack(): void {
		$store    = ['nieuw|firstrunwizard|show' => '1'];
		$settings = new DemoSeedUserSettings(config: $this->config($store));
		$wanted   = [
			['app' => 'firstrunwizard', 'key' => 'show', 'value' => '0'],
			['app' => 'weather_status', 'key' => 'lat', 'value' => '51.8133'],
			['app' => 'decidiq', 'key' => 'pref_support-dialog-seen', 'value' => '1'],
		];

		$record = $settings->apply(users: ['hanneke', 'nieuw'], settings: $wanted);

		$this->assertSame('0', $store['hanneke|firstrunwizard|show']);
		$this->assertSame('0', $store['nieuw|firstrunwizard|show']);
		$this->assertSame('51.8133', $store['nieuw|weather_status|lat']);
		$this->assertSame('1', $store['hanneke|decidiq|pref_support-dialog-seen']);
		$this->assertCount(6, $record);

		$settings->restore(record: $record);

		$this->assertSame(['nieuw|firstrunwizard|show' => '1'], $store);
	}//end testEverySeedAccountGetsEachListedSettingAndRevertPutsTheOldValuesBack()

	public function testAValueThatAlreadyMatchesIsNotWrittenOrRecorded(): void {
		$store    = ['hanneke|weather_status|mode' => '2'];
		$settings = new DemoSeedUserSettings(config: $this->config($store));

		$record = $settings->apply(users: ['hanneke'], settings: [['app' => 'weather_status', 'key' => 'mode', 'value' => '2']]);

		$this->assertSame([], $record);
	}//end testAValueThatAlreadyMatchesIsNotWrittenOrRecorded()

	public function testARevertLeavesAValueThatChangedAfterTheSeedWroteIt(): void {
		$store    = [];
		$settings = new DemoSeedUserSettings(config: $this->config($store));
		$record   = $settings->apply(users: ['hanneke'], settings: [['app' => 'weather_status', 'key' => 'address', 'value' => 'Zuiddrecht']]);
		$store['hanneke|weather_status|address'] = 'Rotterdam';

		$settings->restore(record: $record);

		$this->assertSame('Rotterdam', $store['hanneke|weather_status|address']);
	}//end testARevertLeavesAValueThatChangedAfterTheSeedWroteIt()

	public function testASettingOffTheListRefusesTheWholeCallBeforeAnythingIsWritten(): void {
		$store    = [];
		$settings = new DemoSeedUserSettings(config: $this->config($store));

		try {
			$settings->apply(
				users: ['hanneke'],
				settings: [
					['app' => 'weather_status', 'key' => 'lat', 'value' => '1'],
					['app' => 'theming', 'key' => 'background', 'value' => 'x'],
				]
			);
			$this->fail('The setting off the list was accepted.');
		} catch (InvalidArgumentException $error) {
			$this->assertStringContainsString('theming background', $error->getMessage());
		}

		$this->assertSame([], $store);
	}//end testASettingOffTheListRefusesTheWholeCallBeforeAnythingIsWritten()

	public function testOnlyTheListedKeysAreAccepted(): void {
		$this->assertTrue(DemoSeedUserSettings::isListed(app: 'firstrunwizard', key: 'show'));
		$this->assertTrue(DemoSeedUserSettings::isListed(app: 'portaliq', key: 'support-dialog-seen'));
		$this->assertFalse(DemoSeedUserSettings::isListed(app: 'firstrunwizard', key: 'wizard_enabled'));
		$this->assertFalse(DemoSeedUserSettings::isListed(app: '', key: 'support-dialog-seen'));
	}//end testOnlyTheListedKeysAreAccepted()
}//end class
