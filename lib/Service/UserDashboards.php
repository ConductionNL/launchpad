<?php

/**
 * The dashboards a user reaches through a share or through a group.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\LaunchPad\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dashboard-acknowledgements/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardShare;
use OCA\LaunchPad\Db\DashboardShareMapper;

/**
 * Reads the personal dashboards shared with a user and the group dashboards of a member.
 *
 * @spec openspec/specs/dashboard-acknowledgements/spec.md#requirement-req-ack-003-record-an-idempotent-acknowledgement-receipt
 */
class UserDashboards {

	/**
	 * Constructor.
	 *
	 * @param DashboardMapper      $dashboardMapper      Dashboard lookups.
	 * @param DashboardShareMapper $shareMapper          Shares of personal dashboards.
	 * @param AdminTemplateService $adminTemplateService The groups of a user.
	 */
	public function __construct(
		private readonly DashboardMapper $dashboardMapper,
		private readonly DashboardShareMapper $shareMapper,
		private readonly AdminTemplateService $adminTemplateService,
	) {
	}//end __construct()

	/**
	 * The personal dashboards of other users shared with the user, directly
	 * or through one of the user's groups.
	 *
	 * @param string $userId The share recipient.
	 *
	 * @return Dashboard[] The shared dashboards.
	 *
	 * @spec openspec/specs/dashboard-acknowledgements/spec.md#requirement-req-ack-004-admin-read-receipt-report-scoped-to-the-audience
	 */
	public function sharedWith(string $userId): array {
		$ids = $this->sharedDashboardIds(userId: $userId);
		if ($ids === []) {
			return [];
		}

		$byId = $this->byId(ids: $ids);

		$dashboards = [];
		foreach (array_unique($ids) as $dashboardId) {
			$dashboard = ($byId[$dashboardId] ?? null);
			if ($this->isOthersPersonal(dashboard: $dashboard, userId: $userId) === true) {
				$dashboards[] = $dashboard;
			}
		}

		return $dashboards;
	}//end sharedWith()

	/**
	 * The ids of the dashboards shared with the user, directly or through one of the user's groups.
	 *
	 * @param string $userId The share recipient.
	 *
	 * @return list<int> The dashboard ids, one per share.
	 */
	private function sharedDashboardIds(string $userId): array {
		$groupIds = $this->adminTemplateService->getUserGroupIdsFor(userId: $userId);

		return array_map(
			static fn (DashboardShare $share): int => (int)$share->getDashboardId(),
			$this->shareMapper->findForRecipient(userId: $userId, groupIds: $groupIds)
		);
	}//end sharedDashboardIds()

	/**
	 * The dashboards with these ids, keyed by id.
	 *
	 * @param list<int> $ids The dashboard ids.
	 *
	 * @return array<int, Dashboard> The dashboards found.
	 */
	private function byId(array $ids): array {
		$byId = [];
		foreach ($this->dashboardMapper->findByIds(ids: $ids) as $dashboard) {
			$byId[(int)$dashboard->getId()] = $dashboard;
		}

		return $byId;
	}//end byId()

	/**
	 * Whether a dashboard is another user's personal dashboard.
	 *
	 * @param Dashboard|null $dashboard The dashboard, null when it was not found.
	 * @param string         $userId    The viewer.
	 *
	 * @return bool
	 */
	private function isOthersPersonal(?Dashboard $dashboard, string $userId): bool {
		return $dashboard !== null
			&& $dashboard->getType() === Dashboard::TYPE_USER
			&& $dashboard->getUserId() !== $userId;
	}//end isOthersPersonal()

	/**
	 * The group dashboards of the user's groups: the group_shared dashboards
	 * the user opens as a member. The dashboard for every user (the
	 * {@see Dashboard::DEFAULT_GROUP_ID} sentinel) is left out, as in
	 * {@see PlacementAudience}.
	 *
	 * @param string $userId The member.
	 *
	 * @return Dashboard[] The group dashboards.
	 *
	 * @spec openspec/specs/dashboard-acknowledgements/spec.md#requirement-req-ack-003-record-an-idempotent-acknowledgement-receipt
	 */
	public function groupDashboardsOf(string $userId): array {
		$groupIds = $this->adminTemplateService->getUserGroupIdsFor(userId: $userId);
		if ($groupIds === []) {
			return [];
		}

		$dashboards = [];
		foreach ($this->dashboardMapper->findVisibleToUser(userId: $userId, userGroupIds: $groupIds) as $row) {
			$dashboard = $row['dashboard'];
			if ($dashboard->getType() === Dashboard::TYPE_GROUP_SHARED
				&& in_array(needle: (string)$dashboard->getGroupId(), haystack: $groupIds, strict: true) === true
			) {
				$dashboards[] = $dashboard;
			}
		}

		return $dashboards;
	}//end groupDashboardsOf()
}//end class
