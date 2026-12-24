<?php

/**
 * Unit tests for the migration of the organisation menu into a Menu
 * widget (REQ-MENU-013): OrgMenuMigration, OrgMenuPlacer and
 * OrgNavigationService::archiveTree().
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Controller\OrgNavigationSources;
use OCA\LaunchPad\Db\AdminSettingMapper;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\DashboardFactory;
use OCA\LaunchPad\Service\OrgMenuMigration;
use OCA\LaunchPad\Service\OrgMenuPlacer;
use OCA\LaunchPad\Service\OrgNavigationService;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The organisation menu moves into a Menu widget without losing anything.
 */
#[CoversClass(\OCA\LaunchPad\Service\OrgMenuMigration::class)]
#[CoversClass(\OCA\LaunchPad\Service\OrgMenuPlacer::class)]
#[CoversClass(\OCA\LaunchPad\Service\OrgNavigationService::class)]
#[UsesClass(\OCA\LaunchPad\Controller\OrgNavigationSources::class)]
#[UsesClass(\OCA\LaunchPad\Db\ContainerChildKeys::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
#[UsesClass(\OCA\LaunchPad\Service\DashboardFactory::class)]
#[UsesClass(\OCA\LaunchPad\Service\SlugGenerator::class)]
class OrgMenuMigrationTest extends TestCase {

	/**
	 * The stored menu files by name, as the fake app data holds them.
	 *
	 * @var array<string, string>
	 */
	private array $files = [];

	/**
	 * The app config values written.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * The dashboards inserted.
	 *
	 * @var Dashboard[]
	 */
	private array $inserted = [];

	/**
	 * The placements stored, the first ones the dashboard already had.
	 *
	 * @var WidgetPlacement[]
	 */
	private array $placements = [];

	/**
	 * The placements updated.
	 *
	 * @var WidgetPlacement[]
	 */
	private array $updated = [];

	/**
	 * The dashboards of the default group.
	 *
	 * @var Dashboard[]
	 */
	private array $defaultGroup = [];

	/**
	 * Seven nodes on three levels with groups, the Zuiddrecht menu of the spec.
	 *
	 * @return array<int, array<string, mixed>> The tree.
	 */
	private static function zuiddrecht(): array {
		return [
			['id' => 'n1', 'label' => 'Home', 'url' => '/', 'icon' => 'Home'],
			[
				'id'              => 'n2',
				'label'           => 'Werkinstructies',
				'groupVisibility' => ['dienstverlening', 'kcc'],
				'children'        => [
					[
						'id'              => 'n3',
						'label'           => 'Klantcontact',
						'url'             => '/kc',
						'groupVisibility' => ['kcc'],
						'children'        => [['id' => 'n4', 'label' => 'Scripts', 'url' => '/s']],
					],
					['id' => 'n5', 'label' => 'Woo-verzoeken', 'url' => '/woo', 'groupVisibility' => ['team-informatie']],
				],
			],
			['id' => 'n6', 'label' => 'Intranet', 'url' => 'https://intranet.example', 'openInNewTab' => true],
			['id' => 'n7', 'label' => 'Contact', 'url' => '/contact'],
		];
	}//end zuiddrecht()

	/**
	 * A dashboard of the default group.
	 *
	 * @param int $id        The dashboard id.
	 * @param int $isDefault Whether it is the default dashboard.
	 *
	 * @return Dashboard The dashboard.
	 */
	private static function dashboard(int $id, int $isDefault): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setId($id);
		$dashboard->setUuid('uuid-' . $id);
		$dashboard->setName('Vandaag');
		$dashboard->setGridColumns(12);
		$dashboard->setIsDefault($isDefault);

