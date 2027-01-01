<?php

/**
 * PermissionAccessResolution
 *
 * The access-level resolution, ownership and acknowledgement checks of
 * PermissionService, kept in a trait so the service stays within the
 * method-count limit.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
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

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Exception\ForbiddenException;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Resolves who may do what with a dashboard or placement. Used by
 * PermissionService, which supplies the mappers, the group manager and the
 * per-level checks.
 */
trait PermissionAccessResolution {

	/**
	 * The permission level of the template a dashboard is based on; NULL
	 * when it is not based on one or the template was deleted.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 *
	 * @return string|null The template's permission level.
	 */
	private function templatePermissionLevel(Dashboard $dashboard): ?string {
		if ($dashboard->getBasedOnTemplate() === null) {
			return null;
		}

		$template = $this->findDashboard(dashboardId: $dashboard->getBasedOnTemplate());
		if ($template === null) {
			// Template deleted, use dashboard's level.
			return null;
		}

		return $template->getPermissionLevel();
	}//end templatePermissionLevel()

	/**
	 * Resolve the effective permission level a user has on a dashboard:
	 *  - If the user is the owner, returns the dashboard's effective level.
	 *  - If a share applies (direct or via group), returns that share's level.
	 *  - For an admin template served to the user, the template's level
	 *    capped at add_only (never full).
	 *  - Otherwise returns null (no access).
	 *
	 * Pass either a dashboard id or an already-loaded dashboard entity.
	 *
	 * @param string $userId The user id.
	 * @param int|null $dashboardId The dashboard id (optional if $dashboard given).
	 * @param Dashboard|null $dashboard The dashboard entity (optional if $dashboardId given).
	 *
	 * @return string|null The permission level or null when no access.
	 *
	 * @spec openspec/specs/permissions/spec.md
	 */
	public function resolveAccessLevel(
		string $userId,
		?int $dashboardId = null,
		?Dashboard $dashboard = null,
	): ?string {
		$dashboard = ($dashboard ?? $this->findDashboard(dashboardId: $dashboardId));
		if ($dashboard === null) {
			return null;
		}

		// Group-shared dashboards bypass the ownership-vs-share path:
		// visibility is by group membership, not by per-row sharing
		// (REQ-DASH-014). An admin template is read by Nextcloud
		// admins only: it is a starting point, never served.
		return match ($dashboard->getType()) {
			Dashboard::TYPE_GROUP_SHARED => $this->groupSharedAccessLevel(userId: $userId, dashboard: $dashboard),
			Dashboard::TYPE_ADMIN_TEMPLATE => $this->adminTemplateAccessLevel(userId: $userId, template: $dashboard),
			default => $this->ownedOrSharedAccessLevel(userId: $userId, dashboard: $dashboard),
		};
	}//end resolveAccessLevel()

	/**
	 * The access level on a personal dashboard: its effective level for
	 * the owner, the shared level for anyone else.
	 *
	 * @param string    $userId    The user ID.
	 * @param Dashboard $dashboard The dashboard.
	 *
	 * @return string|null The access level, or NULL for no access.
	 */
	private function ownedOrSharedAccessLevel(string $userId, Dashboard $dashboard): ?string {
		if ($dashboard->getUserId() === $userId) {
			return $this->getEffectivePermissionLevel(
				dashboard: $dashboard,
				userId: $userId
			);
		}

		return $this->sharedAccessLevel(userId: $userId, dashboard: $dashboard);
	}//end ownedOrSharedAccessLevel()

	/**
	 * The access level on a group-shared dashboard: its effective level
	 * for members of its group (everyone for the default group) and for
	 * admins, NULL for anyone else.
	 *
	 * @param string    $userId    The user ID.
	 * @param Dashboard $dashboard The group-shared dashboard.
	 *
	 * @return string|null The access level, or NULL for no access.
	 */
	private function groupSharedAccessLevel(string $userId, Dashboard $dashboard): ?string {
		if ($this->groupAccess->reaches(userId: $userId, dashboard: $dashboard) === false) {
			return null;
		}

		return $this->getEffectivePermissionLevel(
			dashboard: $dashboard,
			userId: $userId
		);
	}//end groupSharedAccessLevel()

