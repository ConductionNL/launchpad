<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the workspace page carries for the API reads its view makes right
 * after it mounts.
 *
 * @spec openspec/changes/archive/2026-11-27-workspace-api-reads-from-initial-state/tasks.md#task-4
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\AnnouncementController;
use OCA\LaunchPad\Controller\AnnouncementReadController;
use OCA\LaunchPad\Controller\AttentionController;
use OCA\LaunchPad\Controller\CalendarBootWindows;
use OCA\LaunchPad\Controller\DashboardReactionApiController;
use OCA\LaunchPad\Controller\DashboardTranslationApiController;
use OCA\LaunchPad\Controller\FilesWidgetController;
use OCA\LaunchPad\Controller\PersonalLayerApiController;
use OCA\LaunchPad\Controller\PreferencesController;
use OCA\LaunchPad\Controller\WeatherController;
use OCA\LaunchPad\Controller\WidgetApiController;
use OCA\LaunchPad\Controller\WorkspaceApiReads;
use DateTimeImmutable;
use DateTimeZone;
use OCA\LaunchPad\Db\Dashboard;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Tests for {@see WorkspaceApiReads}.
 */
class WorkspaceApiReadsTest extends TestCase {
	/** @var AnnouncementController&MockObject */
	private AnnouncementController $announcements;

	/** @var PreferencesController&MockObject */
	private PreferencesController $preferences;

	/** @var DashboardReactionApiController&MockObject */
	private DashboardReactionApiController $reactions;

	/** @var PersonalLayerApiController&MockObject */
	private PersonalLayerApiController $layers;

	/** @var FilesWidgetController&MockObject */
	private FilesWidgetController $files;

	/** @var AnnouncementReadController&MockObject */
	private AnnouncementReadController $readState;

	/** @var DashboardTranslationApiController&MockObject */
	private DashboardTranslationApiController $translations;

	/** @var AttentionController&MockObject */
	private AttentionController $attention;

	/** @var WeatherController&MockObject */
	private WeatherController $weather;

	/** @var WidgetApiController&MockObject */
	private WidgetApiController $widgetApi;

	/** @var IConfig&MockObject */
	private IConfig $config;

	/** @var list<string> The controllers the container was asked for. */
	private array $built = [];

	/**
	 * The controller actions, as doubles that answer 200.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->announcements = $this->createMock(originalClassName: AnnouncementController::class);
		$this->announcements->method('index')->willReturn(new JSONResponse(['announcements' => []]));
		$this->preferences = $this->createMock(originalClassName: PreferencesController::class);
		$this->preferences->method('getPreference')->willReturn(new JSONResponse(['value' => '["n1"]']));
		$this->reactions = $this->createMock(originalClassName: DashboardReactionApiController::class);
		$this->reactions->method('getReactions')->willReturn(new JSONResponse(['summary' => []]));
		$this->layers = $this->createMock(originalClassName: PersonalLayerApiController::class);
		$this->layers->method('layerFor')->willReturn(['hasLayer' => false]);
		$this->files = $this->createMock(originalClassName: FilesWidgetController::class);
		$this->readState = $this->createMock(originalClassName: AnnouncementReadController::class);
		$this->readState->method('state')->willReturn(new JSONResponse(['confirmed' => [], 'receipts' => []]));
		$this->translations = $this->createMock(originalClassName: DashboardTranslationApiController::class);
		$this->translations->method('resolved')->willReturn(new JSONResponse(['currentLanguage' => 'nl', 'isFallback' => false]));
		$this->attention = $this->createMock(originalClassName: AttentionController::class);
		$this->attention->method('sources')->willReturn(new JSONResponse(['userId' => 'pieter', 'sources' => [], 'invalid' => []]));
		$this->weather = $this->createMock(originalClassName: WeatherController::class);
		$this->weather->method('show')->willReturnCallback(
			static fn (int $placementId): JSONResponse => new JSONResponse(['configured' => false, 'placement' => $placementId])
		);
		$this->widgetApi = $this->createMock(originalClassName: WidgetApiController::class);
		$this->widgetApi->method('calendarEvents')->willReturnCallback(
			static fn (int $placementId, string $from, string $to): JSONResponse => new JSONResponse(
				['events' => [], 'placement' => $placementId, 'from' => $from, 'to' => $to]
			)
		);
		$this->config = $this->createMock(originalClassName: IConfig::class);
		$this->config->method('getUserValue')->willReturn('Europe/Amsterdam');
		$this->files->method('contents')->willReturnCallback(
			static fn (int $placementId): JSONResponse => new JSONResponse(['items' => [], 'placement' => $placementId])
		);
	}//end setUp()

	/**
	 * The builder under test, over a container that hands out the doubles.
	 *
	 * @return WorkspaceApiReads The builder.
	 */
	private function reads(): WorkspaceApiReads {
		$controllers = [
			AnnouncementController::class => $this->announcements,
			PreferencesController::class => $this->preferences,
			DashboardReactionApiController::class => $this->reactions,
			PersonalLayerApiController::class => $this->layers,
			FilesWidgetController::class => $this->files,
			AnnouncementReadController::class => $this->readState,
			DashboardTranslationApiController::class => $this->translations,
			AttentionController::class => $this->attention,
			WeatherController::class => $this->weather,
			WidgetApiController::class => $this->widgetApi,
			IConfig::class => $this->config,
		];
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($controllers): object {
				$this->built[] = $id;
				return $controllers[$id];
			}
		);

