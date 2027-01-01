<?php

/**
 * DemoSeedPreferencesTest
 *
 * The demo seed sets and clears a demo user's preferences: the dashboard that
 * opens first, the tour mark (never moved back to an older tour), the hidden
 * dashboards and the reset.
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

use OCA\LaunchPad\Service\DashboardService;
use OCA\LaunchPad\Service\DemoSeedPreferences;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/demo-data-showcases/spec.md
 */
#[CoversClass(DemoSeedPreferences::class)]
class DemoSeedPreferencesTest extends TestCase {
	/**
	 * The user values the seed wrote, keyed by user and key.
	 *
	 * @var array<string, string>
	 */
	private array $values = [];

	/**
	 * Builds the seed preferences over an in-memory user config.
	 *
	 * @return DemoSeedPreferences The seed preferences.
	 */
	private function preferences(): DemoSeedPreferences {
		$config = $this->createStub(type: IConfig::class);
		$config->method('setUserValue')->willReturnCallback(
			function (string $user, string $app, string $key, mixed $value): void {
				$this->values[$user.'|'.$key] = (string) $value;
			}
		);
		$config->method('getUserValue')->willReturnCallback(
			fn (string $user, string $app, string $key, string $default=''): string => ($this->values[$user.'|'.$key] ?? $default)
		);
		$config->method('deleteUserValue')->willReturnCallback(
			function (string $user, string $app, string $key): void {
				unset($this->values[$user.'|'.$key]);
			}
		);

		return new DemoSeedPreferences(config: $config);
	}//end preferences()

	/**
	 * The default dashboard and a tour mark land under their documented keys.
	 *
	 * @return void
	 */
	public function testDefaultDashboardAndTourMarkUseTheirKeys(): void {
		$preferences = $this->preferences();
		$preferences->setDefaultDashboard(userId: 'ana', uuid: 'dash-1');
		$preferences->markTourSeen(userId: 'ana', version: '3');

		$this->assertSame(expected: 'dash-1', actual: $this->values['ana|default_dashboard_uuid']);
		$this->assertSame(expected: '3', actual: $this->values['ana|pref_walkthroughcompletedversion']);
	}//end testDefaultDashboardAndTourMarkUseTheirKeys()

	/**
	 * A seed marks the tour seen, but never moves a reader back to an older one.
	 *
	 * @return void
	 */
	public function testTourIsNotMovedBackToAnOlderVersion(): void {
		$preferences = $this->preferences();

		$preferences->markTourSeenAtLeast(userId: 'ana', version: '2');
		$this->assertSame(expected: '2', actual: $this->values['ana|pref_walkthroughcompletedversion']);

		$preferences->markTourSeenAtLeast(userId: 'ana', version: '3');
		$this->assertSame(expected: '3', actual: $this->values['ana|pref_walkthroughcompletedversion']);

		$preferences->markTourSeenAtLeast(userId: 'ana', version: '1');
		$this->assertSame(expected: '3', actual: $this->values['ana|pref_walkthroughcompletedversion']);

		$preferences->markTourSeenAtLeast(userId: 'ana', version: '3');
		$this->assertSame(expected: '3', actual: $this->values['ana|pref_walkthroughcompletedversion']);
	}//end testTourIsNotMovedBackToAnOlderVersion()

	/**
	 * A non-numeric stored mark is replaced by the version.
	 *
	 * @return void
	 */
	public function testNonNumericMarkIsReplaced(): void {
		$preferences = $this->preferences();
		$preferences->markTourSeen(userId: 'ana', version: 'old');

		$preferences->markTourSeenAtLeast(userId: 'ana', version: '2');

		$this->assertSame(expected: '2', actual: $this->values['ana|pref_walkthroughcompletedversion']);
	}//end testNonNumericMarkIsReplaced()

	/**
	 * Hidden dashboards are stored as a JSON list; an empty list clears them.
	 *
	 * @return void
	 */
	public function testHiddenDashboardsAreStoredAsAListAndAnEmptyListClearsThem(): void {
		$preferences = $this->preferences();
		$key         = 'ana|'.DashboardService::HIDDEN_DASHBOARDS_PREF_KEY;

		$preferences->hideDashboards(userId: 'ana', uuids: [5 => 'a', 9 => 'b']);
		$this->assertSame(expected: '["a","b"]', actual: $this->values[$key]);

		$preferences->hideDashboards(userId: 'ana', uuids: []);
		$this->assertArrayNotHasKey(key: $key, array: $this->values);
	}//end testHiddenDashboardsAreStoredAsAListAndAnEmptyListClearsThem()

	/**
	 * Clearing removes the dashboard choices and the tour progress of one user only.
	 *
	 * @return void
	 */
	public function testClearRemovesOneUsersChoicesAndTourProgress(): void {
		$preferences = $this->preferences();
		foreach (['ana', 'bob'] as $user) {
			$preferences->setDefaultDashboard(userId: $user, uuid: 'd');
			$preferences->markTourSeen(userId: $user, version: '1');
			$preferences->hideDashboards(userId: $user, uuids: ['x']);
			$this->values[$user.'|active_dashboard_uuid'] = 'd';
		}

		$preferences->clear(userId: 'ana');

		$anaKeys = array_filter(
			array: array_keys(array: $this->values),
			callback: static fn (string $key): bool => str_starts_with(haystack: $key, needle: 'ana|')
		);
		$this->assertSame(expected: [], actual: $anaKeys);
		$this->assertCount(expectedCount: 4, haystack: $this->values);
	}//end testClearRemovesOneUsersChoicesAndTourProgress()
}//end class
