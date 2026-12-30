<?php

/**
 * ActiveDashboardResolver
 *
 * Finds the dashboard a page request opens from its deep link, and describes
 * it for the initial state.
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

use OCA\LaunchPad\Db\Dashboard;
use Throwable;

/**
 * Resolves and describes the dashboard a page request opens.
 *
 * @spec openspec/specs/runtime-shell/spec.md
 */
class ActiveDashboardResolver {

	/**
	 * Constructor.
	 *
	 * @param PageSources         $sources  The initial state, widget, dashboard and admin template services.
	 * @param PageSettingsSources $settings The role feature, tree and admin settings services and the logger.
	 */
	public function __construct(
		private readonly PageSources $sources,
		private readonly PageSettingsSources $settings,
	) {
	}//end __construct()

	/**
	 * The initial state when no dashboard is active.
	 */
	private const NOTHING_ACTIVE = [
		'activeDashboardId' => '',
		'dashboardSource' => Dashboard::SOURCE_GROUP,
		'layout' => [],
		'deepLinkPath' => '',
	];

	/**
	 * Resolve a deep link to a dashboard the caller may read: the address
	 * `dashboards/<id or uuid>` (REQ-ROUTE-003) or a slug-chain.
	 *
	 * Every failure mode — unresolvable path, dashboard not visible, or a
	 * throwing resolver — returns null after logging, so the caller can
	 * fall back to the default resolver.
	 *
	 * @param DeepLinkRequest $request The deep link and its caller.
	 *
	 * @return array{dashboard: Dashboard, source: string}|null The matched
	 *                                                          entry, or
	 *                                                          null.
	 *
	 * @spec openspec/changes/deep-link-address-in-first-load/tasks.md#task-1
	 */
	public function deepLink(DeepLinkRequest $request): ?array {
		$active = null;
		try {
			$active = $this->readableAt(request: $request);
		} catch (Throwable $t) {
			$this->settings->logger->warning(
				message: 'launchpad: deep-link resolution failed for path "{path}": {message}',
				context: ['path' => $request->deepLink, 'message' => $t->getMessage()]
			);
		}

		if ($active === null) {
			$this->logNotVisible(path: $request->deepLink);
		}

		return $active;
	}//end deepLink()

	/**
	 * Log that a deep link opens nothing the caller may read.
	 *
	 * @param string $path The deep link.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/deep-link-address-in-first-load/tasks.md#task-1
	 */
	private function logNotVisible(string $path): void {
		$this->settings->logger->info(
			message: 'launchpad: deep-link path "{path}" not visible — falling back to default resolver',
			context: ['path' => $path]
		);
	}//end logNotVisible()

	/**
	 * The dashboard a deep link names, when the caller may read it.
	 *
	 * @param DeepLinkRequest $request The deep link and its caller.
	 *
	 * @return array{dashboard: Dashboard, source: string}|null The entry, or null.
	 *
	 * @spec openspec/changes/deep-link-address-in-first-load/tasks.md#task-1
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) VisibleDashboards is a stateless helper of pure functions.
	 */
	private function readableAt(DeepLinkRequest $request): ?array {
		$dashboards  = $this->sources->dashboards->dashboardService;
		$dashboardId = VisibleDashboards::addressed(
			deepLink: $request->deepLink,
			visible: $request->visible,
			read: fn (): array => $dashboards->getVisibleToUser(userId: $request->userId)
		);
		if ($dashboardId === null) {
			$dashboardId = $this->settings->treeService->resolvePath(path: $request->deepLink)?->getId();
		}

		if ($dashboardId === null) {
			return null;
		}

		return $dashboards->getDashboardForUser(dashboardId: $dashboardId, userId: $request->userId);
	}//end readableAt()

	/**
	 * Derive the initial-state keys that describe the active dashboard.
	 *
	 * Returns the documented empty defaults when nothing is active, so
	 * the contract is fully populated either way.
	 *
	 * @param array{dashboard: Dashboard, source: string}|null $active The active entry.
	 * @param string                                           $userId The user, or '' when nobody is logged in.
	 *
	 * @return array{activeDashboardId: string, dashboardSource: string, layout: array<int, mixed>, deepLinkPath: string}
	 *
	 * @spec openspec/specs/runtime-shell/spec.md
	 */
	public function describe(?array $active, string $userId): array {
		if ($active === null) {
			return self::NOTHING_ACTIVE;
		}

		$activeDashboard = $active['dashboard'];

		return [
			'activeDashboardId' => (string)$activeDashboard->getUuid(),
			'dashboardSource' => (string)($active['source'] ?? ''),
			'layout' => $this->layoutOf(dashboard: $activeDashboard, userId: $userId),
			'deepLinkPath' => $this->pathOf(dashboard: $activeDashboard),
		];
	}//end describe()

	/**
	 * The serialised placements of a dashboard. It leaves out nothing but
	 * marks a widget the user's role does not permit with `isVisible` 0, as
	 * the dashboard reads do (REQ-RFP-001).
	 *
	 * @param Dashboard $dashboard The dashboard.
	 * @param string    $userId    The user, or '' when nobody is logged in.
	 *
	 * @return array<int, array<string, mixed>> The placements.
	 *
	 * @spec openspec/specs/role-feature-permissions/spec.md
	 */
	private function layoutOf(Dashboard $dashboard, string $userId): array {
		$placements = array_map(
			callback: fn ($placement) => $placement->jsonSerialize(),
			array: $this->sources->widgetService->getDashboardPlacements(dashboardId: $dashboard->getId())
		);

		return $this->hideUnpermitted(placements: $placements, userId: $userId);
	}//end layoutOf()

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
	 *
	 * @spec openspec/specs/runtime-shell/spec.md
	 */
	public function pathOf(Dashboard $dashboard): string {
		$uuid = (string)$dashboard->getUuid();
		try {
			return $this->settings->treeService->computePath(uuid: $uuid);
		} catch (Throwable $t) {
			$this->settings->logger->warning(
				message: 'launchpad: failed to compute path for active dashboard {uuid}: {message}',
				context: ['uuid' => $uuid, 'message' => $t->getMessage()]
			);
		}

		return '';
	}//end pathOf()
}//end class