	/**
	 * The access level a user holds on someone else's dashboard through a
	 * user or group share, NULL when it is not shared with them.
	 *
	 * @param string    $userId    The user ID.
	 * @param Dashboard $dashboard The dashboard.
	 *
	 * @return string|null The shared access level.
	 */
	private function sharedAccessLevel(string $userId, Dashboard $dashboard): ?string {
		$shares = $this->shareService->resolveSharedDashboards(
			userId: $userId,
			groupIds: $this->adminTemplateService->getUserGroupIdsFor(
				userId: $userId
			)
		);

		return $shares[$dashboard->getId()] ?? null;
	}//end sharedAccessLevel()

	/**
	 * Verify user owns a dashboard.
	 *
	 * @param string $userId The user ID.
	 * @param int $dashboardId The dashboard ID.
	 *
	 * @return Dashboard The verified dashboard.
	 *
	 * @throws \Exception If access is denied.
	 *
	 * @spec openspec/specs/permissions/spec.md
	 */
	public function verifyDashboardOwnership(
		string $userId,
		int $dashboardId,
	): Dashboard {
		$dashboard = $this->dashboardMapper->find(id: $dashboardId);

		if ($dashboard->getUserId() !== $userId) {
			throw new ForbiddenException(message: 'Access denied');
		}

		return $dashboard;
	}//end verifyDashboardOwnership()

	/**
	 * Whether the user may set/change/clear the mandatory-read
	 * acknowledgement requirement on a placement: a Nextcloud admin, a
	 * LaunchPad admin, or the author of the announcement. Once a placement
	 * carries an announcement key the author is the owner of the
	 * announcement's admin template, or, without a template, the owner of
	 * the first placement that carried the key; a recipient of a copy is not
	 * the author. Before that, the owner of the placement's dashboard may set
	 * a requirement. A non-author MUST be rejected (REQ-ACK-001, ADR-005).
	 * Returns false when the placement or its dashboard is missing.
	 *
	 * @param string $userId The acting user ID.
	 * @param int $placementId The placement ID.
	 *
	 * @return bool True when the user may manage the requirement.
	 *
	 * @spec openspec/changes/dashboard-acknowledgements/specs/dashboard-acknowledgements/spec.md
	 */
	public function canManageAcknowledgement(
		string $userId,
		int $placementId,
	): bool {
		if ($this->groupManager->isAdmin(userId: $userId) === true
			|| $this->roleService->isAdmin(userId: $userId) === true
		) {
			return true;
		}

		$placed = $this->findPlacedWidget(placementId: $placementId);
		if ($placed === null) {
			return false;
		}

		$key = (string)$placed->placement->getAnnouncementKey();
		if ($key === '') {
			return $placed->dashboard->getUserId() === $userId;
		}

		return $this->announcementAuthor(announcementKey: $key) === $userId;
	}//end canManageAcknowledgement()

	/**
	 * The author of an announcement: the owner of the admin template that
	 * carries the key, or, without one, the owner of the placement with the
	 * lowest id (the original; copies and forks are created later).
	 *
	 * @param string $announcementKey The announcement identity.
	 *
	 * @return string|null The author's user id, or null.
	 */
	private function announcementAuthor(string $announcementKey): ?string {
		$original = null;
		foreach ($this->placementMapper->findByAnnouncementKey(announcementKey: $announcementKey) as $placement) {
			$dashboard = $this->findDashboard(dashboardId: $placement->getDashboardId());
			if ($dashboard === null) {
				continue;
			}

			if ($dashboard->getType() === Dashboard::TYPE_ADMIN_TEMPLATE) {
				return $dashboard->getUserId();
			}

			if ($this->isEarlierCopy(placement: $placement, original: $original) === true) {
				$original = [$placement->getId(), $dashboard->getUserId()];
			}
		}

		return $original[1] ?? null;
	}//end announcementAuthor()

	/**
	 * Whether a placement is an earlier copy of the announcement than the
	 * earliest one seen so far.
	 *
	 * @param WidgetPlacement           $placement The placement.
	 * @param array{0: int, 1: string}|null $original The earliest copy so far: [placement id, owner].
	 *
	 * @return bool TRUE when it is the first or an earlier copy.
	 */
	private function isEarlierCopy(WidgetPlacement $placement, ?array $original): bool {
		return $original === null || $placement->getId() < $original[0];
	}//end isEarlierCopy()

