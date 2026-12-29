<?php

/**
 * WorkspaceInitialState
 *
 * Fills the workspace page's initial-state contract (REQ-INIT-001,
 * REQ-INIT-002) through an {@see \OCA\LaunchPad\Service\InitialStateBuilder}
 * for {@see \OCA\LaunchPad\Service\InitialState\Page::WORKSPACE}: the
 * dashboard descriptors and the reader's settings, search, launch and boot
 * reads that PageController::index() resolved.
 *
 * @category  Controller
 * @package   OCA\LaunchPad\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use OCA\LaunchPad\Service\AdminSettingsService;
use OCA\LaunchPad\Service\InitialState\Page;
use OCA\LaunchPad\Service\InitialStateBuilder;
use OCP\IUserSession;

/**
 * Fills the workspace page's initial-state contract from what the page controller read.
 */
final class WorkspaceInitialState {

	/**
	 * Constructor.
	 *
	 * @param PageSources         $sources     The page's readers, initial state included
	 * @param PageSettingsSources $settings    The settings-side readers
	 * @param IUserSession        $userSession The reader's session
	 */
	public function __construct(
		private readonly PageSources $sources,
		private readonly PageSettingsSources $settings,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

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
	public function apply(string $userId, array $inputs, array $read): void {
		$builder = new InitialStateBuilder(initialState: $this->sources->initialState, page: Page::WORKSPACE);

		$this->addDashboardState(builder: $builder, read: $read);
		$this->addReaderState(builder: $builder, userId: $userId, inputs: $inputs, read: $read);
		$builder->apply();
	}//end apply()

	/**
	 * Add the widgets, routing group and dashboard descriptors to the initial state.
	 *
	 * @param InitialStateBuilder  $builder The builder being filled
	 * @param array<string, mixed> $read    The reads index() resolved
	 *
	 * @return void
	 *
	 * @spec openspec/specs/runtime-shell/spec.md
	 */
	private function addDashboardState(InitialStateBuilder $builder, array $read): void {
		[
			'settings'       => $settings,
			'widgets'        => $widgets,
			'allowedWidgets' => $allowedWidgets,
			'routingGroup'   => $routingGroup,
			'isAdmin'        => $isAdmin,
			'activeState'    => $activeState,
			'descriptors'    => $descriptors,
		] = $read;

		$builder
			->setWidgets($widgets)
			->setPrimaryGroup($routingGroup['id'])
			->setPrimaryGroupName($routingGroup['name'])
			->setIsAdmin($isAdmin)
			->setActiveDashboardId($activeState['activeDashboardId'])
			->setDashboardSource($activeState['dashboardSource'])
			->setGroupDashboards($descriptors['group'])
			->setUserDashboards($descriptors['user'])
			->setAllowUserDashboards($this->sources->dashboards->dashboardService->getAllowUserDashboards())
			->setAllowedWidgets($allowedWidgets)
			->setDeepLinkPath($activeState['deepLinkPath'])
			->setPinnedCommunities($settings['pinnedCommunities'] ?? []);
	}//end addDashboardState()

	/**
	 * Add the reader's settings, search, launch and boot reads to the initial state.
	 *
	 * @param InitialStateBuilder  $builder The builder being filled
	 * @param string               $userId  The reader's id, '' when anonymous
	 * @param array<string, mixed> $inputs  The first-paint inputs
	 * @param array<string, mixed> $read    The reads index() resolved
	 *
	 * @return void
	 *
	 * @spec openspec/specs/runtime-shell/spec.md
	 */
	private function addReaderState(InitialStateBuilder $builder, string $userId, array $inputs, array $read): void {
		[
			'settings'  => $settings,
			'visible'   => $visible,
			'active'    => $active,
			'bootReads' => $bootReads,
		] = $read;

		// Tile-quick-search REQ-QSEARCH-004: the admin-configured no-match
		// fallback target; `getSettings()` already resolves the safe 'none'
		// default when unset/invalid, so this never throws.
		$builder
			->setQuicksearchFallbackTarget((string)($settings['quicksearchFallbackTarget'] ?? AdminSettingsService::DEFAULT_QUICKSEARCH_FALLBACK_TARGET))
			->setSearchShortcuts($this->settings->searchShortcuts->getShortcuts())
			->setCustomCss($inputs['customCss'])
			->setTelemetry(filters: ($settings['filterTelemetryEnabled'] ?? false) === true, views: $this->settings->analytics?->isGloballyEnabled() ?? true)
			->setSharingPolicy(...$this->sources->dashboards->sharingPolicy(userId: $userId))
			->setTileLaunchOptions(schemes: (array)($settings['tileAllowedSchemes'] ?? []), templates: (array)($settings['ssoLaunchTemplates'] ?? []))
			->setOnOfficeNetwork(($settings['currentAddressInOfficeNetworks'] ?? false) === true)
			->setLegacyWidgetBridge(($settings['legacyWidgetBridgeEnabled'] ?? false) === true)
			->setImageSites($this->settings->imageHosts?->imageSites())
			->setTalkEnabled((new ViewerApps(userSession: $this->userSession, appManager: $this->settings->appManager))->isEnabled(appId: 'spreed'))
			->setIntegrationApps($inputs['apps'])
			->setUserTimezone($inputs['timezone'])
			->setFooter(...$this->sources->dashboards->footerState(dashboard: $active['dashboard'] ?? null, userId: $userId))
			->setDashboardFirstLoad($inputs['firstLoad'])
			->setWorkspaceBootReads($bootReads)
			->setShellReads(reads: $this->sources->shell->firstLoad(userId: $userId, visible: $visible))
			->setWorkspaceApiReads($inputs['apiReads']);
	}//end addReaderState()
}//end class