		return new WorkspaceApiReads(container: $container, logger: new NullLogger());
	}//end reads()

	/**
	 * A dashboard.
	 *
	 * @param string|null $owner Its owner, null for a group dashboard.
	 *
	 * @return Dashboard The dashboard.
	 */
	private static function dashboard(?string $owner): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setId(7);
		$dashboard->setUuid('d-uuid');
		$dashboard->setUserId($owner);
		return $dashboard;
	}//end dashboard()

	/**
	 * The paths of the carried reads.
	 *
	 * @param array|null $reads The reads.
	 *
	 * @return list<string> Their paths.
	 */
	private static function paths(?array $reads): array {
		return array_map(static fn (array $read): string => $read['path'], $reads ?? []);
	}//end paths()

	/**
	 * Someone else's dashboard: banner, reactions, personal layer and the first
	 * page of each visible Files widget are carried, with the endpoint's answer.
	 *
	 * @return void
	 */
	public function testEveryFirstReadOfSomebodyElsesDashboardIsCarried(): void {
		$layout = [
			['id' => 4, 'widgetId' => 'files', 'isVisible' => 1],
			['id' => 5, 'widgetId' => 'tile', 'isVisible' => 1],
			['id' => 6, 'widgetId' => 'files', 'isVisible' => 0],
		];
		$reads = $this->reads()->firstLoad(userId: 'pieter', opening: ['dashboard' => self::dashboard(owner: null), 'layout' => $layout]);

		$this->assertSame(
			expected: [
				'/api/announcements',
				'/api/preferences/dismissed-notices',
				'/api/dashboards/d-uuid/reactions',
				'/api/dashboards/7/personal-layer',
				'/api/widgets/files/4/contents',
				'/api/announcements/read-state',
			],
			actual: self::paths(reads: $reads)
		);
		$this->assertSame(expected: ['value' => '["n1"]'], actual: $reads[1]['data']);
		$this->assertSame(expected: WorkspaceApiReads::FILES_FIRST_PAGE, actual: $reads[4]['params']);
		$this->assertSame(expected: ['items' => [], 'placement' => 4], actual: $reads[4]['data']);
	}//end testEveryFirstReadOfSomebodyElsesDashboardIsCarried()

	/**
	 * The personal layer is checked against the visible dashboards the page
	 * read, and left out when the viewer may not see the dashboard.
	 *
	 * @return void
	 */
	public function testThePersonalLayerIsCheckedAgainstTheVisibleDashboardsThePageRead(): void {
		$visible = [['dashboard' => self::dashboard(owner: null), 'source' => 'group']];
		$this->layers = $this->createMock(originalClassName: PersonalLayerApiController::class);
		$this->layers->expects($this->exactly(count: 2))->method('layerFor')
			->with(7, $visible)
			->willReturnOnConsecutiveCalls(['hasLayer' => false], null);
		$opening = ['dashboard' => self::dashboard(owner: null), 'layout' => [], 'visible' => $visible];

		$carried = $this->reads()->firstLoad(userId: 'pieter', opening: $opening);
		$this->assertSame(expected: ['hasLayer' => false], actual: $carried[3]['data']);
		$this->assertNotContains(
			needle: '/api/dashboards/7/personal-layer',
			haystack: self::paths(reads: $this->reads()->firstLoad(userId: 'pieter', opening: $opening))
		);
	}//end testThePersonalLayerIsCheckedAgainstTheVisibleDashboardsThePageRead()

	/**
	 * The viewer's own dashboard: no personal layer (the view never reads it).
	 *
	 * @return void
	 */
	public function testAnOwnDashboardCarriesNoPersonalLayer(): void {
		$reads = $this->reads()->firstLoad(userId: 'pieter', opening: ['dashboard' => self::dashboard(owner: 'pieter'), 'layout' => []]);

		$this->assertNotContains(needle: '/api/dashboards/7/personal-layer', haystack: self::paths(reads: $reads));
		$this->assertNotContains(needle: PersonalLayerApiController::class, haystack: $this->built);
	}//end testAnOwnDashboardCarriesNoPersonalLayer()

	/**
	 * A refused or failing read is left out, so the browser asks and meets the
	 * same answer; the others are still carried.
	 *
	 * @return void
	 */
	public function testARefusedOrFailingReadIsLeftOut(): void {
		$this->announcements = $this->createMock(originalClassName: AnnouncementController::class);
		$this->announcements->method('index')->willReturn(new JSONResponse(['error' => 'Forbidden'], Http::STATUS_FORBIDDEN));
		$this->reactions = $this->createMock(originalClassName: DashboardReactionApiController::class);
		$this->reactions->method('getReactions')->willThrowException(new RuntimeException('database gone'));

		$reads = $this->reads()->firstLoad(userId: 'pieter', opening: ['dashboard' => self::dashboard(owner: 'pieter'), 'layout' => []]);

		$this->assertSame(expected: ['/api/preferences/dismissed-notices', '/api/announcements/read-state'], actual: self::paths(reads: $reads));
	}//end testARefusedOrFailingReadIsLeftOut()

	/**
	 * When every read is left out there is nothing to carry: null, not an
	 * empty list.
	 *
	 * @return void
	 */
	public function testEveryReadLeftOutCarriesNothing(): void {
		$this->announcements = $this->createMock(originalClassName: AnnouncementController::class);
		$this->announcements->method('index')->willThrowException(new RuntimeException('gone'));
		$this->preferences = $this->createMock(originalClassName: PreferencesController::class);
		$this->preferences->method('getPreference')->willReturn(new JSONResponse([], Http::STATUS_NOT_FOUND));
		$this->readState = $this->createMock(originalClassName: AnnouncementReadController::class);
		$this->readState->method('state')->willReturn(new JSONResponse(['error' => 'Forbidden'], Http::STATUS_FORBIDDEN));

		$this->assertNull(actual: $this->reads()->firstLoad(userId: 'pieter', opening: ['dashboard' => null]));
		$this->assertSame(
			expected: [AnnouncementController::class, PreferencesController::class, AnnouncementReadController::class],
			actual: $this->built
		);
	}//end testEveryReadLeftOutCarriesNothing()

	/**
	 * Nobody logged in: nothing is read at all.
	 *
	 * @return void
	 */
	public function testNothingIsReadForAnAnonymousPage(): void {
		$this->assertNull(actual: $this->reads()->firstLoad(userId: '', opening: ['dashboard' => self::dashboard(owner: null), 'layout' => []]));
		$this->assertSame(expected: [], actual: $this->built);
	}//end testNothingIsReadForAnAnonymousPage()

	/**
	 * An app page (Marketplace, Reports, Flows) draws no shell and mounts no
	 * dashboard: nothing is read; a dashboard's address still reads.
	 *
	 * @return void
	 */
	public function testNothingIsReadForAnAppPage(): void {
		$opening = ['dashboard' => self::dashboard(owner: 'pieter'), 'layout' => []];
		$this->assertNull(actual: $this->reads()->firstLoad(userId: 'pieter', opening: $opening + ['appPage' => true]));
		$this->assertSame(expected: [], actual: $this->built);

		$this->assertNotNull(actual: $this->reads()->firstLoad(userId: 'pieter', opening: $opening + ['appPage' => false]));
	}//end testNothingIsReadForAnAppPage()

	/**
	 * At most MAX_FILES_WIDGETS Files widgets get their first page carried.
	 *
	 * @return void
	 */
	public function testOnlyTheFirstFilesWidgetsAreCarried(): void {
		$layout = [];
		for ($id = 1; $id <= WorkspaceApiReads::MAX_FILES_WIDGETS + 2; $id++) {
			$layout[] = ['id' => $id, 'widgetId' => 'files', 'isVisible' => 1];
		}

		$reads = $this->reads()->firstLoad(userId: 'pieter', opening: ['dashboard' => self::dashboard(owner: 'pieter'), 'layout' => $layout]);
		$files = array_filter(self::paths(reads: $reads), static fn (string $path): bool => str_starts_with($path, '/api/widgets/files/'));

		$this->assertCount(expectedCount: WorkspaceApiReads::MAX_FILES_WIDGETS, haystack: $files);
	}//end testOnlyTheFirstFilesWidgetsAreCarried()
	/**
	 * A dashboard with language versions carries its resolved version; one
	 * without carries none (the workspace asks it only with versions).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/widgets-below-first-screen-wait-for-view/specs/widgets/spec.md#requirement-the-widgets-on-the-first-screen-render-in-the-first-pass-req-wdg-047
	 */
	public function testTheResolvedVersionIsCarriedOnlyForADashboardWithVersions(): void {
		$opening = ['dashboard' => self::dashboard(owner: 'pieter'), 'layout' => []];

		$with = $this->reads()->firstLoad(userId: 'pieter', opening: $opening + ['hasVariants' => true]);
		$this->assertContains(needle: '/api/dashboards/d-uuid/resolved', haystack: self::paths(reads: $with));
		$resolved = array_values(array_filter($with, static fn (array $read): bool => $read['path'] === '/api/dashboards/d-uuid/resolved'));
		$this->assertSame(expected: ['currentLanguage' => 'nl', 'isFallback' => false], actual: $resolved[0]['data']);

		$this->built = [];
		$without = $this->reads()->firstLoad(userId: 'pieter', opening: $opening);
		$this->assertNotContains(needle: '/api/dashboards/d-uuid/resolved', haystack: self::paths(reads: $without));
		$this->assertNotContains(needle: DashboardTranslationApiController::class, haystack: $this->built);
	}//end testTheResolvedVersionIsCarriedOnlyForADashboardWithVersions()

	/**
	 * The attention sources are carried when the dashboard shows an attention
	 * widget, and not for a hidden one or none.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/widgets-below-first-screen-wait-for-view/specs/widgets/spec.md#requirement-the-widgets-on-the-first-screen-render-in-the-first-pass-req-wdg-047
	 */
	public function testTheAttentionSourcesAreCarriedOnlyWithAnAttentionWidget(): void {
		$with = $this->reads()->firstLoad(
			userId: 'pieter',
			opening: ['dashboard' => self::dashboard(owner: 'pieter'), 'layout' => [['id' => 2, 'widgetId' => 'attention', 'isVisible' => 1]]]
		);
		$this->assertContains(needle: '/api/attention/sources', haystack: self::paths(reads: $with));

		$this->built = [];
		$hidden = $this->reads()->firstLoad(
			userId: 'pieter',
			opening: ['dashboard' => self::dashboard(owner: 'pieter'), 'layout' => [['id' => 2, 'widgetId' => 'attention', 'isVisible' => 0]]]
		);
		$this->assertNotContains(needle: '/api/attention/sources', haystack: self::paths(reads: $hidden));
		$this->assertNotContains(needle: AttentionController::class, haystack: $this->built);
	}//end testTheAttentionSourcesAreCarriedOnlyWithAnAttentionWidget()

	/**
	 * The Today hero loads the attention feed for its "First thing today"
	 * card, so a visible hero carries the attention sources too, and a hidden
	 * one does not.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/widgets-below-first-screen-wait-for-view/specs/widgets/spec.md#requirement-the-widgets-on-the-first-screen-render-in-the-first-pass-req-wdg-047
	 */
	public function testTheAttentionSourcesAreCarriedForTheTodayHero(): void {
		$with = $this->reads()->firstLoad(
			userId: 'pieter',
			opening: ['dashboard' => self::dashboard(owner: 'pieter'), 'layout' => [['id' => 3, 'widgetId' => 'today-first', 'isVisible' => 1]]]
		);
		$this->assertContains(needle: '/api/attention/sources', haystack: self::paths(reads: $with));

		$this->built = [];
		$hidden = $this->reads()->firstLoad(
			userId: 'pieter',
			opening: ['dashboard' => self::dashboard(owner: 'pieter'), 'layout' => [['id' => 3, 'widgetId' => 'today-first', 'isVisible' => 0]]]
		);
		$this->assertNotContains(needle: '/api/attention/sources', haystack: self::paths(reads: $hidden));
		$this->assertNotContains(needle: AttentionController::class, haystack: $this->built);
	}//end testTheAttentionSourcesAreCarriedForTheTodayHero()

	/**
	 * Each visible weather widget's reading is carried under the path the
	 * browser asks (no query), at most two; a hidden one is not.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-27-workspace-api-reads-from-initial-state/tasks.md#task-1
	 */
	public function testTheWeatherReadingsOfVisibleWeatherWidgetsAreCarried(): void {
		$layout = [
			['id' => 4, 'widgetId' => 'weather', 'isVisible' => 1],
			['id' => 5, 'widgetId' => 'weather', 'isVisible' => 0],
			['id' => 6, 'widgetId' => 'weather', 'isVisible' => 1],
			['id' => 7, 'widgetId' => 'weather', 'isVisible' => 1],
		];
		$reads = $this->reads()->firstLoad(
			userId: 'pieter',
			opening: ['dashboard' => self::dashboard(owner: 'pieter'), 'layout' => $layout]
		);

		$weather = array_values(array_filter($reads, static fn (array $read): bool => str_starts_with($read['path'], '/api/weather/')));
		$this->assertSame(expected: ['/api/weather/4', '/api/weather/6'], actual: array_column($weather, 'path'));
		$this->assertSame(expected: [], actual: $weather[0]['params']);
		$this->assertSame(expected: ['configured' => false, 'placement' => 4], actual: $weather[0]['data']);

		$this->built = [];
		$none = $this->reads()->firstLoad(
			userId: 'pieter',
			opening: ['dashboard' => self::dashboard(owner: 'pieter'), 'layout' => [['id' => 5, 'widgetId' => 'weather', 'isVisible' => 0]]]
		);
		$this->assertNotContains(needle: WeatherController::class, haystack: $this->built);
		$weatherPaths = array_filter(self::paths(reads: $none), static fn (string $path): bool => str_starts_with($path, '/api/weather/'));
		$this->assertSame(expected: [], actual: $weatherPaths);
	}//end testTheWeatherReadingsOfVisibleWeatherWidgetsAreCarried()

	/**
	 * The events of each visible agenda calendar widget on the first screen
	 * are carried under the window CnCalendarWidget asks, at most two; a
	 * hidden one, a month view and one further down are not.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/widgets-below-first-screen-wait-for-view/specs/widgets/spec.md#requirement-the-widgets-on-the-first-screen-render-in-the-first-pass-req-wdg-047
	 */
	public function testTheEventsOfFirstScreenCalendarWidgetsAreCarried(): void {
		$layout = [
			['id' => 8, 'widgetId' => 'calendar', 'isVisible' => 1, 'gridY' => 0, 'content' => ['daysAhead' => 0]],
			['id' => 9, 'widgetId' => 'calendar', 'isVisible' => 0, 'gridY' => 0, 'content' => []],
			['id' => 10, 'widgetId' => 'calendar', 'isVisible' => 1, 'gridY' => 2, 'content' => ['viewMode' => 'month']],
			['id' => 11, 'widgetId' => 'calendar', 'isVisible' => 1, 'gridY' => 30, 'content' => []],
			['id' => 12, 'widgetId' => 'calendar', 'isVisible' => 1, 'gridY' => 4, 'content' => '{"daysAhead":"7"}'],
			['id' => 13, 'widgetId' => 'calendar', 'isVisible' => 1, 'gridY' => 5, 'content' => (object)[]],
		];
		$reads = $this->reads()->firstLoad(
			userId: 'pieter',
			opening: ['dashboard' => self::dashboard(owner: 'pieter'), 'layout' => $layout]
		);

		$calendar = array_values(array_filter($reads, static fn (array $read): bool => str_starts_with($read['path'], '/api/widgets/calendar/')));
		$this->assertSame(
			expected: ['/api/widgets/calendar/8/events', '/api/widgets/calendar/12/events'],
			actual: array_column($calendar, 'path')
		);

		$today = (new DateTimeImmutable(timezone: new DateTimeZone(timezone: 'Europe/Amsterdam')))->setTime(hour: 0, minute: 0);
		$this->assertSame(expected: CalendarBootWindows::calendarWindow(today: $today, daysAhead: 0), actual: $calendar[0]['params']);
		$this->assertSame(expected: CalendarBootWindows::calendarWindow(today: $today, daysAhead: 7), actual: $calendar[1]['params']);
		$this->assertSame(expected: 8, actual: $calendar[0]['data']['placement']);
		$this->assertSame(expected: $calendar[0]['params']['from'], actual: $calendar[0]['data']['from']);

		$this->built = [];
		$this->reads()->firstLoad(
			userId: 'pieter',
			opening: ['dashboard' => self::dashboard(owner: 'pieter'), 'layout' => [['id' => 9, 'widgetId' => 'calendar', 'isVisible' => 0]]]
		);
		$this->assertNotContains(needle: WidgetApiController::class, haystack: $this->built);
		$this->assertNotContains(needle: IConfig::class, haystack: $this->built);
	}//end testTheEventsOfFirstScreenCalendarWidgetsAreCarried()

	/**
	 * The window is what `Date.toISOString()` writes for local midnight and
	 * the last millisecond of the last day: Amsterdam in winter is UTC+1.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/widgets-below-first-screen-wait-for-view/specs/widgets/spec.md#requirement-the-widgets-on-the-first-screen-render-in-the-first-pass-req-wdg-047
	 */
	public function testTheCalendarWindowIsWrittenAsTheBrowserWritesIt(): void {
		$amsterdam = new DateTimeImmutable('2026-12-19 00:00:00', new DateTimeZone(timezone: 'Europe/Amsterdam'));
		$this->assertSame(
			expected: ['from' => '2026-12-18T23:00:00.000Z', 'to' => '2026-12-19T22:59:59.999Z'],
			actual: CalendarBootWindows::calendarWindow(today: $amsterdam, daysAhead: 0)
		);
		$utc = new DateTimeImmutable('2026-12-19 00:00:00', new DateTimeZone(timezone: 'UTC'));
		$this->assertSame(
			expected: ['from' => '2026-12-19T00:00:00.000Z', 'to' => '2026-12-26T23:59:59.999Z'],
			actual: CalendarBootWindows::calendarWindow(today: $utc, daysAhead: 7)
		);
	}//end testTheCalendarWindowIsWrittenAsTheBrowserWritesIt()

	/**
	 * A start board with language versions and a visible attention widget,
	 * as the kvk boards: the page carries all three reads, the read state,
	 * the resolved version and the attention sources, so the browser sends
	 * none of them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/workspace-api-reads/spec.md#requirement-the-workspace-carries-its-read-state-resolved-version-and-attention-sources
	 */
	public function testAKvkStartBoardCarriesAllThreeReads(): void {
		$reads = $this->reads()->firstLoad(
			userId: 'pieter',
			opening: [
				'dashboard'   => self::dashboard(owner: 'pieter'),
				'layout'      => [['id' => 2, 'widgetId' => 'attention', 'isVisible' => 1]],
				'hasVariants' => true,
			]
		);

		$paths = self::paths(reads: $reads);
		foreach (['/api/announcements/read-state', '/api/dashboards/d-uuid/resolved', '/api/attention/sources'] as $path) {
			$this->assertContains(needle: $path, haystack: $paths);
		}
	}//end testAKvkStartBoardCarriesAllThreeReads()

	/**
	 * Every workspace carries the announcements' read state.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/widgets-below-first-screen-wait-for-view/specs/widgets/spec.md#requirement-the-widgets-on-the-first-screen-render-in-the-first-pass-req-wdg-047
	 */
	public function testTheReadStateIsCarried(): void {
		$reads = $this->reads()->firstLoad(userId: 'pieter', opening: ['layout' => []]);

		$this->assertSame(
			expected: ['/api/announcements', '/api/preferences/dismissed-notices', '/api/announcements/read-state'],
			actual: self::paths(reads: $reads)
		);
		$this->assertSame(expected: ['confirmed' => [], 'receipts' => []], actual: $reads[2]['data']);
	}//end testTheReadStateIsCarried()
}//end class
