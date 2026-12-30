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

use Closure;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardShare;
use OCA\LaunchPad\Db\DashboardShareMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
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
	 * @param WidgetPlacement[] $placements  The placements sharing the key.
	 * @param Closure           $dashboardOf Maps a placement to its dashboard, or null.
	 * @param array|null        $holders    Their dashboards and shares read already ({@see self::holdersOf()}), or null.
	 *
	 * @return array<int, string> Sorted, de-duplicated user ids.
	 *
	 * @spec openspec/specs/dashboard-acknowledgements/spec.md#requirement-req-ack-004-admin-read-receipt-report-scoped-to-the-audience
	 */
	public function resolve(array $placements, Closure $dashboardOf, ?array $holders=null): array {
		$groups = [];
		foreach ($placements as $placement) {
			$dashboard = ($dashboardOf)($placement);
			if ($dashboard !== null
				&& $dashboard->getType() === Dashboard::TYPE_ADMIN_TEMPLATE
			) {
				$groups = $dashboard->getTargetGroupsArray();
				break;
			}
		}

		$audience = [];
		if (empty($groups) === false) {
			$audience = $this->audienceFromGroups(groups: $groups);
		}

		if (empty($groups) === true) {
			// Applies-to-all fallback — the recipients who hold a clone.
			$audience = $this->audienceFromRecipients(placements: $placements, dashboardOf: $dashboardOf);
		}

		$audience += $this->audienceFromShares(placements: $placements, dashboardOf: $dashboardOf, holders: $holders);
		$audience += $this->audienceFromGroupDashboards(placements: $placements, dashboardOf: $dashboardOf);

		// Numeric user ids come back from array_keys() as int keys.
		$ids = array_map(callback: static fn (int|string $uid): string => (string)$uid, array: array_keys($audience));
		sort($ids);

		return $ids;
	}//end resolve()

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
	 * @param WidgetPlacement[] $placements  The placements sharing the key.
	 * @param Closure           $dashboardOf Maps a placement to its dashboard, or null.
	 *
	 * @return array<string, bool> The audience membership map.
	 */
	private function audienceFromRecipients(array $placements, Closure $dashboardOf): array {
		$audience = [];
		foreach ($placements as $placement) {
			$dashboard = ($dashboardOf)($placement);
			if ($dashboard === null
				|| $dashboard->getType() === Dashboard::TYPE_ADMIN_TEMPLATE
			) {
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
	 * @param WidgetPlacement[] $placements  The placements sharing the key.
	 * @param Closure           $dashboardOf Maps a placement to its dashboard, or null.
	 * @param array|null        $holders    Their dashboards and shares read already, or null.
	 *
	 * @return array<string, bool> The audience membership map.
	 */
	private function audienceFromShares(array $placements, Closure $dashboardOf, ?array $holders=null): array {
		$audience = [];
		$groups = [];
		foreach ($placements as $placement) {
			$dashboard = ($dashboardOf)($placement);
			if ($dashboard === null || $dashboard->getType() !== Dashboard::TYPE_USER) {
				continue;
			}

			$shares = $holders['shares'][(int)$dashboard->getId()] ?? null;
			$shares ??= $this->shareMapper->findByDashboardId(dashboardId: (int)$dashboard->getId());
			foreach ($shares as $share) {
				$with = (string)$share->getShareWith();
				if ($with === '') {
					continue;
				}

				if ($share->getShareType() === DashboardShare::SHARE_TYPE_GROUP) {
					$groups[$with] = $with;
					continue;
				}

				$audience[$with] = true;
			}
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
	 * @param WidgetPlacement[] $placements  The placements sharing the key.
	 * @param Closure           $dashboardOf Maps a placement to its dashboard, or null.
	 *
	 * @return array<string, bool> The audience membership map.
	 *
	 * @spec openspec/specs/dashboard-acknowledgements/spec.md#requirement-req-ack-003-record-an-idempotent-acknowledgement-receipt
	 */
	private function audienceFromGroupDashboards(array $placements, Closure $dashboardOf): array {
		$groups = [];
		foreach ($placements as $placement) {
			$dashboard = ($dashboardOf)($placement);
			if ($dashboard === null || $dashboard->getType() !== Dashboard::TYPE_GROUP_SHARED) {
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
