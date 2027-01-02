<?php

/**
 * GroupDashboardAccess
 *
 * Who may reach and edit a group-shared dashboard.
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
use OCP\IGroupManager;

/**
 * Who may reach and edit a group-shared dashboard (REQ-DASH-014, REQ-PERM-012).
 *
 * Split from PermissionService, which keeps its public answers and passes
 * the group questions on.
 *
 * @spec openspec/specs/permissions/spec.md#requirement-group-dashboard-editing-by-admins-and-group-admins-req-perm-012
 */
class GroupDashboardAccess {
	/**
	 * Constructor
	 *
	 * @param IGroupManager $groupManager Group manager for the `isAdmin` check.
	 * @param AdminTemplateService $adminTemplateService Resolves the user's group IDs.
	 * @param RoleService $roleService Effective-role resolver.
	 * @param AccessPolicies|null $policies Group-admin answers (REQ-PERM-012).
	 */
	public function __construct(
		private readonly IGroupManager $groupManager,
		private readonly AdminTemplateService $adminTemplateService,
		private readonly RoleService $roleService,
		private readonly ?AccessPolicies $policies=null,
	) {
	}//end __construct()

	/**
	 * REQ-ROLE-001 / REQ-ROLE-007: NC admin OR a LaunchPad Admin role
	 * grants full permissions on group_shared dashboards, and so does being
	 * a Nextcloud group admin of the dashboard's own group (REQ-DASH-014). Editors get full
	 * access only when the underlying group membership check (in
	 * `resolveAccessLevel`) has already succeeded — they edit through the
	 * membership path, not an unconditional override.
	 *
	 * A member who is neither keeps the row's `add_only`, so a group
	 * dashboard stored as add-only (the Zuiddrecht intranet) takes their
	 * widgets; every other stored level reads view_only for them.
	 *
	 * @param Dashboard   $dashboard The group-shared dashboard.
	 * @param string|null $userId    The user ID, or NULL for no user.
	 *
	 * @return string Full for admins and editors, add_only when the row says so, view_only otherwise.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	public function permissionLevel(Dashboard $dashboard, ?string $userId): string {
		if ($userId !== null && $this->edits(userId: $userId, dashboard: $dashboard) === true) {
			return Dashboard::PERMISSION_FULL;
		}

		if ($userId !== null && $dashboard->getPermissionLevel() === Dashboard::PERMISSION_ADD_ONLY) {
			return Dashboard::PERMISSION_ADD_ONLY;
		}

		return Dashboard::PERMISSION_VIEW_ONLY;
	}//end permissionLevel()

	/**
	 * Whether the user edits a group-shared dashboard in full: a Nextcloud
	 * admin, a LaunchPad Admin or Editor, or a group admin of its group.
	 *
	 * @param string    $userId    The user ID.
	 * @param Dashboard $dashboard The group-shared dashboard.
	 *
	 * @return bool TRUE for full editing.
	 */
	private function edits(string $userId, Dashboard $dashboard): bool {
		return $this->groupManager->isAdmin(userId: $userId) === true
			|| $this->roleService->isAdmin(userId: $userId) === true
			|| $this->roleService->isEditorOrHigher(userId: $userId) === true
			|| $this->managesDashboard(userId: $userId, dashboard: $dashboard) === true;
	}//end edits()

	/**
	 * Whether the user is a Nextcloud group admin (subadmin) of the group a
	 * group-shared dashboard belongs to. Only that group counts: a group
	 * admin of another group gets nothing extra, and the default group,
	 * which reaches everyone, is managed by admins only (REQ-DASH-014).
	 *
	 * @param string    $userId    The user ID.
	 * @param Dashboard $dashboard The group-shared dashboard.
	 *
	 * @return bool TRUE when the user administers the dashboard's group.
	 *
	 * @spec openspec/specs/permissions/spec.md#requirement-group-dashboard-editing-by-admins-and-group-admins-req-perm-012
	 */
	private function managesDashboard(string $userId, Dashboard $dashboard): bool {
		return $this->managesGroup(userId: $userId, groupId: (string)$dashboard->getGroupId());
	}//end managesDashboard()

	/**
	 * Whether the user is a Nextcloud group admin (subadmin) of a group,
	 * as far as group dashboards go. The default group, which reaches
	 * everyone, is managed by admins only (REQ-DASH-014), so it never
	 * counts, and neither does an empty group ID.
	 *
	 * @param string $userId  The user ID.
	 * @param string $groupId The group ID.
	 *
	 * @return bool TRUE when the user administers the group.
	 *
	 * @spec openspec/specs/permissions/spec.md#requirement-group-dashboard-editing-by-admins-and-group-admins-req-perm-012
	 */
	public function managesGroup(string $userId, string $groupId): bool {
		if ($groupId === '' || $groupId === Dashboard::DEFAULT_GROUP_ID) {
			return false;
		}

		return $this->policies?->groupAdmins?->isGroupAdminOf(userId: $userId, groupId: $groupId) === true;
	}//end managesGroup()

	/**
	 * Whether the user may rename a group dashboard or change its icon or
	 * look: a Nextcloud admin or a LaunchPad Admin. Group admins edit a
	 * group dashboard's layout and columns only (REQ-PERM-012).
	 *
	 * @param string $userId The user ID.
	 *
	 * @return bool TRUE for a Nextcloud admin or a LaunchPad Admin.
	 *
	 * @spec openspec/specs/permissions/spec.md#requirement-group-dashboard-editing-by-admins-and-group-admins-req-perm-012
	 */
	public function administersDashboards(string $userId): bool {
		return $this->groupManager->isAdmin(userId: $userId) === true
			|| $this->roleService->isAdmin(userId: $userId) === true;
	}//end administersDashboards()

	/**
	 * Whether a user reaches a group-shared dashboard: it is shared with
	 * the default group, the user is in its group or administers it, or the
	 * user is an NC admin or a LaunchPad Admin.
	 *
	 * @param string    $userId    The user ID.
	 * @param Dashboard $dashboard The group-shared dashboard.
	 *
	 * @return bool TRUE when the user reaches it.
	 *
	 * @spec openspec/specs/permissions/spec.md#requirement-group-dashboard-editing-by-admins-and-group-admins-req-perm-012
	 */
	public function reaches(string $userId, Dashboard $dashboard): bool {
		$groupId = (string)$dashboard->getGroupId();
		if ($groupId === Dashboard::DEFAULT_GROUP_ID) {
			return true;
		}

		$userGroupIds = $this->adminTemplateService->getUserGroupIdsFor(
			userId: $userId
		);

		return in_array(needle: $groupId, haystack: $userGroupIds, strict: true) === true
			|| $this->groupManager->isAdmin(userId: $userId) === true
			|| $this->roleService->isAdmin(userId: $userId) === true
			|| $this->managesDashboard(userId: $userId, dashboard: $dashboard) === true;
	}//end reaches()

}//end class
