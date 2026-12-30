<?php

/**
 * Unit tests for WalkthroughPreferencesFirstLoad.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\WalkthroughPreferencesFirstLoad;
use OCA\LaunchPad\Service\PreferenceKey;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The walkthrough state a page reads on its first load, and every stored preference.
 */
#[CoversClass(WalkthroughPreferencesFirstLoad::class)]
#[UsesClass(PreferenceKey::class)]
final class WalkthroughPreferencesFirstLoadTest extends TestCase {

	/**
	 * The loader over a user's stored launchpad values.
	 *
	 * @param array<string, string> $values The stored values by key, for user alice.
	 *
	 * @return WalkthroughPreferencesFirstLoad
	 */
	private function loader(array $values): WalkthroughPreferencesFirstLoad {
		$config = $this->createStub(type: IConfig::class);
		$config->method('getUserKeys')->willReturnCallback(
			static function (string $userId, string $appName) use ($values): array {
				if ($userId !== 'alice' || $appName !== 'launchpad') {
					return [];
				}

				return array_keys($values);
			}
		);
		$config->method('getUserValue')->willReturnCallback(
			static function (string $userId, string $appName, string $key, mixed $default = '') use ($values): string {
				if ($userId !== 'alice' || $appName !== 'launchpad') {
					return (string)$default;
				}

				return ($values[$key] ?? (string)$default);
			}
		);

		return new WalkthroughPreferencesFirstLoad(config: $config, keys: new PreferenceKey());
	}//end loader()

	/**
	 * The seen version and the progress come from their stored preference keys.
	 *
	 * @return void
	 */
	public function testTheFirstLoadReadsTheSeenVersionAndTheProgress(): void {
		$loader = $this->loader(
			values: [
				'pref_walkthrough_completed_version'          => 'must-not-be-read',
				'pref_walkthroughcompletedversion'            => '2.1',
				'pref_walkthroughcompletedversion-progress'   => 'step-3',
			]
		);

		$this->assertSame(expected: ['seen' => '2.1', 'progress' => 'step-3'], actual: $loader->firstLoad(userId: 'alice'));
	}//end testTheFirstLoadReadsTheSeenVersionAndTheProgress()

	/**
	 * A user who never saw the walkthrough gets null for both, not an empty string.
	 *
	 * @return void
	 */
	public function testNothingStoredIsNull(): void {
		$this->assertSame(expected: ['seen' => null, 'progress' => null], actual: $this->loader(values: [])->firstLoad(userId: 'alice'));
	}//end testNothingStoredIsNull()

	/**
	 * Without a user there is nothing to load.
	 *
	 * @return void
	 */
	public function testNoUserLoadsNothing(): void {
		$loader = $this->loader(values: ['pref_walkthroughcompletedversion' => '2.1', 'pref_theme' => 'dark']);

		$this->assertNull(actual: $loader->firstLoad(userId: ''));
		$this->assertNull(actual: $loader->everyPreference(userId: ''));
	}//end testNoUserLoadsNothing()

	/**
	 * Every preference is the `pref_` keys without their prefix; other keys and empty values are left out.
	 *
	 * @return void
	 */
	public function testEveryPreferenceIsThePrefixedKeysWithoutThePrefix(): void {
		$loader = $this->loader(
			values: [
				'pref_theme'       => 'dark',
				'pref_density'     => 'compact',
				'pref_empty'       => '',
				'installed_version' => '3.0.0',
				'mypref_other'     => 'x',
			]
		);

		$values = $loader->everyPreference(userId: 'alice');

		$this->assertIsObject(actual: $values['values']);
		$this->assertSame(expected: ['theme' => 'dark', 'density' => 'compact'], actual: (array)$values['values']);
	}//end testEveryPreferenceIsThePrefixedKeysWithoutThePrefix()

	/**
	 * A user with no preferences gets an empty object, so the answer stays a json object.
	 *
	 * @return void
	 */
	public function testNoPreferencesIsAnEmptyObject(): void {
		$values = $this->loader(values: ['installed_version' => '3.0.0'])->everyPreference(userId: 'alice');

		$this->assertSame(expected: '{"values":{}}', actual: json_encode(value: $values));
	}//end testNoPreferencesIsAnEmptyObject()
}//end class
