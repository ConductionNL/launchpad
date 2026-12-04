<?php

/**
 * DemoSeedTourSeenTest
 *
 * A demo seed marks the current tour seen for its whole cast: the users it
 * lists and every member of its groups, at the newer of the seed's and the
 * manifest's tour version, never a first-run user, and never lowering a
 * version a user already has.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-a-demo-seed-marks-the-current-tour-seen-for-its-whole-cast
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\DemoSeedFirstRun;
use OCA\LaunchPad\Service\DemoSeedPreferences;
use OCA\LaunchPad\Service\ShowcasePlatform;
use OCA\LaunchPad\Service\ShowcaseStores;
use OCP\Dashboard\IManager;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\Lock\ILockingProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for DemoSeedFirstRun::markTourSeenForSeed().
 */
class DemoSeedTourSeenTest extends TestCase {

	/** @var array<string, string> The stored tour versions per user. */
	private array $prefs = [];

	/** @var string A manifest written for the test. */
	private string $manifest = '';

	/**
	 * Clean up the manifest.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if ($this->manifest !== '' && is_file(filename: $this->manifest) === true) {
			unlink(filename: $this->manifest);
		}
	}//end tearDown()

	/**
	 * A seed written for tour 2 marks its cast seen at the manifest's tour 3,
	 * group members included, and leaves the first-run user alone.
	 *
	 * @return void
	 */
	public function testTheCastSeesTheManifestsTourAsSeen(): void {
		$firstRun = $this->firstRun(manifestVersion: 3, members: ['medewerkers' => ['marleen.postma', 'pieter', 'nieuw']]);

		$marked = $firstRun->markTourSeenForSeed(
			users: [['id' => 'pieter'], ['id' => 'nieuw', 'firstRun' => true]],
			groups: [['id' => 'medewerkers'], ['id' => 'unknown-group']],
			seedVersion: '2'
		);

		$this->assertSame(expected: ['pieter', 'marleen.postma'], actual: $marked);
		$this->assertSame(expected: '3', actual: $this->prefs['pieter']);
		$this->assertSame(expected: '3', actual: $this->prefs['marleen.postma']);
		$this->assertArrayNotHasKey(key: 'nieuw', array: $this->prefs);
	}//end testTheCastSeesTheManifestsTourAsSeen()

	/**
	 * A seed that names no version still marks the manifest's.
	 *
	 * @return void
	 */
	public function testASeedWithoutAVersionTakesTheManifests(): void {
		$firstRun = $this->firstRun(manifestVersion: 3, members: []);

		$firstRun->markTourSeenForSeed(users: [['id' => 'sanne.verhoeven']], groups: [], seedVersion: '');

		$this->assertSame(expected: '3', actual: $this->prefs['sanne.verhoeven']);
	}//end testASeedWithoutAVersionTakesTheManifests()

	/**
	 * A user who saw a newer tour keeps it.
	 *
	 * @return void
	 */
	public function testANewerVersionIsNeverLowered(): void {
		$firstRun             = $this->firstRun(manifestVersion: 3, members: []);
		$this->prefs['karin'] = '4';

		$firstRun->markTourSeenForSeed(users: [['id' => 'karin']], groups: [], seedVersion: '2');

		$this->assertSame(expected: '4', actual: $this->prefs['karin']);
	}//end testANewerVersionIsNeverLowered()

	/**
	 * The newest version wins, compared as numbers.
	 *
	 * @return void
	 */
	public function testTheNewestVersionIsComparedAsANumber(): void {
		$this->assertSame(expected: '10', actual: DemoSeedFirstRun::newestVersion(versions: ['9', '10', '']));
		$this->assertSame(expected: '', actual: DemoSeedFirstRun::newestVersion(versions: ['', 'x']));
	}//end testTheNewestVersionIsComparedAsANumber()

	/**
	 * The shipped manifest declares the tour version a seed is marked at.
	 *
	 * @return void
	 */
	public function testTheShippedManifestDeclaresATourVersion(): void {
		$firstRun = new DemoSeedFirstRun(
			stores: $this->stores(),
			preferences: new DemoSeedPreferences(config: $this->config()),
			platform: $this->platform()
		);

		$this->assertMatchesRegularExpression(pattern: '/^\d+$/', string: $firstRun->manifestTourVersion());
	}//end testTheShippedManifestDeclaresATourVersion()

	/**
	 * A DemoSeedFirstRun over a written manifest and a group manager.
	 *
	 * @param integer                              $manifestVersion The manifest's tour version.
	 * @param array<string, array<int, string>>    $members         Group id to member ids.
	 *
	 * @return DemoSeedFirstRun
	 */
	private function firstRun(int $manifestVersion, array $members): DemoSeedFirstRun {
		$this->manifest = (string)tempnam(directory: sys_get_temp_dir(), prefix: 'lp-manifest');
		file_put_contents(filename: $this->manifest, data: (string)json_encode(value: ['walkthrough' => ['version' => $manifestVersion]]));

		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('get')->willReturnCallback(function (string $gid) use ($members): ?IGroup {
			if (isset($members[$gid]) === false) {
				return null;
			}

			$users = [];
			foreach ($members[$gid] as $uid) {
				$user = $this->createMock(originalClassName: IUser::class);
				$user->method('getUID')->willReturn(value: $uid);
				$users[] = $user;
			}

			$group = $this->createMock(originalClassName: IGroup::class);
			$group->method('getUsers')->willReturn(value: $users);
			return $group;
		});

		return new DemoSeedFirstRun(
			stores: $this->stores(),
			preferences: new DemoSeedPreferences(config: $this->config()),
			platform: $this->platform(),
			groups: $groups,
			manifest: $this->manifest
		);
	}//end firstRun()

	/**
	 * A config over $this->prefs.
	 *
	 * @return IConfig
	 */
	private function config(): IConfig {
		$config = $this->createMock(originalClassName: IConfig::class);
		$config->method('getUserValue')->willReturnCallback(
			fn (string $user, string $app, string $key, $default=''): string => $this->prefs[$user] ?? (string)$default
		);
		$config->method('setUserValue')->willReturnCallback(function (string $user, string $app, string $key, string $value): void {
			$this->prefs[$user] = $value;
		});
		return $config;
	}//end config()

	/**
	 * Unused stores.
	 *
	 * @return ShowcaseStores
	 */
	private function stores(): ShowcaseStores {
		return new ShowcaseStores(
			dashboardMapper: $this->createMock(originalClassName: DashboardMapper::class),
			placementMapper: $this->createMock(originalClassName: WidgetPlacementMapper::class),
			db: $this->createMock(originalClassName: IDBConnection::class),
			lockingProvider: $this->createMock(originalClassName: ILockingProvider::class)
		);
	}//end stores()

	/**
	 * An unused platform.
	 *
	 * @return ShowcasePlatform
	 */
	private function platform(): ShowcasePlatform {
		return new ShowcasePlatform(
			appConfig: $this->createMock(originalClassName: IAppConfig::class),
			dashboardManager: $this->createMock(originalClassName: IManager::class),
			urlGenerator: $this->createMock(originalClassName: IURLGenerator::class)
		);
	}//end platform()
}//end class
