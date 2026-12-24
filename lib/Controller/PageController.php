<?php

/**
 * PageController
 *
 * Controller for rendering the main LaunchPad workspace page (REQ-INIT-001,
 * REQ-INIT-002). The page-render path constructs an
 * {@see \OCA\LaunchPad\Service\InitialStateBuilder} for
 * {@see \OCA\LaunchPad\Service\InitialState\Page::WORKSPACE}, populates every
 * key declared in the spec's Data Model, and applies — direct calls to
 * {@see \OCP\AppFramework\Services\IInitialState::provideInitialState()}
 * are forbidden here (and any other controller) and enforced by the
 * `lint:initial-state` CI guard.
 *
 * @category  Controller
 * @package   OCA\LaunchPad\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Service\AdminSettingsService;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\InitialState\Page;
use OCA\LaunchPad\Service\InitialStateBuilder;
use OCA\LaunchPad\Service\PortalUserPolicy;
use OCA\LaunchPad\Support\FleetAppId;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\Util;
use Throwable;

/**
 * Workspace page controller — wires the typed initial-state contract.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Boot path needs widget,
 *                                                  dashboard, settings and
 *                                                  group services to fill
 *                                                  the contract.
 */
class PageController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest            $request The request.
	 * @param PageSources         $sources The initial state, widget, dashboard and admin template services.
	 * @param IUserSession        $userSession Active user session.
	 * @param PageSettingsSources $settings The role feature, tree and admin settings services and the logger.
	 * @param PortalUserPolicy|null $portalUsers Whether the reader signs in to a portal only, who gets
	 *                                          the not-available page (REQ-DASH-041).
	 */
	public function __construct(
		IRequest $request,
		private readonly PageSources $sources,
		private readonly IUserSession $userSession,
		private readonly PageSettingsSources $settings,
		private readonly ?PortalUserPolicy $portalUsers=null,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Deep-link entry point — `/apps/launchpad/{deepLink}`.
	 *
	 * Symfony binds the captured slug-chain into `$deepLink`. Delegating
	 * to {@see self::index()} keeps the workspace render path single-
	 * sourced; the optional path argument merely overrides the active
	 * dashboard before initial-state assembly.
	 *
	 * @param string $deepLink Slug-chain captured from the URL (may
	 *                         contain `/` separators).
	 *
	 * @return TemplateResponse The workspace template response.
	 *
	 * @spec openspec/specs/runtime-shell/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function deepLink(string $deepLink = ''): TemplateResponse {
		return $this->index(deepLink: $deepLink);
	}//end deepLink()

	/**
	 * Render the workspace page.
	 *
	 * Wires the full workspace initial-state contract into the template via
	 * {@see InitialStateBuilder}. Every key declared in REQ-INIT-002 is set
	 * before `apply()` runs; missing keys raise
	 * {@see \OCA\LaunchPad\Exception\MissingInitialStateException} so the page
	 * never renders with a partial payload.
	 *
	 * Deep-link path: when `$deepLink` resolves through the tree service
	 * to a dashboard the user can read, that dashboard is used as the
	 * active one (overriding the resolver's seven-step fallback). When
	 * the path doesn't resolve (renamed, deleted, never existed, or not
	 * visible to the caller), the controller logs a warning and falls
	 * back silently — bookmarks of stale slug chains still land on
	 * something instead of 404'ing.
	 *
	 * @param string $deepLink Optional slug-chain selecting the active
	 *                         dashboard. Empty string ⇒ default resolver.
	 *
	 * @return TemplateResponse The template response.
	 *
	 * @spec openspec/specs/runtime-shell/spec.md
	 * @spec openspec/changes/archive/2026-11-25-dashboard-first-load-from-initial-state/tasks.md#task-2
	 * @spec openspec/changes/archive/2026-11-25-org-navigation-from-initial-state/tasks.md#task-2
	 * @spec openspec/changes/archive/2026-11-25-workspace-boot-reads-from-initial-state/tasks.md#task-2
	 * @spec openspec/changes/archive/2026-11-25-manifest-cached-per-user/tasks.md#task-2
	 * @spec openspec/changes/shell-boot-reads-from-initial-state/tasks.md#task-2
	 * @spec openspec/changes/archive/2026-11-28-more-menu-favourites/tasks.md#task-2
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/tasks.md#task-3
	 * @spec openspec/changes/organisation-default-is-a-normal-dashboard/tasks.md#task-8
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(string $deepLink = ''): TemplateResponse {
		// REQ-DASH-041: a portal-only user who opens the app by its address gets
		// one plain line, not the empty workspace with its create button and tour.
		$userId = $this->resolveUserId();
		if ($userId !== '' && $this->portalUsers?->isPortalOnly(userId: $userId) === true) {
			return new TemplateResponse(
				appName: Application::APP_ID,
				templateName: 'not-available',
				params: [],
				renderAs: TemplateResponse::RENDER_AS_USER
			);
		}

		$this->addAssets(script: 'launchpad-main');

		// Settings are read once and reused below; getSettings() resolves every
		// safe default, so neither read throws on an unset key.
		$settings = $this->settings->adminSettingsService->getSettings();
		$allowedWidgets = $this->allowedWidgets(userId: $userId);
		$widgets = AllowedWidgetFilter::permitted(
			widgets: $this->resolveWidgetCatalogue(settings: $settings),
			allowed: $allowedWidgets
		);

		$routingGroup = $this->resolveRoutingGroup(userId: $userId);

		$loaded = $this->loadDashboards(userId: $userId, deepLink: $deepLink, primaryGroupId: $routingGroup['id']);
		['isAdmin' => $isAdmin, 'visible' => $visible, 'active' => $active] = $loaded;

		$descriptors = $this->splitDescriptors(visible: $visible);
		$activeState = $this->describeActive(active: $active, userId: $userId);
		$bootReads = $this->sources->bootReads?->firstLoad(userId: $userId);
		$inputs = $this->firstPaintInputs(userId: $userId, visible: $visible, active: $active, state: $activeState) + [
			'widgets' => $widgets,
			// The reader's pinned start dashboard, which the header's "opens first" follows.
			'defaultDashboardUuid' => $bootReads['defaultDashboard']['uuid'] ?? null,
		];

		$this->applyInitialState(
			userId: $userId,
			inputs: $inputs,
			read: [
				'settings'       => $settings,
				'widgets'        => $widgets,
				'allowedWidgets' => $allowedWidgets,
				'routingGroup'   => $routingGroup,
				'isAdmin'        => $isAdmin,
				'visible'        => $visible,
				'active'         => $active,
				'activeState'    => $activeState,
				'descriptors'    => $descriptors,
				'bootReads'      => $bootReads,
			]
		);

		// First-paint-skeleton D1: the header and the widget frames in the
		// page's HTML, from the same values; none without a dashboard.
		// standard-navigation-on-app-pages 1.6: none on the app's other pages.
		$context = ['user' => $this->userSession->getUser(), 'reloadUrl' => $this->request->getRequestUri(), 'deepLink' => $deepLink] + $inputs;

		return $this->workspaceResponse(params: FirstPaintPage::params(page: $inputs, context: $context));
	}//end index()

	/**
	 * Fill the workspace initial-state contract from what index() read.
	 *
	 * @param string               $userId The reader's id, '' when anonymous
	 * @param array<string, mixed> $inputs The first-paint inputs
	 * @param array<string, mixed> $read   The settings, widgets, dashboards and boot reads index() resolved
	 *
	 * @return void
	 *
	 * @spec openspec/specs/runtime-shell/spec.md
	 */
	private function applyInitialState(string $userId, array $inputs, array $read): void {
		[
			'settings'       => $settings,
			'widgets'        => $widgets,
			'allowedWidgets' => $allowedWidgets,
			'routingGroup'   => $routingGroup,
			'isAdmin'        => $isAdmin,
			'visible'        => $visible,
			'active'         => $active,
			'activeState'    => $activeState,
			'descriptors'    => $descriptors,
			'bootReads'      => $bootReads,
		] = $read;
		$builder = new InitialStateBuilder(initialState: $this->sources->initialState, page: Page::WORKSPACE);

		$builder
			->setWidgets($widgets)
			->setPrimaryGroup($routingGroup['id'])
			->setPrimaryGroupName($routingGroup['name'])
			->setIsAdmin($isAdmin)
			->setActiveDashboardId($activeState['activeDashboardId'])
			->setDashboardSource($activeState['dashboardSource'])
			->setGroupDashboards($descriptors['group'])
			->setUserDashboards($descriptors['user'])
			->setAllowUserDashboards($this->sources->dashboards->dashboardService->getAllowUserDashboards());

		// Tile-quick-search REQ-QSEARCH-004: the admin-configured no-match
		// fallback target; `getSettings()` already resolves the safe 'none'
		// default when unset/invalid, so this never throws.
		$builder
			->setAllowedWidgets($allowedWidgets)
			->setDeepLinkPath($activeState['deepLinkPath'])
			->setQuicksearchFallbackTarget((string)($settings['quicksearchFallbackTarget'] ?? AdminSettingsService::DEFAULT_QUICKSEARCH_FALLBACK_TARGET))
			->setSearchShortcuts($this->settings->searchShortcuts->getShortcuts())
			->setCustomCss($inputs['customCss'])
			->setTelemetry(filters: ($settings['filterTelemetryEnabled'] ?? false) === true, views: $this->settings->analytics?->isGloballyEnabled() ?? true)
			->setSharingPolicy(...$this->sources->dashboards->sharingPolicy(userId: $userId))
			->setTileLaunchOptions(schemes: (array)($settings['tileAllowedSchemes'] ?? []), templates: (array)($settings['ssoLaunchTemplates'] ?? []))
			->setOnOfficeNetwork(($settings['currentAddressInOfficeNetworks'] ?? false) === true)
			->setLegacyWidgetBridge(($settings['legacyWidgetBridgeEnabled'] ?? false) === true)
			->setImageSites($this->settings->imageHosts?->imageSites())
			->setTalkEnabled($this->isAppEnabledForViewer(appId: 'spreed'))
			->setIntegrationApps($inputs['apps'])
			->setUserTimezone($inputs['timezone'])
			->setFooter(...$this->sources->dashboards->footerState(dashboard: $active['dashboard'] ?? null, userId: $userId))
			->setPinnedCommunities($settings['pinnedCommunities'] ?? [])
			->setDashboardFirstLoad($inputs['firstLoad'])
			->setWorkspaceBootReads($bootReads)
			->setShellReads(reads: $this->sources->shell->firstLoad(userId: $userId, visible: $visible))
			->setWorkspaceApiReads($inputs['apiReads'])
			->apply();
	}//end applyInitialState()

	/**
	 * The signed-in reader's admin flag, visible dashboards and active
	 * dashboard; empty for an anonymous reader.
	 *
	 * @param string      $userId         The reader's id, '' when anonymous
	 * @param string      $deepLink       The deep-link segment of the address
	 * @param string      $primaryGroupId The reader's routing group id
	 *
	 * @return array{isAdmin: bool, visible: array, active: ?array}
	 */
	private function loadDashboards(string $userId, string $deepLink, string $primaryGroupId): array {
		if ($userId === '') {
			return ['isAdmin' => false, 'visible' => [], 'active' => null];
		}

		$service = $this->sources->dashboards->dashboardService;
		$isAdmin = $service->isAdmin(userId: $userId);
		$read = fn (): array => $service->getVisibleToUser(userId: $userId);
		$visible = $read();
		$active = $this->resolveActive(userId: $userId, deepLink: $deepLink, primaryGroupId: $primaryGroupId, visible: $visible);
		$visible = VisibleDashboards::holding(visible: $visible, active: $active, read: $read);

		return ['isAdmin' => $isAdmin, 'visible' => $visible, 'active' => $active];
	}//end loadDashboards()

	/**
	 * The values the initial state and the first-paint shell share, read
	 * once: the first dashboard load, the integration apps, the reader's
	 * time zone and the global custom CSS (first-paint-skeleton D1), and the
	 * resource route without the file name, where the shell points a
	 * dashboard's background image as dashboardLook.js does.
	 *
	 * The page's API reads (WorkspaceApiReads) come along too: the shell
	 * prints the notice banners from them. An app page (Marketplace,
	 * Reports, Flows) draws no shell and mounts no dashboard, so it carries
	 * none.
	 *
	 * The opened dashboard (`active`) and its described state come along,
	 * so the template reads everything from one array.
	 *
	 * @param string     $userId  The user, or ''.
	 * @param array      $visible The visible dashboards.
	 * @param array|null $active  The opened dashboard as resolved, or null.
	 * @param array      $state   The opened dashboard as describeActive() describes it.
	 *
	 * @return array<string, mixed> `firstLoad`, `apps`, `timezone`, `customCss`, `kiosk`, `resourceUrl`, `apiReads`, `active` and the state's keys.
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/tasks.md#task-3
	 */
	private function firstPaintInputs(string $userId, array $visible, ?array $active, array $state): array {
		$resource = $this->settings->urlGenerator->linkToRoute(routeName: 'launchpad.resourceServe.getResource', arguments: ['filename' => 'x']);
		// A dashboard the address named (resolveActive marks it `linked`) is what the first load opens.
		$opening = null;
		if (($active['linked'] ?? false) === true) {
			$opening = $active;
		}

		$firstLoad = $this->sources->dashboards->payloads?->firstLoad(userId: $userId, visible: $visible, opening: $opening);

		return [
			'firstLoad'   => $firstLoad,
			'apps'        => $this->integrationApps(),
			'timezone'    => $this->userTimezone(userId: $userId),
			// The first paint prints the widget texts in the reader's language (REQ-WTL-003).
			'language'    => (string)($this->settings->config?->getUserValue(userId: $userId, appName: 'core', key: 'lang', default: '') ?? ''),
			'customCss'   => $this->settings->customCss?->getGlobalCss() ?? '',
			// The kiosk view shows no install offer, so the shell leaves its box out.
			'kiosk'       => $this->request->getParam(key: 'kiosk') === '1',
			'resourceUrl' => substr($resource, 0, -1),
			'apiReads'    => $this->sources->dashboards->payloads?->apiReads?->firstLoad(
				userId: $userId,
				opening: ($active ?? []) + $state + [
					'appPage' => FirstPaintPage::isAppPage(deepLink: (string) $this->request->getParam(key: 'deepLink', default: '')),
					'visible' => $visible,
					// Only a dashboard with language versions asks its resolved one.
					'hasVariants' => ($firstLoad['active']['hasVariants'] ?? false) === true,
				]
			),
			'active'      => $active,
		] + $state;
	}//end firstPaintInputs()

	/**
	 * The workspace page, without the Nextcloud layout for `kiosk=1`
	 * (REQ-KIOSK-001).
	 *
	 * @param array<string, mixed> $params The template's parameters (the first-paint shell).
	 *
	 * @return TemplateResponse The page.
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/tasks.md#task-3
	 */
	private function workspaceResponse(array $params=[]): TemplateResponse {
		// 🔴 NO CHROME SLOT IDS. This used to pass
		// `'id-app-navigation' => null` (REQ-SHELL-001), which suppressed
		// Nextcloud's left navigation panel because the app rendered its own
		// slide-in sidebar and nothing else.
		//
		// `launchpad-manifest-tier-3` roots the app on `CnAppRoot`, which
		// renders `NcContent` — and `NcContent` allocates that panel for
		// `CnAppNav` itself. Suppressing it here would leave the shared
		// chrome, ADR-114's four footer destinations included, with nowhere to
		// render: not an error, an empty rail. Every other app in the fleet
		// passes no slot ids and lets `NcContent` do it.
		//
		// The slide-in sidebar is unaffected; it lives inside the workspace
		// view, not in the chrome slot.
		$response = new TemplateResponse(
			appName: Application::APP_ID,
			templateName: 'index',
			params: $params,
			renderAs: $this->kioskRenderAs(default: TemplateResponse::RENDER_AS_USER)
		);
		$response->setContentSecurityPolicy(csp: $this->buildWorkspaceCsp());

		return $response;
	}//end workspaceResponse()

	/**
	 * The per-user widget allow-list (PR #95, role-based-content).
	 *
	 * @param string $userId The user, or '' when nobody is logged in.
	 *
	 * @return array|null The allowed widget ids, or null when no admin policy
	 *                    applies to this user (unlimited).
	 */
	private function allowedWidgets(string $userId): ?array {
		if ($userId === '') {
			return null;
		}

		return $this->settings->roleFeaturePerm->getAllowedWidgetIds(
			userId: $userId
		);
	}//end allowedWidgets()

	/**
	 * The Nextcloud dashboard widgets the workspace page carries in its
	 * `widgets` initial state, so the card library lists them without a
	 * `GET /api/widgets` call (REQ-RFP-010).
	 *
	 * `IManager::getWidgets()` is not a getter: it calls loadLazyPanels(),
	 * which calls load() on EVERY widget of every app enabled for the user,
	 * and load() is where widgets call `Util::addScript()`. Measured on this
	 * instance that is ~147 MB of widget JS injected into a page rendering no
	 * Nextcloud dashboard, every one of which then throws because
	 * `OCA.Dashboard` exists only on `/apps/dashboard`.
	 *
	 * So the registry is loaded only when the legacy widget bridge is on and
	 * needs those scripts. When it is off the widgets are read without loading
	 * them; when even that is not possible the list is empty and the card
	 * library falls back to `GET /api/widgets`.
	 *
	 * @param array $settings Resolved admin settings (see AdminSettingsService).
	 *
	 * @return array The widget descriptors, not yet narrowed to the user's role.
	 *
	 * @spec openspec/specs/runtime-shell/spec.md
	 * @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-010-initial-state-widget-allowlist
	 */
	private function resolveWidgetCatalogue(array $settings): array {
		$bridgeEnabled = (bool)($settings['legacyWidgetBridgeEnabled'] ?? false);
		if ($bridgeEnabled === true) {
			return $this->sources->widgetService->getAvailableWidgets();
		}

		return $this->sources->widgetService->getWidgetCatalogue() ?? [];
	}//end resolveWidgetCatalogue()

	/**
	 * Resolve the primary group this request routes through.
	 *
	 * Routing resolver — REQ-TMPL-012 / REQ-TMPL-013. The
	 * `AdminTemplateService` walks the admin-configured `group_order`
	 * priority list and returns the first group the user belongs to, OR
	 * the literal `'default'` sentinel when nothing matches. The display
	 * name comes from the same service so the lookup lives in exactly one
	 * place.
	 *
	 * @param string $userId The caller's uid, or '' when anonymous.
	 *
	 * @return array{id: string, name: string} The group id and its
	 *                                         display name.
	 */
	private function resolveRoutingGroup(string $userId): array {
		$primaryGroupId = Dashboard::DEFAULT_GROUP_ID;
		$primaryGroupName = $this->sources->adminTemplateService->resolvePrimaryGroupDisplayName(
			groupId: Dashboard::DEFAULT_GROUP_ID
		);
		if ($userId !== '') {
			$primaryGroupId = $this->sources->adminTemplateService->resolvePrimaryGroup(
				userId: $userId
			);
			$primaryGroupName = $this->sources->adminTemplateService->resolvePrimaryGroupDisplayName(
				groupId: $primaryGroupId
			);
		}

		return [
			'id' => $primaryGroupId,
			'name' => $primaryGroupName,
		];
	}//end resolveRoutingGroup()

	/**
	 * The viewer's Nextcloud timezone, which a clock without its own zone
	 * shows (REQ-CLOCK-002), or '' when it is unknown.
	 *
	 * @param string $userId The user, or '' when nobody is logged in.
	 *
	 * @return string The IANA timezone name, or ''.
	 *
	 * @spec openspec/specs/clock-weather-widgets/spec.md
	 */
	private function userTimezone(string $userId): string {
		if ($userId === '' || $this->settings->config === null) {
			return '';
		}

		return $this->settings->config->getUserValue(userId: $userId, appName: 'core', key: 'timezone', default: '');
	}//end userTimezone()

	/**
	 * Which apps behind the integration widgets are enabled for the
	 * signed-in user, by app id (wiki-widget REQ-WIKI-004).
	 *
	 * @return array<string, bool|string> Whether each app is enabled, or the id it is installed under.
	 *
	 * @spec openspec/changes/wiki-widget/specs/wiki-widget/spec.md#requirement-the-picker-offers-the-wiki-only-where-it-can-work-req-wiki-004
	 * @spec openspec/changes/archive/2026-11-25-dashboard-connections-widget/specs/app-connections/spec.md#requirement-req-lp-conn-005-a-dashboard-shows-the-state-of-its-own-connections
	 */
	private function integrationApps(): array {
		return [
			'openregister'            => $this->isAppEnabledForViewer(appId: 'openregister'),
			'integration_openproject' => $this->isAppEnabledForViewer(appId: 'integration_openproject'),
			'dossiq'                  => $this->enabledFleetAppId(canonical: 'dossiq'),
			'integriq'                => $this->isAppEnabledForViewer(appId: 'integriq'),
			// #3485, #3733: Activity, Talk and FinanceQ behind the activity,
			// communities and spend analytics widgets.
			'activity'                => $this->isAppEnabledForViewer(appId: 'activity'),
			'spreed'                  => $this->isAppEnabledForViewer(appId: 'spreed'),
			'financeq'                => $this->isAppEnabledForViewer(appId: 'financeq'),
			// #3733: Hermiq behind the Assistant widget.
			'hermiq'                  => $this->isAppEnabledForViewer(appId: 'hermiq'),
		];
	}//end integrationApps()

	/**
	 * Whether an app is enabled for the signed-in user. Talk and the apps
	 * behind the integration widgets are optional: when one is absent,
	 * disabled for this user, or the check fails, its widget explains itself
	 * or stays out of the picker (engagement-communities REQ-COMM-004,
	 * wiki-widget REQ-WIKI-004).
	 *
	 * @param string $appId The app id.
	 *
	 * @return bool True when the app is enabled for the viewer.
	 *
	 * @spec openspec/changes/engagement-communities/specs/communities-widget/spec.md#requirement-without-talk-the-widget-explains-itself-req-comm-004
	 * @spec openspec/changes/wiki-widget/specs/wiki-widget/spec.md#requirement-the-picker-offers-the-wiki-only-where-it-can-work-req-wiki-004
	 */
	private function isAppEnabledForViewer(string $appId): bool {
		$user = $this->userSession->getUser();
		if ($user === null || $this->settings->appManager === null) {
			return false;
		}

		try {
			return $this->settings->appManager->isEnabledForUser(appId: $appId, user: $user);
		} catch (Throwable) {
			return false;
		}
	}//end isAppEnabledForViewer()

	/**
	 * The id under which a renamed fleet app is installed and enabled for the
	 * signed-in user, or false. The app is looked up by every name it has had
	 * ({@see FleetAppId}), never by one spelling (assigned-cases-widget REQ-CASES-004).
	 *
	 * @param string $canonical The app's current name.
	 *
	 * @return string|false The installed id, or false.
	 *
	 * @spec openspec/changes/assigned-cases-widget/specs/assigned-cases-widget/spec.md#requirement-the-widget-is-offered-only-with-dossiq-req-cases-004
	 */
	private function enabledFleetAppId(string $canonical): string|false {
		if ($this->settings->appManager === null) {
			return false;
		}

		$installed = FleetAppId::resolve(appManager: $this->settings->appManager, canonical: $canonical);
		if ($installed === null || $this->isAppEnabledForViewer(appId: $installed) === false) {
			return false;
		}

		return $installed;
	}//end enabledFleetAppId()

	/**
	 * Resolve the active session's user id.
	 *
	 * @return string The uid, or an empty string for an anonymous caller.
	 */
	private function resolveUserId(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return '';
		}

		return $user->getUID();
	}//end resolveUserId()

	/**
	 * Split the visible dashboards into the group and user descriptor
	 * lists the initial-state contract expects (REQ-INIT-002).
	 *
	 * User-sourced entries drop the `source` key — the frontend infers it
	 * from the list the descriptor arrived in.
	 *
	 * @param array<int, array{dashboard: Dashboard, source: string}> $visible The visible entries.
	 *
	 * @return array{group: list<array<string, string>>, user: list<array<string, string>>}
	 */
	private function splitDescriptors(array $visible): array {
		$groupDashboards = [];
		$userDashboards = [];
		foreach ($visible as $entry) {
			$dashboard = $entry['dashboard'];
			// Dashboard entity has no icon column today — surface an empty
			// string so the frontend descriptor shape matches REQ-INIT-002.
			$descriptor = [
				'id' => (string)$dashboard->getUuid(),
				'name' => (string)$dashboard->getName(),
				'icon' => '',
				'source' => $entry['source'],
			];

			if ($entry['source'] === Dashboard::SOURCE_USER) {
				unset($descriptor['source']);
				$userDashboards[] = $descriptor;
				continue;
			}

			$groupDashboards[] = $descriptor;
		}

		return [
			'group' => $groupDashboards,
			'user' => $userDashboards,
		];
	}//end splitDescriptors()

	/**
	 * Resolve the dashboard that should open for this request.
	 *
	 * Deep-link override: when the URL carries a slug-chain we try to land
	 * the user on that dashboard before consulting the seven-step
	 * resolver. Failures (path doesn't resolve, not visible, throws) are
	 * swallowed so a stale bookmark still opens *something* instead of
	 * breaking.
	 *
	 * @param string     $userId         The caller's uid (never empty here).
	 * @param string     $deepLink       The slug-chain from the URL, or ''.
	 * @param string     $primaryGroupId The resolved primary group id.
	 * @param array|null $visible        The user's visible dashboards when already read, or null.
	 *
	 * @return array{dashboard: Dashboard, source: string}|null The active
	 *                                                          entry, or
	 *                                                          null.
	 */
	private function resolveActive(
		string $userId,
		string $deepLink,
		string $primaryGroupId,
		?array $visible=null,
	): ?array {
		$active = null;
		if ($deepLink !== '') {
			$active = $this->resolveDeepLink(userId: $userId, deepLink: $deepLink, visible: $visible);
		}

		if ($active !== null) {
			// The page's first load opens this dashboard, not the start page (REQ-DASH-018).
			return $active + ['linked' => true];
		}

		return $this->sources->dashboards->dashboardService->resolveActiveDashboard(
			userId: $userId,
			primaryGroupId: $primaryGroupId,
			visible: $visible
		);
	}//end resolveActive()

	/**
	 * Resolve a deep link to a dashboard the caller may read: the address
	 * `dashboards/<id or uuid>` (REQ-ROUTE-003) or a slug-chain.
	 *
	 * Every failure mode — unresolvable path, dashboard not visible, or a
	 * throwing resolver — returns null after logging, so the caller can
	 * fall back to the default resolver.
	 *
	 * @param string     $userId   The caller's uid.
	 * @param string     $deepLink The address or slug-chain from the URL.
	 * @param array|null $visible  The user's visible dashboards when already read, or null.
	 *
	 * @return array{dashboard: Dashboard, source: string}|null The matched
	 *                                                          entry, or
	 *                                                          null.
	 *
	 * @spec openspec/changes/deep-link-address-in-first-load/tasks.md#task-1
	 */
	private function resolveDeepLink(string $userId, string $deepLink, ?array $visible=null): ?array {
		$active = null;
		try {
			$dashboardId = VisibleDashboards::addressed(
				deepLink: $deepLink,
				visible: $visible,
				read: fn (): array => $this->sources->dashboards->dashboardService->getVisibleToUser(userId: $userId)
			);
			if ($dashboardId === null) {
				$dashboardId = $this->settings->treeService->resolvePath(path: $deepLink)?->getId();
			}

			if ($dashboardId !== null) {
				$active = $this->sources->dashboards->dashboardService->getDashboardForUser(
					dashboardId: $dashboardId,
					userId: $userId
				);
			}
		} catch (Throwable $t) {
			$this->settings->logger->warning(
				message: 'launchpad: deep-link resolution failed for path "{path}": {message}',
				context: [
					'path' => $deepLink,
					'message' => $t->getMessage(),
				]
			);
		}

		if ($active === null) {
			$this->settings->logger->info(
				message: 'launchpad: deep-link path "{path}" not visible — falling back to default resolver',
				context: ['path' => $deepLink]
			);
		}

		return $active;
	}//end resolveDeepLink()

	/**
	 * Derive the initial-state keys that describe the active dashboard.
	 *
	 * Returns the documented empty defaults when nothing is active, so
	 * the contract is fully populated either way.
	 *
	 * The layout leaves out nothing but marks a widget the user's role does
	 * not permit with `isVisible` 0, as the dashboard reads do (REQ-RFP-001).
	 *
	 * @param array{dashboard: Dashboard, source: string}|null $active The active entry.
	 * @param string                                           $userId The user, or '' when nobody is logged in.
	 *
	 * @return array{activeDashboardId: string, dashboardSource: string, layout: array<int, mixed>, deepLinkPath: string}
	 */
	private function describeActive(?array $active, string $userId): array {
		if ($active === null) {
			return [
				'activeDashboardId' => '',
				'dashboardSource' => Dashboard::SOURCE_GROUP,
				'layout' => [],
				'deepLinkPath' => '',
			];
		}

		$activeDashboard = $active['dashboard'];
		$placements = $this->sources->widgetService->getDashboardPlacements(
			dashboardId: $activeDashboard->getId()
		);

		return [
			'activeDashboardId' => (string)$activeDashboard->getUuid(),
			'dashboardSource' => (string)($active['source'] ?? ''),
			'layout' => $this->hideUnpermitted(
				placements: array_map(
					callback: function ($placement) {
						return $placement->jsonSerialize();
					},
					array: $placements
				),
				userId: $userId
			),
			'deepLinkPath' => $this->computeDeepLinkPath(dashboard: $activeDashboard),
		];
	}//end describeActive()

	/**
	 * The serialised placements with the ones the user's role does not
	 * permit marked `isVisible` 0; unchanged when nobody is logged in.
	 *
	 * @param array<int, array<string, mixed>> $placements The serialised placements.
	 * @param string                           $userId     The user, or ''.
	 *
	 * @return array<int, array<string, mixed>> The placements.
	 *
	 * @spec openspec/specs/role-feature-permissions/spec.md
	 */
	private function hideUnpermitted(array $placements, string $userId): array {
		if ($userId === '') {
			return $placements;
		}

		return $this->settings->roleFeaturePerm->hideUnpermittedPlacements(
			placements: $placements,
			userId: $userId
		);
	}//end hideUnpermitted()

	/**
	 * Compute the canonical slug-chain for the active dashboard.
	 *
	 * The frontend reads this to keep the URL in sync (e.g. after a
	 * parent rename, a stale bookmarked path is normalised in-place via
	 * `history.replaceState`). A failure is logged and degrades to an
	 * empty path rather than breaking the render.
	 *
	 * @param Dashboard $dashboard The active dashboard.
	 *
	 * @return string The slug-chain, or '' when it could not be computed.
	 */
	private function computeDeepLinkPath(Dashboard $dashboard): string {
		try {
			return $this->settings->treeService->computePath(
				uuid: (string)$dashboard->getUuid()
			);
		} catch (Throwable $t) {
			$this->settings->logger->warning(
				message: 'launchpad: failed to compute path for active dashboard {uuid}: {message}',
				context: [
					'uuid' => (string)$dashboard->getUuid(),
					'message' => $t->getMessage(),
				]
			);
		}

		return '';
	}//end computeDeepLinkPath()

	/**
	 * Build the workspace content-security policy.
	 *
	 * REQ-VID: the video widget embeds YouTube/Vimeo players in an
	 * `<iframe>`; Nextcloud's default `frame-src 'self'` blocks them, so
	 * the page must explicitly allow the player origins (and their
	 * poster/thumbnail CDNs) or the widget renders an empty/broken frame.
	 * REQ-MMW: the map widget (CnMapWidget) falls back to OpenStreetMap
	 * tiles when no basemap is configured; Nextcloud's default `img-src`
	 * blocks external images, so allow the OSM tile hosts or the map
	 * paints white.
	 *
	 * @return ContentSecurityPolicy The workspace policy.
	 */
	private function buildWorkspaceCsp(): ContentSecurityPolicy {
		$csp = new ContentSecurityPolicy();
		$csp->addAllowedFrameDomain(domain: 'https://www.youtube.com');
		$csp->addAllowedFrameDomain(domain: 'https://www.youtube-nocookie.com');
		$csp->addAllowedFrameDomain(domain: 'https://player.vimeo.com');
		$csp->addAllowedImageDomain(domain: 'https://i.ytimg.com');
		$csp->addAllowedImageDomain(domain: 'https://i.vimeocdn.com');
		$csp->addAllowedImageDomain(domain: 'https://*.tile.openstreetmap.org');

		return $csp;
	}//end buildWorkspaceCsp()

	/**
	 * Render the anonymous read-only public-share page.
	 *
	 * Boots the standalone `launchpad-public` SPA (renderAs public — no
	 * Nextcloud login chrome). The SPA reads the token from the `/s/{token}`
	 * URL itself, fetches the shared dashboard from `/s/{token}/data`, and
	 * renders it read-only. The route is #[PublicPage] so no login is required;
	 * the token is validated server-side by the data endpoint (invalid/revoked/
	 * expired ⇒ 404 there, password ⇒ 401). The token is therefore not a method
	 * parameter here — it needs no server-side handling on the page route.
	 *
	 * The image CSP is widened to `data:` so the bundled NL Design tile icons
	 * (base64 SVG data URIs) render for anonymous visitors too.
	 *
	 * Rate-limit rationale: this is the public share page — one of only four
	 * rendered public pages in the fleet (ADR-081). The share TOKEN is checked by
	 * PublicShareController, which already has brute-force protection wired
	 * through PublicShareService::registerAttempt(); this is just the shell that
	 * hosts it, so a volume ceiling is the right control and it is deliberately
	 * generous — a recipient reloading the page must not be what trips it.
	 *
	 * @return TemplateResponse The public page response.
	 *
	 * @spec openspec/changes/dashboard-public-share/specs/dashboard-public-share/spec.md
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 120, period: 60)]
	public function publicShare(): TemplateResponse {
		return $this->publicPage();
	}//end publicShare()

	/**
	 * Render the public start page, `/apps/launchpad/start` (sharing-public-start-page D3).
	 *
	 * Signed-out visitors on the plain login page are sent here by
	 * {@see \OCA\LaunchPad\Listener\PublicStartRedirectListener}. The page is
	 * the public-share page for the link an administrator chose, with its
	 * token handed over as initial state and a "Sign in" bar on top; the data
	 * still comes from `/s/{token}/data`, so the read-only guards of REQ-PSHR
	 * apply unchanged. When the start page is off, or its link was revoked,
	 * protected or has expired, the visitor goes to the login form with
	 * `direct=1`, which never sends them back here.
	 *
	 * A signed-in user never sees it: `/start` is also the address of the
	 * dashboard with the slug `start` (the default group's start page,
	 * REQ-DWB-008), which the workspace puts in the address bar, so a reload
	 * there opens the workspace as the root does (REQ-PSP-004): the user's own
	 * start page when they chose one, else that start page.
	 *
	 * Rate limit: the same generous volume ceiling as {@see self::publicShare()}.
	 *
	 * @return TemplateResponse|RedirectResponse The start page, the workspace, or the login form.
	 *
	 * @spec openspec/changes/sharing-public-start-page/specs/dashboard-public-share/spec.md#requirement-signed-out-visitors-land-on-the-start-page-req-psp-002
	 * @spec openspec/changes/sharing-public-start-page/specs/dashboard-public-share/spec.md#requirement-the-start-page-offers-a-way-in-for-staff-req-psp-003
	 * @spec openspec/changes/signed-in-start-opens-own-start-page/specs/dashboard-public-share/spec.md
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 120, period: 60)]
	public function start(): TemplateResponse|RedirectResponse {
		if ($this->userSession->isLoggedIn() === true) {
			return $this->index();
		}

		$share = $this->settings->publicStartPage->active();
		if ($share === null) {
			return new RedirectResponse(
				redirectURL: $this->settings->urlGenerator->linkToRoute(routeName: 'core.login.showLoginForm', arguments: ['direct' => 1])
			);
		}

		(new InitialStateBuilder(initialState: $this->sources->initialState, page: Page::PUBLIC_START))
			->setPublicStartToken((string)$share->getToken())
			->apply();

		// Board LpPublic: the start page carries its own bar (organisation,
		// page name, the way in for staff), so it renders without Nextcloud's
		// public-page header and footer; under them it showed two headers in a
		// boxed column.
		return $this->publicPage(default: TemplateResponse::RENDER_AS_BASE);
	}//end start()

	/**
	 * The anonymous read-only page that boots `launchpad-public`.
	 *
	 * @param string $default The layout without the kiosk flag: Nextcloud's public
	 *                        page for a share link, the bare page for the start page.
	 *
	 * @return TemplateResponse The public page response.
	 *
	 * @spec openspec/specs/dashboard-public-share/spec.md#requirement-the-start-page-offers-a-way-in-for-staff-req-psp-003
	 */
	private function publicPage(string $default=TemplateResponse::RENDER_AS_PUBLIC): TemplateResponse {
		$this->addAssets(script: 'launchpad-public');
		$this->settings->imageHosts?->provideImageSites();

		$response = new TemplateResponse(
			appName: Application::APP_ID,
			templateName: 'public',
			params: [],
			renderAs: $this->kioskRenderAs(default: $default)
		);

		$csp = new ContentSecurityPolicy();
		$csp->addAllowedImageDomain(domain: 'data:');
		// A shared dashboard may contain a map widget, which falls back to
		// OpenStreetMap tiles when no basemap is configured (see index()).
		$csp->addAllowedImageDomain(domain: 'https://*.tile.openstreetmap.org');
		$response->setContentSecurityPolicy(csp: $csp);

		return $response;
	}//end publicPage()

	/**
	 * The page layout: without any Nextcloud chrome (header, navigation)
	 * when the request carries `kiosk=1` (REQ-KIOSK-001), else the default.
	 * The flag only changes the layout; every access check runs unchanged.
	 *
	 * @param string $default The layout without the flag.
	 *
	 * @return string The layout to render as.
	 */
	private function kioskRenderAs(string $default): string {
		if ($this->request->getParam(key: 'kiosk') === '1') {
			return TemplateResponse::RENDER_AS_BASE;
		}

		return $default;
	}//end kioskRenderAs()

	/**
	 * Add an app script and the app stylesheet to the page.
	 *
	 * @param string $script The script, `launchpad-main` or `launchpad-public`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/runtime-shell/spec.md
	 */
	protected function addAssets(string $script): void {
		Util::addScript(application: Application::APP_ID, file: $script);
		foreach (self::stylesFor(script: $script) as $style) {
			Util::addStyle(application: Application::APP_ID, file: $style);
		}

		$preloads = new WorkspaceStylesheets(urlGenerator: $this->settings->urlGenerator, appManager: $this->settings->appManager);
		foreach ($preloads->preloads(script: $script) as $link) {
			Util::addHeader(tag: 'link', attributes: $link);
		}
	}//end addAssets()

	/**
	 * The app stylesheets a page with this script links, in order.
	 *
	 * The Workspace links only `launchpad` and preloads the rest (WorkspaceStylesheets).
	 * The public page and the kiosk screen link nextcloud-vue's stylesheet (`css/nextcloud-vue.css`,
	 * copied there by the build) instead of launchpad-main inserting its ~1 MB
	 * as text from JavaScript: the browser keeps a linked sheet parsed between
	 * page loads, which took ~30-100 ms off every warm Workspace load. The
	 * script's own components' styles come last, from `css/<script>.css`, which
	 * the build extracts from the bundle for the same reason.
	 *
	 * @param string $script The script, `launchpad-main`, `launchpad-public` or `launchpad-kiosk`.
	 *
	 * @return array<int, string> The stylesheet names under css/.
	 *
	 * @spec openspec/specs/runtime-shell/spec.md
	 */
	public static function stylesFor(string $script): array {
		if ($script === 'launchpad-main') {
			return ['launchpad'];
		}

		if (in_array(needle: $script, haystack: ['launchpad-public', 'launchpad-kiosk'], strict: true) === true) {
			return ['nextcloud-vue', 'launchpad', $script];
		}

		return ['launchpad'];
	}//end stylesFor()

}//end class
