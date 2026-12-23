<?php

/**
 * DashboardResolver
 *
 * Service for resolving the effective dashboard for a user.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Service for resolving the effective dashboard for a user.
 */
class DashboardResolver {
	/**
	 * The user whose permission level buildResult() reports; NULL for none.
	 *
	 * @var string|null
	 */
	private ?string $userId = null;

	/**
	 * Constructor
	 *
	 * @param DashboardMapper $dashboardMapper Dashboard mapper.
	 * @param WidgetPlacementMapper $placementMapper Widget placement mapper.
	 * @param PermissionService $permissions The one implementation of the
	 *                                       effective permission level a
	 *                                       user holds on a dashboard.
	 * @param DashboardShareService|null $shareService Share service used to
	 *                                                 resolve dashboards
	 *                                                 shared WITH the user
	 *                                                 (REQ-SHARE-002).
	 *                                                 Nullable so legacy
	 *                                                 positional test
	 *                                                 construction keeps
	 *                                                 working; a null
	 *                                                 service simply yields
	 *                                                 no shared dashboards.
	 */
	public function __construct(
		private readonly DashboardMapper $dashboardMapper,
		private readonly WidgetPlacementMapper $placementMapper,
		private readonly PermissionService $permissions,
		private readonly ?DashboardShareService $shareService = null,
	) {
	}//end __construct()

	/**
	 * Try to get the user's active dashboard.
	 *
	 * @param string $userId The user ID.
	 *
	 * @return array|null The dashboard result or null.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-18
	 */
	public function tryGetActiveDashboard(string $userId): array|null {
		try {
			$dashboard = $this->dashboardMapper->findActiveByUserId(
				userId: $userId
			);

			return $this->resultWithPlacements(dashboard: $dashboard, userId: $userId);
		} catch (DoesNotExistException) {
			return null;
		}
	}//end tryGetActiveDashboard()

	/**
	 * Try to activate an existing user dashboard.
	 *
	 * @param string $userId The user ID.
	 *
	 * @return array|null The dashboard result or null.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-18
	 */
	public function tryActivateExistingDashboard(string $userId): array|null {
		$userDashboards = $this->dashboardMapper->findByUserId(
			userId: $userId
		);
		if (empty($userDashboards) === true) {
			return null;
		}

		$dashboard = $userDashboards[0];
		$this->dashboardMapper->setActive(
			$dashboard->getId(),
			userId: $userId
		);
		$dashboard->setIsActive(1);

		return $this->resultWithPlacements(dashboard: $dashboard, userId: $userId);
	}//end tryActivateExistingDashboard()

	/**
	 * Resolve the permission level of every dashboard SHARED with the user.
	 *
	 * Thin pass-through to {@see DashboardShareService::resolveSharedDashboards()}
	 * so the resolver owns one place where "what is shared with me" is asked.
	 * Keys are dashboard IDs, values the most permissive level the user was
	 * granted (direct user share vs. group share). Returns an empty map when
	 * no share service is wired.
	 *
	 * @param string $userId The user ID.
	 * @param array<string> $userGroupIds The user's Nextcloud group IDs.
	 *
	 * @return array<int, string> Map of dashboardId => permission level.
	 *
	 * @spec openspec/specs/dashboard-sharing/spec.md
	 */
	public function findSharedLevels(string $userId, array $userGroupIds): array {
		if ($this->shareService === null) {
			return [];
		}

		$levels = $this->shareService->resolveSharedDashboards(
			userId: $userId,
			groupIds: $userGroupIds
		);

		// Deterministic order so "the first shared dashboard" is stable
		// across requests (the map comes back in share-row order).
		ksort($levels);

		return $levels;
	}//end findSharedLevels()

