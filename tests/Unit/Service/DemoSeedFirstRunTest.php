<?php

/**
 * DemoSeedFirstRun test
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

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Event\DashboardDeletedEvent;
use OCA\LaunchPad\Service\DashboardService;
use OCA\LaunchPad\Service\DemoSeedFirstRun;
use OCA\LaunchPad\Service\DemoSeedPreferences;
use OCA\LaunchPad\Service\ShowcasePlatform;
use OCA\LaunchPad\Service\ShowcaseStores;
use OCP\Dashboard\IManager;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\Lock\ILockingProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The first-run reset and the tour bookkeeping of the demo seed.
 */
#[CoversClass(\OCA\LaunchPad\Service\DemoSeedFirstRun::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Event\DashboardDeletedEvent::class)]
#[UsesClass(\OCA\LaunchPad\Service\DemoSeedPreferences::class)]
#[UsesClass(\OCA\LaunchPad\Service\ShowcasePlatform::class)]
#[UsesClass(\OCA\LaunchPad\Service\ShowcaseStores::class)]
class DemoSeedFirstRunTest extends TestCase {

	/** @var DashboardMapper&MockObject */
	private $dashboardMapper;

	/** @var WidgetPlacementMapper&MockObject */
	private $placementMapper;

	/** @var IConfig&MockObject */
	private $config;

