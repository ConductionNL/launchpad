<?php

/**
 * Unit tests for the PageController helpers that shape the workspace initial state.
 *
 * `index()` itself registers scripts through `OCP\Util`, which needs a booted
 * Nextcloud, so the decisions it delegates are exercised here directly.
 *
 * @category Test
 * @package  Unit\Controller
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\PageController;
use OCA\LaunchPad\Controller\PageDashboards;
use OCA\LaunchPad\Controller\PageSettingsSources;
use OCA\LaunchPad\Controller\PageSources;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Service\AdminSettingsService;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\DashboardService;
use OCA\LaunchPad\Service\DashboardTreeService;
use OCA\LaunchPad\Service\RoleFeaturePermissionService;
use OCA\LaunchPad\Service\WidgetService;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Services\IInitialState;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

#[UsesClass(\OCA\LaunchPad\Controller\WorkspaceStylesheets::class)]
#[CoversClass(\OCA\LaunchPad\Controller\PageController::class)]
#[UsesClass(\OCA\LaunchPad\Controller\PageSources::class)]
#[UsesClass(\OCA\LaunchPad\Controller\PageSettingsSources::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
#[UsesClass(\OCA\LaunchPad\Support\FleetAppId::class)]
#[UsesClass(\OCA\LaunchPad\Controller\PageDashboards::class)]
#[UsesClass(\OCA\LaunchPad\Controller\ShellBootReads::class)]
#[UsesClass(\OCA\LaunchPad\Controller\VisibleDashboards::class)]
#[UsesClass(\OCA\LaunchPad\Support\WidgetTexts::class)]
class PageControllerHelpersTest extends TestCase {
	private WidgetService&MockObject $widgets;
	private DashboardService&MockObject $dashboards;
	private AdminTemplateService&MockObject $templates;
	private IUserSession&MockObject $session;
	private DashboardTreeService&MockObject $tree;
	private LoggerInterface&MockObject $logger;
	private RoleFeaturePermissionService&MockObject $roles;
	private PageController $controller;

	protected function setUp(): void {
		$this->widgets = $this->createMock(WidgetService::class);
		$this->dashboards = $this->createMock(DashboardService::class);
		$this->templates = $this->createMock(AdminTemplateService::class);
		$this->session = $this->createMock(IUserSession::class);
		$this->tree = $this->createMock(DashboardTreeService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->roles = $this->createMock(RoleFeaturePermissionService::class);
		$this->controller = new PageController(
			request: $this->createMock(IRequest::class),
			sources: new PageSources(
				initialState: $this->createMock(IInitialState::class),
				widgetService: $this->widgets,
				dashboards: new PageDashboards(dashboardService: $this->dashboards),
				adminTemplateService: $this->templates
			),
			userSession: $this->session,
			settings: new PageSettingsSources(
				roleFeaturePerm: $this->roles,
				treeService: $this->tree,
				logger: $this->logger,
				adminSettingsService: $this->createMock(AdminSettingsService::class),
				publicStartPage: $this->createMock(\OCA\LaunchPad\Service\PublicStartPage::class),
				urlGenerator: $this->createMock(\OCP\IURLGenerator::class),
				searchShortcuts: $this->createMock(\OCA\LaunchPad\Service\SearchShortcutService::class)
			)
		);
	}

	private function call(string $method, mixed ...$args): mixed {
		return (new ReflectionMethod(PageController::class, $method))->invoke($this->controller, ...$args);
	}

	private function dashboard(int $id, string $uuid, string $name = 'Ops'): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setId($id);
		$dashboard->setUuid($uuid);
		$dashboard->setName($name);
		return $dashboard;
	}

	/**
	 * A controller whose settings carry the given app manager.
	 *
	 * @param IAppManager|null $appManager The app manager, or null for none.
	 *
	 * @return PageController
	 */
	private function controllerWithApps(?IAppManager $appManager): PageController {
		return new PageController(
			request: $this->createMock(IRequest::class),
			sources: new PageSources(
				initialState: $this->createMock(IInitialState::class),
				widgetService: $this->widgets,
				dashboards: new PageDashboards(dashboardService: $this->dashboards),
				adminTemplateService: $this->templates
			),
			userSession: $this->session,
			settings: new PageSettingsSources(
				roleFeaturePerm: $this->createMock(RoleFeaturePermissionService::class),
				treeService: $this->tree,
				logger: $this->logger,
				adminSettingsService: $this->createMock(AdminSettingsService::class),
				publicStartPage: $this->createMock(\OCA\LaunchPad\Service\PublicStartPage::class),
				urlGenerator: $this->createMock(\OCP\IURLGenerator::class),
				searchShortcuts: $this->createMock(\OCA\LaunchPad\Service\SearchShortcutService::class),
				appManager: $appManager
			)
		);
	}

	/**
	 * Engagement-communities REQ-COMM-004: Talk counts as enabled only when
	 * the app manager says so for the signed-in user.
	 *
	 * @return void
	 */
	public function testTalkIsEnabledOnlyWhenTheAppManagerSaysSoForTheViewer(): void {
		$user = $this->createMock(IUser::class);
		$this->session->method('getUser')->willReturn($user);
		$apps = $this->createMock(IAppManager::class);
		$apps->expects($this->exactly(2))
			->method('isEnabledForUser')
			->with('spreed', $user)
			->willReturnOnConsecutiveCalls(true, false);
		$controller = $this->controllerWithApps(appManager: $apps);
		$check = new ReflectionMethod(PageController::class, 'isAppEnabledForViewer');

		$this->assertTrue(condition: $check->invoke($controller, 'spreed'));
		$this->assertFalse(condition: $check->invoke($controller, 'spreed'));
	}

	/**
	 * Wiki-widget REQ-WIKI-004: the integration apps are asked about by id,
	 * for the signed-in user.
	 *
	 * @return void
	 */
	public function testAnIntegrationAppIsAskedAboutForTheViewer(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$this->session->method('getUser')->willReturn($user);
		$apps = $this->createMock(originalClassName: IAppManager::class);
		$apps->method('isEnabledForUser')->willReturnCallback(
			static fn (string $appId, $viewer): bool => $appId === 'openregister' && $viewer === $user
		);
		$check = new ReflectionMethod(PageController::class, 'isAppEnabledForViewer');
		$controller = $this->controllerWithApps(appManager: $apps);

		$this->assertTrue(condition: $check->invoke($controller, 'openregister'));
		$this->assertFalse(condition: $check->invoke($controller, 'integration_openproject'));
	}

	/**
	 * Assigned-cases-widget REQ-CASES-004: dossiq answers with the id it is
	 * installed under, or false when it is absent or not enabled for the viewer.
	 *
	 * @return void
	 */
	public function testARenamedFleetAppAnswersWithItsInstalledId(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$this->session->method('getUser')->willReturn($user);
		$check = new ReflectionMethod(PageController::class, 'enabledFleetAppId');

		$legacy = $this->createMock(originalClassName: IAppManager::class);
		$legacy->method('isInstalled')->willReturnCallback(static fn (string $appId): bool => $appId === 'procest');
		$legacy->method('isEnabledForUser')->willReturn(true);
		$this->assertSame(expected: 'procest', actual: $check->invoke($this->controllerWithApps(appManager: $legacy), 'dossiq'));

		$disabled = $this->createMock(originalClassName: IAppManager::class);
		$disabled->method('isInstalled')->willReturn(true);
		$disabled->method('isEnabledForUser')->willReturn(false);
		$this->assertFalse(condition: $check->invoke($this->controllerWithApps(appManager: $disabled), 'dossiq'));

		$absent = $this->createMock(originalClassName: IAppManager::class);
		$absent->method('isInstalled')->willReturn(false);
		$this->assertFalse(condition: $check->invoke($this->controllerWithApps(appManager: $absent), 'dossiq'));
		$this->assertFalse(condition: $check->invoke($this->controllerWithApps(appManager: null), 'dossiq'));
	}

	/**
	 * Without a session, an app manager, or with a failing check, Talk is off.
	 *
	 * @return void
	 */
	public function testTalkIsOffWithoutASessionAnAppManagerOrWhenTheCheckFails(): void {
		$check = new ReflectionMethod(PageController::class, 'isAppEnabledForViewer');
		$this->assertFalse(condition: $check->invoke($this->controllerWithApps(appManager: null), 'spreed'));

		$this->session->method('getUser')->willReturn($this->createMock(IUser::class));
		$this->assertFalse(condition: $check->invoke($this->controllerWithApps(appManager: null), 'spreed'));

		$failing = $this->createMock(IAppManager::class);
		$failing->method('isEnabledForUser')->willThrowException(new RuntimeException('app store down'));
		$this->assertFalse(condition: $check->invoke($this->controllerWithApps(appManager: $failing), 'spreed'));
	}

	public function testUserIdIsEmptyWithoutASession(): void {
		$this->session->method('getUser')->willReturn(null);

		$this->assertSame('', $this->call('resolveUserId'));
	}

	public function testUserIdComesFromTheSession(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->session->method('getUser')->willReturn($user);

		$this->assertSame('alice', $this->call('resolveUserId'));
	}

	public function testAnonymousRoutingUsesTheDefaultGroup(): void {
		$this->templates->expects($this->never())->method('resolvePrimaryGroup');
		$this->templates->expects($this->once())
			->method('resolvePrimaryGroupDisplayName')
			->with(Dashboard::DEFAULT_GROUP_ID)
			->willReturn('Default');

		$this->assertSame(['id' => Dashboard::DEFAULT_GROUP_ID, 'name' => 'Default'], $this->call('resolveRoutingGroup', ''));
	}

	public function testUserRoutingUsesTheResolvedPrimaryGroup(): void {
		$this->templates->expects($this->once())->method('resolvePrimaryGroup')->with('alice')->willReturn('sales');
		$this->templates->method('resolvePrimaryGroupDisplayName')
			->willReturnMap([[Dashboard::DEFAULT_GROUP_ID, 'Default'], ['sales', 'Sales team']]);

		$this->assertSame(['id' => 'sales', 'name' => 'Sales team'], $this->call('resolveRoutingGroup', 'alice'));
	}

	public function testDescriptorsSplitUserFromGroupDashboards(): void {
		$visible = [
			['dashboard' => $this->dashboard(1, 'u-1', 'Mine'), 'source' => Dashboard::SOURCE_USER],
			['dashboard' => $this->dashboard(2, 'g-2', 'Team'), 'source' => Dashboard::SOURCE_GROUP],
			['dashboard' => $this->dashboard(3, 's-3', 'Shared'), 'source' => Dashboard::SOURCE_SHARED],
		];

		$this->assertSame([
			'group' => [
				['id' => 'g-2', 'name' => 'Team', 'icon' => '', 'source' => Dashboard::SOURCE_GROUP],
				['id' => 's-3', 'name' => 'Shared', 'icon' => '', 'source' => Dashboard::SOURCE_SHARED],
			],
			'user' => [
				['id' => 'u-1', 'name' => 'Mine', 'icon' => ''],
			],
		], $this->call('splitDescriptors', $visible));
	}

	public function testNoActiveDashboardDescribesAnEmptyGroupWorkspace(): void {
		$this->widgets->expects($this->never())->method('getDashboardPlacements');

		$this->assertSame([
			'activeDashboardId' => '',
			'dashboardSource' => Dashboard::SOURCE_GROUP,
			'layout' => [],
			'deepLinkPath' => '',
		], $this->call('describeActive', null, 'alice'));
	}

	public function testActiveDashboardCarriesItsLayoutAndPath(): void {
		$placement = new WidgetPlacement();
		$placement->setId(70);
		$placement->setWidgetId('notes');
		$this->widgets->expects($this->once())->method('getDashboardPlacements')->with(5)->willReturn([$placement]);
		$this->tree->expects($this->once())->method('computePath')->with('uuid-5')->willReturn('team/ops');

		$this->roles->expects($this->never())->method('hideUnpermittedPlacements');

		$state = $this->call('describeActive', ['dashboard' => $this->dashboard(5, 'uuid-5'), 'source' => Dashboard::SOURCE_USER], '');

		$this->assertSame('uuid-5', $state['activeDashboardId']);
		$this->assertSame(Dashboard::SOURCE_USER, $state['dashboardSource']);
		$this->assertEquals([$placement->jsonSerialize()], $state['layout']);
		$this->assertSame('notes', $state['layout'][0]['widgetId']);
		$this->assertSame('team/ops', $state['deepLinkPath']);
	}

	public function testTheLayoutMarksAWidgetTheRoleDoesNotPermit(): void {
		$placement = new WidgetPlacement();
		$placement->setId(70);
		$placement->setWidgetId('notes');
		$this->widgets->method('getDashboardPlacements')->willReturn([$placement]);
		$hidden = [['id' => 70, 'widgetId' => 'notes', 'isVisible' => 0]];
		$this->roles->expects($this->once())
			->method('hideUnpermittedPlacements')
			->with([$placement->jsonSerialize()], 'alice')
			->willReturn($hidden);

		$state = $this->call('describeActive', ['dashboard' => $this->dashboard(5, 'uuid-5'), 'source' => Dashboard::SOURCE_GROUP], 'alice');

		$this->assertSame($hidden, $state['layout']);
	}

	public function testPathFailureIsLoggedAndGivesAnEmptyPath(): void {
		$this->tree->method('computePath')->willThrowException(new RuntimeException('cycle'));
		$this->logger->expects($this->once())
			->method('warning')
			->with(
				'launchpad: failed to compute path for active dashboard {uuid}: {message}',
				['uuid' => 'uuid-5', 'message' => 'cycle']
			);

		$this->assertSame('', $this->call('computeDeepLinkPath', $this->dashboard(5, 'uuid-5')));
	}

	public function testWithoutDeepLinkTheDefaultResolverPicksTheDashboard(): void {
		$active = ['dashboard' => $this->dashboard(5, 'uuid-5'), 'source' => 'group'];
		$this->tree->expects($this->never())->method('resolvePath');
		$this->dashboards->expects($this->once())
			->method('resolveActiveDashboard')
			->with('alice', 'sales')
			->willReturn($active);

		$this->assertSame($active, $this->call('resolveActive', 'alice', '', 'sales'));
	}

	public function testVisibleDeepLinkWinsOverTheDefaultResolver(): void {
		$target = $this->dashboard(8, 'uuid-8');
		$active = ['dashboard' => $target, 'source' => 'user'];
		$this->tree->expects($this->once())->method('resolvePath')->with('team/ops')->willReturn($target);
		$this->dashboards->expects($this->once())->method('getDashboardForUser')->with(8, 'alice')->willReturn($active);
		$this->dashboards->expects($this->never())->method('resolveActiveDashboard');
		$this->logger->expects($this->never())->method('info');

		// Marked as linked: the page's first load opens it (REQ-DASH-018).
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- variadic reflection helper, as around it.
		$linked = $this->call('resolveActive', 'alice', 'team/ops', 'sales');
		$this->assertSame(expected: $active + ['linked' => true], actual: $linked);
	}

	/**
	 * A `dashboards/<uuid>` address the caller can see is carried as the linked dashboard, without the tree resolver.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/deep-link-address-in-first-load/tasks.md#task-1
	 */
	public function testDashboardAddressIsCarriedWithoutTheTreeResolver(): void {
		$target = $this->dashboard(id: 8, uuid: 'uuid-8');
		$visible = [
			['dashboard' => $this->dashboard(id: 5, uuid: 'uuid-5'), 'source' => 'group'],
			['dashboard' => $target, 'source' => 'user'],
		];
		$active = ['dashboard' => $target, 'source' => 'user'];
		$this->tree->expects($this->never())->method('resolvePath');
		$this->dashboards->expects($this->never())->method('getVisibleToUser');
		$this->dashboards->expects($this->once())->method('getDashboardForUser')->with(8, 'alice')->willReturn($active);
		$this->dashboards->expects($this->never())->method('resolveActiveDashboard');

		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- variadic reflection helper, as around it.
		$linked = $this->call('resolveActive', 'alice', 'dashboards/uuid-8', 'sales', $visible);
		$this->assertSame(expected: $active + ['linked' => true], actual: $linked);
	}//end testDashboardAddressIsCarriedWithoutTheTreeResolver()

	/**
	 * An address naming no visible dashboard goes on to the slug-chain resolver.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/deep-link-address-in-first-load/tasks.md#task-1
	 */
	public function testUnknownDashboardAddressFallsThroughToTheSlugChain(): void {
		$visible = [['dashboard' => $this->dashboard(id: 5, uuid: 'uuid-5'), 'source' => 'group']];
		$this->tree->expects($this->once())->method('resolvePath')->with('dashboards/uuid-9')->willReturn(null);
		$this->dashboards->expects($this->never())->method('getDashboardForUser');

		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- variadic reflection helper, as around it.
		$this->assertNull(actual: $this->call('resolveDeepLink', 'alice', 'dashboards/uuid-9', $visible));
	}//end testUnknownDashboardAddressFallsThroughToTheSlugChain()

	public function testDeepLinkTheUserCannotSeeFallsBackAndIsLogged(): void {
		$fallback = ['dashboard' => $this->dashboard(5, 'uuid-5'), 'source' => 'group'];
		$this->tree->method('resolvePath')->willReturn($this->dashboard(8, 'uuid-8'));
		$this->dashboards->method('getDashboardForUser')->willReturn(null);
		$this->dashboards->expects($this->once())->method('resolveActiveDashboard')->willReturn($fallback);
		$this->logger->expects($this->once())
			->method('info')
			->with(
				'launchpad: deep-link path "{path}" not visible — falling back to default resolver',
				['path' => 'secret/board']
			);

		$this->assertSame($fallback, $this->call('resolveActive', 'alice', 'secret/board', 'sales'));
	}

	public function testUnknownDeepLinkPathDoesNotLookUpADashboard(): void {
		$this->tree->method('resolvePath')->willReturn(null);
		$this->dashboards->expects($this->never())->method('getDashboardForUser');

		$this->assertNull($this->call('resolveDeepLink', 'alice', 'nowhere'));
	}

	public function testDeepLinkResolutionFailureIsLoggedAndYieldsNull(): void {
		$this->tree->method('resolvePath')->willThrowException(new RuntimeException('bad path'));
		$this->logger->expects($this->once())
			->method('warning')
			->with(
				'launchpad: deep-link resolution failed for path "{path}": {message}',
				['path' => '../x', 'message' => 'bad path']
			);

		$this->assertNull($this->call('resolveDeepLink', 'alice', '../x'));
	}

	public function testWorkspacePolicyAllowsTheEmbedAndTileHosts(): void {
		$csp = $this->call('buildWorkspaceCsp');

		$this->assertInstanceOf(ContentSecurityPolicy::class, $csp);
		$policy = $csp->buildPolicy();
		foreach (['https://www.youtube.com', 'https://www.youtube-nocookie.com', 'https://player.vimeo.com'] as $frame) {
			$this->assertMatchesRegularExpression('/frame-src[^;]*' . preg_quote($frame, '/') . '/', $policy);
		}
		foreach (['https://i.ytimg.com', 'https://i.vimeocdn.com', 'https://*.tile.openstreetmap.org'] as $image) {
			$this->assertMatchesRegularExpression('/img-src[^;]*' . preg_quote($image, '/') . '/', $policy);
		}
	}
	/**
	 * The public page and the kiosk screen link nextcloud-vue's stylesheet
	 * ahead of the app's own, then the script's extracted component styles; the
	 * Workspace links the app stylesheet only and preloads the other two in that
	 * order, so they do not hold back the first-paint shell (REQ-FPS-007); any
	 * other script keeps the app stylesheet only.
	 *
	 * @spec openspec/specs/runtime-shell/spec.md
	 * @spec openspec/specs/first-paint-shell/spec.md
	 *
	 * @return void
	 */
	public function testWorkspaceAndPublicPageLinkTheLibraryStylesheetFirst(): void {
		$this->assertSame(expected: ['launchpad'], actual: PageController::stylesFor(script: 'launchpad-main'));
		$this->assertSame(expected: ['nextcloud-vue', 'launchpad-main'], actual: \OCA\LaunchPad\Controller\WorkspaceStylesheets::deferredFor(script: 'launchpad-main'));
		$this->assertSame(expected: ['nextcloud-vue', 'launchpad', 'launchpad-public'], actual: PageController::stylesFor(script: 'launchpad-public'));
		$this->assertSame(expected: [], actual: \OCA\LaunchPad\Controller\WorkspaceStylesheets::deferredFor(script: 'launchpad-public'));
		$this->assertSame(expected: ['nextcloud-vue', 'launchpad', 'launchpad-kiosk'], actual: PageController::stylesFor(script: 'launchpad-kiosk'));
		$this->assertSame(expected: [], actual: \OCA\LaunchPad\Controller\WorkspaceStylesheets::deferredFor(script: 'launchpad-kiosk'));
		$this->assertSame(expected: ['launchpad'], actual: PageController::stylesFor(script: 'launchpad-embed'));
		$this->assertSame(expected: [], actual: \OCA\LaunchPad\Controller\WorkspaceStylesheets::deferredFor(script: 'launchpad-embed'));
	}//end testWorkspaceAndPublicPageLinkTheLibraryStylesheetFirst()

	/**
	 * The Workspace page carries a preload link for each deferred stylesheet,
	 * in order; the public page carries none (REQ-FPS-007).
	 *
	 * @spec openspec/specs/first-paint-shell/spec.md
	 *
	 * @return void
	 */
	public function testTheWorkspacePageCarriesAPreloadLinkPerDeferredSheet(): void {
		$addAssets = new ReflectionMethod(PageController::class, 'addAssets');
		$before    = \OC_Util::$headers;
		try {
			\OC_Util::$headers = [];
			$addAssets->invoke($this->controller, 'launchpad-public');
			$this->assertSame(expected: [], actual: \OC_Util::$headers);

			$addAssets->invoke($this->controller, 'launchpad-main');
			$styles = array_map(
				static fn (array $header): string => (string) ($header['attributes']['data-launchpad-style'] ?? ''),
				\OC_Util::$headers
			);
			$this->assertSame(expected: ['nextcloud-vue', 'launchpad-main'], actual: $styles);
			foreach (\OC_Util::$headers as $header) {
				$this->assertSame(expected: 'link', actual: $header['tag']);
				$this->assertSame(expected: 'preload', actual: $header['attributes']['rel']);
				$this->assertSame(expected: 'style', actual: $header['attributes']['as']);
			}
		} finally {
			\OC_Util::$headers = $before;
		}
	}//end testTheWorkspacePageCarriesAPreloadLinkPerDeferredSheet()


}