	/**
	 * Find a dashboard by id, NULL when it does not exist.
	 *
	 * @param int|null $dashboardId The dashboard ID.
	 *
	 * @return Dashboard|null The dashboard.
	 */
	private function findDashboard(?int $dashboardId): ?Dashboard {
		if ($dashboardId === null) {
			// No dashboard id (an unknown placement): there is nothing to find.
			return null;
		}

		try {
			return $this->dashboardMapper->find(id: $dashboardId);
		} catch (DoesNotExistException) {
			return null;
		}
	}//end findDashboard()

	/**
	 * Find a placement by id, NULL when it does not exist.
	 *
	 * @param int $placementId The placement ID.
	 *
	 * @return WidgetPlacement|null The placement.
	 */
	private function findPlacement(int $placementId): ?WidgetPlacement {
		try {
			return $this->placementMapper->find(id: $placementId);
		} catch (DoesNotExistException) {
			return null;
		}
	}//end findPlacement()

	/**
	 * Find a placement and the dashboard it sits on, NULL when either does
	 * not exist.
	 *
	 * @param int $placementId The placement ID.
	 *
	 * @return PlacedWidget|null The placement and its dashboard.
	 */
	private function findPlacedWidget(int $placementId): ?PlacedWidget {
		$placement = $this->findPlacement(placementId: $placementId);
		if ($placement === null) {
			return null;
		}

		$dashboard = $this->findDashboard(dashboardId: $placement->getDashboardId());
		if ($dashboard === null) {
			return null;
		}

		return new PlacedWidget(placement: $placement, dashboard: $dashboard);
	}//end findPlacedWidget()

	/**
	 * Verify user owns a placement's dashboard, or is a Nextcloud
	 * administrator, who may manage the visibility rules of every dashboard
	 * (REQ-VIS-001..004).
	 *
	 * @param string $userId The user ID.
	 * @param int $placementId The placement ID.
	 *
	 * @return WidgetPlacement The verified placement.
	 *
	 * @throws \Exception If access is denied.
	 *
	 * @spec openspec/specs/permissions/spec.md
	 * @spec openspec/specs/conditional-visibility/spec.md
	 */
	public function verifyPlacementOwnership(
		string $userId,
		int $placementId,
	): WidgetPlacement {
		$placement = $this->placementMapper->find(id: $placementId);
		if ($this->groupManager->isAdmin(userId: $userId) === true) {
			return $placement;
		}

		$this->verifyDashboardOwnership(
			userId: $userId,
			dashboardId: $placement->getDashboardId()
		);

		return $placement;
	}//end verifyPlacementOwnership()

	/**
	 * The access level on an admin template. A template is a starting point
	 * in the gallery, never a live dashboard (REQ-TMPL-025, REQ-DASH-040):
	 * nobody is served one, so only Nextcloud admins, who manage every
	 * template (REQ-PERM-011), read its widgets. Members of its target
	 * groups use it through "Use this template", which forks a normal
	 * dashboard and needs no read of the template itself.
	 *
	 * The level is the template's own, capped at add_only. Editing stays
	 * with Nextcloud admins through the template branches of the edit
	 * checks, which return before this level is read.
	 *
	 * @param string    $userId   The user ID.
	 * @param Dashboard $template The admin template.
	 *
	 * @return string|null The access level, or NULL for anyone but a Nextcloud admin.
	 *
	 * @spec openspec/changes/organisation-default-is-a-normal-dashboard/specs/admin-templates/spec.md#requirement-req-tmpl-025-use-this-template-makes-a-normal-dashboard
	 */
	private function adminTemplateAccessLevel(string $userId, Dashboard $template): ?string {
		if ($this->groupManager->isAdmin(userId: $userId) === false) {
			return null;
		}

		if ($template->getPermissionLevel() === Dashboard::PERMISSION_ADD_ONLY) {
			return Dashboard::PERMISSION_ADD_ONLY;
		}

		return Dashboard::PERMISSION_VIEW_ONLY;
	}//end adminTemplateAccessLevel()
}//end trait
