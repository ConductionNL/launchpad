<?php

/**
 * AcknowledgeablePlacementQueries
 *
 * The read of the widget placements that ask their readers for an
 * acknowledgement, for the pending list every Workspace render carries
 * ({@see \OCA\LaunchPad\Service\AcknowledgementService::getPending()}).
 *
 * @category  Db
 * @package   OCA\LaunchPad\Db
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * @spec openspec/specs/dashboard-acknowledgements/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * For {@see WidgetPlacementMapper}: the acknowledgeable placements of a set of dashboards.
 *
 * @spec openspec/specs/dashboard-acknowledgements/spec.md
 */
trait AcknowledgeablePlacementQueries {
	/**
	 * The placements of the given dashboards that require an acknowledgement
	 * and name their announcement, in each dashboard's placement order
	 * (sort order, then row, then column), in one query per 1000 dashboards.
	 *
	 * @param list<int> $dashboardIds The dashboard ids.
	 *
	 * @return WidgetPlacement[] The matching placements.
	 * @spec   openspec/specs/dashboard-acknowledgements/spec.md
	 */
	public function findAcknowledgeableByDashboardIds(array $dashboardIds): array {
		$dashboardIds = array_values(array_unique(array_map('intval', $dashboardIds)));
		$placements = [];
		foreach (array_chunk($dashboardIds, 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')
				->from($this->getTableName())
				->where($qb->expr()->in('dashboard_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)))
				->andWhere($qb->expr()->eq('requires_acknowledgement', $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT)))
				->andWhere($qb->expr()->isNotNull('announcement_key'))
				->andWhere($qb->expr()->neq('announcement_key', $qb->createNamedParameter('')))
				->orderBy('sort_order', 'ASC')
				->addOrderBy('grid_y', 'ASC')
				->addOrderBy('grid_x', 'ASC')
				->addOrderBy('id', 'ASC');
			$placements = array_merge($placements, $this->findEntities(query: $qb));
		}

		return $placements;
	}//end findAcknowledgeableByDashboardIds()

	/**
	 * The placements that carry any of these announcement keys, oldest
	 * first, in one query per 1000 keys.
	 *
	 * @param list<string> $announcementKeys The announcement keys.
	 *
	 * @return WidgetPlacement[] The matching placements.
	 * @spec   openspec/specs/dashboard-acknowledgements/spec.md
	 */
	public function findByAnnouncementKeys(array $announcementKeys): array {
		return $this->findWhereIn(column: 'announcement_key', values: array_map('strval', $announcementKeys));
	}//end findByAnnouncementKeys()
}//end trait
