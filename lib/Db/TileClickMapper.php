<?php

/**
 * TileClickMapper
 *
 * Mapper for the tile usage-analytics aggregate table
 * (REQ-TANLT-001..005). Owns the upsert path that increments daily
 * per-tile counters, the date-range scans used by the admin report
 * endpoints, and the retention-purge that keeps the table bounded
 * (reused from the dashboard-view-analytics `PurgeViewsJob` —
 * REQ-TANLT-005). Mirrors `DashboardViewMapper` exactly, one grain
 * down (placement instead of dashboard).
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

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Mapper for tile usage-analytics aggregate rows.
 *
 * @extends QBMapper<TileClick>
 */
class TileClickMapper extends QBMapper {
	use ColumnMatchQueries;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The database connection.
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct(
			db: $db,
			tableName: 'launchpad_tile_clicks',
			entityClass: TileClick::class
		);
	}//end __construct()

	/**
	 * Find the aggregate row for `(placementUuid, clickBucket)`.
	 *
	 * @param string $placementUuid The placement UUID.
	 * @param string $clickBucket The UTC date `YYYY-MM-DD`.
	 *
	 * @return TileClick|null The row or `null` when absent.
	 */
	public function findByPlacementAndBucket(
		string $placementUuid,
		string $clickBucket,
	): ?TileClick {
		$qb = $this->selectWhere(match: ['placement_uuid' => $placementUuid, 'click_bucket' => $clickBucket]);
		$qb->setMaxResults(maxResults: 1);

		try {
			return $this->findEntity(query: $qb);
		} catch (DoesNotExistException) {
			return null;
		}
	}//end findByPlacementAndBucket()

	/**
	 * Find the top-N tiles by total click count in an inclusive date
	 * range (REQ-TANLT-004). Returns plain assoc rows (not entities)
	 * because the result aggregates over many rows per placement.
	 *
	 * @param string $startDate Inclusive lower bound (`YYYY-MM-DD`).
	 * @param string $endDate Inclusive upper bound (`YYYY-MM-DD`).
	 * @param int $limit Maximum rows to return.
	 *
	 * @return array<int, array{placementUuid: string, dashboardUuid: string,
	 *   clickCount: int, uniqueActorCount: int}>
	 *   Aggregate rows ordered by `clickCount` descending.
	 */
	public function findTopTilesInRange(
		string $startDate,
		string $endDate,
		int $limit,
	): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('placement_uuid')
			->selectAlias(
				$qb->func()->max('dashboard_uuid'),
				'dashboard_uuid'
			)
			->selectAlias(
				$qb->func()->sum('click_count'),
				'click_count_sum'
			)
			->selectAlias(
				$qb->func()->sum('unique_actor_count'),
				'unique_actor_sum'
			)
			->from(from: $this->getTableName())
			->where(
				$this->bucketFrom(qb: $qb, startDate: $startDate)
			)
			->andWhere(
				$this->bucketUntil(qb: $qb, endDate: $endDate)
			)
			->groupBy('placement_uuid')
			->orderBy(sort: 'click_count_sum', order: 'DESC')
			->setMaxResults(maxResults: $limit);

		return $this->fetchTopTileRows(qb: $qb);
	}//end findTopTilesInRange()

	/**
	 * Run the top-tiles query and map its aggregate rows.
	 *
	 * @param IQueryBuilder $qb The built query.
	 *
	 * @return array<mixed>
	 */
	private function fetchTopTileRows(IQueryBuilder $qb): array {
		$cursor = $qb->executeQuery();
		$rows = [];
		while (($row = $cursor->fetch()) !== false) {
			$rows[] = [
				'placementUuid' => (string)$row['placement_uuid'],
				'dashboardUuid' => (string)$row['dashboard_uuid'],
				'clickCount' => (int)$row['click_count_sum'],
				'uniqueActorCount' => (int)$row['unique_actor_sum'],
			];
		}

		$cursor->closeCursor();

		return $rows;
	}//end fetchTopTileRows()

	/**
	 * Find every aggregate row for one dashboard's tiles within an
	 * inclusive date range, grouped per placement (REQ-TANLT-004 —
	 * "per-dashboard tile breakdown").
	 *
	 * @param string $dashboardUuid The dashboard UUID.
	 * @param string $startDate Inclusive lower bound (`YYYY-MM-DD`).
	 * @param string $endDate Inclusive upper bound (`YYYY-MM-DD`).
	 *
	 * @return array<int, array{placementUuid: string, clickCount: int,
	 *   uniqueActorCount: int}>
	 *   Per-tile totals for the dashboard, ordered by `clickCount`
	 *   descending.
	 */
	public function findByDashboardInRange(
		string $dashboardUuid,
		string $startDate,
		string $endDate,
	): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('placement_uuid')
			->selectAlias(
				$qb->func()->sum('click_count'),
				'click_count_sum'
			)
			->selectAlias(
				$qb->func()->sum('unique_actor_count'),
				'unique_actor_sum'
			)
			->from(from: $this->getTableName())
			->where(
				$qb->expr()->eq(
					x: 'dashboard_uuid',
					y: $qb->createNamedParameter(value: $dashboardUuid)
				)
			)
			->andWhere(
				$this->bucketFrom(qb: $qb, startDate: $startDate)
			)
			->andWhere(
				$this->bucketUntil(qb: $qb, endDate: $endDate)
			)
			->groupBy('placement_uuid')
			->orderBy(sort: 'click_count_sum', order: 'DESC');

		return $this->fetchDashboardTileRows(qb: $qb);
	}//end findByDashboardInRange()

	/**
	 * Run a dashboard's per-tile query and map its aggregate rows.
	 *
	 * @param IQueryBuilder $qb The built query.
	 *
	 * @return array<mixed>
	 */
	private function fetchDashboardTileRows(IQueryBuilder $qb): array {
		$cursor = $qb->executeQuery();
		$rows = [];
		while (($row = $cursor->fetch()) !== false) {
			$rows[] = [
				'placementUuid' => (string)$row['placement_uuid'],
				'clickCount' => (int)$row['click_count_sum'],
				'uniqueActorCount' => (int)$row['unique_actor_sum'],
			];
		}

		$cursor->closeCursor();

		return $rows;
	}//end fetchDashboardTileRows()

	/**
	 * Find every aggregate row in an inclusive date range, ordered
	 * for CSV export (REQ-TANLT-005).
	 *
	 * @param string $startDate Inclusive lower bound (`YYYY-MM-DD`).
	 * @param string $endDate Inclusive upper bound (`YYYY-MM-DD`).
	 *
	 * @return TileClick[] The rows ordered by `(placement_uuid,
	 *                     click_bucket)` ascending.
	 */
	public function findAllInRange(
		string $startDate,
		string $endDate,
	): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from(from: $this->getTableName())
			->where(
				$this->bucketFrom(qb: $qb, startDate: $startDate)
			)
			->andWhere(
				$this->bucketUntil(qb: $qb, endDate: $endDate)
			)
			->orderBy(sort: 'placement_uuid', order: 'ASC')
			->addOrderBy(sort: 'click_bucket', order: 'ASC');

		return $this->findEntities(query: $qb);
	}//end findAllInRange()

	/**
	 * Increment counters for `(placementUuid, clickBucket)`,
	 * inserting the row when it does not yet exist (REQ-TANLT-001
	 * "one row per tile per day"). No per-event row is ever created —
	 * this is the ONLY write path into the table.
	 *
	 * @param array<string, mixed> $click `placementUuid`, `dashboardUuid` (the owning
	 *                                    dashboard), `clickBucket` (the UTC date `YYYY-MM-DD`),
	 *                                    `clickCountDelta` (increment for `click_count`) and
	 *                                    `uniqueCountDelta` (increment for `unique_actor_count`).
	 *
	 * @return TileClick The persisted row after the update.
	 */
	public function upsertClick(array $click): TileClick {
		$existing = $this->findByPlacementAndBucket(
			placementUuid: (string)$click['placementUuid'],
			clickBucket: (string)$click['clickBucket']
		);

		if ($existing !== null) {
			return $this->addToExisting(existing: $existing, click: $click);
		}

		return $this->insertFresh(click: $click);
	}//end upsertClick()

	/**
	 * Add a click's deltas to the row of its tile and day.
	 *
	 * @param TileClick            $existing The row of the tile and day.
	 * @param array<string, mixed> $click    The click, see {@see self::upsertClick()}.
	 *
	 * @return TileClick The updated row.
	 */
	private function addToExisting(TileClick $existing, array $click): TileClick {
		$existing->setClickCount($existing->getClickCount() + (int)$click['clickCountDelta']);
		$existing->setUniqueActorCount($existing->getUniqueActorCount() + (int)$click['uniqueCountDelta']);

		return $this->update(entity: $existing);
	}//end addToExisting()

	/**
	 * Insert the first row of a tile and day, deltas floored at zero.
	 *
	 * @param array<string, mixed> $click The click, see {@see self::upsertClick()}.
	 *
	 * @return TileClick The inserted row.
	 */
	private function insertFresh(array $click): TileClick {
		$row = new TileClick();
		$row->setPlacementUuid((string)$click['placementUuid']);
		$row->setDashboardUuid((string)$click['dashboardUuid']);
		$row->setClickBucket((string)$click['clickBucket']);
		$row->setClickCount(max((int)$click['clickCountDelta'], 0));
		$row->setUniqueActorCount(max((int)$click['uniqueCountDelta'], 0));

		return $this->insert(entity: $row);
	}//end insertFresh()

	/**
	 * Delete every aggregate row whose `click_bucket` is strictly
	 * older than `$beforeDate` (REQ-TANLT-005 — reused by the shared
	 * `PurgeViewsJob`).
	 *
	 * @param string $beforeDate Exclusive cutoff (`YYYY-MM-DD`).
	 *
	 * @return int The number of rows deleted.
	 */
	public function deleteOlderThan(string $beforeDate): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete(delete: $this->getTableName())
			->where(
				$qb->expr()->lt(
					x: 'click_bucket',
					y: $qb->createNamedParameter(value: $beforeDate)
				)
			);

		return $qb->executeStatement();
	}//end deleteOlderThan()

	/**
	 * Delete every aggregate row for a single placement (used when
	 * the parent placement itself is deleted — mirrors
	 * `DashboardViewMapper::deleteByDashboard()`).
	 *
	 * @param string $placementUuid The placement UUID.
	 *
	 * @return int The number of rows deleted.
	 */
	public function deleteByPlacement(string $placementUuid): int {
		$qb = $this->deleteWhere(match: ['placement_uuid' => $placementUuid]);

		return $qb->executeStatement();
	}//end deleteByPlacement()

	/**
	 * The `click_bucket >= startDate` condition of a date-range query.
	 *
	 * @param IQueryBuilder $qb        The query being built.
	 * @param string        $startDate Inclusive lower bound (`YYYY-MM-DD`).
	 *
	 * @return string The condition.
	 */
	private function bucketFrom(IQueryBuilder $qb, string $startDate): string {
		return $qb->expr()->gte(
			x: 'click_bucket',
			y: $qb->createNamedParameter(value: $startDate)
		);
	}//end bucketFrom()

	/**
	 * The `click_bucket <= endDate` condition of a date-range query.
	 *
	 * @param IQueryBuilder $qb      The query being built.
	 * @param string        $endDate Inclusive upper bound (`YYYY-MM-DD`).
	 *
	 * @return string The condition.
	 */
	private function bucketUntil(IQueryBuilder $qb, string $endDate): string {
		return $qb->expr()->lte(
			x: 'click_bucket',
			y: $qb->createNamedParameter(value: $endDate)
		);
	}//end bucketUntil()
}//end class
