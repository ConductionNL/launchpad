<?php

/**
 * DashboardUuidDeletes
 *
 * Delete the rows of a mapper's table that belong to a dashboard
 * identified by its UUID.
 *
 * @category  Database
 * @package   OCA\LaunchPad\Db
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

namespace OCA\LaunchPad\Db;

/**
 * For QBMapper subclasses whose table has a `dashboard_id` column.
 */
trait DashboardUuidDeletes {
	/**
	 * Delete every row of a dashboard identified by UUID. A sub-select
	 * translates the UUID to the dashboard id, so the caller needs no
	 * dashboard mapper.
	 *
	 * Only works while the dashboard row still exists: `DashboardDeletedEvent`
	 * fires after the row is gone, so the sub-select then matches nothing.
	 * Listeners delete by id and use this only for an event without an id.
	 *
	 * @param string $dashboardUuid The dashboard UUID.
	 *
	 * @return int The number of rows deleted.
	 *
	 * @spec openspec/changes/launchpad-legacy-quality-cleanup/tasks.md#task-1
	 */
	public function deleteByDashboardUuid(string $dashboardUuid): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete(delete: $this->getTableName())
			->where(
				$qb->expr()->in(
					x: 'dashboard_id',
					y: $qb->createFunction(
						call: '(SELECT `id` FROM `*PREFIX*launchpad_dashboards` WHERE `uuid` = '
							. (string)$qb->createNamedParameter(value: $dashboardUuid) . ')'
					)
				)
			);

		return $qb->executeStatement();
	}//end deleteByDashboardUuid()
}//end trait