	/**
	 * List the dashboards shared WITH a user as source-tagged entries.
	 *
	 * Mirrors the `{dashboard, source}` shape produced by
	 * {@see \OCA\LaunchPad\Db\DashboardMapper::findVisibleToUser()} so callers
	 * can concatenate the two sets. Dashboards the user already owns are
	 * skipped — ownership is a stronger claim than a share, and the caller
	 * dedupes by UUID anyway. Rows whose dashboard was deleted while the
	 * share row survived are skipped silently.
	 *
	 * @param string $userId The user ID.
	 * @param array<string> $userGroupIds The user's Nextcloud group IDs.
	 *
	 * @return array<int, array{dashboard: Dashboard, source: string}>
	 *
	 * @spec openspec/specs/dashboard-sharing/spec.md
	 */
	public function findSharedDashboards(string $userId, array $userGroupIds): array {
		$levels = $this->findSharedLevels(
			userId: $userId,
			userGroupIds: $userGroupIds
		);
		$entries = [];

		foreach (array_keys($levels) as $dashboardId) {
			$dashboard = $this->sharedDashboard(dashboardId: (int)$dashboardId, userId: $userId);
			if ($dashboard !== null) {
				$entries[] = [
					'dashboard' => $dashboard,
					'source' => Dashboard::SOURCE_SHARED,
				];
			}
		}

		return $entries;
	}//end findSharedDashboards()

	/**
	 * A dashboard shared with the user; null for an orphaned share row
	 * (the cleanup job reaps these) or a dashboard the user owns.
	 *
	 * @param int    $dashboardId The shared dashboard ID.
	 * @param string $userId      The user ID.
	 *
	 * @return Dashboard|null The dashboard, or null.
	 */
	private function sharedDashboard(int $dashboardId, string $userId): Dashboard|null {
		try {
			$dashboard = $this->dashboardMapper->find(id: $dashboardId);
		} catch (DoesNotExistException) {
			return null;
		}

		if ($dashboard->getUserId() === $userId) {
			return null;
		}

		return $dashboard;
	}//end sharedDashboard()

	/**
	 * A copy of this resolver whose results report the permission level the
	 * given user holds. The resolver itself is left as it was.
	 *
	 * @param string $userId The acting user.
	 *
	 * @return static The copy bound to the user.
	 *
	 * @spec openspec/specs/permissions/spec.md#requirement-group-dashboard-editing-by-admins-and-group-admins-req-perm-012
	 */
	public function forUser(string $userId): static {
		$bound         = clone $this;
		$bound->userId = $userId;

		return $bound;
	}//end forUser()

	/**
	 * Build a standard dashboard result array. The permission level is the
	 * one the bound user holds (see forUser()), so a group dashboard reads
	 * `full` for a Nextcloud admin, a LaunchPad Admin or Editor and the
	 * group's admins (REQ-PERM-012), the same answer the write checks give.
	 *
	 * @param Dashboard $dashboard  The dashboard.
	 * @param array     $placements The placements.
	 *
	 * @return array The result array.
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function buildResult(
		Dashboard $dashboard,
		array $placements,
	): array {
		$permissionLevel = $this->permissions->getEffectivePermissionLevel(
			dashboard: $dashboard,
			userId: $this->userId
		);

		return [
			'dashboard' => $dashboard,
			'placements' => $placements,
			'permissionLevel' => $permissionLevel,
		];
	}//end buildResult()

	/**
	 * The result for a dashboard with its placements and its effective
	 * permission level.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 * @param string    $userId    The acting user.
	 *
	 * @return array{dashboard: Dashboard, placements: array, permissionLevel: string}
	 */
	private function resultWithPlacements(Dashboard $dashboard, string $userId): array {
		return $this->forUser(userId: $userId)->buildResult(
			dashboard: $dashboard,
			placements: $this->placementsOf(dashboard: $dashboard)
		);
	}//end resultWithPlacements()

	/**
	 * The widget placements of a dashboard.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 *
	 * @return array The placements.
	 */
	private function placementsOf(Dashboard $dashboard): array {
		return $this->placementMapper->findByDashboardId(
			dashboardId: $dashboard->getId()
		);
	}//end placementsOf()
}//end class
