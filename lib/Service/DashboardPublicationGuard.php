<?php
/**
 * DashboardPublicationGuard
 *
 * Who may publish a dashboard: its owner or a Nextcloud administrator
 * (publication-is-a-version REQ-PUB-005).
 *
 * @category Service
 * @package  OCA\LaunchPad\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use Exception;
use OCA\LaunchPad\Db\Dashboard;
use OCP\IGroupManager;

/**
 * Checks, before any write, that the actor may publish the dashboard.
 *
 * @spec openspec/changes/publication-is-a-version/specs/dashboards/spec.md#requirement-who-may-publish-req-pub-005
 */
class DashboardPublicationGuard {

	/**
	 * Constructor.
	 *
	 * @param IGroupManager $groupManager Answers whether the actor is an administrator.
	 *
	 * @spec openspec/changes/publication-is-a-version/specs/dashboards/spec.md#requirement-who-may-publish-req-pub-005
	 */
	public function __construct(
		private readonly IGroupManager $groupManager,
	) {
	}//end __construct()

	/**
	 * Whether the actor may publish, take offline and schedule the dashboard.
	 *
	 * @param Dashboard $dashboard   The dashboard.
	 * @param string    $actorUserId The actor.
	 *
	 * @return bool True for the owner and for an administrator.
	 *
	 * @spec openspec/changes/publication-is-a-version/specs/dashboards/spec.md#requirement-who-may-publish-req-pub-005
	 */
	public function mayPublish(Dashboard $dashboard, string $actorUserId): bool {
		if ($actorUserId === '') {
			return false;
		}

		$ownerId = $dashboard->getUserId();
		if ($ownerId !== null && $ownerId === $actorUserId) {
			return true;
		}

		return $this->groupManager->isAdmin(userId: $actorUserId);
	}//end mayPublish()

	/**
	 * Refuse an actor who may not publish, with the message the controller maps to 403.
	 *
	 * @param Dashboard $dashboard   The dashboard.
	 * @param string    $actorUserId The actor.
	 *
	 * @return void
	 *
	 * @throws Exception With {@see DashboardService::ERR_FORBIDDEN_NOT_OWNER_OR_ADMIN}.
	 *
	 * @spec openspec/changes/publication-is-a-version/specs/dashboards/spec.md#requirement-who-may-publish-req-pub-005
	 */
	public function assertMayPublish(Dashboard $dashboard, string $actorUserId): void {
		if ($this->mayPublish(dashboard: $dashboard, actorUserId: $actorUserId) === false) {
			throw new Exception(message: DashboardService::ERR_FORBIDDEN_NOT_OWNER_OR_ADMIN);
		}
	}//end assertMayPublish()
}//end class
