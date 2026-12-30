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
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) VisibleDashboards is a stateless helper of pure functions.
	 */
	public function deepLink(string $userId, string $deepLink, ?array $visible=null): ?array {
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
	}//end deepLink()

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
	 *
	 * @spec openspec/specs/runtime-shell/spec.md
	 */
	public function describe(?array $active, string $userId): array {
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
			'deepLinkPath' => $this->pathOf(dashboard: $activeDashboard),
		];
	}//end describe()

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
	}//end pathOf()
}//end class
