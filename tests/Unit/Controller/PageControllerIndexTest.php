<?php

/**
 * PageControllerIndexTest
 *
 * Unit tests for PageController::index(), the workspace page: the initial
 * state it hands the frontend for a signed-in user and for a guest, which
 * dashboard becomes active (deep link or the resolver), how the visible
 * dashboards are split, and which optional apps are reported enabled.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Controller
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\AnnouncementController;
use OCA\LaunchPad\Controller\AnnouncementReadController;
use OCA\LaunchPad\Controller\DashboardApiServices;
use OCA\LaunchPad\Controller\DashboardPayloads;
use OCA\LaunchPad\Controller\PageController;
use OCA\LaunchPad\Controller\PageDashboards;
use OCA\LaunchPad\Controller\PageSettingsSources;
use OCA\LaunchPad\Controller\PageSources;
use OCA\LaunchPad\Controller\PreferencesController;
use OCA\LaunchPad\Controller\RequestActor;
use OCA\LaunchPad\Controller\WorkspaceApiReads;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Service\ActionAuthService;
use OCA\LaunchPad\Service\AdminSettingsService;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\AnalyticsService;
use OCA\LaunchPad\Service\CustomCssService;
use OCA\LaunchPad\Service\DashboardService;
use OCA\LaunchPad\Service\DashboardTreeService;
use OCA\LaunchPad\Service\PageFooter;
use OCA\LaunchPad\Service\PublicStartPage;
use OCA\LaunchPad\Service\RoleFeaturePermissionService;
use OCA\LaunchPad\Service\SearchShortcutService;
use OCA\LaunchPad\Service\SharingLimits;
use OCA\LaunchPad\Service\WidgetService;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IConfig;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

#[UsesClass(\OCA\LaunchPad\Service\FirstPaintReadingOrder::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintBanner::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\LaunchPad\Controller\WorkspaceLayout::class)]
#[CoversClass(\OCA\LaunchPad\Controller\PageController::class)]
#[UsesClass(\OCA\LaunchPad\Controller\AllowedWidgetFilter::class)]
#[UsesClass(\OCA\LaunchPad\Controller\PageSettingsSources::class)]
#[UsesClass(\OCA\LaunchPad\Controller\PageSources::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
#[UsesClass(\OCA\LaunchPad\Service\InitialStateBuilder::class)]
#[UsesClass(\OCA\LaunchPad\Support\FleetAppId::class)]
#[UsesClass(\OCA\LaunchPad\Controller\DashboardApiServices::class)]
#[UsesClass(\OCA\LaunchPad\Controller\DashboardApiWidgets::class)]
#[UsesClass(\OCA\LaunchPad\Controller\DashboardPayloads::class)]
#[UsesClass(\OCA\LaunchPad\Controller\FirstPaintPage::class)]
#[UsesClass(\OCA\LaunchPad\Controller\MoreMenuFirstLoad::class)]
#[UsesClass(\OCA\LaunchPad\Controller\PageDashboards::class)]
#[UsesClass(\OCA\LaunchPad\Controller\RequestActor::class)]
#[UsesClass(\OCA\LaunchPad\Controller\ShellBootReads::class)]
#[UsesClass(\OCA\LaunchPad\Controller\VisibleDashboards::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintAnnouncement::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintFill::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintGridEngine::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintLayout::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintLook::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintNotices::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintProse::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintShell::class)]
#[UsesClass(\OCA\LaunchPad\Service\StartPageReaderTexts::class)]
#[UsesClass(\OCA\LaunchPad\Service\StartPageWidgetSeeds::class)]
#[UsesClass(\OCA\LaunchPad\Support\WidgetTexts::class)]
#[UsesClass(\OCA\LaunchPad\Controller\WorkspaceApiReads::class)]
#[UsesClass(\OCA\LaunchPad\Service\UnavailableNcWidgets::class)]
#[UsesClass(\OCA\LaunchPad\Controller\CarriedApiRead::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintPhoneNotice::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintRowShare::class)]
#[UsesClass(\OCA\LaunchPad\Service\VariantLanguages::class)]
#[UsesClass(\OCA\LaunchPad\Controller\ViewerApps::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintContentRules::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintHeader::class)]
#[UsesClass(\OCA\LaunchPad\Controller\WorkspaceInitialState::class)]
#[UsesClass(\OCA\LaunchPad\Controller\PageInputs::class)]
#[UsesClass(\OCA\LaunchPad\Controller\ActiveDashboardResolver::class)]
#[UsesClass(\OCA\LaunchPad\Controller\DeepLinkRequest::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintReadingOrder::class)]
class PageControllerIndexTest extends TestCase {
	/** @var array<string, mixed> The request's parameters. */
	private array $params = [];

	/**
	 * The initial state the page provided, by key.
	 *
	 * @var array<string, mixed>
	 */
	private array $state = [];

	/**
	 * Timezone preference per user.
	 *
	 * @var array<string, string>
	 */
	private array $timezones = [];

	/**
	 * Dashboard service double.
	 *
	 * @var DashboardService&MockObject
	 */
	private $dashboards;

	/**
	 * Widget service double.
	 *
	 * @var WidgetService&MockObject
	 */
	private $widgets;

	/**
	 * Template service double.
	 *
	 * @var AdminTemplateService&MockObject
	 */
	private $templates;

	/**
	 * Role permission double.
	 *
	 * @var RoleFeaturePermissionService&MockObject
	 */
	private $permissions;

	/**
	 * Dashboard tree double.
	 *
	 * @var DashboardTreeService&MockObject
	 */
	private $tree;

	/**
	 * Admin settings double.
	 *
	 * @var AdminSettingsService&MockObject
	 */
	private $adminSettings;

	/**
	 * App manager double.
	 *
	 * @var IAppManager&MockObject
	 */
	private $appManager;

	/**
	 * Config double.
	 *
	 * @var IConfig&MockObject
	 */
	private $config;

	/**
	 * Logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private $logger;

	/**
	 * Session double.
	 *
	 * @var IUserSession&MockObject
	 */
	private $session;

	/**
	 * Build the doubles with a capturing initial state.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->dashboards    = $this->createMock(DashboardService::class);
		$this->widgets       = $this->createMock(WidgetService::class);
		$this->templates     = $this->createMock(AdminTemplateService::class);
		$this->permissions   = $this->createMock(RoleFeaturePermissionService::class);
		$this->tree          = $this->createMock(DashboardTreeService::class);
		$this->adminSettings = $this->createMock(AdminSettingsService::class);
		$this->appManager    = $this->createMock(IAppManager::class);
		$this->config        = $this->createMock(IConfig::class);
		$this->logger        = $this->createMock(LoggerInterface::class);
		$this->session       = $this->createMock(IUserSession::class);

		$this->widgets->method('getWidgetCatalogue')->willReturn([['id' => 'notes'], ['id' => 'calendar']]);
		$this->config->method('getUserValue')->willReturnCallback(
			callback: fn (string $userId, string $app, string $key, mixed $default): mixed => match ([$app, $key]) {
				['core', 'timezone'] => ($this->timezones[$userId] ?? $default),
				default => $default,
			}
		);
		$this->templates->method('resolvePrimaryGroupDisplayName')->willReturnCallback(
			callback: static fn (string $groupId): string => 'Group '.$groupId
		);
	}//end setUp()

	/**
	 * The controller over the doubles, with the asset loading left out.
	 *
	 * @param DashboardPayloads|null $payloads The first-load builder, if the page has one.
	 * @param SharingLimits|null     $sharing  The sharing policy, if the page has one.
	 * @param PageFooter|null        $footer    The footer source, if the page has one.
	 * @param AnalyticsService|null  $analytics The view analytics setting, if the page has one.
	 *
	 * @return PageController
	 */
	private function controller(
		?DashboardPayloads $payloads=null,
		?SharingLimits $sharing=null,
		?PageFooter $footer=null,
		?AnalyticsService $analytics=null
	): PageController {
		$initialState = $this->createMock(IInitialState::class);
		$initialState->method('provideInitialState')->willReturnCallback(
			callback: function (string $key, mixed $value): void {
				$this->state[$key] = json_decode((string) json_encode($value), true);
			}
		);
		$css = $this->createMock(CustomCssService::class);
		$css->method('getGlobalCss')->willReturn('.x{}');

		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			fn (string $key, mixed $default=null): mixed => ($this->params[$key] ?? $default)
		);

		return new class(
			request: $request,
			sources: new PageSources(
				initialState: $initialState,
				widgetService: $this->widgets,
				dashboards: new PageDashboards(dashboardService: $this->dashboards, payloads: $payloads, sharing: $sharing, footer: $footer),
				adminTemplateService: $this->templates
			),
			userSession: $this->session,
			settings: new PageSettingsSources(
				roleFeaturePerm: $this->permissions,
				treeService: $this->tree,
				logger: $this->logger,
				adminSettingsService: $this->adminSettings,
				publicStartPage: $this->createMock(PublicStartPage::class),
				urlGenerator: $this->createMock(IURLGenerator::class),
				searchShortcuts: $this->createMock(SearchShortcutService::class),
				customCss: $css,
				appManager: $this->appManager,
				config: $this->config,
				analytics: $analytics
			)
		) extends PageController {
			/**
			 * The scripts the page asked for.
			 *
			 * @var list<string>
			 */
			public array $scripts = [];

			/**
			 * Asset loading needs a running Nextcloud, so the script is only recorded.
			 *
			 * @param string $script The script.
			 *
			 * @return void
			 */
			protected function addAssets(string $script): void {
				$this->scripts[] = $script;
			}
		};
	}//end controller()

	/**
	 * Sign in as the given user.
	 *
	 * @param string $uid The user id.
	 *
	 * @return void
	 */
	private function signIn(string $uid): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->session->method('getUser')->willReturn($user);
	}//end signIn()

	/**
	 * A dashboard with an id, uuid and name.
	 *
	 * @param int    $id   The id.
	 * @param string $uuid The uuid.
	 * @param string $name The name.
	 *
	 * @return Dashboard
	 */
	private static function dashboard(int $id, string $uuid, string $name): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setId($id);
		$dashboard->setUuid($uuid);
		$dashboard->setName($name);
		return $dashboard;
	}//end dashboard()

	/**
	 * A guest gets the full catalogue, the default group and no dashboards, without any user lookup.
	 *
	 * @return void
	 */
	public function testAGuestGetsTheDefaultPage(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->adminSettings->method('getSettings')->willReturn([]);
		$this->dashboards->expects($this->never())->method('isAdmin');
		$this->dashboards->expects($this->never())->method('getVisibleToUser');
		$this->permissions->expects($this->never())->method('getAllowedWidgetIds');

		$controller = $this->controller();
		$response   = $controller->index();

		$this->assertSame(expected: ['launchpad-main'], actual: $controller->scripts);
		$this->assertSame(expected: 'index', actual: $response->getTemplateName());
		$this->assertSame(expected: TemplateResponse::RENDER_AS_USER, actual: $response->getRenderAs());
		$this->assertSame(expected: [['id' => 'notes'], ['id' => 'calendar']], actual: $this->state['widgets']);
		$this->assertSame(expected: Dashboard::DEFAULT_GROUP_ID, actual: $this->state['primaryGroup']);
		$this->assertSame(expected: 'Group '.Dashboard::DEFAULT_GROUP_ID, actual: $this->state['primaryGroupName']);
		$this->assertFalse(condition: $this->state['isAdmin']);
		$this->assertSame(expected: '', actual: $this->state['activeDashboardId']);
		$this->assertSame(expected: Dashboard::SOURCE_GROUP, actual: $this->state['dashboardSource']);
		$this->assertArrayNotHasKey(key: 'layout', array: $this->state);
		$this->assertNull(actual: $this->state['allowedWidgets']);
		$this->assertSame(expected: '', actual: $this->state['userTimezone']);
		$this->assertSame(
			expected: [
				'openregister'            => false,
				'integration_openproject' => false,
				'dossiq'                  => false,
				'integriq'                => false,
				'activity'                => false,
				'spreed'                  => false,
				'financeq'                => false,
				'hermiq'                  => false,
			],
			actual: $this->state['integrationApps']
		);
		$this->assertSame(expected: AdminSettingsService::DEFAULT_QUICKSEARCH_FALLBACK_TARGET, actual: $this->state['quicksearchFallbackTarget']);
	}//end testAGuestGetsTheDefaultPage()

	/**
	 * The page carries whether view analytics is on, so it sends no view-event
	 * while the administrator switched it off; without the service it stays on.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard-view-analytics/spec.md
	 */
	public function testThePageCarriesWhetherViewAnalyticsIsOn(): void {
		$this->signIn(uid: 'pieter');
		$analytics = $this->createMock(AnalyticsService::class);
		$analytics->method('isGloballyEnabled')->willReturn(false);

		$this->controller(analytics: $analytics)->index();
		$this->assertFalse(condition: $this->state['analyticsEnabled']);

		$this->controller()->index();
		$this->assertTrue(condition: $this->state['analyticsEnabled']);
	}//end testThePageCarriesWhetherViewAnalyticsIsOn()

	/**
	 * A signed-in user gets their group, their allowed widgets, the active dashboard's permitted layout and both dashboard lists.
	 *
	 * @return void
	 */
	public function testASignedInUserGetsTheirWorkspace(): void {
		$this->signIn(uid: 'pieter');
		$this->adminSettings->method('getSettings')->willReturn(['quicksearchFallbackTarget' => 'unified-search', 'filterTelemetryEnabled' => true]);
		$this->permissions->method('getAllowedWidgetIds')->with('pieter')->willReturn(['notes']);
		$this->templates->method('resolvePrimaryGroup')->with('pieter')->willReturn('medewerkers');
		$this->dashboards->method('isAdmin')->with('pieter')->willReturn(true);

		$active = self::dashboard(id: 7, uuid: 'uuid-7', name: 'Mijn werkdag');
		$this->dashboards->expects($this->once())->method('resolveActiveDashboard')->with('pieter', 'medewerkers')
			->willReturn(['dashboard' => $active, 'source' => Dashboard::SOURCE_USER]);
		$this->dashboards->method('getVisibleToUser')->willReturn([
			['dashboard' => $active, 'source' => Dashboard::SOURCE_USER],
			['dashboard' => self::dashboard(id: 8, uuid: 'uuid-8', name: 'Team'), 'source' => Dashboard::SOURCE_GROUP],
		]);

		$placement = new WidgetPlacement();
		$placement->setId(31);
		$placement->setWidgetId('notes');
		$hidden = new WidgetPlacement();
		$hidden->setId(32);
		$hidden->setWidgetId('calendar');
		$this->widgets->method('getDashboardPlacements')->with(7)->willReturn([$placement, $hidden]);
		$this->permissions->method('hideUnpermittedPlacements')->willReturnCallback(
			callback: static fn (array $placements, string $userId): array => array_values(
				array_filter($placements, static fn (array $row): bool => $row['widgetId'] === 'notes')
			)
		);
		$this->tree->method('computePath')->with('uuid-7')->willReturn('mijn-werkdag');
		$this->timezones['pieter'] = 'Europe/Amsterdam';

		$this->controller()->index();

		$this->assertSame(expected: [['id' => 'notes']], actual: $this->state['widgets']);
		$this->assertSame(expected: ['notes'], actual: $this->state['allowedWidgets']);
		$this->assertSame(expected: 'medewerkers', actual: $this->state['primaryGroup']);
		$this->assertSame(expected: 'Group medewerkers', actual: $this->state['primaryGroupName']);
		$this->assertTrue(condition: $this->state['isAdmin']);
		$this->assertSame(expected: 'uuid-7', actual: $this->state['activeDashboardId']);
		$this->assertSame(expected: Dashboard::SOURCE_USER, actual: $this->state['dashboardSource']);
		$this->assertArrayNotHasKey(key: 'layout', array: $this->state);
		$this->assertSame(expected: 'mijn-werkdag', actual: $this->state['deepLinkPath']);
		$this->assertSame(expected: [['id' => 'uuid-7', 'name' => 'Mijn werkdag', 'icon' => '']], actual: $this->state['userDashboards']);
		$this->assertSame(
			expected: [['id' => 'uuid-8', 'name' => 'Team', 'icon' => '', 'source' => Dashboard::SOURCE_GROUP]],
			actual: $this->state['groupDashboards']
		);
		$this->assertSame(expected: 'unified-search', actual: $this->state['quicksearchFallbackTarget']);
		$this->assertTrue(condition: $this->state['filterTelemetryEnabled']);
		$this->assertSame(expected: 'Europe/Amsterdam', actual: $this->state['userTimezone']);
		$this->assertSame(expected: '.x{}', actual: $this->state['customCss']);
	}//end testASignedInUserGetsTheirWorkspace()

	/**
	 * The visible list is read once and handed to the resolver when the
	 * opened dashboard is in it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function testTheVisibleListIsReadOnceWhenItHoldsTheOpenedDashboard(): void {
		$this->signIn(uid: 'pieter');
		$this->adminSettings->method('getSettings')->willReturn([]);
		$opened = self::dashboard(id: 7, uuid: 'uuid-7', name: 'Mijn werkdag');
		$visible = [['dashboard' => $opened, 'source' => Dashboard::SOURCE_USER]];
		$this->dashboards->expects($this->once())->method('getVisibleToUser')->with('pieter')->willReturn($visible);
		$this->dashboards->expects($this->once())->method('resolveActiveDashboard')
			->with('pieter', $this->anything(), $visible)
			->willReturn(['dashboard' => $opened, 'source' => Dashboard::SOURCE_USER]);

		$this->controller()->index();

		$this->assertSame(expected: 'uuid-7', actual: $this->state['activeDashboardId']);
	}//end testTheVisibleListIsReadOnceWhenItHoldsTheOpenedDashboard()

	/**
	 * A dashboard the resolver created (a first-time user's new dashboard,
	 * REQ-DASH-018) is not in the list read before it, so the list is read
	 * again and the switcher holds the copy.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function testTheVisibleListIsReadAgainAfterTheResolverMadeACopy(): void {
		$this->signIn(uid: 'pieter');
		$this->adminSettings->method('getSettings')->willReturn([]);
		$copy = self::dashboard(id: 12, uuid: 'uuid-copy', name: 'Mijn kopie');
		$this->dashboards->expects($this->exactly(count: 2))->method('getVisibleToUser')->willReturnOnConsecutiveCalls(
			[],
			[['dashboard' => $copy, 'source' => Dashboard::SOURCE_USER]]
		);
		$this->dashboards->method('resolveActiveDashboard')->willReturn(['dashboard' => $copy, 'source' => Dashboard::SOURCE_USER]);

		$this->controller()->index();

		$this->assertSame(expected: [['id' => 'uuid-copy', 'name' => 'Mijn kopie', 'icon' => '']], actual: $this->state['userDashboards']);
	}//end testTheVisibleListIsReadAgainAfterTheResolverMadeACopy()

	/**
	 * Without the first-load builder the page carries no first load, so the
	 * store asks the API as before.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-dashboard-first-load-from-initial-state/tasks.md#task-4
	 */
	public function testWithoutTheBuilderThereIsNoFirstLoad(): void {
		$this->signIn(uid: 'pieter');
		$this->adminSettings->method('getSettings')->willReturn([]);

		$this->controller()->index();

		$this->assertArrayNotHasKey(key: 'dashboardFirstLoad', array: $this->state);
	}//end testWithoutTheBuilderThereIsNoFirstLoad()

	/**
	 * The page carries the visible list and the active dashboard the store
	 * would fetch first, built as the API builds them.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-dashboard-first-load-from-initial-state/tasks.md#task-4
	 */
	public function testTheWorkspaceCarriesTheFirstDashboardLoad(): void {
		$this->signIn(uid: 'pieter');
		$this->adminSettings->method('getSettings')->willReturn([]);
		$active = self::dashboard(id: 7, uuid: 'uuid-7', name: 'Mijn werkdag');
		$this->dashboards->method('resolveActiveDashboard')
			->willReturn(['dashboard' => $active, 'source' => Dashboard::SOURCE_USER]);
		$this->dashboards->method('getVisibleToUser')->willReturn([
			['dashboard' => $active, 'source' => Dashboard::SOURCE_USER],
		]);
		$this->dashboards->method('getEffectiveDashboard')->with('pieter')->willReturn([
			'dashboard' => $active,
			'placements' => [],
			'permissionLevel' => Dashboard::PERMISSION_FULL,
		]);
		$payloads = new DashboardPayloads(
			services: new DashboardApiServices(dashboardService: $this->dashboards),
			actor: new RequestActor(
				userSession: $this->session,
				actionAuth: $this->createMock(ActionAuthService::class)
			)
		);

		$this->controller(payloads: $payloads)->index();

		$firstLoad = $this->state['dashboardFirstLoad'];
		$this->assertSame(expected: ['uuid-7'], actual: array_column($firstLoad['visible'], 'uuid'));
		$this->assertSame(expected: Dashboard::SOURCE_USER, actual: $firstLoad['visible'][0]['source']);
		$this->assertSame(expected: 'uuid-7', actual: $firstLoad['active']['dashboard']['uuid']);
		$this->assertSame(expected: Dashboard::PERMISSION_FULL, actual: $firstLoad['active']['permissionLevel']);
	}//end testTheWorkspaceCarriesTheFirstDashboardLoad()

	/**
	 * The first-paint shell draws what the mounted page draws first: the
	 * first-load envelope's placements when it is the opened dashboard, the
	 * opened dashboard's `layout` state otherwise (a deep link), and no shell
	 * for a guest without a dashboard (first-paint-skeleton task 3, REQ-FPS-006).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/tasks.md#task-3
	 */
	public function testTheShellDrawsWhatThePageDrawsFirst(): void {
		$this->signIn(uid: 'pieter');
		$this->adminSettings->method('getSettings')->willReturn([]);
		$owned = self::dashboard(id: 7, uuid: 'uuid-7', name: 'Mijn werkdag');
		$group = self::dashboard(id: 8, uuid: 'uuid-8', name: 'Team');
		$this->dashboards->method('getVisibleToUser')->willReturn([
			['dashboard' => $owned, 'source' => Dashboard::SOURCE_USER],
			['dashboard' => $group, 'source' => Dashboard::SOURCE_GROUP],
		]);
		$envelope = [];
		foreach ([41 => 'notes', 42 => 'calendar'] as $id => $type) {
			$row = new WidgetPlacement();
			$row->setId($id);
			$row->setWidgetId($type);
			$row->setGridWidth(6);
			$row->setGridHeight(2);
			$envelope[] = $row;
		}

		$this->dashboards->method('getEffectiveDashboard')->with('pieter')->willReturn([
			'dashboard'       => $owned,
			'placements'      => $envelope,
			'permissionLevel' => Dashboard::PERMISSION_FULL,
		]);
		$payloads = new DashboardPayloads(
			services: new DashboardApiServices(dashboardService: $this->dashboards),
			actor: new RequestActor(
				userSession: $this->session,
				actionAuth: $this->createMock(ActionAuthService::class)
			)
		);

		$this->dashboards->method('resolveActiveDashboard')->willReturnOnConsecutiveCalls(
			['dashboard' => $owned, 'source' => Dashboard::SOURCE_USER],
			['dashboard' => $group, 'source' => Dashboard::SOURCE_GROUP]
		);
		$opened = new WidgetPlacement();
		$opened->setId(51);
		$opened->setWidgetId('notes');
		$this->widgets->method('getDashboardPlacements')->willReturnMap([[7, []], [8, [$opened]]]);
		$this->permissions->method('hideUnpermittedPlacements')->willReturnArgument(0);

		$firstPaint = $this->controller(payloads: $payloads)->index()->getParams()['firstPaint'];
		$this->assertSame(expected: ['41', '42'], actual: array_column($firstPaint['frames'], 'id'));
		$this->assertSame(expected: 'Mijn werkdag', actual: $firstPaint['header']['name']);

		// Another dashboard opens than the envelope holds: its own placements.
		$deep = $this->controller(payloads: $payloads)->index()->getParams()['firstPaint'];
		$this->assertSame(expected: ['51'], actual: array_column($deep['frames'], 'id'));
		$this->assertSame(expected: Dashboard::SOURCE_GROUP, actual: $deep['source']);
	}//end testTheShellDrawsWhatThePageDrawsFirst()

	/**
	 * The shell's frames equal the first-load placements when the opened
	 * dashboard is the first-load envelope's, for an owned and for a group
	 * dashboard, and building the shell reads nothing the page did not read
	 * already: one placement read and one effective-dashboard read per page
	 * (first-paint-skeleton task 3, REQ-FPS-001).
	 *
	 * @param string $source The opened dashboard's source.
	 * @param string $name   Its name.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/tasks.md#task-3
	 */
	#[DataProvider('openedDashboards')]
	public function testTheShellFramesAreTheFirstLoadPlacementsAndCostNoExtraReads(string $source, string $name): void {
		$this->signIn(uid: 'pieter');
		$this->adminSettings->method('getSettings')->willReturn([]);
		$opened = self::dashboard(id: 9, uuid: 'uuid-9', name: $name);
		$this->dashboards->method('getVisibleToUser')->willReturn([['dashboard' => $opened, 'source' => $source]]);
		$rows = [];
		foreach ([61 => 'notes', 62 => 'calendar', 63 => 'notes'] as $id => $type) {
			$row = new WidgetPlacement();
			$row->setId($id);
			$row->setDashboardId(9);
			$row->setWidgetId($type);
			$row->setGridY($id - 61);
			$row->setGridWidth(6);
			$row->setGridHeight(2);
			$rows[] = $row;
		}

		$this->dashboards->expects($this->once())->method('getEffectiveDashboard')->with('pieter')->willReturn(
			[
				'dashboard'       => $opened,
				'placements'      => $rows,
				'permissionLevel' => Dashboard::PERMISSION_FULL,
			]
		);
		$this->dashboards->expects($this->once())->method('resolveActiveDashboard')->willReturn(['dashboard' => $opened, 'source' => $source]);
		$this->widgets->expects($this->once())->method('getDashboardPlacements')->with(9)->willReturn($rows);
		$this->permissions->method('hideUnpermittedPlacements')->willReturnArgument(0);
		$payloads = new DashboardPayloads(
			services: new DashboardApiServices(dashboardService: $this->dashboards),
			actor: new RequestActor(
				userSession: $this->session,
				actionAuth: $this->createMock(ActionAuthService::class)
			)
		);

		$firstPaint = $this->controller(payloads: $payloads)->index()->getParams()['firstPaint'];

		$firstLoadIds = array_map('strval', array_column($this->state['dashboardFirstLoad']['active']['placements'], 'id'));
		$this->assertSame(expected: ['61', '62', '63'], actual: $firstLoadIds, message: $source);
		$this->assertSame(expected: $firstLoadIds, actual: array_column($firstPaint['frames'], 'id'), message: $source);
		$this->assertSame(expected: $name, actual: $firstPaint['header']['name'], message: $source);
		$this->assertSame(expected: $source, actual: $firstPaint['source'], message: $source);
	}//end testTheShellFramesAreTheFirstLoadPlacementsAndCostNoExtraReads()

	/**
	 * An owned and a group dashboard, each opened through the first-load envelope.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function openedDashboards(): array {
		return [
			'owned' => [Dashboard::SOURCE_USER, 'Mijn werkdag'],
			'group' => [Dashboard::SOURCE_GROUP, 'Team'],
		];
	}//end openedDashboards()

	/**
	 * A guest has no dashboard, so the page prints no shell (REQ-FPS-006).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/tasks.md#task-3
	 */
	public function testNoShellWithoutADashboard(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->adminSettings->method('getSettings')->willReturn([]);

		$this->assertNull(actual: $this->controller()->index()->getParams()['firstPaint']);
	}//end testNoShellWithoutADashboard()

	/**
	 * REQ-SHARE-015: the page says whether the viewer may share and whether
	 * public links are on; without the policy it offers both.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-sharing-policy-board-sync/specs/dashboard-sharing/spec.md#requirement-administrators-can-stop-sharing-and-limit-public-links-req-share-015
	 */
	public function testTheWorkspaceCarriesTheSharingPolicy(): void {
		$this->signIn(uid: 'pieter');
		$this->adminSettings->method('getSettings')->willReturn([]);

		$this->controller()->index();
		$this->assertSame(
			expected: ['mayShare' => true, 'publicLinksAllowed' => true, 'screenLinksAllowed' => true],
			actual: $this->state['sharingPolicy']
		);

		$sharing = $this->createMock(SharingLimits::class);
		$sharing->method('mayShare')->with('pieter')->willReturn(false);
		$sharing->method('publicLinksAllowed')->willReturn(false);
		// REQ-KIOSK-007: the screen link switch rides along.
		$sharing->method('screenLinksAllowed')->willReturn(false);
		$this->controller(sharing: $sharing)->index();
		$this->assertSame(
			expected: ['mayShare' => false, 'publicLinksAllowed' => false, 'screenLinksAllowed' => false],
			actual: $this->state['sharingPolicy']
		);
	}//end testTheWorkspaceCarriesTheSharingPolicy()

	/**
	 * REQ-FTR-004 / REQ-FTR-007: the page carries the footer of the active
	 * dashboard and the viewer's language; without the resolver, no footer.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/footer-customization/spec.md
	 */
	public function testTheWorkspaceCarriesTheFooterAndTheViewersLanguage(): void {
		$this->signIn(uid: 'pieter');
		$this->adminSettings->method('getSettings')->willReturn([]);

		$this->controller()->index();
		$this->assertNull(actual: $this->state['effectiveFooter']);
		$this->assertSame(expected: 'en', actual: $this->state['viewerLocale']);

		$footer = $this->createMock(PageFooter::class);
		$footer->method('footerFor')->willReturn(['mode' => 'global', 'html' => '<p>F</p>']);
		$footer->method('viewerLocale')->with('pieter')->willReturn('nl');
		$this->controller(footer: $footer)->index();
		$this->assertSame(expected: ['mode' => 'global', 'html' => '<p>F</p>'], actual: $this->state['effectiveFooter']);
		$this->assertSame(expected: 'nl', actual: $this->state['viewerLocale']);
	}//end testTheWorkspaceCarriesTheFooterAndTheViewersLanguage()

	/**
	 * The legacy widget bridge switches the catalogue to every available widget.
	 *
	 * @return void
	 */
	public function testTheLegacyBridgeUsesTheAvailableWidgets(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->adminSettings->method('getSettings')->willReturn(['legacyWidgetBridgeEnabled' => true]);
		$this->widgets->method('getAvailableWidgets')->willReturn([['id' => 'bridged']]);

		$this->controller()->index();

		$this->assertSame(expected: [['id' => 'bridged']], actual: $this->state['widgets']);
	}//end testTheLegacyBridgeUsesTheAvailableWidgets()

	/**
	 * The workspace carries its first API reads; an app page (Marketplace,
	 * Reports, Flows) draws no shell and mounts no dashboard, so it reads
	 * none of them while it renders.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-27-workspace-api-reads-from-initial-state/tasks.md#task-2
	 */
	public function testAnAppPageCarriesNoWorkspaceApiReads(): void {
		$this->signIn(uid: 'pieter');
		$this->adminSettings->method('getSettings')->willReturn([]);
		$announcements = $this->createMock(AnnouncementController::class);
		$announcements->expects($this->once())->method('index')->willReturn(new JSONResponse(['announcements' => []]));
		$preferences = $this->createMock(PreferencesController::class);
		$preferences->method('getPreference')->willReturn(new JSONResponse(['value' => '[]']));
		$readState = $this->createMock(AnnouncementReadController::class);
		$readState->method('state')->willReturn(new JSONResponse(['confirmed' => [], 'receipts' => []]));
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => [
				AnnouncementController::class     => $announcements,
				PreferencesController::class      => $preferences,
				AnnouncementReadController::class => $readState,
			][$id]
		);
		$payloads = new DashboardPayloads(
			services: new DashboardApiServices(dashboardService: $this->dashboards),
			apiReads: new WorkspaceApiReads(container: $container, logger: new NullLogger())
		);

		$this->params = ['deepLink' => 'store'];
		$this->controller(payloads: $payloads)->deepLink(deepLink: 'store');
		$this->assertArrayNotHasKey(key: 'workspaceApiReads', array: $this->state);

		$this->params = [];
		$this->controller(payloads: $payloads)->index();
		$this->assertSame(
			expected: ['/api/announcements', '/api/preferences/dismissed-notices', '/api/announcements/read-state'],
			actual: array_column($this->state['workspaceApiReads'], 'path')
		);
	}//end testAnAppPageCarriesNoWorkspaceApiReads()

	/**
	 * A deep link the user can read becomes the active dashboard, and the resolver is not asked.
	 *
	 * @return void
	 */
	public function testAReadableDeepLinkWins(): void {
		$this->signIn(uid: 'pieter');
		$this->adminSettings->method('getSettings')->willReturn([]);
		$this->templates->method('resolvePrimaryGroup')->willReturn('medewerkers');
		$linked = self::dashboard(id: 9, uuid: 'uuid-9', name: 'Projecten');
		$this->tree->method('resolvePath')->with('team/projecten')->willReturn($linked);
		$this->dashboards->method('getDashboardForUser')->with(9, 'pieter')->willReturn(['dashboard' => $linked, 'source' => Dashboard::SOURCE_GROUP]);
		$this->dashboards->expects($this->never())->method('resolveActiveDashboard');
		$this->widgets->method('getDashboardPlacements')->willReturn([]);
		$this->permissions->method('hideUnpermittedPlacements')->willReturnArgument(0);
		$this->tree->method('computePath')->willReturn('team/projecten');

		$this->controller()->deepLink(deepLink: 'team/projecten');

		$this->assertSame(expected: 'uuid-9', actual: $this->state['activeDashboardId']);
		$this->assertSame(expected: 'team/projecten', actual: $this->state['deepLinkPath']);
	}//end testAReadableDeepLinkWins()

	/**
	 * A page opened on a dashboard's address carries that dashboard in its
	 * first load, so the workspace opens it without first opening the start
	 * page and switching.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-27-start-page-stays-vandaag/specs/dashboards/spec.md
	 */
	public function testADeepLinkCarriesItsDashboardInTheFirstLoad(): void {
		$this->signIn(uid: 'pieter');
		$this->adminSettings->method('getSettings')->willReturn([]);
		$this->templates->method('resolvePrimaryGroup')->willReturn('medewerkers');
		$linked = self::dashboard(id: 9, uuid: 'uuid-9', name: 'Projecten');
		$this->tree->method('resolvePath')->with('team/projecten')->willReturn($linked);
		$this->dashboards->method('getDashboardForUser')->with(9, 'pieter')->willReturn([
			'dashboard' => $linked,
			'placements' => [],
			'permissionLevel' => Dashboard::PERMISSION_VIEW_ONLY,
		]);
		$this->dashboards->method('getVisibleToUser')->willReturn([['dashboard' => $linked, 'source' => Dashboard::SOURCE_GROUP]]);
		$this->dashboards->expects($this->never())->method('getEffectiveDashboard');
		$this->widgets->method('getDashboardPlacements')->willReturn([]);
		$this->permissions->method('hideUnpermittedPlacements')->willReturnArgument(0);
		$this->tree->method('computePath')->willReturn('team/projecten');
		$payloads = new DashboardPayloads(
			services: new DashboardApiServices(dashboardService: $this->dashboards),
			actor: new RequestActor(
				userSession: $this->session,
				actionAuth: $this->createMock(ActionAuthService::class)
			)
		);

		$this->controller(payloads: $payloads)->deepLink(deepLink: 'team/projecten');

		$this->assertSame(expected: 'uuid-9', actual: $this->state['dashboardFirstLoad']['active']['dashboard']['uuid']);
		$this->assertSame(expected: Dashboard::PERMISSION_VIEW_ONLY, actual: $this->state['dashboardFirstLoad']['active']['permissionLevel']);
	}//end testADeepLinkCarriesItsDashboardInTheFirstLoad()

	/**
	 * A deep link that does not resolve, or that throws, falls back to the resolver with a log line.
	 *
	 * @return void
	 */
	public function testABrokenDeepLinkFallsBackToTheResolver(): void {
		$this->signIn(uid: 'pieter');
		$this->adminSettings->method('getSettings')->willReturn([]);
		$this->templates->method('resolvePrimaryGroup')->willReturn('medewerkers');
		$broken = $this->throwException(exception: new RuntimeException(message: 'tree broken'));
		$this->tree->method('resolvePath')->willReturnOnConsecutiveCalls(null, $broken);
		$this->dashboards->expects($this->exactly(count: 2))->method('resolveActiveDashboard')->willReturn(null);
		$this->logger->expects($this->once())->method('warning');
		$this->logger->expects($this->exactly(count: 2))->method('info');

		$this->controller()->index(deepLink: 'weg');
		$this->assertSame(expected: '', actual: $this->state['activeDashboardId']);

		$this->controller()->index(deepLink: 'kapot');
		$this->assertSame(expected: '', actual: $this->state['activeDashboardId']);
	}//end testABrokenDeepLinkFallsBackToTheResolver()

	/**
	 * A path that cannot be computed leaves the deep-link path empty and logs a warning.
	 *
	 * @return void
	 */
	public function testAnUncomputablePathIsEmpty(): void {
		$this->signIn(uid: 'pieter');
		$this->adminSettings->method('getSettings')->willReturn([]);
		$this->templates->method('resolvePrimaryGroup')->willReturn('medewerkers');
		$this->dashboards->method('resolveActiveDashboard')->willReturn(
			['dashboard' => self::dashboard(id: 7, uuid: 'uuid-7', name: 'X'), 'source' => Dashboard::SOURCE_GROUP]
		);
		$this->widgets->method('getDashboardPlacements')->willReturn([]);
		$this->permissions->method('hideUnpermittedPlacements')->willReturnArgument(0);
		$this->tree->method('computePath')->willThrowException(new RuntimeException(message: 'cycle'));
		$this->logger->expects($this->once())->method('warning');

		$this->controller()->index();

		$this->assertSame(expected: 'uuid-7', actual: $this->state['activeDashboardId']);
		$this->assertSame(expected: '', actual: $this->state['deepLinkPath']);
	}//end testAnUncomputablePathIsEmpty()

	/**
	 * Talk and the integrations are reported per app, using the installed id of a renamed fleet app.
	 *
	 * @return void
	 */
	public function testEnabledAppsAreReportedForTheViewer(): void {
		$this->signIn(uid: 'pieter');
		$this->adminSettings->method('getSettings')->willReturn([]);
		$this->templates->method('resolvePrimaryGroup')->willReturn('medewerkers');
		$this->appManager->method('isInstalled')->willReturnCallback(callback: static fn (string $app): bool => $app === 'procest');
		$this->appManager->method('isEnabledForUser')->willReturnCallback(
			callback: static function (string $appId): bool {
				if ($appId === 'integration_openproject') {
					throw new RuntimeException(message: 'app store down');
				}

				return in_array($appId, ['spreed', 'procest', 'integriq'], true);
			}
		);

		$this->controller()->index();

		$this->assertTrue(condition: $this->state['talkEnabled']);
		$this->assertSame(
			expected: [
				'openregister'            => false,
				'integration_openproject' => false,
				'dossiq'                  => 'procest',
				'integriq'                => true,
				'activity'                => false,
				'spreed'                  => true,
				'financeq'                => false,
				'hermiq'                  => false,
			],
			actual: $this->state['integrationApps']
		);
	}//end testEnabledAppsAreReportedForTheViewer()

	/**
	 * The workspace allows the video and map hosts its widgets embed.
	 *
	 * @return void
	 */
	public function testTheWorkspaceAllowsTheEmbeddedMediaHosts(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->adminSettings->method('getSettings')->willReturn([]);

		$policy = $this->controller()->index()->getContentSecurityPolicy()->buildPolicy();

		$this->assertStringContainsString(needle: 'https://www.youtube-nocookie.com', haystack: $policy);
		$this->assertStringContainsString(needle: 'https://player.vimeo.com', haystack: $policy);
		$this->assertStringContainsString(needle: 'https://*.tile.openstreetmap.org', haystack: $policy);
	}//end testTheWorkspaceAllowsTheEmbeddedMediaHosts()

	/**
	 * The template gets the global custom CSS the initial state carries, read
	 * once, for the shell's `launchpad-custom-css` element (first-paint-skeleton
	 * task 3); the workspace CSP leaves `style-src` as Nextcloud's, so the
	 * shell's inline style block needs nothing widened.
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/tasks.md#task-3
	 *
	 * @return void
	 */
	public function testTheShellGetsTheCustomCssAndTheCspKeepsStyleSrc(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->adminSettings->method('getSettings')->willReturn([]);

		$response = $this->controller()->index();

		$this->assertSame(expected: '.x{}', actual: $response->getParams()['customCss']);
		$this->assertSame(expected: '.x{}', actual: $this->state['customCss']);
		preg_match('/style-src [^;]*/', $response->getContentSecurityPolicy()->buildPolicy(), $ours);
		preg_match('/style-src [^;]*/', (new \OCP\AppFramework\Http\ContentSecurityPolicy())->buildPolicy(), $nextclouds);
		$this->assertSame(expected: $nextclouds, actual: $ours);
		$this->assertStringContainsString(needle: "'unsafe-inline'", haystack: $ours[0]);
	}//end testTheShellGetsTheCustomCssAndTheCspKeepsStyleSrc()
}//end class
