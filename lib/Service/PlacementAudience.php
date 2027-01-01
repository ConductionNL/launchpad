<?php

/**
 * Who an announcement is addressed to, resolved live from its placements.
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
use OCA\LaunchPad\Db\DashboardShare;
use OCA\LaunchPad\Db\DashboardShareMapper;
use OCP\IGroupManager;

/**
 * The audience of an announcement: template groups, clone holders, shares and group dashboards.
 *
 * @spec openspec/specs/dashboard-acknowledgements/spec.md#requirement-req-ack-004-admin-read-receipt-report-scoped-to-the-audience
 */
class PlacementAudience {

	/**
	 * Constructor.
	 *
	 * @param IGroupManager       $groupManager Reads the live members of a group.
	 * @param DashboardShareMapper $shareMapper Reads the shares of a dashboard.
	 */
	public function __construct(
		private readonly IGroupManager $groupManager,
		private readonly DashboardShareMapper $shareMapper,
	) {
	}//end __construct()

	/**
	 * Resolve the current audience for an announcement, live, from the
	 * source template's group routing. When the template routes to one or
	 * more groups the audience is the union of those groups' current
	 * members. When the template has no group routing (applies-to-all)
	 * the audience is the set of recipients that actually hold a cloned
	 * placement for the announcement. In both cases the recipients of a
	 * share of a personal dashboard holding the announcement join it.
	 * REQ-ACK-003, REQ-ACK-004 (design D5).
	 *
	 * @param array<int, Dashboard|null> $dashboards The dashboards of the placements sharing the key, null where none.
	 * @param array|null                 $holders    Their dashboards and shares read already ({@see self::holdersOf()}), or null.
	 *
	 * @return array<int, string> Sorted, de-duplicated user ids.
	 *
	 * @spec openspec/specs/dashboard-acknowledgements/spec.md#requirement-req-ack-004-admin-read-receipt-report-scoped-to-the-audience
	 */
	public function resolve(array $dashboards, ?array $holders=null): array {
		$dashboards = array_filter($dashboards, static fn (?Dashboard $dashboard): bool => $dashboard !== null);
		$groups     = self::templateGroups(dashboards: $dashboards);
		// Without template groups the announcement applies to all: the recipients who hold a clone.
		$audience = match (empty($groups)) {
			false => $this->audienceFromGroups(groups: $groups),
			true => $this->audienceFromRecipients(dashboards: $dashboards),
		};

		$audience += $this->audienceFromShares(dashboards: $dashboards, shares: ($holders['shares'] ?? null));
		$audience += $this->audienceFromGroupDashboards(dashboards: $dashboards);

		// Numeric user ids come back from array_keys() as int keys.
		$ids = array_map(callback: static fn (int|string $uid): string => (string)$uid, array: array_keys($audience));
		sort($ids);

		return $ids;
	}//end resolve()

	/**
	 * The target groups of the first admin template among the dashboards.
	 *
	 * @param array<int, Dashboard> $dashboards The dashboards holding the announcement.
	 *
	 * @return array<int, mixed> The template's target group ids, empty without a template.
	 *
	 * @spec openspec/specs/dashboard-acknowledgements/spec.md#requirement-req-ack-004-admin-read-receipt-report-scoped-to-the-audience
	 */
	private static function templateGroups(array $dashboards): array {
		foreach ($dashboards as $dashboard) {
			if ($dashboard->getType() === Dashboard::TYPE_ADMIN_TEMPLATE) {
				return $dashboard->getTargetGroupsArray();
			}
		}

		return [];
	}//end templateGroups()

	/**
	 * Build the audience map (userId => true) from the union of the live
	 * members of the given groups. REQ-ACK-004 (design D5).
	 *
	 * @param array<int, mixed> $groups The target group ids.
	 *
	 * @return array<string, bool> The audience membership map.
	 */
	private function audienceFromGroups(array $groups): array {
		$audience = [];
		foreach ($groups as $gid) {
			$group = $this->groupManager->get(gid: (string)$gid);
			if ($group === null) {
				continue;
			}

			foreach ($group->getUsers() as $user) {
				$audience[$user->getUID()] = true;
			}
		}

		return $audience;
	}//end audienceFromGroups()

	/**
	 * Build the audience map (userId => true) from the recipients that hold
	 * a cloned (non-template) placement for the announcement — the
	 * applies-to-all fallback when the template has no group routing.
	 *
	 * @param array<int, Dashboard> $dashboards The dashboards holding the announcement.
	 *
	 * @return array<string, bool> The audience membership map.
	 */
	private function audienceFromRecipients(array $dashboards): array {
		$audience = [];
		foreach ($dashboards as $dashboard) {
			if ($dashboard->getType() === Dashboard::TYPE_ADMIN_TEMPLATE) {
				continue;
			}

			$owner = (string)$dashboard->getUserId();
			if ($owner !== '') {
				$audience[$owner] = true;
			}
		}

		return $audience;
	}//end audienceFromRecipients()

	/**
	 * Build the audience map (userId => true) from the shares of the
	 * personal dashboards holding the announcement: every user a dashboard
	 * is shared with and every live member of a group it is shared with.
	 *
	 * @param array<int, Dashboard> $dashboards The dashboards holding the announcement.
	 * @param array|null            $shares     Their shares by dashboard id read already, or null.
	 *
	 * @return array<string, bool> The audience membership map.
	 * @SuppressWarnings(PHPMD.StaticAccess) DashboardShare::recipientsOf is a pure function over the shares.
	 */
	private function audienceFromShares(array $dashboards, ?array $shares=null): array {
		$audience = [];
		$groups   = [];
		foreach ($dashboards as $dashboard) {
			if ($dashboard->getType() !== Dashboard::TYPE_USER) {
				continue;
			}

			$id         = (int)$dashboard->getId();
			$recipients = DashboardShare::recipientsOf(shares: ($shares[$id] ?? $this->shareMapper->findByDashboardId(dashboardId: $id)));
			$audience  += array_fill_keys($recipients['users'], true);
			$groups    += array_combine($recipients['groups'], $recipients['groups']);
		}

		return $audience + $this->audienceFromGroups(groups: array_values($groups));
	}//end audienceFromShares()

	/**
	 * Build the audience map (userId => true) from the group dashboards
	 * holding the announcement: every live member of the group a
	 * group_shared dashboard belongs to, who opens it as a member. The
	 * dashboard for every user (the {@see Dashboard::DEFAULT_GROUP_ID}
	 * sentinel) adds no one.
	 *
	 * @param array<int, Dashboard> $dashboards The dashboards holding the announcement.
	 *
	 * @return array<string, bool> The audience membership map.
	 *
	 * @spec openspec/specs/dashboard-acknowledgements/spec.md#requirement-req-ack-003-record-an-idempotent-acknowledgement-receipt
	 */
	private function audienceFromGroupDashboards(array $dashboards): array {
		$groups = [];
		foreach ($dashboards as $dashboard) {
			if ($dashboard->getType() !== Dashboard::TYPE_GROUP_SHARED) {
				continue;
			}

			$group = (string)$dashboard->getGroupId();
			if ($group !== '' && $group !== Dashboard::DEFAULT_GROUP_ID) {
				$groups[$group] = $group;
			}
		}

		return $this->audienceFromGroups(groups: array_values($groups));
	}//end audienceFromGroupDashboards()
}//end class