		return $dashboard;
	}//end dashboard()

	/**
	 * A stored placement.
	 *
	 * @param int $x The column.
	 * @param int $y The row.
	 * @param int $w The width.
	 * @param int $h The height.
	 *
	 * @return WidgetPlacement The placement.
	 */
	private static function placement(int $x, int $y, int $w, int $h): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setWidgetId('text');
		$placement->setGridX($x);
		$placement->setGridY($y);
		$placement->setGridWidth($w);
		$placement->setGridHeight($h);

		return $placement;
	}//end placement()

	/**
	 * The migration over fakes of app data, settings, config and the mappers.
	 *
	 * @param string $position The stored rail position.
	 *
	 * @return OrgMenuMigration The migration.
	 */
	private function migration(string $position): OrgMenuMigration {
		$folder = $this->createMock(originalClassName: ISimpleFolder::class);
		$folder->method('getFile')->willReturnCallback(
			callback: function (string $name): ISimpleFile {
				if (isset($this->files[$name]) === false) {
					throw new NotFoundException();
				}

				$file = $this->createMock(originalClassName: ISimpleFile::class);
				$file->method('getSize')->willReturn(strlen(string: $this->files[$name]));
				$file->method('getContent')->willReturn($this->files[$name]);
				$file->method('delete')->willReturnCallback(
					callback: function () use ($name): void {
						unset($this->files[$name]);
					}
				);

				return $file;
			}
		);
		$folder->method('newFile')->willReturnCallback(
			callback: function (string $name, string $content): ISimpleFile {
				$this->files[$name] = $content;
				return $this->createMock(originalClassName: ISimpleFile::class);
			}
		);
		$appData = $this->createMock(originalClassName: IAppData::class);
		$appData->method('getFolder')->willReturn($folder);

		$settings = $this->createMock(originalClassName: AdminSettingMapper::class);
		$settings->method('getValue')->willReturn($position);
		$sources = new OrgNavigationSources(
			service: new OrgNavigationService(appData: $appData, templateService: $this->createMock(originalClassName: AdminTemplateService::class)),
			settings: $settings
		);

		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('setValueString')->willReturnCallback(
			callback: function (string $app, string $key, string $value): bool {
				$this->config[$key] = $value;
				return true;
			}
		);
		$appConfig->method('getValueString')->willReturnCallback(
			callback: fn (string $app, string $key, string $default = ''): string => ($this->config[$key] ?? $default)
		);

		return new OrgMenuMigration(
			sources: $sources,
			placer: $this->placer(),
			appConfig: $appConfig,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end migration()

	/**
	 * The placer over fake mappers.
	 *
	 * @return OrgMenuPlacer The placer.
	 */
	private function placer(): OrgMenuPlacer {
		$dashboards = $this->createMock(originalClassName: DashboardMapper::class);
		$dashboards->method('findByGroup')->willReturnCallback(
			callback: function (?string $groupId): array {
				if ($groupId === Dashboard::DEFAULT_GROUP_ID) {
					return $this->defaultGroup;
				}

				return [];
			}
		);
		$dashboards->method('insert')->willReturnCallback(
			callback: function (Dashboard $dashboard): Dashboard {
				$dashboard->setId(900 + count($this->inserted));
				$this->inserted[] = $dashboard;
				return $dashboard;
			}
		);

		$placements = $this->createMock(originalClassName: WidgetPlacementMapper::class);
		$placements->method('findByDashboardId')->willReturnCallback(fn (): array => $this->placements);
		$placements->method('update')->willReturnCallback(
			callback: function (WidgetPlacement $placement): WidgetPlacement {
				$this->updated[] = $placement;
				return $placement;
			}
		);
		$placements->method('insert')->willReturnCallback(
			callback: function (WidgetPlacement $placement): WidgetPlacement {
				$placement->setId(500 + count($this->placements));
				$this->placements[] = $placement;
				return $placement;
			}
		);

		return new OrgMenuPlacer(dashboards: $dashboards, factory: new DashboardFactory(), placements: $placements);
	}//end placer()

	/**
	 * The menu placements created by the migration.
	 *
	 * @return WidgetPlacement[] The Menu widget placements.
	 */
	private function menus(): array {
		return array_values(array_filter($this->placements, static fn (WidgetPlacement $p): bool => $p->getWidgetId() === 'menu'));
	}//end menus()

	/**
	 * The Zuiddrecht menu moves to Vandaag, first column from the top, the
	 * widgets in the way move down, nl.json is kept as nl.migrated.json and
	 * the config names the dashboard and placement.
	 *
	 * @return void
	 */
	public function testTheMenuMovesToTheDefaultDashboard(): void {
		$this->files        = ['nl.json' => (string) json_encode(value: self::zuiddrecht()), 'en.json' => '[]'];
		$this->defaultGroup = [self::dashboard(id: 1, isDefault: 0), self::dashboard(id: 2, isDefault: 1)];
		$this->placements   = [
			self::placement(x: 0, y: 0, w: 6, h: 4),
			self::placement(x: 6, y: 0, w: 6, h: 4),
			self::placement(x: 0, y: 4, w: 12, h: 2),
		];

		$result = $this->migration(position: 'left')->run();

		$menus = $this->menus();
		$this->assertCount(expectedCount: 1, haystack: $menus);
		$content = $menus[0]->getContentArray();
		$this->assertSame(expected: 'Organisatiemenu', actual: $content['title']);
		$this->assertSame(expected: 'tree', actual: $content['style']);
		$this->assertSame(expected: self::zuiddrecht(), actual: $content['items']);
		$menu = $menus[0];
		$grid = [$menu->getDashboardId(), $menu->getGridX(), $menu->getGridY(), $menu->getGridWidth(), $menu->getGridHeight()];
		$this->assertSame(expected: [2, 0, 0, 3, 8], actual: $grid);
		$rows = array_map(static fn (WidgetPlacement $p): int => $p->getGridY(), array_slice($this->placements, 0, 3));
		$this->assertSame(expected: [8, 0, 12], actual: $rows);
		$this->assertCount(expectedCount: 2, haystack: $this->updated);
		$this->assertSame(expected: ['en.json', 'nl.migrated.json'], actual: array_keys($this->files));
		$this->assertSame(expected: ['migrated' => true, 'dashboardUuid' => 'uuid-2', 'placementIds' => [503]], actual: $result);
		$recorded = json_decode(json: $this->config['org_navigation_migrated'], associative: true);
		$this->assertSame(expected: ['dashboardUuid' => 'uuid-2', 'placementIds' => [503]], actual: $recorded);
		$this->assertSame(expected: [], actual: $this->inserted);
	}//end testTheMenuMovesToTheDefaultDashboard()

	/**
	 * Running it twice creates nothing and reports the dashboard.
	 *
	 * @return void
	 */
	public function testRunningItTwiceDoesNothing(): void {
		$this->files        = ['nl.json' => (string) json_encode(value: self::zuiddrecht())];
		$this->defaultGroup = [self::dashboard(id: 2, isDefault: 1)];
		$migration          = $this->migration(position: 'top');
		$migration->run();

		$second = $migration->run();

		$this->assertCount(expectedCount: 1, haystack: $this->menus());
		$this->assertSame(expected: 'dropdown', actual: $this->menus()[0]->getContentArray()['style']);
		$menu = $this->menus()[0];
		$this->assertSame(expected: [0, 0, 12, 2], actual: [$menu->getGridX(), $menu->getGridY(), $menu->getGridWidth(), $menu->getGridHeight()]);
		$this->assertSame(expected: ['migrated' => false, 'dashboardUuid' => 'uuid-2', 'placementIds' => [500]], actual: $second);
	}//end testRunningItTwiceDoesNothing()

	/**
	 * A hidden rail goes on a new unpublished admin dashboard; no reader's dashboard changes.
	 *
	 * @return void
	 */
	public function testHiddenStaysHidden(): void {
		$this->files        = ['nl.json' => (string) json_encode(value: self::zuiddrecht())];
		$this->defaultGroup = [self::dashboard(id: 2, isDefault: 1)];

		$this->migration(position: 'hidden')->run();

		$this->assertCount(expectedCount: 1, haystack: $this->inserted);
		$fallback = $this->inserted[0];
		$this->assertSame(
			expected: ['Organisation menu', Dashboard::TYPE_GROUP_SHARED, 'admin', Dashboard::STATUS_DRAFT, 0],
			actual: [$fallback->getName(), $fallback->getType(), $fallback->getGroupId(), $fallback->getPublicationStatus(), $fallback->getIsDefault()]
		);
		$this->assertSame(expected: $fallback->getId(), actual: $this->menus()[0]->getDashboardId());
		$this->assertSame(expected: [], actual: $this->updated);
	}//end testHiddenStaysHidden()

	/**
	 * Without a default dashboard the menu also goes on the fallback.
	 *
	 * @return void
	 */
	public function testNoDefaultDashboardUsesTheFallback(): void {
		$this->files        = ['nl.json' => (string) json_encode(value: self::zuiddrecht())];
		$this->defaultGroup = [self::dashboard(id: 1, isDefault: 0)];

		$this->migration(position: 'right')->run();

		$this->assertCount(expectedCount: 1, haystack: $this->inserted);
		$this->assertSame(expected: [9, 3], actual: [$this->menus()[0]->getGridX(), $this->menus()[0]->getGridWidth()]);
	}//end testNoDefaultDashboardUsesTheFallback()

	/**
	 * Two languages, two widgets, each titled with its language.
	 *
	 * @return void
	 */
	public function testTwoLanguagesTwoWidgets(): void {
		$this->files        = [
			'nl.json' => (string) json_encode(value: self::zuiddrecht()),
			'en.json' => (string) json_encode(value: [['id' => 'e1', 'label' => 'Home', 'url' => '/']]),
		];
		$this->defaultGroup = [self::dashboard(id: 2, isDefault: 1)];

		$result = $this->migration(position: 'left')->run();

		$byTitle = [];
		foreach ($this->menus() as $menu) {
			$byTitle[$menu->getContentArray()['title']] = [$menu->getId(), $menu->getGridY()];
		}

		$this->assertSame(expected: ['Organisation menu (English)' => [500, 8], 'Organisatiemenu (Nederlands)' => [501, 0]], actual: $byTitle);
		$this->assertSame(expected: [501, 500], actual: $result['placementIds']);
		$this->assertSame(expected: ['en.migrated.json', 'nl.migrated.json'], actual: array_keys($this->files));
	}//end testTwoLanguagesTwoWidgets()

	/**
	 * No organisation menu at all: nothing happens and nothing is recorded.
	 *
	 * @return void
	 */
	public function testNoMenuNothingToDo(): void {
		$this->assertSame(
			expected: ['migrated' => false, 'dashboardUuid' => '', 'placementIds' => []],
			actual: $this->migration(position: 'left')->run()
		);
		$this->assertSame(expected: [], actual: $this->placements);
		$this->assertSame(expected: [], actual: $this->config);
	}//end testNoMenuNothingToDo()
}//end class
