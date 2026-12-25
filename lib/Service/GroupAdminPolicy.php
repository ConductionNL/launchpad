<?php

/**
 * GroupAdminPolicy
 *
 * Whether a user is a Nextcloud group admin (subadmin) of a group, the right
 * that lets them edit that group's dashboards (REQ-PERM-012).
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

use OCP\Group\ISubAdmin;
use OCP\IGroupManager;
use OCP\IUserManager;

/**
 * Answers Nextcloud's group-admin question by user and group ID.
 *
 * @spec openspec/specs/permissions/spec.md#requirement-group-dashboard-editing-by-admins-and-group-admins-req-perm-012
 */
class GroupAdminPolicy {
	/**
	 * Constructor
	 *
	 * @param IUserManager  $userManager  Looks up the user.
	 * @param IGroupManager $groupManager Looks up the group.
	 * @param ISubAdmin     $subAdmin     Nextcloud's group-admin registry.
	 */
	public function __construct(
		private readonly IUserManager $userManager,
		private readonly IGroupManager $groupManager,
		private readonly ISubAdmin $subAdmin,
	) {
	}//end __construct()

	/**
	 * Whether the user is a group admin of the group. An unknown user or
	 * group is not.
	 *
	 * @param string $userId  The user ID.
	 * @param string $groupId The group ID.
	 *
	 * @return bool TRUE when the user administers the group.
	 *
	 * @spec openspec/specs/permissions/spec.md#requirement-group-dashboard-editing-by-admins-and-group-admins-req-perm-012
	 */
	public function isGroupAdminOf(string $userId, string $groupId): bool {
		$user  = $this->userManager->get(uid: $userId);
		$group = $this->groupManager->get(gid: $groupId);
		if ($user === null || $group === null) {
			return false;
		}

		return $this->subAdmin->isSubAdminOfGroup(user: $user, group: $group);
	}//end isGroupAdminOf()
}//end class
