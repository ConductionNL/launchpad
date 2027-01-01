<?php

/**
 * DemoSeedServiceTest
 *
 * Loads the shipped seed twice against in-memory stores and checks it
 * creates the expected dashboards once and leaves the same state the
 * second time.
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

use OCA\LaunchPad\Support\AnnouncementTexts;
use InvalidArgumentException;
use OCA\LaunchPad\Db\Announcement;
use OCA\LaunchPad\Db\AnnouncementMapper;
use OCA\LaunchPad\Db\CatalogueApp;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardShare;
use OCA\LaunchPad\Db\DashboardTranslation;
use OCA\LaunchPad\Db\DashboardTranslationMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\CatalogueService;
use OCA\LaunchPad\Service\DashboardShareService;
use OCA\LaunchPad\Service\DemoSeedAccounts;
use OCA\LaunchPad\Service\DemoSeedDashboards;
use OCA\LaunchPad\Service\DemoSeedContent;
use OCA\LaunchPad\Service\DemoSeedFiles;
use OCA\LaunchPad\Service\DashboardService;
use OCA\LaunchPad\Service\DemoSeedFirstRun;
use OCA\LaunchPad\Service\DemoSeedParts;
use OCA\LaunchPad\Service\DemoSeedPreferences;
use OCA\LaunchPad\Service\DemoSeedPublishing;
use OCA\LaunchPad\Service\DemoSeedFolder;
use OCA\LaunchPad\Service\DemoSeedService;
use OCA\LaunchPad\Service\DemoSeedVariants;
use OCA\LaunchPad\Service\DemoShowcasesService;
use OCA\LaunchPad\Service\ShowcasePlatform;
use OCA\LaunchPad\Service\ShowcaseStores;
use OCA\LaunchPad\Support\WidgetTypeList;
use OCP\App\IAppManager;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\Dashboard\IManager;
use OCP\IDBConnection;
use OCP\IURLGenerator;
use OCP\Lock\ILockingProvider;
use PHPUnit\Framework\TestCase;

/**
 * The demo seed is idempotent and creates the board dashboards.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class DemoSeedServiceTest extends TestCase {
	/** @var array<int, Dashboard> Dashboards by id. */
	private array $dashboards = [];

	/** @var array<int, WidgetPlacement> Placements by id. */
	private array $placements = [];

	/** @var array<int, DashboardShare> Shares by id. */
	private array $shares = [];

	/** @var array<string, string> User preferences, `user/key` => value. */
	private array $prefs = [];

	/** @var array<string, string> App config. */
	private array $appValues = [];

	/** @var array<string, CatalogueApp> Catalogue entries by name. */
	private array $catalogue = [];

	/** @var array<string, Announcement> Announcement rows by UUID. */
	private array $announcementRows = [];

	/** @var array<string, DashboardTranslation> Dashboard translation rows, `uuid/language` => row. */
	private array $translationRows = [];

	/** @var integer The next fake database id. */
	private int $nextId = 1;

	/** @var DemoSeedService The service under test. */
	private DemoSeedService $service;

	/** @var DemoSeedAccounts&\PHPUnit\Framework\MockObject\MockObject The accounts writer. */
	private DemoSeedAccounts $accounts;

	/**
	 * Set up.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$stores = new ShowcaseStores(
			dashboardMapper: $this->dashboardMapper(),
			placementMapper: $this->placementMapper(),
			db: $this->createMock(IDBConnection::class),
			lockingProvider: $this->createMock(ILockingProvider::class)
		);
		$preferences    = new DemoSeedPreferences(config: $this->config());
		$this->accounts = $this->createMock(DemoSeedAccounts::class);

		$this->service = new DemoSeedService(
			parts: new DemoSeedParts(
				accounts: $this->accounts,
				dashboards: new DemoSeedDashboards(
					stores: $stores,
					shares: $this->shareService(),
					preferences: $preferences
				),
				firstRun: new DemoSeedFirstRun(
					stores: $stores,
					preferences: $preferences,
					platform: new ShowcasePlatform(
						appConfig: $this->createMock(IAppConfig::class),
						dashboardManager: $this->createMock(IManager::class),
						urlGenerator: $this->createMock(IURLGenerator::class)
					)
				),
				files: $this->createMock(DemoSeedFiles::class),
				variants: new DemoSeedVariants(mapper: $this->translationMapper())
			),
			content: new DemoSeedContent(
				catalogue: $this->catalogue(),
				announcements: $this->announcements(),
				appConfig: $this->appConfig()
			),
			showcases: $this->showcases(),
			appManager: $this->appManager(),
			publishing: $this->createMock(DemoSeedPublishing::class)
		);
	}//end setUp()

	/**
	 * A seeded dashboard's own CSS is cleaned and scoped to its region, as the
	 * look editor stores it; a dashboard without the key keeps none.
	 *
	 * @return void
	 */
	public function testSeededCustomCssIsScopedToTheDashboard(): void {
		$this->service->load(seedId: 'zuiddrecht-boards');

		$byName = $this->dashboardsByName();
		$this->assertSame(
			expected: 0,
			actual: strpos(
				(string)$byName['Start']->getCustomCss(),
				".launchpad-dashboard[data-dashboard-uuid=\"8a3e5c10-1f2b-4c3d-9e4f-00000000000a\"] .grid-stack {\n  max-width: 1240px;\n  margin-inline: auto;\n}"
			)
		);
		$this->assertStringContainsString(
			needle: ".launchpad-dashboard[data-dashboard-uuid=\"8a3e5c10-1f2b-4c3d-9e4f-00000000000a\"] .cn-widget-wrapper--nc-dashboard .cn-widget-wrapper__title:not(#lp-start-card) {\n  font-size: 18px !important;",
			haystack: (string)$byName['Start']->getCustomCss()
		);
		$this->assertStringContainsString(
			needle: ".launchpad-dashboard[data-dashboard-uuid=\"8a3e5c10-1f2b-4c3d-9e4f-00000000000a\"] .attention-widget__head:not(#lp-start-card) {\n  margin-bottom: 0 !important;",
			haystack: (string)$byName['Start']->getCustomCss()
		);
		$this->assertStringContainsString(
			needle: ".launchpad-dashboard[data-dashboard-uuid=\"8a3e5c10-1f2b-4c3d-9e4f-00000000000a\"] .cn-calendar-widget__list-row:not(#lp-start-card) {\n  grid-template-columns: 92px minmax(0, 1fr) !important;",
			haystack: (string)$byName['Start']->getCustomCss()
		);
		$this->assertStringContainsString(
			needle: ".launchpad-dashboard[data-dashboard-uuid=\"8a3e5c10-1f2b-4c3d-9e4f-00000000000a\"] .cn-calendar-widget__list-row + .cn-calendar-widget__list-row:not(#lp-start-card) {\n  margin-top: 4px !important;",
			haystack: (string)$byName['Start']->getCustomCss()
		);
		$this->assertStringContainsString(
			needle: ".launchpad-dashboard[data-dashboard-uuid=\"8a3e5c10-1f2b-4c3d-9e4f-00000000000a\"] .cn-widget-wrapper--nc-dashboard > .cn-widget-wrapper__content:has(.cn-kpi-card):not(#lp-start-card) {\n  padding: 20px !important;",
			haystack: (string)$byName['Start']->getCustomCss()
		);
		$this->assertNull(actual: $byName['Today']->getCustomCss());
	}//end testSeededCustomCssIsScopedToTheDashboard()

	/**
	 * The Start dashboard shows one count card per app under "My work"
	 * (board LpStart): the dossiq card counts the open cases live.
	 *
	 * @return void
	 */
	public function testStartShowsOneCountCardPerAppUnderMyWork(): void {
		$this->service->load(seedId: 'zuiddrecht-boards');

		$startId = $this->dashboardsByName()['Start']->getId();
		$labels  = [];
		foreach ($this->placements as $placement) {
			if ($placement->getDashboardId() === $startId && $placement->getWidgetId() === 'stat') {
				$labels[] = $placement->getContentArray()['label'];
			}
		}

		$this->assertSame(expected: ['dossiq · Cases', 'pipelinq · Customer contact', 'decidiq · Decision-making', 'Tasks · From all apps'], actual: $labels);
		$dossiq = $this->contentOf(name: 'Start', widgetId: 'stat');
		$this->assertSame(expected: 'dossiq', actual: $dossiq['source']['register']);
		$this->assertSame(expected: 'count', actual: $dossiq['source']['metric']);
	}//end testStartShowsOneCountCardPerAppUnderMyWork()

	/**
	 * The Start dashboard's title sits at the board's height (board LpStart):
	 * 16px up in its cell, 6px between the title and its line.
	 *
	 * @return void
	 */
	public function testStartTitleSitsAtTheBoardHeight(): void {
		$this->service->load(seedId: 'zuiddrecht-boards');

		$header = $this->contentOf(name: 'Start', widgetId: 'header');
		$this->assertSame(expected: -16, actual: $header['blockOffset']);
		$this->assertSame(expected: 6, actual: $header['textGap']);
	}//end testStartTitleSitsAtTheBoardHeight()

	/**
	 * The Start dashboard's cards keep the height of their content (board LpStart).
	 *
	 * @return void
	 */
	public function testStartCardsKeepTheirContentHeight(): void {
		$this->service->load(seedId: 'zuiddrecht-boards');

		$startId = $this->dashboardsByName()['Start']->getId();
		$checked = 0;
		foreach ($this->placements as $placement) {
			if ($placement->getDashboardId() === $startId
				&& in_array(needle: $placement->getWidgetId(), haystack: ['attention', 'stat', 'calendar', 'recent-work', 'announcements'], strict: true) === true
			) {
				$this->assertTrue(condition: $placement->getContentArray()['sizeToContent'] ?? false, message: $placement->getWidgetId());
				$checked++;
			}
		}

		// Seven or eight: Continue where you were falls back to nc-widget where recent-work is absent.
		$this->assertGreaterThanOrEqual(minimum: 7, actual: $checked);
	}//end testStartCardsKeepTheirContentHeight()

	/**
	 * Today's unread mail rows show the sender's initials in a tile (board LpToday).
	 *
	 * @return void
	 */
	public function testTodayMailRowsShowInitials(): void {
		// Read from the seed: the unit-test platform registers no Nextcloud dashboard widgets, so the card is not placed here.
		$file  = DemoSeedFolder::directory() . '/zuiddrecht-boards.json';
		$seed  = json_decode(json: (string)file_get_contents(filename: $file), associative: true, flags: JSON_THROW_ON_ERROR);
		$found = false;
		foreach ($seed['dashboards'] as $dashboard) {
			foreach ($dashboard['widgets'] as $widget) {
				if ($dashboard['name'] === 'Today' && ($widget['content']['widgetId'] ?? null) === 'mail-unread') {
					$this->assertSame(expected: 'initials', actual: $widget['content']['itemIcon'] ?? null);
					$found = true;
				}
			}
		}

		$this->assertTrue(condition: $found);
	}//end testTodayMailRowsShowInitials()

	/**
	 * Both New colleagues placements draw picture placeholders (listAvatar picture).
	 *
	 * @return void
	 */
	public function testNewColleaguesShowPictures(): void {
		$this->service->load(seedId: 'zuiddrecht-boards');

		$found = 0;
		foreach ($this->placements as $placement) {
			$content = $placement->getContentArray();
			if ($placement->getWidgetId() === 'people' && ($content['selectionMode'] ?? null) === 'new') {
				$this->assertSame(expected: 'picture', actual: $content['listAvatar'] ?? null);
				$found++;
			}
		}

		$this->assertSame(expected: 2, actual: $found);
	}//end testNewColleaguesShowPictures()

	/**
	 * The Today Wiki shows the board's pages while no wiki is connected (REQ-WIKI-004).
	 *
	 * @return void
	 */
	public function testTodayWikiShowsPagesWhenNotConnected(): void {
		$this->service->load(seedId: 'zuiddrecht-boards');

		$todayId = $this->dashboardsByName()['Today']->getId();
		$found   = false;
		foreach ($this->placements as $placement) {
			$content = $placement->getContentArray();
			if ($placement->getDashboardId() === $todayId && $placement->getWidgetId() === 'wiki-pages') {
				$pages = (array) ($content['pagesWhenNotConnected'] ?? []);
				$this->assertCount(expectedCount: 3, haystack: (array) ($pages['favourites'] ?? []));
				$this->assertCount(expectedCount: 3, haystack: (array) ($pages['recent'] ?? []));
				$this->assertSame(expected: 'compact', actual: $content['layout'] ?? null);
				$this->assertSame(expected: 'Recently viewed', actual: $content['recentTitle'] ?? null);
				$found = true;
			}
		}

		$this->assertTrue(condition: $found);
	}//end testTodayWikiShowsPagesWhenNotConnected()

	/**
	 * First run creates the board dashboards.
	 *
	 * @return void
	 */
	public function testFirstRunCreatesTheBoardDashboards(): void {
		$report = $this->service->load(seedId: 'zuiddrecht-boards', language: 'nl');

		$this->assertSame(
			expected: [
				'Vandaag', 'Mijn werkplek', 'Project Havenpark', 'Havenpark: planning',
				'Intranet Zuiddrecht', 'Team Vergunningen', 'Managementinformatie', 'Openbare startpagina', 'Vandaag in Zuiddrecht', 'Start',
			],
			actual: array_column(array: $report['dashboards'], column_key: 'name')
		);
		$created = array_column(array: $report['dashboards'], column_key: 'created');
		$this->assertSame(expected: array_fill(start_index: 0, count: 10, value: true), actual: $created);
		$this->assertCount(expectedCount: 10, haystack: $this->dashboards);

		$byName = $this->dashboardsByName();
		$this->assertSame(expected: 'pieter', actual: $byName['Vandaag']->getUserId());
		$this->assertSame(expected: 'medewerkers', actual: $byName['Intranet Zuiddrecht']->getGroupId());
		$this->assertSame(expected: Dashboard::TYPE_GROUP_SHARED, actual: $byName['Managementinformatie']->getType());
		$this->assertSame(expected: 'view_only', actual: $byName['Managementinformatie']->getPermissionLevel());
		$this->assertSame(expected: 'marieke', actual: $byName['Team Vergunningen']->getUserId());
		$this->assertSame(
			expected: (string)$byName['Vandaag']->getUuid(),
			actual: $this->prefs['pieter/' . DemoSeedPreferences::DEFAULT_DASHBOARD_PREF_KEY]
		);
		foreach (['marieke' => 'Team Vergunningen', 'hanneke' => 'Managementinformatie', 'communicatie' => 'Intranet Zuiddrecht'] as $userId => $name) {
			$this->assertSame(
				expected: (string)$byName[$name]->getUuid(),
				actual: $this->prefs[$userId . '/' . DemoSeedPreferences::DEFAULT_DASHBOARD_PREF_KEY],
				message: $userId
			);
		}

		$teamShares = array_values(array: array_filter(
			array: $this->shares,
			callback: fn (DashboardShare $s): bool => $s->getDashboardId() === $byName['Team Vergunningen']->getId()
		));
		$this->assertCount(expectedCount: 1, haystack: $teamShares);
		$share = $teamShares[0];
		$this->assertSame(
			expected: ['group', 'vergunningen', 'add_only'],
			actual: [$share->getShareType(), $share->getShareWith(), $share->getPermissionLevel()]
		);

		$this->assertSame(expected: '3', actual: $this->prefs['pieter/' . DemoSeedPreferences::WALKTHROUGH_PREF_KEY]);
		$this->assertArrayNotHasKey(key: 'nieuw/' . DemoSeedPreferences::WALKTHROUGH_PREF_KEY, array: $this->prefs);
		$this->assertCount(expectedCount: 13, haystack: $this->catalogue);
		$this->assertContains(needle: 'www.zuiddrecht.nl', haystack: json_decode(json: $this->appValues['iframe_allowed_hosts'], associative: true));
	}//end testFirstRunCreatesTheBoardDashboards()

	/**
	 * A seed on existing accounts checks them, creates none and lays out its
	 * group dashboards and the team lead's own start page.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/demo-seed-from-data-folder/specs/demo-data-showcases/spec.md
	 * @spec openspec/changes/archive/2026-12-04-kvk-registratie-grey-page/specs/demo-data-showcases/spec.md
	 */
	public function testASeedOnExistingAccountsCreatesNone(): void {
		$this->accounts->method('usesExisting')->willReturn(true);
		$this->accounts->expects($this->never())->method('ensureUsers');
		$this->accounts->expects($this->never())->method('ensureGroups');

		$report = $this->service->load(seedId: 'kvk-boards');

		$this->assertSame(expected: [], actual: $report['createdUsers']);
		$this->assertSame(expected: ['Vandaag', 'Mijn team', 'Dashboard'], actual: array_column(array: $report['dashboards'], column_key: 'name'));
		$byName = $this->dashboardsByName();
		$this->assertSame(expected: 'kvk-registratie', actual: $byName['Vandaag']->getGroupId());
		$this->assertSame(expected: 'esmee.vos', actual: $byName['Dashboard']->getUserId());
		// The KCC, registratie and team lead pages draw the board's grey ground (kvk-registratie-grey-page, kvk-team-lead-grey-ground).
		$this->assertSame(expected: '#efefef', actual: $byName['Dashboard']->getThemeBackgroundColor());
		$this->assertSame(expected: '#efefef', actual: $byName['Vandaag']->getThemeBackgroundColor());
		$this->assertSame(expected: '#efefef', actual: $byName['Mijn team']->getThemeBackgroundColor());
		// The registratie and KCC pages draw no discussion box (boards kvk/LpStart, kvk/Dashboard); the team lead page keeps the stored switch.
		$this->assertSame(expected: 0, actual: $byName['Vandaag']->getConversationEnabled());
		$this->assertSame(expected: 0, actual: $byName['Dashboard']->getConversationEnabled());
		$shares = array_values(array: array_map(
			callback: fn (DashboardShare $s): array => [$s->getShareType(), $s->getShareWith(), $s->getPermissionLevel()],
			array: $this->shares
		));
		$this->assertSame(expected: [['group', 'kvk-kcc', 'add_only'], ['user', 'sanne.verhoeven', 'view_only']], actual: $shares);
		$this->assertSame(expected: 'ruud.hofstede', actual: $byName['Mijn team']->getUserId());
		$this->assertSame(
			expected: (string)$byName['Mijn team']->getUuid(),
			actual: $this->prefs['ruud.hofstede/' . DemoSeedPreferences::DEFAULT_DASHBOARD_PREF_KEY]
		);
		foreach (['sanne.verhoeven' => 'Vandaag', 'yusuf.demir' => 'Vandaag', 'esmee.vos' => 'Dashboard', 'bas.wolters' => 'Dashboard'] as $userId => $name) {
			$this->assertSame(
				expected: (string)$byName[$name]->getUuid(),
				actual: $this->prefs[$userId . '/' . DemoSeedPreferences::DEFAULT_DASHBOARD_PREF_KEY],
				message: $userId
			);
		}
	}//end testASeedOnExistingAccountsCreatesNone()

	/**
	 * The vng seed lays out board vng/LpToday on the accounts of workspace-demo's vng demo: the cluster's page with
	 * its work queue, and the same page without the queue for Juridische Zaken. A second run adds nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/demo-seed-from-data-folder/specs/demo-data-showcases/spec.md
	 */
	public function testTheVngSeedLaysOutTheClusterAndTheLawyersPage(): void {
		$this->accounts->method('usesExisting')->willReturn(true);
		$this->accounts->expects($this->never())->method('ensureUsers');

		$report = $this->service->load(seedId: 'vng-boards');

		$this->assertSame(expected: [], actual: $report['createdUsers']);
		$this->assertSame(expected: ['Vandaag', 'Vandaag'], actual: array_column(array: $report['dashboards'], column_key: 'name'));
		$groups = array_map(callback: static fn ($d): ?string => $d->getGroupId(), array: array_values(array: $this->dashboards));
		$this->assertSame(expected: ['fysiek-domein', 'juridische-zaken'], actual: $groups);
		foreach (['sanne.willems', 'marijke.bosman', 'daan.kuipers', 'fleur.jansen'] as $userId) {
			$this->assertArrayHasKey(key: $userId . '/' . DemoSeedPreferences::DEFAULT_DASHBOARD_PREF_KEY, array: $this->prefs, message: $userId);
		}

		$file   = DemoSeedFolder::directory() . '/vng-boards.json';
		$seed   = json_decode(json: (string)file_get_contents(filename: $file), associative: true, flags: JSON_THROW_ON_ERROR);
		$titles = static fn (array $page): array => array_column(array: $page['widgets'], column_key: 'customTitle');
		$this->assertContains(needle: 'Werkvoorraad van het cluster', haystack: $titles($seed['dashboards'][0]));
		$this->assertNotContains(needle: 'Werkvoorraad van het cluster', haystack: $titles($seed['dashboards'][1]));
		$this->assertSame(expected: 'vng/LpToday', actual: $seed['dashboards'][0]['board']);

		$count = count(value: $this->dashboards);
		$this->service->load(seedId: 'vng-boards');
		$this->assertCount(expectedCount: $count, haystack: $this->dashboards);
	}//end testTheVngSeedLaysOutTheClusterAndTheLawyersPage()

	/**
	 * A seed on existing accounts writes nothing while one of them is missing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/demo-seed-from-data-folder/specs/demo-data-showcases/spec.md
	 */
	public function testASeedOnExistingAccountsRefusesAMissingOne(): void {
		$this->accounts->method('usesExisting')->willThrowException(new \RuntimeException(message: 'Missing: user:ruud.hofstede'));

		try {
			$this->service->load(seedId: 'kvk-boards');
			$this->fail(message: 'A missing account must refuse the seed');
		} catch (\RuntimeException $e) {
			$this->assertStringContainsString(needle: 'user:ruud.hofstede', haystack: $e->getMessage());
		}

		$this->assertSame(expected: [], actual: $this->dashboards);
	}//end testASeedOnExistingAccountsRefusesAMissingOne()

	/**
	 * The kvk team widgets (Team registratie Utrecht, Team vandaag) list the whole cast of eleven, as the boards count
	 * them ("11 collega's, 9 aanwezig"; "9 van 11 aanwezig"): the group every cast member shares, not the three of
	 * kvk-registratie.
	 *
	 * @return void
	 */
	public function testTheKvkTeamWidgetsListTheWholeCast(): void {
		$seed = json_decode(json: (string)file_get_contents(filename: DemoSeedFolder::directory() . '/kvk-boards.json'), associative: true, flags: JSON_THROW_ON_ERROR);
		$groups = [];
		foreach ($seed['dashboards'] as $dashboard) {
			foreach ($dashboard['widgets'] ?? [] as $widget) {
				if (($widget['widgetId'] ?? '') === 'people') {
					$groups[$widget['customTitle']] = $widget['content']['filters'][0]['values'];
				}
			}
		}

		$this->assertSame(
			expected: ['Team registratie Utrecht' => ['kvk-medewerkers'], 'Team vandaag' => ['kvk-medewerkers']],
			actual: $groups
		);
	}//end testTheKvkTeamWidgetsListTheWholeCast()

	/**
	 * Team vandaag (board kvk/LpTeamLead) shows the seven colleagues of team registratie in the board's order, each with
	 * the organisation line ("frontoffice · balie 2", "backoffice", ...) and not the profile role the header reads.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-03-kvk-team-today-order/specs/demo-seed/spec.md#requirement-team-vandaag-lists-team-registratie-in-the-boards-order
	 */
	public function testTheKvkTeamTodayListsTheBoardsSevenInOrder(): void {
		$seed = json_decode(json: (string)file_get_contents(filename: DemoSeedFolder::directory() . '/kvk-boards.json'), associative: true, flags: JSON_THROW_ON_ERROR);
		$team = null;
		foreach ($seed['dashboards'] as $dashboard) {
			foreach ($dashboard['widgets'] ?? [] as $widget) {
				if (($widget['customTitle'] ?? '') === 'Team vandaag') {
					$team = $widget['content'];
				}
			}
		}

		$this->assertSame(
			expected: ['sanne.verhoeven', 'yusuf.demir', 'iris.brouwer', 'petra.kwakman', 'lotte.degraaf', 'noor.elidrissi', 'thomas.akkerman'],
			actual: $team['order']
		);
		$this->assertSame(expected: count(value: $team['order']), actual: $team['limit']);
		$this->assertSame(expected: ['organisation' => true, 'status' => true], actual: $team['showFields']);
	}//end testTheKvkTeamTodayListsTheBoardsSevenInOrder()

	/**
	 * The KCC page's "Nieuws van KVK" lists the seeded announcements (Handelsregister, IT, Facilitair) as rows of
	 * title and "category · day", as the board draws them; a news feed without feed URLs stays empty.
	 *
	 * @return void
	 */
	public function testTheKvkKccNewsListsTheSeededAnnouncements(): void {
		$seed = json_decode(json: (string)file_get_contents(filename: DemoSeedFolder::directory() . '/kvk-boards.json'), associative: true, flags: JSON_THROW_ON_ERROR);
		$kcc = array_values(array: array_filter(array: $seed['dashboards'], callback: static fn (array $d): bool => $d['key'] === 'kcc'))[0];
		$news = array_values(array: array_filter(array: $kcc['widgets'], callback: static fn (array $w): bool => ($w['customTitle'] ?? '') === 'Nieuws van KVK'))[0];

		$this->assertSame(expected: 'announcements', actual: $news['widgetId']);
		$this->assertSame(expected: 'compact', actual: $news['content']['display']);
		$this->assertSame(expected: count(value: $seed['announcements']), actual: $news['content']['limit']);

		// Each row carries the board's orange bar and a one-line title (REQ-ANN-013).
		$this->assertSame(expected: 'marked', actual: $news['content']['itemLayout']);
		$this->assertArrayHasKey(key: '--cn-announcements-row-mark-color', array: $news['styleConfig']['cssVars']);
	}//end testTheKvkKccNewsListsTheSeededAnnouncements()

	/**
	 * The kvk Dashboard colours its row bars as the board does: on "Mijn werk" an overdue case red and a case due soon
	 * orange, on "Vragen van het KCC" an urgent question orange. Placement variables only; the default stays the theme's.
	 *
	 * @return void
	 */
	public function testTheKvkKccRowMarksFollowTheBoard(): void
	{
		$seed = json_decode(json: (string)file_get_contents(filename: DemoSeedFolder::directory() . '/kvk-boards.json'), associative: true, flags: JSON_THROW_ON_ERROR);
		$kcc = array_values(array: array_filter(array: $seed['dashboards'], callback: static fn (array $d): bool => $d['key'] === 'kcc'))[0];
		$byTitle = [];
		foreach ($kcc['widgets'] as $widget) {
			$byTitle[$widget['customTitle'] ?? ''] = $widget['styleConfig']['cssVars'] ?? [];
		}

		$this->assertStringContainsString(needle: 'negative-bg-default', haystack: $byTitle['Mijn werk']['--cn-row-mark-overdue']);
		$this->assertStringContainsString(needle: 'warning-bg-default', haystack: $byTitle['Mijn werk']['--cn-row-mark-soon']);
		$this->assertStringContainsString(needle: 'warning-bg-default', haystack: $byTitle['Vragen van het KCC']['--cn-row-mark-overdue']);

		// Agenda bars by kind of appointment: counter visits magenta, call backs orange (markVariantWhen).
		$agenda = array_values(array: array_filter(array: $kcc['widgets'], callback: static fn (array $w): bool => ($w['customTitle'] ?? '') === 'Agenda'))[0];
		$this->assertSame(expected: ['counter', 'phone'], actual: array_column(array: $agenda['content']['markVariantWhen'], column_key: 'variant'));
		$this->assertStringContainsString(needle: 'action-1-bg-default', haystack: $byTitle['Agenda']['--cn-calendar-mark-counter']);
		$this->assertStringContainsString(needle: 'warning-bg-default', haystack: $byTitle['Agenda']['--cn-calendar-mark-phone']);
	}//end testTheKvkKccRowMarksFollowTheBoard()

	/**
	 * The team lead's "Doorlooptijd per zaaktype" averages only the cases closed in the past month, as its footnote
	 * says: dossiq's breakdown otherwise counts every closed case ever, and one long case closed long ago set 126,0.
	 *
	 * @return void
	 */
	public function testTheKvkLeadTimeCountsTheCasesClosedInThePastMonth(): void {
		$file = DemoSeedFolder::directory() . '/kvk-boards.json';
		$seed = json_decode(json: (string)file_get_contents(filename: $file), associative: true, flags: JSON_THROW_ON_ERROR);
		$params = [];
		foreach ($seed['dashboards'] as $dashboard) {
			foreach ($dashboard['widgets'] ?? [] as $widget) {
				if (($widget['customTitle'] ?? '') === 'Doorlooptijd per zaaktype') {
					$params[] = $widget['content']['endpointSource']['params'];
				}
			}
		}

		$this->assertSame(expected: [['period' => '1m', 'breakdownClosedWithin' => '1m']], actual: $params);
	}//end testTheKvkLeadTimeCountsTheCasesClosedInThePastMonth()

	/**
	 * The team lead's band figures carry the board's second lines ("+3 sinds vrijdag", "norm 5, vorige maand 3,9",
	 * "2 al over tijd", "klok staat stil", "3 inschrijvingen"), and every one has its English text.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/kvk-team-lead-figure-notes/specs/demo-seed/spec.md
	 */
	public function testTheKvkTeamLeadFiguresCarryTheBoardsNotes(): void {
		$folder  = DemoSeedFolder::directory();
		$seed    = json_decode(json: (string)file_get_contents(filename: $folder . '/kvk-boards.json'), associative: true, flags: JSON_THROW_ON_ERROR);
		$english = json_decode(json: (string)file_get_contents(filename: $folder . '/kvk-boards.en.json'), associative: true, flags: JSON_THROW_ON_ERROR);
		$notes   = [];
		foreach ($seed['dashboards'] as $dashboard) {
			foreach ($dashboard['widgets'] ?? [] as $widget) {
				$figures = $widget['content']['figures'] ?? [];
				if (($figures[0]['caption'] ?? '') === 'open zaken') {
					$notes = array_map(callback: static fn (array $f): string => $f['note'] ?? '', array: $figures);
				}
			}
		}

		$this->assertSame(
			expected: ['+3 sinds vrijdag', 'norm 5, vorige maand 3,9', '2 al over tijd', 'klok staat stil', '3 inschrijvingen'],
			actual: $notes
		);
		foreach ($notes as $note) {
			$this->assertArrayHasKey(key: $note, array: $english['strings']);
		}
	}//end testTheKvkTeamLeadFiguresCarryTheBoardsNotes()

	/**
	 * Hans's "Mijn team" header holds the date line, the greeting, the summary and the figure tiles below it, as board
	 * rijkshuisstijl/LpTeamLead draws them: 4 rows, figures below. In 3 rows the tiles wrapped under a summary with
	 * live counts and ran out of the cell.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-04-ministry-team-lead-header-fits/specs/demo-data-showcases/spec.md
	 */
	public function testTheMinistryTeamLeadHeaderHoldsItsFiguresBelowTheSummary(): void {
		$file = DemoSeedFolder::directory() . '/voorbeeldzaken-boards.json';
		$seed = json_decode(json: (string)file_get_contents(filename: $file), associative: true, flags: JSON_THROW_ON_ERROR);
		$title = null;
		foreach ($seed['dashboards'] as $dashboard) {
			if (in_array(needle: 'hans.koster', haystack: (array)($dashboard['defaultFor'] ?? []), strict: true) === true) {
				$title = $dashboard['widgets'][0];
			}
		}

		$this->assertNotNull(actual: $title);
		$this->assertSame(expected: 'title', actual: $title['widgetId']);
		$this->assertSame(expected: 4, actual: $title['gridHeight']);
		$this->assertTrue(condition: $title['content']['figuresBelow']);
	}//end testTheMinistryTeamLeadHeaderHoldsItsFiguresBelowTheSummary()

	/**
	 * No seed colours a figure value or a chart fill with `var(--color-error)` as its last fallback: on Nextcloud 32
	 * and later that is the light error background (#FFE7E7), so without the token set the number is near-white.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-04-ministry-team-lead-header-fits/specs/demo-data-showcases/spec.md
	 */
	public function testNoSeedDrawsAValueOrFillInTheLightErrorBackground(): void {
		$found = [];
		foreach (glob(pattern: DemoSeedFolder::directory() . '/*.json') as $file) {
			if (preg_match(pattern: '/\.[a-z]{2}\.json$/', subject: $file) === 1) {
				continue;
			}

			$seed = json_decode(json: (string)file_get_contents(filename: $file), associative: true, flags: JSON_THROW_ON_ERROR);
			array_walk_recursive(
				array: $seed,
				callback: static function (mixed $value, mixed $key) use (&$found, $file): void {
					$colourKey = ($key === 'valueColor' || (is_string(value: $key) === true && str_ends_with(haystack: $key, needle: '-fill') === true));
					if ($colourKey === true && is_string(value: $value) === true && str_ends_with(haystack: $value, needle: 'var(--color-error))') === true) {
						$found[] = basename(path: $file) . ' ' . $key . ': ' . $value;
					}
				}
			);
		}

		$this->assertSame(expected: [], actual: $found);
	}//end testNoSeedDrawsAValueOrFillInTheLightErrorBackground()

	/**
	 * The team lead's header says "6 termijnen lopen deze week af, 2 daarvan zijn al over tijd" as board kvk/LpTeamLead
	 * does: the deadlines this week include the ones already past, as its figure "termijnen deze week" counts them.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/kvk-team-summary-of-them/specs/demo-seed/spec.md
	 */
	public function testTheKvkTeamSummaryCountsTheLateAmongThisWeeksDeadlines(): void {
		$file = DemoSeedFolder::directory() . '/kvk-boards.json';
		$seed = json_decode(json: (string)file_get_contents(filename: $file), associative: true, flags: JSON_THROW_ON_ERROR);
		$counts = [];
		foreach ($seed['dashboards'] as $dashboard) {
			foreach ($dashboard['widgets'] ?? [] as $widget) {
				$text = ($widget['content']['summary']['text'] ?? '');
				if (str_contains(haystack: $text, needle: '{late}') === true) {
					$counts = array_column(array: $widget['content']['summary']['counts'], column_key: null, index_key: 'name');
				}
			}
		}

		$this->assertArrayNotHasKey(key: 'deadline[gte]', array: $counts['deadlines']['filter']);
		$this->assertSame(expected: '@today+7d', actual: $counts['deadlines']['filter']['deadline[lte]']);
		$this->assertSame(expected: '@today', actual: $counts['late']['filter']['deadline[lt]']);
		$this->assertSame(expected: ['{n} daarvan is', '{n} daarvan zijn'], actual: [$counts['late']['one'], $counts['late']['other']]);
	}//end testTheKvkTeamSummaryCountsTheLateAmongThisWeeksDeadlines()

	/**
	 * The KCC page's Agenda opens its body at the board's distance below the title, as Mijn werk and Vragen van het KCC:
	 * since the marked agenda rows (kvk-kcc-agenda-marked) its header gap is 11px, not 14px (compdiff 33.8 vs 30.8).
	 *
	 * @spec openspec/changes/archive/2026-12-04-kvk-kcc-board-ground/specs/demo-data-showcases/spec.md
	 */
	public function testTheKvkKccAgendaOpensItsBodyAsTheWorkLists(): void {
		$seed = json_decode(json: (string)file_get_contents(filename: DemoSeedFolder::directory() . '/kvk-boards.json'), associative: true, flags: JSON_THROW_ON_ERROR);
		$kcc = array_values(array: array_filter(array: $seed['dashboards'], callback: static fn (array $d): bool => $d['key'] === 'kcc'))[0];
		$gaps = [];
		foreach ($kcc['widgets'] as $widget) {
			if (isset($widget['customTitle']) === true) {
				$gaps[$widget['customTitle']] = $widget['styleConfig']['cssVars']['--cn-widget-header-gap'] ?? null;
			}
		}

		$this->assertSame(expected: '11px', actual: $gaps['Agenda']);
		$this->assertSame(expected: $gaps['Mijn werk'], actual: $gaps['Agenda']);
		$this->assertSame(expected: $gaps['Vragen van het KCC'], actual: $gaps['Agenda']);
	}

	/**
	 * The KCC page of the kvk seed follows its board: Mijn werk (cases), Vragen van het KCC (tickets) and Agenda on the
	 * first row, then news, mail and recent files.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-04-kvk-dashboard-board/specs/demo-data-showcases/spec.md
	 * @spec openspec/changes/archive/2026-12-04-kvk-kcc-marked-rows/specs/demo-data-showcases/spec.md
	 * @spec openspec/changes/archive/2026-12-04-kvk-mijn-werk-case-type-pill/specs/demo-data-showcases/spec.md
	 * @spec openspec/changes/archive/2026-12-03-kvk-recent-files-three/specs/demo-seed/spec.md
	 */
	public function testTheKvkKccPageFollowsItsBoard(): void {
		$seed = json_decode(json: (string)file_get_contents(filename: DemoSeedFolder::directory() . '/kvk-boards.json'), associative: true, flags: JSON_THROW_ON_ERROR);
		$kcc = array_values(array: array_filter(array: $seed['dashboards'], callback: static fn (array $d): bool => $d['key'] === 'kcc'))[0];
		$titles = [];
		$registers = [];
		foreach ($kcc['widgets'] as $widget) {
			if (isset($widget['customTitle']) === false) {
				continue;
			}
			$titles[] = $widget['customTitle'];
			$registers[] = $widget['content']['register'] ?? null;
		}

		$this->assertSame(expected: ['Mijn werk', 'Vragen van het KCC', 'Agenda', 'Nieuws van KVK', 'Mail', 'Recente bestanden'], actual: $titles);
		$this->assertSame(expected: ['dossiq', 'pipelinq'], actual: array_slice(array: $registers, offset: 0, length: 2));

		$header = $kcc['widgets'][0];
		$this->assertSame(expected: 'title', actual: $header['widgetId']);
		$this->assertSame(expected: 'greeting', actual: $header['content']['heading']);
		$this->assertSame(expected: 'none', actual: $header['content']['subline']);
		// The board's sentence under the greeting: cases, desk appointments today and deadlines of the reader
		// (REQ-TTL-010): "Vandaag staan er 7 zaken op jouw naam, 1 afspraak aan de balie en 2 termijnen ...".
		$this->assertSame(
			expected: ['cases', 'appointments', 'deadlines'],
			actual: array_column(array: $header['content']['summary']['counts'], column_key: 'name')
		);
		$this->assertSame(expected: 2, actual: $kcc['widgets'][1]['gridY']);

		// Every card's link sits in its header, right of the title, as the board draws it.
		$placements = [];
		foreach (array_slice(array: $kcc['widgets'], offset: 1) as $widget) {
			$placements[] = $widget['content']['headerLink']['placement'] ?? null;
		}

		$this->assertSame(expected: array_fill(start_index: 0, count: 6, value: 'header'), actual: $placements);

		// Every card carries its board's outline icon left of the title: a registry key or an SVG path.
		$icons = array_map(callback: static fn (array $widget): ?string => $widget['content']['titleIcon'] ?? null, array: array_slice(array: $kcc['widgets'], offset: 1));
		$this->assertSame(expected: 'MessageTextOutline', actual: $icons[1]);
		$this->assertSame(expected: 'FolderOutline', actual: $icons[5]);
		foreach ([0, 2, 3, 4] as $index) {
			$this->assertMatchesRegularExpression(pattern: '/^M[0-9]/', string: (string) $icons[$index]);
		}

		// Every card keeps the height of its content; the Mail card shows its title as written.
		foreach (array_slice(array: $kcc['widgets'], offset: 1) as $widget) {
			$this->assertTrue(condition: $widget['content']['sizeToContent'] ?? false, message: $widget['customTitle']);
		}

		$this->assertTrue(condition: $kcc['widgets'][5]['content']['headerTextAsWritten'] ?? false);

		// The second-row cards open their body at the board's distance under the title (compdiff gapBelowTitle 30.8, marked rows).
		$gaps = array_map(callback: static fn (array $widget): ?string => $widget['styleConfig']['cssVars']['--cn-widget-header-gap'] ?? null, array: array_slice(array: $kcc['widgets'], offset: 4));
		$this->assertSame(expected: ['9px', '11px', '11px'], actual: $gaps);

		// The second row starts level, below the tallest card of the first (the grid's clear item).
		foreach ($kcc['widgets'] as $index => $widget) {
			$this->assertSame(expected: $index >= 4, actual: $widget['content']['clear'] ?? false, message: (string) $index);
		}

		// No card draws the overflow menu: the board's header holds the link only.
		foreach (array_slice(array: $kcc['widgets'], offset: 1) as $widget) {
			$this->assertFalse(condition: $widget['content']['showActions'] ?? true, message: $widget['customTitle']);
		}

		// The two lists draw no column header, as the board's rows carry none.
		$this->assertTrue(condition: $kcc['widgets'][1]['content']['hideHeader']);
		$this->assertTrue(condition: $kcc['widgets'][2]['content']['hideHeader']);

		// The rows read as the board's: a plain title over a muted meta line, no due column (the mark carries it).
		// Mijn werk ends each row on its action pill (Soort, #3130); the other list has the title only.
		foreach ([1 => 2, 2 => 1] as $index => $columns) {
			$content = $kcc['widgets'][$index]['content'];
			$this->assertSame(expected: 'plain', actual: $content['rowTitle']);
			$this->assertCount(expectedCount: $columns, haystack: $content['columns']);
			$this->assertStringContainsString(needle: ' · ', haystack: $content['columns'][0]['secondary']);
		}

		$this->assertSame(expected: 'caseType.category', actual: $kcc['widgets'][1]['content']['columns'][1]['key']);
		$this->assertSame(expected: 'badge', actual: $kcc['widgets'][1]['content']['columns'][1]['widget']);

		// Each list row carries the board's coloured mark, by the date it is due.
		$this->assertSame(expected: 'deadline', actual: $kcc['widgets'][1]['content']['rowMark']['field']);
		$this->assertSame(expected: 'slaDeadline', actual: $kcc['widgets'][2]['content']['rowMark']['field']);

		// The two lists show their first page only, without a pager, as the board.
		$this->assertFalse(condition: $kcc['widgets'][1]['content']['pager']);
		$this->assertFalse(condition: $kcc['widgets'][2]['content']['pager']);

		// Neither list draws an Add button, as the board.
		$this->assertFalse(condition: $kcc['widgets'][1]['content']['allowCreate']);
		$this->assertFalse(condition: $kcc['widgets'][2]['content']['allowCreate']);

		// Mail and Recente bestanden draw marked rows (bar, title, meta), without avatars or thumbnails.
		foreach ([5, 6] as $index) {
			$this->assertSame(expected: 'marked', actual: $kcc['widgets'][$index]['content']['itemLayout']);
			$this->assertArrayHasKey(key: '--cn-nc-widget-item-mark-color', array: $kcc['widgets'][$index]['styleConfig']['cssVars']);
		}

		// Recente bestanden lists the board's three files; the card's header link is the only link to the rest.
		$this->assertSame(expected: 3, actual: $kcc['widgets'][6]['content']['limit']);
		$this->assertFalse(condition: $kcc['widgets'][6]['content']['showAll']);

		// Mail reads "sender: subject" on one line with when it came in; files say how long ago (kvk-dashboard-mail-files-meta).
		$this->assertSame(expected: ['{title}: {subtitle}', '{title}'], actual: $kcc['widgets'][5]['content']['itemTitle']);
		$this->assertSame(expected: '{since|relative:time-today}', actual: $kcc['widgets'][5]['content']['itemMeta']);
		$this->assertSame(expected: 'newest', actual: $kcc['widgets'][5]['content']['itemSort']);
		$this->assertSame(expected: '{since|ago}', actual: $kcc['widgets'][6]['content']['itemMeta']);
		// Mijn werk draws no unread dot before the case title, as the board.
		$this->assertFalse(condition: $kcc['widgets'][1]['content']['showUnreadRows']);
		// Mijn werk's title takes the width the pill leaves (kvk-dashboard-work-fit-width).
		$this->assertTrue(condition: $kcc['widgets'][1]['content']['fitWidth']);
		// A case waiting on the company draws the muted (grey) row mark, not its deadline colour (kvk-dashboard-work-muted-mark).
		$this->assertSame(expected: ['field' => 'pauseWaitingOn', 'op' => 'notEmpty'], actual: $kcc['widgets'][1]['content']['rowMark']['mutedWhen']);

		// Mijn werk reads "case type, company" and ends each row in a pill naming the action.
		$work = $kcc['widgets'][1]['content'];
		$this->assertSame(expected: ['caseType'], actual: $work['extend']);
		$this->assertSame(expected: '{caseType.title}, {initiatorDisplayName}', actual: $work['columns'][0]['template']);
		$this->assertSame(expected: 'badge', actual: $work['columns'][1]['widget']);
		$this->assertSame(expected: ['Inschrijven', 'Uitschrijven', 'Wijzigen'], actual: array_column(array: $work['columns'][1]['valueWhen'], column_key: 'value'));
	}//end testTheKvkKccPageFollowsItsBoard()

	/**
	 * The kvk registratie Werkvoorraad rows carry the board's coloured mark and no column header (board kvk/LpStart).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-04-kvk-registratie-row-marks/specs/demo-data-showcases/spec.md
	 * @spec openspec/changes/archive/2026-12-04-kvk-registratie-work-list/specs/demo-data-showcases/spec.md
	 * @spec openspec/changes/archive/2026-12-04-kvk-registratie-grey-page/specs/demo-data-showcases/spec.md
	 * @spec openspec/changes/archive/2026-12-04-kvk-registratie-greeting-inset/specs/demo-data-showcases/spec.md
	 * @spec openspec/changes/archive/2026-12-04-kvk-registratie-balie-figure/specs/demo-data-showcases/spec.md
	 * @spec openspec/changes/archive/2026-12-04-kvk-werkinstructies-compact/specs/demo-data-showcases/spec.md
	 * @spec openspec/changes/archive/2026-12-03-kvk-team-strip-texts/specs/demo-data-showcases/spec.md
	 * @spec openspec/changes/archive/2026-12-04-kvk-registratie-top-blocks-own-height/specs/demo-seed/spec.md
	 * @spec openspec/changes/archive/2026-12-04-kvk-registratie-quick-tile-icons/specs/demo-seed/spec.md
	 * @spec openspec/changes/archive/2026-12-04-kvk-registratie-row-mark-colours/specs/demo-seed/spec.md
	 */
	public function testTheKvkRegistratieWorkQueueRowsCarryAMark(): void {
		$seed = json_decode(json: (string)file_get_contents(filename: DemoSeedFolder::directory() . '/kvk-boards.json'), associative: true, flags: JSON_THROW_ON_ERROR);
		$page = array_values(array: array_filter(array: $seed['dashboards'], callback: static fn (array $d): bool => $d['key'] === 'registratie'))[0];
		$lists = array_values(array: array_filter(array: $page['widgets'], callback: static fn (array $w): bool => ($w['customTitle'] ?? '') === 'Mijn werkvoorraad'));

		$this->assertCount(expectedCount: 1, haystack: $lists);
		$content = $lists[0]['content'];
		$this->assertSame(expected: 'deadline', actual: $content['rowMark']['field']);
		$this->assertSame(expected: ['lt', 'lte'], actual: array_column(array: $content['rowMark']['variantWhen'], column_key: 'op'));
		$this->assertTrue(condition: $content['hideHeader']);
		$this->assertFalse(condition: $content['showActions']);

		// The board's plain list: one column with a meta line, four rows, no pager, no create button.
		$this->assertSame(expected: 'plain', actual: $content['rowTitle']);
		$this->assertCount(expectedCount: 1, haystack: $content['columns']);
		$this->assertSame(expected: '{identifier} · termijn {deadline|longdate}', actual: $content['columns'][0]['secondary']);
		$this->assertSame(expected: 4, actual: $content['limit']);
		$this->assertFalse(condition: $content['pager']);
		$this->assertFalse(condition: $content['allowCreate']);

		// The marks take the KVK red and orange the Dashboard work queue uses (kvk-registratie-row-mark-colours).
		$vars = $lists[0]['styleConfig']['cssVars'];
		$this->assertSame(expected: 'var(--kvk-basis-color-negative-bg-default, var(--color-error))', actual: $vars['--cn-row-mark-overdue']);
		$this->assertSame(expected: 'var(--kvk-basis-color-warning-bg-default, var(--color-warning))', actual: $vars['--cn-row-mark-soon']);

		// The page below the band sits on the KVK grey ground, as the KCC dashboard (kvk-registratie-grey-page).
		$this->assertSame(expected: '#efefef', actual: $page['themeBackgroundColor']);

		// The top blocks keep their own height, top aligned, and "Snel naar" starts below the tallest (kvk-registratie-top-blocks-own-height).
		$byTitle = array_column(array: $page['widgets'], column_key: 'content', index_key: 'customTitle');
		foreach (['Vandaag eerst', 'Mijn werkvoorraad', 'Agenda'] as $title) {
			$this->assertTrue(condition: $byTitle[$title]['sizeToContent']);
		}
		$quick = array_values(array: array_filter(array: $page['widgets'], callback: static fn (array $w): bool => ($w['content']['title'] ?? '') === 'Snel naar'));
		$this->assertTrue(condition: $quick[0]['content']['clear']);

		// Vandaag eerst lists only its own sources, earliest first: today's appointment, today's callback, this week's termijnen (kvk-registratie-vandaag-eerst-rows).
		$today = $byTitle['Vandaag eerst'];
		$this->assertFalse(condition: $today['appSources']);
		$this->assertSame(expected: 'when', actual: $today['order']);
		$this->assertSame(expected: ['appointments-today', 'callbacks-today', 'cases-due-this-week', 'instruction-sessions-today'], actual: array_column(array: $today['sources'], column_key: 'id'));
		$this->assertSame(expected: 'startAt', actual: $today['sources'][0]['whenField']);
		$this->assertSame(expected: 'day', actual: $today['sources'][1]['whenPrecision']);

		// The fourth row is today's work instruction session from the reader's own calendar (attention-calendar-source).
		$this->assertSame(expected: ['personal'], actual: $today['internalCalendars']);
		$this->assertSame(expected: 'calendar', actual: $today['sources'][3]['kind']);
		$this->assertSame(expected: 'Werkinstructie', actual: $today['sources'][3]['titleContains']);
		$this->assertSame(expected: '{title} lezen', actual: $today['sources'][3]['recordTitle']);

		// The greeting and its figures start 16px in, as on the board and the teamleider page (kvk-registratie-greeting-inset).
		$this->assertSame(expected: 16, actual: $page['widgets'][0]['content']['inlineInset']);

		// The figures are 162px tiles with one-line captions; the band ends 19.4px before its four rows (263.6px, title-cell-end-trim)
		// and the greeting sits 6px higher on top of the 9.7px the shorter band lifts it (title-block-offset-applies).
		$this->assertSame(expected: -6, actual: $page['widgets'][0]['content']['blockOffset']);
		$this->assertSame(expected: 19.4, actual: $page['widgets'][0]['content']['cellEndTrim']);
		$this->assertSame(expected: '1.2', actual: $page['widgets'][0]['styleConfig']['cssVars']['--cn-header-figure-value-line-height']);
		$this->assertSame(expected: '1.2', actual: $page['widgets'][0]['styleConfig']['cssVars']['--cn-title-summary-line-height']);
		$this->assertTrue(condition: $page['widgets'][0]['content']['figureLinesOneLine']);
		$this->assertSame(expected: '162px', actual: $page['widgets'][0]['styleConfig']['cssVars']['--cn-header-figure-min-width']);

		// Werkinstructies: compact cards with dark titles, as the board (kvk-werkinstructies-compact).
		$instructions = array_values(array: array_filter(array: $page['widgets'], callback: static fn (array $w): bool => ($w['customTitle'] ?? '') === 'Werkinstructies'))[0];
		$this->assertSame(expected: 'normal', actual: $instructions['styleConfig']['cssVars']['--cn-links-widget-text-card-line-height']);
		// Descriptions on the board's 15px line, not nextcloud-vue's default 1.4 (kvk-werkinstructies-description-line-height).
		$this->assertSame(expected: 'normal', actual: $instructions['styleConfig']['cssVars']['--cn-links-widget-text-card-description-line-height']);
		$this->assertSame(expected: 'var(--color-main-text)', actual: $instructions['styleConfig']['cssVars']['--cn-links-widget-text-card-label-color']);

		// "Snel naar" in the board's petrol, from the kvk accent token (kvk-registratie-quick-links-heading-color).
		$quickHeading = array_values(array: array_filter(array: $page['widgets'], callback: static fn (array $w): bool => ($w['content']['title'] ?? '') === 'Snel naar'))[0];
		$this->assertSame(
			expected: 'var(--kvk-basis-color-accent-1-color-default, var(--color-primary-element))',
			actual: $quickHeading['styleConfig']['cssVars']['--cn-widget-section-heading-color']
		);

		// The tiles draw the board's glyphs: three lines, a plain calendar, the currency sign (kvk-registratie-quick-tile-icons).
		$tiles = array_values(array: array_filter(array: $page['widgets'], callback: static fn (array $w): bool => ($w['customTitle'] ?? '') === 'Snel naar'))[0];
		$icons = array_column(array: $tiles['content']['sections'][0]['links'], column_key: 'icon', index_key: 'label');
		$this->assertSame(expected: 'M21,6V8H3V6H21M3,18H12V16H3V18M3,13H21V11H3V13Z', actual: $icons['Werkvoorraad']);
		$this->assertStringEndsWith(suffix: 'M19 19H5V9H19V19M19 7H5V5H19V7Z', string: $icons['Afspraken balie']);
		$this->assertStringStartsWith(prefix: 'M7,15H9C9,16.08', string: $icons['Tarieven 2026']);

		// The team strip: the board's presence wording and the team lead before the weekstart link (kvk-team-strip-texts).
		$team = array_values(array: array_filter(array: $page['widgets'], callback: static fn (array $w): bool => ($w['customTitle'] ?? '') === 'Team registratie Utrecht'))[0];
		$this->assertSame(expected: "{total} collega's, {present} aanwezig", actual: $team['content']['presenceSummaryText']);
		$this->assertSame(expected: 'Ruud Hofstede is teamleider · ', actual: $team['content']['headerLink']['lead']);
		$this->assertSame(expected: 'weekstart om 09:30 in kamer 3.08', actual: $team['content']['headerLink']['label']);

		// The team strip is one row: title, presence, initials, team lead and link (kvk-team-strip-single-row).
		$this->assertTrue(condition: $team['content']['singleRow']);
		// The initials follow the presence line, 18px after it as on the board (kvk-registratie-team-strip-badge-start).
		$this->assertSame(expected: '-6px', actual: $team['styleConfig']['cssVars']['--cn-widget-single-row-body-offset']);
		$this->assertSame(expected: '0', actual: $team['styleConfig']['cssVars']['--cn-widget-single-row-title-grow']);
		$this->assertSame(expected: '18px 22px', actual: $team['styleConfig']['cssVars']['--cn-widget-single-row-padding']);
		$this->assertSame(expected: '14px', actual: $team['styleConfig']['cssVars']['--cn-widget-head-note-font-size']);

		// The board's nine badges, in its order, at 38px (kvk-registratie-team-strip-badges).
		$this->assertSame(
			expected: ['sanne.verhoeven', 'yusuf.demir', 'iris.brouwer', 'marco.hendriks', 'petra.kwakman', 'thomas.akkerman', 'noor.elidrissi', 'lotte.degraaf', 'ruud.hofstede'],
			actual: $team['content']['order']
		);
		$this->assertSame(expected: 9, actual: $team['content']['limit']);
		$this->assertSame(expected: '38px', actual: $team['styleConfig']['cssVars']['--cn-people-avatars-size']);

		// The board's four figures, the balie appointment second, and the sentence names it first (kvk-registratie-balie-figure).
		$this->assertSame(
			expected: ['zaken op mijn naam', 'afspraak balie', 'termijnen deze week', 'vragen van het KCC'],
			actual: array_column(array: $page['widgets'][0]['content']['figures'], column_key: 'caption')
		);
		$this->assertSame(expected: 'appointmentBooking', actual: $page['widgets'][0]['content']['figures'][1]['source']['schema']);
		// Only the viewer's own balie appointments (kvk-registratie-balie-own-appointments).
		$this->assertSame(expected: '@me', actual: $page['widgets'][0]['content']['figures'][1]['source']['filter']['assignee']);
		$this->assertSame(expected: '@me', actual: $page['widgets'][0]['content']['summary']['counts'][0]['filter']['assignee']);
		$this->assertSame(
			expected: ['appointments', 'cases', 'deadlines'],
			actual: array_column(array: $page['widgets'][0]['content']['summary']['counts'], column_key: 'name')
		);
	}//end testTheKvkRegistratieWorkQueueRowsCarryAMark()

	/**
	 * Every seed file in data/demo-seed is a seed; a translation is not.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/demo-seed-from-data-folder/specs/demo-data-showcases/spec.md
	 */
	public function testSeedsAreTheFilesOfTheDataFolder(): void {
		$this->assertSame(expected: ['conduction-boards', 'dawo-boards', 'frankendesk-boards', 'kvk-boards', 'officeeu-boards', 'proxyservices-boards', 'vng-boards', 'voorbeeldzaken-boards', 'zuiddrecht-boards', 'zuiddrecht-college-boards', 'zuidwaard-boards'], actual: DemoSeedFolder::seedIds());
	}//end testSeedsAreTheFilesOfTheDataFolder()

	/**
	 * The first-run user has the organisation-wide dashboard set aside, not
	 * deleted, so a first visit shows the empty state and the install
	 * default stays for everyone else (scenario "A first visit"; Ruben,
	 * 25 Nov 2026: hide the default board for `nieuw` only).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-launchpad-demo-seed/specs/demo-data-showcases/spec.md
	 */
	public function testTheFirstRunUserHasTheOrganisationDashboardSetAside(): void {
		$default = new Dashboard();
		$default->setId($this->nextId++);
		$default->setUuid('uuid-install-default');
		$default->setName('Dashboard');
		$default->setType(Dashboard::TYPE_GROUP_SHARED);
		$default->setGroupId(Dashboard::DEFAULT_GROUP_ID);
		$this->dashboards[$default->getId()] = $default;

		$this->service->load(seedId: 'zuiddrecht-boards');

		$this->assertSame(
			expected: ['uuid-install-default'],
			actual: json_decode(json: $this->prefs['nieuw/' . DashboardService::HIDDEN_DASHBOARDS_PREF_KEY], associative: true)
		);
		$this->assertArrayNotHasKey(key: 'pieter/' . DashboardService::HIDDEN_DASHBOARDS_PREF_KEY, array: $this->prefs);
		$this->assertSame(expected: $default, actual: $this->dashboards[$default->getId()]);
	}//end testTheFirstRunUserHasTheOrganisationDashboardSetAside()

	/**
	 * With no organisation-wide dashboard nothing is set aside.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-launchpad-demo-seed/specs/demo-data-showcases/spec.md
	 */
	public function testNothingIsSetAsideWithoutAnOrganisationDashboard(): void {
		$this->prefs['nieuw/' . DashboardService::HIDDEN_DASHBOARDS_PREF_KEY] = '["uuid-gone"]';

		$this->service->load(seedId: 'zuiddrecht-boards');

		$this->assertArrayNotHasKey(key: 'nieuw/' . DashboardService::HIDDEN_DASHBOARDS_PREF_KEY, array: $this->prefs);
	}//end testNothingIsSetAsideWithoutAnOrganisationDashboard()

	/**
	 * Second run leaves the same state.
	 *
	 * @return void
	 */
	public function testSecondRunLeavesTheSameState(): void {
		$this->service->load(seedId: 'zuiddrecht-boards');
		$first = $this->snapshot();

		$report = $this->service->load(seedId: 'zuiddrecht-boards');

		$created = array_column(array: $report['dashboards'], column_key: 'created');
		$this->assertSame(expected: array_fill(start_index: 0, count: 10, value: false), actual: $created);
		$this->assertSame(expected: $first, actual: $this->snapshot());
		$this->assertSame(expected: ['created' => 0, 'updated' => 13], actual: $report['catalogue']);
	}//end testSecondRunLeavesTheSameState()

	/**
	 * A seed switches the public start page on only when it asks to.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	public function testStartPageIsSwitchedOnOnlyWhenTheSeedAsks(): void {
		foreach ([true => 1, false => 0] as $asks => $calls) {
			$publishing = $this->createMock(DemoSeedPublishing::class);
			$publishing->expects($this->once())->method('publishStartPage')->willReturn('token');
			$publishing->expects($this->exactly(count: $calls))->method('enableStartPage');

			$service = new DemoSeedService(
				parts: $this->createMock(DemoSeedParts::class),
				content: $this->createMock(DemoSeedContent::class),
				showcases: $this->createMock(DemoShowcasesService::class),
				appManager: $this->createMock(IAppManager::class),
				publishing: $publishing
			);
			$publish = new \ReflectionMethod(objectOrMethod: $service, method: 'publish');
			$result  = $publish->invoke($service, ['publisher' => 'beheer', 'startPage' => 'd8', 'enableStartPage' => (bool)$asks]);

			$this->assertSame(expected: 'token', actual: $result['startPage']);
		}
	}//end testStartPageIsSwitchedOnOnlyWhenTheSeedAsks()

	/**
	 * Unregistered widgets are skipped or fall back.
	 *
	 * @return void
	 */
	public function testUnregisteredWidgetsAreSkippedOrFallBack(): void {
		$report = $this->service->load(seedId: 'zuiddrecht-boards');
		$werkplek = $report['dashboards'][1];

		$this->assertSame(expected: [], actual: $werkplek['fallbacks']);

		$types = array_map(callback: fn (WidgetPlacement $p): string => (string)$p->getWidgetId(), array: $this->placements);
		$this->assertContains(needle: 'wiki-pages', haystack: $types);
		$this->assertContains(needle: 'assigned-cases', haystack: $types);
		$this->assertNotContains(needle: 'app-tile', haystack: $types);
		$this->assertContains(needle: 'tile', haystack: $types);
	}//end testUnregisteredWidgetsAreSkippedOrFallBack()

	/**
	 * Loading in English after Dutch renames the dashboards, the catalogue
	 * and the announcements in place, and keeps identifiers and data.
	 *
	 * @return void
	 */
	public function testEnglishRunTranslatesInPlace(): void {
		$this->service->load(seedId: 'zuiddrecht-boards', language: 'nl');
		$report = $this->service->load(seedId: 'zuiddrecht-boards', language: 'en_GB');

		$this->assertSame(expected: 'en', actual: $report['language']);
		$this->assertSame(
			expected: [
				'Today', 'My workspace', 'Project Havenpark', 'Havenpark: planning', 'Zuiddrecht intranet', 'Permits team',
				'Management information', 'Public start page', 'Today in Zuiddrecht', 'Start',
			],
			actual: array_column(array: $report['dashboards'], column_key: 'name')
		);
		$created = array_column(array: $report['dashboards'], column_key: 'created');
		$this->assertSame(expected: array_fill(start_index: 0, count: 10, value: false), actual: $created);
		$this->assertCount(expectedCount: 10, haystack: $this->dashboards);

		$names = array_map(callback: fn (CatalogueApp $app): string => (string)$app->getName(), array: array_values(array: $this->catalogue));
		$this->assertCount(expectedCount: 13, haystack: $names);
		$this->assertContains(needle: 'Case system', haystack: $names);
		$this->assertNotContains(needle: 'Zaaksysteem', haystack: $names);

		$titles = array_map(callback: fn (Announcement $row): string => (string)$row->getTitle(), array: array_values(array: $this->announcementRows));
		$this->assertContains(needle: 'Case system maintenance on Saturday, 08:00 to 12:00', haystack: $titles);

		$contents = array_map(callback: fn (WidgetPlacement $p): string => (string)$p->getContent(), array: $this->placements);
		$joined   = implode(separator: "\n", array: $contents);
		$this->assertStringContainsString(needle: '"title":"Today"', haystack: $joined);
		$this->assertStringContainsString(needle: '"register":"dossiq"', haystack: $joined);
		$this->assertStringContainsString(needle: '"decidedWithinTerm":true', haystack: $joined);
	}//end testEnglishRunTranslatesInPlace()

	/**
	 * A language without a translation loads the seed as written.
	 *
	 * @return void
	 */
	public function testUntranslatedLanguageLoadsTheSeedAsWritten(): void {
		$report = $this->service->load(seedId: 'zuiddrecht-boards', language: 'fr');

		$this->assertSame(expected: '', actual: $report['language']);
		$this->assertSame(expected: 'Today', actual: $report['dashboards'][0]['name']);
	}//end testUntranslatedLanguageLoadsTheSeedAsWritten()

	/**
	 * The Frankendesk seed creates its five dashboards for its own cast, and
	 * a second run leaves the same state.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	public function testTheFrankendeskSeedLoadsAndIsIdempotent(): void {
		$report = $this->service->load(seedId: 'frankendesk-boards');

		$this->assertSame(
			expected: ['Today', 'My team', 'My workplace', 'Intranet', 'Digital policy unit', 'Management view'],
			actual: array_column(array: $report['dashboards'], column_key: 'name')
		);
		$created = array_column(array: $report['dashboards'], column_key: 'created');
		$this->assertSame(expected: array_fill(start_index: 0, count: 6, value: true), actual: $created);
		$this->assertSame(expected: '', actual: $report['language']);

		$byName = $this->dashboardsByName();
		$this->assertSame(expected: 'ines', actual: $byName['Today']->getUserId());
		$this->assertSame(expected: (string)$byName['Today']->getUuid(), actual: $this->prefs['ines/' . DemoSeedPreferences::DEFAULT_DASHBOARD_PREF_KEY]);
		$this->assertSame(expected: 'staff', actual: $byName['Intranet']->getGroupId());
		$this->assertSame(expected: 'management-info', actual: $byName['Management view']->getGroupId());
		$this->assertSame(expected: 'view_only', actual: $byName['Management view']->getPermissionLevel());
		$this->assertSame(expected: 'lukas', actual: $byName['Digital policy unit']->getUserId());
		$shares = array_values(array: array_map(
			callback: fn (DashboardShare $s): array => [$s->getShareType(), $s->getShareWith(), $s->getPermissionLevel()],
			array: $this->shares
		));
		$this->assertSame(expected: [['group', 'digital-policy', 'add_only']], actual: $shares);
		$this->assertSame(expected: '3', actual: $this->prefs['ines/' . DemoSeedPreferences::WALKTHROUGH_PREF_KEY]);
		$this->assertArrayNotHasKey(key: 'newcomer/' . DemoSeedPreferences::WALKTHROUGH_PREF_KEY, array: $this->prefs);
		$this->assertCount(expectedCount: 14, haystack: $this->catalogue);
		$this->assertCount(expectedCount: 4, haystack: $this->announcementRows);

		$first  = $this->snapshot();
		$second = $this->service->load(seedId: 'frankendesk-boards');
		$created = array_column(array: $second['dashboards'], column_key: 'created');
		$this->assertSame(expected: array_fill(start_index: 0, count: 6, value: false), actual: $created);
		$this->assertSame(expected: $first, actual: $this->snapshot());
		$this->assertSame(expected: ['created' => 0, 'updated' => 14], actual: $second['catalogue']);
	}//end testTheFrankendeskSeedLoadsAndIsIdempotent()

	/**
	 * Loading the Frankendesk seed in Dutch after English renames the same
	 * dashboards and keeps names and identifiers.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	public function testTheFrankendeskSeedTranslatesToDutchInPlace(): void {
		$this->service->load(seedId: 'frankendesk-boards');
		$report = $this->service->load(seedId: 'frankendesk-boards', language: 'nl_NL');

		$this->assertSame(expected: 'nl', actual: $report['language']);
		$this->assertSame(
			expected: ['Vandaag', 'Mijn team', 'Mijn werkplek', 'Intranet', 'Afdeling Digitaal beleid', 'Managementinformatie'],
			actual: array_column(array: $report['dashboards'], column_key: 'name')
		);
		$this->assertCount(expectedCount: 6, haystack: $this->dashboards);
		$contents = array_map(callback: fn (WidgetPlacement $p): string => (string)$p->getContent(), array: $this->placements);
		$joined   = implode(separator: "\n", array: $contents);
		$this->assertStringContainsString(needle: 'teamleider*', haystack: $joined);
		$this->assertStringContainsString(needle: '"project":"open-standards"', haystack: $joined);
	}//end testTheFrankendeskSeedTranslatesToDutchInPlace()

	/**
	 * Without a password the seed's own demo password is used, falling back
	 * to the shared one; an explicit password wins.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	public function testEachSeedGivesNewUsersItsOwnDemoPassword(): void {
		$passwords = [];
		$this->accounts->method('ensureUsers')->willReturnCallback(function (array $seed, string $password) use (&$passwords): array {
			$passwords[] = $password;
			return [];
		});

		$this->service->load(seedId: 'frankendesk-boards');
		$this->service->load(seedId: 'zuiddrecht-boards');
		$this->service->load(seedId: 'frankendesk-boards', password: 'secret');

		$this->assertSame(expected: ['Frankendesk-demo-2026!', DemoSeedService::DEFAULT_PASSWORD, 'secret'], actual: $passwords);
	}//end testEachSeedGivesNewUsersItsOwnDemoPassword()

	/**
	 * Without one language, every language the seed ships is written: widget
	 * texts as language maps and one translation row per language, the
	 * source language primary (English for the Zuiddrecht seed); single
	 * texts in the language asked for (REQ-DEMO-013).
	 *
	 * @return void
	 */
	public function testEveryShippedLanguageIsWrittenAsMaps(): void {
		$report = $this->service->loadEveryLanguage(seedId: 'zuiddrecht-boards');

		$this->assertSame(expected: ['en', 'nl'], actual: $report['languages']);
		$this->assertSame(expected: 'Today', actual: $report['dashboards'][0]['name']);
		$this->assertSame(expected: ['en' => ['Today', 1], 'nl' => ['Vandaag', 0]], actual: $this->rowsOf(name: 'Today'));
		$this->assertCount(expectedCount: 20, haystack: $this->translationRows);

		// Today opens with the title row (no greeting, board LpToday), then the welcome banner.
		$header = $this->contentOf(name: 'Today', widgetId: 'header');
		$this->assertSame(expected: ['en' => 'Today', 'nl' => 'Vandaag'], actual: $header['title']);
		$this->assertFalse(condition: $header['greeting']);

		$columns = array_map(
			callback: fn (WidgetPlacement $p): array => $p->getTextTranslationsArray(),
			array: array_values(array: $this->placements)
		);
		$this->assertContains(needle: ['customTitle' => ['en' => 'Calendar today', 'nl' => 'Agenda vandaag']], haystack: $columns);

		// REQ-ANN-015: the intranet's Woo card is the announcement itself, shown on its own, without a widget acknowledgement.
		$single = array_values(array: array_filter(
			array: $this->placements,
			callback: fn (WidgetPlacement $p): bool => $p->getWidgetId() === 'announcements' && isset($p->getContentArray()['announcement']) === true
		));
		$this->assertCount(expectedCount: 1, haystack: $single);
		$this->assertSame(expected: '5d0c3a91-7e2b-4f60-9a1d-2b8e6c4f0a11', actual: $single[0]->getContentArray()['announcement']);
		$this->assertSame(expected: 'single', actual: $single[0]->getContentArray()['display']);
		$this->assertSame(expected: 'announcement', actual: $single[0]->getContentArray()['frame']);
		$this->assertNotSame(expected: 1, actual: (int) $single[0]->getRequiresAcknowledgement());

		$names = array_map(callback: fn (CatalogueApp $app): string => (string)$app->getName(), array: array_values(array: $this->catalogue));
		$this->assertContains(needle: 'Case system', haystack: $names);
	}//end testEveryShippedLanguageIsWrittenAsMaps()

	/**
	 * One language after every language: plain texts and one primary row
	 * per dashboard, the other languages removed.
	 *
	 * @return void
	 */
	public function testOneLanguageLeavesOnePrimaryRow(): void {
		$this->service->loadEveryLanguage(seedId: 'zuiddrecht-boards');
		$report = $this->service->load(seedId: 'zuiddrecht-boards', language: 'en');

		$this->assertSame(expected: ['en'], actual: $report['languages']);
		$this->assertSame(expected: ['en' => ['Today', 1]], actual: $this->rowsOf(name: 'Today'));
		$this->assertCount(expectedCount: 10, haystack: $this->translationRows);
		$this->assertSame(expected: 'Today', actual: $this->contentOf(name: 'Today', widgetId: 'header')['title']);
	}//end testOneLanguageLeavesOnePrimaryRow()

	/**
	 * A seed written in English ships Dutch the same way: English primary.
	 *
	 * @return void
	 */
	public function testAnEnglishSeedWritesDutchAsTheSecondLanguage(): void {
		$report = $this->service->loadEveryLanguage(seedId: 'frankendesk-boards');

		$this->assertSame(expected: ['en', 'nl'], actual: $report['languages']);
		$rows = $this->rowsOf(name: (string)$report['dashboards'][0]['name']);
		$this->assertSame(expected: ['en', 'nl'], actual: array_keys(array: $rows));
		$this->assertSame(expected: [1, 0], actual: array_column(array: $rows, column_key: 1));
		$this->assertNotSame(expected: $rows['en'][0], actual: $rows['nl'][0]);

		// The attention, calendar and chart texts carry both languages (REQ-TWT).
		// Board LpToday names "Vandaag eerst" in the card's header, so the title is the frame's, not the widget's own.
		$attention = $this->contentOf(name: 'Today', widgetId: 'attention');
		$this->assertArrayNotHasKey(key: 'title', array: $attention);
		$frames = array_map(
			callback: fn (WidgetPlacement $p): array => $p->getTextTranslationsArray(),
			array: array_values(array: $this->placements)
		);
		$this->assertContains(needle: ['customTitle' => ['en' => 'First things today', 'nl' => 'Vandaag eerst']], haystack: $frames);
		$calendar = $this->contentOf(name: 'Today', widgetId: 'calendar');
		$this->assertSame(expected: ['en' => 'Open calendar', 'nl' => 'Open agenda'], actual: $calendar['headerLink']['label']);
		$pie = $this->contentOf(name: 'Management view', widgetId: 'pie-chart');
		$this->assertSame(expected: ['en' => 'Digital policy', 'nl' => 'Digitaal beleid'], actual: $pie['labels'][0]);
		$graph = $this->contentOf(name: 'Management view', widgetId: 'graph');
		$this->assertSame(expected: ['en' => 'Jun', 'nl' => 'jun'], actual: $graph['categories'][0]);
		$this->assertSame(expected: ['en' => 'Active users', 'nl' => 'Actieve gebruikers'], actual: $graph['series'][0]['name']);
		$chart = $this->contentOf(name: 'Management view', widgetId: 'chart');
		$this->assertSame(expected: ['en' => 'Documents', 'nl' => 'Documenten'], actual: $chart['props']['series'][0]['name']);
	}//end testAnEnglishSeedWritesDutchAsTheSecondLanguage()

	/**
	 * REQ-ATL-005: without --lang the announcements carry every shipped
	 * language with the seed's language as primary; with --lang they are
	 * plain texts in that language, the category translated as a whole.
	 *
	 * @return void
	 */
	public function testAnnouncementTextsAreWrittenPerLanguage(): void {
		$this->service->loadEveryLanguage(seedId: 'zuiddrecht-boards');
		$notice = null;
		foreach ($this->announcementRows as $row) {
			if ($row->getTitle() === 'Case system maintenance on Saturday, 08:00 to 12:00') {
				$notice = $row;
			}
		}

		$this->assertNotNull(actual: $notice);
		$this->assertSame(expected: 'en', actual: $notice->getLanguage());
		$this->assertSame(expected: ['en', 'nl'], actual: array_keys($notice->jsonSerialize()['title']));
		$this->assertSame(expected: 'Maintenance', actual: $notice->getCategory());
		$dutch = AnnouncementTexts::forReader(announcement: $notice, language: 'nl');
		$this->assertNotSame(expected: $notice->getTitle(), actual: $dutch['title']);
		$this->assertFalse(condition: $dutch['isFallback']);

		$this->service->load(seedId: 'frankendesk-boards', language: 'nl');
		foreach ($this->announcementRows as $row) {
			if (str_starts_with((string)$row->getUuid(), 'f7a4d2e0') === false) {
				continue;
			}

			$this->assertSame(expected: 'nl', actual: $row->getLanguage(), message: (string)$row->getTitle());
			$this->assertNull(actual: $row->getTextTranslations());
		}
	}//end testAnnouncementTextsAreWrittenPerLanguage()

	/**
	 * Unknown seed is refused.
	 *
	 * @return void
	 */
	public function testUnknownSeedIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->service->load(seedId: 'nope');
	}//end testUnknownSeedIsRefused()

	/**
	 * Every seeded row with its placements and shares, without database ids.
	 *
	 * @return array<string, mixed> The state.
	 */
	private function snapshot(): array {
		$state = [];
		foreach ($this->dashboards as $dashboard) {
			$id = $dashboard->getId();
			$placements = array_values(array: array_map(
				callback: fn (WidgetPlacement $p): array => [
					$p->getWidgetId(), $p->getGridX(), $p->getGridY(), $p->getGridWidth(),
					$p->getGridHeight(), $p->getSortOrder(), $p->getContent(), $p->getTileTitle(),
				],
				array: array_filter(array: $this->placements, callback: fn (WidgetPlacement $p): bool => $p->getDashboardId() === $id)
			));
			$shares = array_values(array: array_map(
				callback: fn (DashboardShare $s): array => [$s->getShareType(), $s->getShareWith(), $s->getPermissionLevel()],
				array: array_filter(array: $this->shares, callback: fn (DashboardShare $s): bool => $s->getDashboardId() === $id)
			));
			$state[(string)$dashboard->getUuid()] = [
				$dashboard->getName(), $dashboard->getType(), $dashboard->getUserId(), $dashboard->getGroupId(), $placements, $shares,
			];
		}

		ksort(array: $state);
		return [$state, $this->prefs, $this->appValues, array_keys(array: $this->catalogue)];
	}//end snapshot()

	/** @return array<string, Dashboard> */
	private function dashboardsByName(): array {
		$byName = [];
		foreach ($this->dashboards as $dashboard) {
			$byName[(string)$dashboard->getName()] = $dashboard;
		}

		return $byName;
	}//end dashboardsByName()

	/**
	 * Dashboard mapper.
	 *
	 * @return DashboardMapper
	 */
	private function dashboardMapper(): DashboardMapper {
		$mapper = $this->createMock(DashboardMapper::class);
		$mapper->method('findByUuid')->willReturnCallback(function (string $uuid): Dashboard {
			foreach ($this->dashboards as $dashboard) {
				if ($dashboard->getUuid() === $uuid) {
					return $dashboard;
				}
			}

			throw new DoesNotExistException('no ' . $uuid);
		});
		$mapper->method('insert')->willReturnCallback(function (Dashboard $dashboard): Dashboard {
			$dashboard->setId($this->nextId++);
			$this->dashboards[$dashboard->getId()] = $dashboard;
			return $dashboard;
		});
		$mapper->method('update')->willReturnArgument(0);
		$mapper->method('findByUserId')->willReturnCallback(fn (string $userId): array => array_values(array: array_filter(
			array: $this->dashboards,
			callback: fn (Dashboard $d): bool => $d->getUserId() === $userId
		)));
		$mapper->method('findByGroup')->willReturnCallback(fn (?string $groupId): array => array_values(array: array_filter(
			array: $this->dashboards,
			callback: fn (Dashboard $d): bool => $d->getType() === Dashboard::TYPE_GROUP_SHARED
				&& ($groupId === null || $d->getGroupId() === $groupId)
		)));
		return $mapper;
	}//end dashboardMapper()

	/**
	 * Placement mapper.
	 *
	 * @return WidgetPlacementMapper
	 */
	private function placementMapper(): WidgetPlacementMapper {
		$mapper = $this->createMock(WidgetPlacementMapper::class);
		$mapper->method('insert')->willReturnCallback(function (WidgetPlacement $placement): WidgetPlacement {
			$placement->setId($this->nextId++);
			$this->placements[$placement->getId()] = $placement;
			return $placement;
		});
		$mapper->method('deleteByDashboardId')->willReturnCallback(function (int $dashboardId): void {
			$this->placements = array_filter(array: $this->placements, callback: fn (WidgetPlacement $p): bool => $p->getDashboardId() !== $dashboardId);
		});
		return $mapper;
	}//end placementMapper()

	/**
	 * Dashboard translation mapper over $translationRows.
	 *
	 * @return DashboardTranslationMapper
	 */
	private function translationMapper(): DashboardTranslationMapper {
		$mapper = $this->createMock(DashboardTranslationMapper::class);
		$mapper->method('findByDashboardUuid')->willReturnCallback(fn (string $uuid): array => array_values(array: array_filter(
			array: $this->translationRows,
			callback: fn (DashboardTranslation $row): bool => $row->getDashboardUuid() === $uuid
		)));
		$store = function (DashboardTranslation $row): DashboardTranslation {
			$this->translationRows[$row->getDashboardUuid() . '/' . $row->getLanguageCode()] = $row;
			return $row;
		};
		$mapper->method('insert')->willReturnCallback($store);
		$mapper->method('update')->willReturnCallback($store);
		$mapper->method('delete')->willReturnCallback(function (DashboardTranslation $row): DashboardTranslation {
			unset($this->translationRows[$row->getDashboardUuid() . '/' . $row->getLanguageCode()]);
			return $row;
		});
		return $mapper;
	}//end translationMapper()

	/**
	 * The translation rows of a dashboard: language => [name, isPrimary].
	 *
	 * @param string $name The dashboard's name as the seed writes it.
	 *
	 * @return array<string, array{0: string, 1: int}>
	 */
	private function rowsOf(string $name): array {
		$uuid = (string)$this->dashboardsByName()[$name]->getUuid();
		$rows = [];
		foreach ($this->translationRows as $row) {
			if ($row->getDashboardUuid() === $uuid) {
				$rows[(string)$row->getLanguageCode()] = [(string)$row->getName(), $row->getIsPrimary()];
			}
		}

		return $rows;
	}//end rowsOf()

	/**
	 * The content of the first placement of a type on a dashboard.
	 *
	 * @param string $name     The dashboard's name as the seed writes it.
	 * @param string $widgetId The widget type.
	 *
	 * @return array<string, mixed>
	 */
	private function contentOf(string $name, string $widgetId): array {
		$dashboardId = $this->dashboardsByName()[$name]->getId();
		foreach ($this->placements as $placement) {
			if ($placement->getDashboardId() === $dashboardId && $placement->getWidgetId() === $widgetId) {
				return $placement->getContentArray();
			}
		}

		return [];
	}//end contentOf()

	/**
	 * Share service.
	 *
	 * @return DashboardShareService
	 */
	private function shareService(): DashboardShareService {
		$service = $this->createMock(DashboardShareService::class);
		$service->method('replaceShares')->willReturnCallback(function (int $dashboardId, array $shares, string $userId): array {
			$this->shares = array_filter(array: $this->shares, callback: fn (DashboardShare $s): bool => $s->getDashboardId() !== $dashboardId);
			foreach ($shares as $grant) {
				$share = new DashboardShare();
				$share->setId($this->nextId++);
				$share->setDashboardId($dashboardId);
				$share->setShareType($grant['shareType']);
				$share->setShareWith($grant['shareWith']);
				$share->setPermissionLevel($grant['permissionLevel']);
				$this->shares[$share->getId()] = $share;
			}

			return array_values(array: $this->shares);
		});
		return $service;
	}//end shareService()

	/**
	 * Config.
	 *
	 * @return IConfig
	 */
	private function config(): IConfig {
		$config = $this->createMock(IConfig::class);
		$config->method('setUserValue')->willReturnCallback(function (string $user, string $app, string $key, string $value): void {
			$this->prefs[$user . '/' . $key] = $value;
		});
		$config->method('deleteUserValue')->willReturnCallback(function (string $user, string $app, string $key): void {
			unset($this->prefs[$user . '/' . $key]);
		});
		return $config;
	}//end config()

	/**
	 * App config.
	 *
	 * @return IAppConfig
	 */
	private function appConfig(): IAppConfig {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default=''): string => $this->appValues[$key] ?? $default
		);
		$config->method('setValueString')->willReturnCallback(function (string $app, string $key, string $value): bool {
			$this->appValues[$key] = $value;
			return true;
		});
		return $config;
	}//end appConfig()

	/**
	 * Showcases.
	 *
	 * @return DemoShowcasesService
	 */
	private function showcases(): DemoShowcasesService {
		$showcases = $this->createMock(DemoShowcasesService::class);
		$showcases->method('renderableWidgetTypes')->willReturn(array_fill_keys(keys: (new WidgetTypeList())->types(), value: true));
		return $showcases;
	}//end showcases()

	/**
	 * Catalogue.
	 *
	 * @return CatalogueService
	 */
	private function catalogue(): CatalogueService {
		$catalogue = $this->createMock(CatalogueService::class);
		$catalogue->method('listAll')->willReturnCallback(fn (): array => array_values(array: $this->catalogue));
		$catalogue->method('create')->willReturnCallback(function (array $input): CatalogueApp {
			$app = new CatalogueApp();
			$app->setName($input['name']);
			$app->setLinkType($input['linkType']);
			$app->setLinkValue($input['linkValue']);
			$app->setUuid('uuid-' . count($this->catalogue));
			$this->catalogue[$app->getUuid()] = $app;
			return $app;
		});
		$catalogue->method('update')->willReturnCallback(function (string $uuid, array $input): CatalogueApp {
			$this->catalogue[$uuid]->setName($input['name']);
			return $this->catalogue[$uuid];
		});
		return $catalogue;
	}//end catalogue()

	/**
	 * Announcements.
	 *
	 * @return AnnouncementMapper
	 */
	private function announcements(): AnnouncementMapper {
		$mapper = $this->createMock(AnnouncementMapper::class);
		$mapper->method('findByUuid')->willReturnCallback(function (string $uuid): Announcement {
			if (isset($this->announcementRows[$uuid]) === false) {
				throw new DoesNotExistException('none');
			}

			return $this->announcementRows[$uuid];
		});
		$mapper->method('insert')->willReturnCallback(function (Announcement $row): Announcement {
			$this->announcementRows[(string)$row->getUuid()] = $row;
			return $row;
		});
		$mapper->method('update')->willReturnCallback(fn (Announcement $row): Announcement => $row);
		return $mapper;
	}//end announcements()

	/**
	 * App manager.
	 *
	 * @return IAppManager
	 */
	private function appManager(): IAppManager {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getEnabledApps')->willReturn(['files', 'launchpad']);
		return $appManager;
	}//end appManager()
	/**
	 * A translation in the seed's own source language is not shipped as an
	 * extra language: only the other languages are.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-013-the-demo-seed-installs-every-language-it-ships
	 */
	public function testTheSourceLanguageIsNotShippedAsATranslation(): void {
		$service = new DemoSeedService(
			parts: $this->createMock(DemoSeedParts::class),
			content: $this->createMock(DemoSeedContent::class),
			showcases: $this->createMock(DemoShowcasesService::class),
			appManager: $this->createMock(IAppManager::class),
			publishing: $this->createMock(DemoSeedPublishing::class)
		);

		$this->assertSame(expected: [], actual: $service->shippedTranslations(seedId: 'kvk-boards', source: 'en'));

		$fromDutch = $service->shippedTranslations(seedId: 'kvk-boards', source: 'nl');
		$this->assertSame(expected: ['en'], actual: array_keys($fromDutch));
		$this->assertNotSame(expected: [], actual: $fromDutch['en']);
	}//end testTheSourceLanguageIsNotShippedAsATranslation()
}//end class
