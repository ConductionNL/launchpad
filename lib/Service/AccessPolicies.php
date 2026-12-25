<?php

/**
 * AccessPolicies
 *
 * The per-user policies PermissionService asks beside the roles: whether a
 * user signs in to a portal only (REQ-DASH-041) and whether they are a
 * Nextcloud group admin of a group (REQ-PERM-012).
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

/**
 * Holds the optional user policies of PermissionService.
 *
 * @spec openspec/specs/permissions/spec.md#requirement-group-dashboard-editing-by-admins-and-group-admins-req-perm-012
 */
class AccessPolicies {
	/**
	 * Constructor
	 *
	 * @param PortalUserPolicy|null $portalUsers Whether a user signs in to a portal only,
	 *                                           who may create no dashboard (REQ-DASH-041).
	 * @param GroupAdminPolicy|null $groupAdmins Whether a user is a Nextcloud group
	 *                                           admin of a group (REQ-PERM-012).
	 */
	public function __construct(
		public readonly ?PortalUserPolicy $portalUsers=null,
		public readonly ?GroupAdminPolicy $groupAdmins=null,
	) {
	}//end __construct()
}//end class
