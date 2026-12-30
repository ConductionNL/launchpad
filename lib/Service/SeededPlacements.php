<?php

/**
 * SeededPlacements
 *
 * Builds the placements a user's dashboard is seeded with from the role layout
 * defaults (REQ-RFP-002). Split from RoleFeaturePermissionService so that class
 * stays within the method-count limit.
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
 *
 * @spec openspec/specs/admin-roles/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Db\RoleLayoutDefault;
use OCA\LaunchPad\Db\WidgetPlacement;

/**
 * Pure builders for the placements seeded from role layout defaults.
 */
class SeededPlacements {

	/**
	 * The first grid row below a dashboard's existing placements.
	 *
	 * @param array<int, WidgetPlacement> $existing The dashboard's placements.
	 *
	 * @spec openspec/specs/role-feature-permissions/spec.md#req-rfp-002-role-based-default-dashboard-layout
	 *
	 * @return int|null The row, or null when the user already holds a placement besides the title.
	 */
	public function firstFreeRow(array $existing): ?int {
		$firstRow = 0;
		foreach ($existing as $placement) {
			if ($placement->isTitleWidget() === false) {
				return null;
			}

			$firstRow = max($firstRow, (int) $placement->getGridY() + (int) $placement->getGridHeight());
		}

		return $firstRow;
	}//end firstFreeRow()

	/**
	 * A user placement seeded from one role layout default, pushed down by the title rows.
	 *
	 * @param int             $dashboardId The dashboard being seeded.
	 * @param RoleLayoutDefault $default     The role default.
	 * @param int             $firstRow    The first free grid row.
	 * @param string          $now         The creation time.
	 *
	 * @spec openspec/specs/role-feature-permissions/spec.md#req-rfp-002-role-based-default-dashboard-layout
	 *
	 * @return WidgetPlacement The unsaved placement.
	 */
	public function placement(int $dashboardId, RoleLayoutDefault $default, int $firstRow, string $now): WidgetPlacement {
			$placement = new WidgetPlacement();
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$placement->setDashboardId($dashboardId);
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$placement->setWidgetId($default->getWidgetId());
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$placement->setGridX($default->getGridX());
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$placement->setGridY($default->getGridY() + $firstRow);
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$placement->setGridWidth($default->getGridWidth());
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$placement->setGridHeight($default->getGridHeight());
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$placement->setSortOrder($default->getSortOrder());
			// REQ-RFP-002: isCompulsory is part of the layout the admin
			// defined, and it was dropped here, so a compulsory role widget
			// seeded as removable. The scenario names it explicitly.
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$placement->setIsCompulsory($default->getIsCompulsory());
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$placement->setShowTitle(1);
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$placement->setIsVisible(1);
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$placement->setCreatedAt($now);
			// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
			$placement->setUpdatedAt($now);

		return $placement;
	}//end placement()
}//end class