	/**
	 * Temporary manifest files to remove.
	 *
	 * @var string[]
	 */
	private array $files = [];

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->dashboardMapper = $this->createMock(DashboardMapper::class);
		$this->placementMapper = $this->createMock(WidgetPlacementMapper::class);
		$this->config          = $this->createMock(IConfig::class);
	}//end setUp()

	/**
	 * Remove the temporary manifests.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->files as $file) {
			@unlink($file);
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * A manifest file with the given content.
	 *
	 * @param string $content The content.
	 *
	 * @return string The path.
	 */
	private function manifest(string $content): string {
		$path = tempnam(sys_get_temp_dir(), 'lp-manifest-');
		file_put_contents($path, $content);
		$this->files[] = $path;

		return $path;
	}//end manifest()

	/**
	 * The object under test.
	 *
	 * @param string                $manifest   The manifest path.
	 * @param IGroupManager|null    $groups     The group manager.
	 * @param IEventDispatcher|null $dispatcher The event dispatcher.
	 *
	 * @return DemoSeedFirstRun
	 */
	private function firstRun(string $manifest, ?IGroupManager $groups = null, ?IEventDispatcher $dispatcher = null): DemoSeedFirstRun {
		return new DemoSeedFirstRun(
			stores: new ShowcaseStores(
				dashboardMapper: $this->dashboardMapper,
				placementMapper: $this->placementMapper,
				db: $this->createMock(IDBConnection::class),
				lockingProvider: $this->createMock(ILockingProvider::class)
			),
			preferences: new DemoSeedPreferences(config: $this->config),
			platform: new ShowcasePlatform(
				appConfig: $this->createMock(IAppConfig::class),
				dashboardManager: $this->createMock(IManager::class),
				urlGenerator: $this->createMock(IURLGenerator::class),
				eventDispatcher: $dispatcher
			),
			groups: $groups,
			manifest: $manifest
		);
	}//end firstRun()

	/**
	 * Marking the tour seen stores the version for the user.
	 *
	 * @return void
	 */
	public function testMarkTourSeenStoresTheVersion(): void {
		$this->config->expects($this->once())->method('setUserValue')
			->with('alice', 'launchpad', DemoSeedPreferences::WALKTHROUGH_PREF_KEY, '3');

		$this->firstRun(manifest: '/nonexistent/manifest.json')->markTourSeen(userId: 'alice', version: '3');
	}//end testMarkTourSeenStoresTheVersion()

	/**
	 * A missing, unparseable or non-scalar manifest declares no tour.
	 *
	 * @return void
	 */
	public function testAManifestWithoutAUsableVersionDeclaresNone(): void {
		$this->assertSame(expected: '', actual: $this->firstRun(manifest: '/nonexistent/manifest.json')->manifestTourVersion());
		$this->assertSame(expected: '', actual: $this->firstRun(manifest: $this->manifest(content: '{not json'))->manifestTourVersion());
		$this->assertSame(
			expected: '',
			actual: $this->firstRun(manifest: $this->manifest(content: '{"walkthrough":{"version":[1]}}'))->manifestTourVersion()
		);
		$this->assertSame(
			expected: '4',
			actual: $this->firstRun(manifest: $this->manifest(content: '{"walkthrough":{"version":4}}'))->manifestTourVersion()
		);
	}//end testAManifestWithoutAUsableVersionDeclaresNone()

	/**
	 * Without any tour version nobody is marked.
	 *
	 * @return void
	 */
	public function testWithoutAVersionNobodyIsMarked(): void {
		$this->config->expects($this->never())->method('setUserValue');

		$marked = $this->firstRun(manifest: '/nonexistent/manifest.json')
			->markTourSeenForSeed(users: [['id' => 'alice']], groups: [], seedVersion: '');

		$this->assertSame(expected: [], actual: $marked);
	}//end testWithoutAVersionNobodyIsMarked()

	/**
	 * Users without an id and groups without one are skipped; a group given
	 * as a plain id contributes its members.
	 *
	 * @return void
	 */
	public function testAnonymousEntriesAreSkippedAndPlainGroupIdsCount(): void {
		$member = $this->createMock(IUser::class);
		$member->method('getUID')->willReturn('dave');
		$group = $this->createMock(IGroup::class);
		$group->method('getUsers')->willReturn([$member]);
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->once())->method('get')->with(gid: 'sales')->willReturn($group);

		$marked = $this->firstRun(manifest: '/nonexistent/manifest.json', groups: $groups)->markTourSeenForSeed(
			users: [['id' => ''], ['name' => 'nobody'], ['id' => 'alice']],
			groups: ['sales', '', ['id' => ''], 42],
			seedVersion: '2'
		);

		$this->assertSame(expected: ['alice', 'dave'], actual: $marked);
	}//end testAnonymousEntriesAreSkippedAndPlainGroupIdsCount()

	/**
	 * A reset removes each of the user's dashboards with its placements,
	 * announces every removal, clears the choices and sets the
	 * organisation-wide dashboards aside.
	 *
	 * @return void
	 */
	public function testResetToFirstRunRemovesAndAnnouncesEachDashboard(): void {
		$first = new Dashboard();
		$first->setId(3);
		$first->setUuid('u-3');
		$first->setType(Dashboard::TYPE_USER);
		$second = new Dashboard();
		$second->setId(4);
		$second->setUuid('u-4');
		$second->setType(Dashboard::TYPE_USER);
		$org = new Dashboard();
		$org->setUuid('u-org');
		$this->dashboardMapper->method('findByUserId')->with(userId: 'alice')->willReturn([$first, $second]);
		$this->dashboardMapper->method('findByGroup')->with(groupId: Dashboard::DEFAULT_GROUP_ID)->willReturn([$org]);
		$this->dashboardMapper->expects($this->exactly(2))->method('delete');
		$deletedPlacements = [];
		$this->placementMapper->method('deleteByDashboardId')->willReturnCallback(
			static function (int $dashboardId) use (&$deletedPlacements): int {
				$deletedPlacements[] = $dashboardId;
				return 1;
			}
		);
		$events = [];
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			static function (object $event) use (&$events): void {
				$events[] = $event;
			}
		);
		$this->config->expects($this->once())->method('setUserValue')
			->with('alice', 'launchpad', DashboardService::HIDDEN_DASHBOARDS_PREF_KEY, '["u-org"]');

		$removed = $this->firstRun(manifest: '/nonexistent/manifest.json', dispatcher: $dispatcher)->resetToFirstRun(userId: 'alice');

		$this->assertSame(expected: 2, actual: $removed);
		$this->assertSame(expected: [3, 4], actual: $deletedPlacements);
		$this->assertCount(expectedCount: 2, haystack: $events);
		$this->assertInstanceOf(expected: DashboardDeletedEvent::class, actual: $events[0]);
		$this->assertSame(expected: 'u-3', actual: $events[0]->getDashboardUuid());
		$this->assertSame(expected: 'alice', actual: $events[1]->getOwnerUserId());
		$this->assertSame(expected: 4, actual: $events[1]->getDashboardId());
	}//end testResetToFirstRunRemovesAndAnnouncesEachDashboard()
}//end class
