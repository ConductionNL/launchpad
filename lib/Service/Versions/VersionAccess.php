<?php

/**
 * VersionAccess
 *
 * Who may open a dashboard's versions, and whether its backend keeps any
 * (REQ-VERSUI-001, REQ-VERSUI-006, REQ-VERS-008).
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service\Versions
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

namespace OCA\LaunchPad\Service\Versions;

use Exception;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Service\DashboardVersionService;
use OCA\LaunchPad\Service\PermissionService;
use OCP\IGroupManager;
use Throwable;

/**
 * The guards in front of every version endpoint.
 *
 * @spec openspec/specs/dashboard-versioning/spec.md
 */
class VersionAccess {

	/**
	 * Constructor
	 *
	 * @param IGroupManager         $groupManager Used only for the administrator check.
	 * @param PermissionService|null $permissions Lets a person who may change the dashboard open its versions.
	 *
	 * @spec openspec/specs/dashboard-versioning/spec.md
	 */
	public function __construct(
		private readonly IGroupManager $groupManager,
		private readonly ?PermissionService $permissions=null,
	) {
	}//end __construct()

	/**
	 * The guard of every public endpoint: whoever may open the Versions tab,
	 * the owner, an administrator or a person who may change the dashboard
	 * (REQ-VERSUI-001, REQ-VERSUI-006). A plain reader is refused.
	 *
	 * @param Dashboard $dashboard   The dashboard being acted upon.
	 * @param string    $actorUserId The acting user ID.
	 *
	 * @return void
	 *
	 * @throws Exception When the actor may not open the versions.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-a-person-can-view-an-older-version-on-the-page-req-versui-006
	 */
	public function assertMayOpen(Dashboard $dashboard, string $actorUserId): void {
		$ownerId = $dashboard->getUserId();
		if (($ownerId !== null && $ownerId === $actorUserId)
			|| $this->isAdmin(userId: $actorUserId) === true
			|| $this->mayEdit(dashboard: $dashboard, userId: $actorUserId) === true
		) {
			return;
		}

		throw new Exception(message: DashboardVersionService::ERR_FORBIDDEN_NOT_OWNER_OR_ADMIN);
	}//end assertMayOpen()

	/**
	 * Whether the user is an administrator; false when the group manager
	 * fails, so a flaky group manager never silently authorises a caller.
	 *
	 * @param string $userId The acting user ID.
	 *
	 * @return bool True for an administrator.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-a-person-can-view-an-older-version-on-the-page-req-versui-006
	 */
	private function isAdmin(string $userId): bool {
		try {
			return $this->groupManager->isAdmin(userId: $userId) === true;
		} catch (Throwable) {
			return false;
		}
	}//end isAdmin()

	/**
	 * Whether the user may change the dashboard; false without a permission
	 * service or a stored dashboard.
	 *
	 * @param Dashboard $dashboard The dashboard being acted upon.
	 * @param string    $userId    The acting user ID.
	 *
	 * @return bool True when the user may change it.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-a-person-can-view-an-older-version-on-the-page-req-versui-006
	 */
	private function mayEdit(Dashboard $dashboard, string $userId): bool {
		if ($this->permissions === null || $dashboard->getId() === null) {
			return false;
		}

		return $this->permissions->canEditDashboard(userId: $userId, dashboardId: (int)$dashboard->getId()) === true;
	}//end mayEdit()

	/**
	 * Refuse versioning for a dashboard backed by a group folder.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 *
	 * @return void
	 *
	 * @throws Exception With {@see DashboardVersionService::ERR_VERSIONING_UNAVAILABLE}.
	 *
	 * @spec openspec/specs/dashboard-versioning/spec.md
	 */
	public function assertAvailable(Dashboard $dashboard): void {
		if ($this->isGroupfolderBacked(dashboard: $dashboard) === true) {
			throw new Exception(
				message: DashboardVersionService::ERR_VERSIONING_UNAVAILABLE
			);
		}
	}//end assertAvailable()

	/**
	 * Whether the supplied dashboard is groupfolder-backed (REQ-VERS-008).
	 * Currently always false because the groupfolder storage backend is
	 * DEFERRED to a sibling spec; the hook exists so wiring the strategy
	 * later is a one-line change.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 *
	 * @return boolean Whether the dashboard's content lives in a groupfolder.
	 *
	 * @spec openspec/specs/dashboard-versioning/spec.md
	 */
	public function isGroupfolderBacked(Dashboard $dashboard): bool {
		// The groupfolder-storage-backend change introduces a
		// `contentBackend` field; until it lands we look up the value
		// defensively and treat the unknown / 'database' value as DB-backed.
		if (method_exists($dashboard, 'getContentBackend') === false) {
			return false;
		}

		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$value = $dashboard->getContentBackend();
		return $value === 'groupfolder';
	}//end isGroupfolderBacked()
}//end class
