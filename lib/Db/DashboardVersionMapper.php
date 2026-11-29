<?php

/**
 * DashboardVersionMapper
 *
 * Database mapper for {@see DashboardVersion} entities backing the
 * `oc_launchpad_dash_versions` table. Handles per-dashboard listing,
 * monotonic versionNumber allocation, retention pruning (50-row limit
 * per dashboard, REQ-VERS-006), and cascade cleanup on dashboard
 * deletion.
 *
 * @category  Database
 * @package   OCA\LaunchPad\Db
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Mapper for DashboardVersion entities.
 *
 * @extends QBMapper<DashboardVersion>
 */
class DashboardVersionMapper extends QBMapper {
	use ColumnMatchQueries;


	/**
	 * Default per-dashboard retention limit (REQ-VERS-006).
	 *
	 * @var integer
	 */
	public const DEFAULT_RETENTION = 50;

	/**
	 * Constructor
	 *
	 * @param IDBConnection $db The database connection.
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct(
			db: $db,
			tableName: 'launchpad_dash_versions',
			entityClass: DashboardVersion::class
		);
	}//end __construct()

	/**
	 * Find every version row for a given dashboard, newest-first.
	 *
	 * @param string $dashboardUuid The dashboard UUID.
	 *
	 * @return DashboardVersion[] The version rows ordered by versionNumber DESC.
	 */
	public function findByDashboardUuid(string $dashboardUuid): array {
		$qb = $this->selectWhere(match: ['dashboard_uuid' => $dashboardUuid]);
		$qb->orderBy(sort: 'version_number', order: 'DESC');

		return $this->findEntities(query: $qb);
	}//end findByDashboardUuid()

	/**
	 * Find the newest N version rows for a dashboard, newest-first.
	 *
	 * @param string $dashboardUuid The dashboard UUID.
	 * @param integer $limit Maximum number of rows.
	 *
	 * @return DashboardVersion[] The newest-first version rows.
	 */
	public function findLatestByDashboard(
		string $dashboardUuid,
		int $limit,
	): array {
		$qb = $this->selectWhere(match: ['dashboard_uuid' => $dashboardUuid]);
		$qb->orderBy(sort: 'version_number', order: 'DESC')
			->setMaxResults(maxResults: $limit);

		return $this->findEntities(query: $qb);
	}//end findLatestByDashboard()

	/**
	 * Find a single version row by (dashboardUuid, versionNumber).
	 *
	 * @param string $dashboardUuid The dashboard UUID.
	 * @param integer $versionNumber The version number.
	 *
	 * @return DashboardVersion The version row.
	 *
	 * @throws DoesNotExistException When the row does not exist.
	 */
	public function findByDashboardAndVersion(
		string $dashboardUuid,
		int $versionNumber,
	): DashboardVersion {
		$qb = $this->selectWhere(match: ['dashboard_uuid' => $dashboardUuid, 'version_number' => $versionNumber]);

		return $this->findEntity(query: $qb);
	}//end findByDashboardAndVersion()

	/**
	 * Find a single version row by its id (publication-is-a-version: the
	 * dashboard's published and scheduled pointers hold version ids).
	 *
	 * @param integer $id The version id.
	 *
	 * @return DashboardVersion The version row.
	 *
	 * @throws DoesNotExistException When the row does not exist.
	 *
	 * @spec openspec/changes/publication-is-a-version/specs/dashboards/spec.md#requirement-exactly-one-version-of-a-dashboard-is-published-req-pub-001
	 */
	public function findById(int $id): DashboardVersion {
		return $this->findEntity(query: $this->selectWhere(match: ['id' => $id]));
	}//end findById()

	/**
	 * Find the highest versionNumber currently stored for a dashboard.
	 *
	 * Used by {@see DashboardVersionService::captureSnapshot()} to allocate
	 * the next monotonic versionNumber. Returns `0` when the dashboard
	 * has no snapshots yet.
	 *
	 * @param string $dashboardUuid The dashboard UUID.
	 *
	 * @return integer The highest versionNumber, or 0 if none.
	 */
	public function findMaxVersionNumber(string $dashboardUuid): int {
		$qb = $this->db->getQueryBuilder();
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$qb->select($qb->func()->max('version_number'))
			->from(from: $this->getTableName());
		(new DashboardUuidCondition())->restrict(qb: $qb, dashboardUuid: $dashboardUuid);

		return self::fetchScalar(qb: $qb);
	}//end findMaxVersionNumber()

	/**
	 * Count how many version rows exist for a dashboard.
	 *
	 * @param string $dashboardUuid The dashboard UUID.
	 *
	 * @return integer The version row count.
	 */
	public function countByDashboard(string $dashboardUuid): int {
		$qb = $this->db->getQueryBuilder();
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$qb->select($qb->func()->count('*'))
			->from(from: $this->getTableName());
		(new DashboardUuidCondition())->restrict(qb: $qb, dashboardUuid: $dashboardUuid);

		return self::fetchScalar(qb: $qb);
	}//end countByDashboard()

	/**
	 * Run a single-value aggregate query and return its value as an
	 * integer; 0 when it yields nothing.
	 *
	 * @param IQueryBuilder $qb The aggregate query.
	 *
	 * @return int The value.
	 */
	private static function fetchScalar(IQueryBuilder $qb): int {
		$result = $qb->executeQuery();
		$value = $result->fetchOne();
		$result->closeCursor();

		if ($value === false || $value === null) {
			return 0;
		}

		return (int)$value;
	}//end fetchScalar()

	/**
	 * Delete the oldest rows for a dashboard until at most `$keepCount`
	 * remain (REQ-VERS-006).
	 *
	 * Pruning is monotonic-safe: surviving rows keep their original
	 * versionNumber values, so the next snapshot continues the sequence
	 * (REQ-VERS-006 scenario "pruning does not affect versionNumber
	 * sequence").
	 *
	 * @param string $dashboardUuid The dashboard UUID.
	 * @param integer $keepCount The maximum row count to retain.
	 *
	 * @return integer The number of rows deleted.
	 */
	public function pruneOldVersions(
		string $dashboardUuid,
		int $keepCount = self::DEFAULT_RETENTION,
	): int {
		$total = $this->countByDashboard(dashboardUuid: $dashboardUuid);
		if ($total <= $keepCount) {
			return 0;
		}

		// Delete the lowest version_number rows (oldest by monotonic
		// numbering). We DO NOT use ORDER BY + LIMIT in the DELETE
		// because Postgres does not support it; instead we determine
		// the cutoff version number then delete everything below it.
		$cutoff = $this->findCutoffVersionNumber(
			dashboardUuid: $dashboardUuid,
			keepCount: $keepCount
		);
		if ($cutoff === null) {
			return 0;
		}

		$qb = $this->deleteWhere(match: ['dashboard_uuid' => $dashboardUuid]);
		$qb->andWhere(
				$qb->expr()->lt(
					x: 'version_number',
					y: $qb->createNamedParameter(
						value: $cutoff,
						type: IQueryBuilder::PARAM_INT
					)
				)
			);

		return $qb->executeStatement();
	}//end pruneOldVersions()

	/**
	 * Delete every version row for a given dashboard (cascade cleanup).
	 *
	 * Invoked from the dashboard delete path / cascade-events listener.
	 * Idempotent — calling on a dashboard with no versions is a no-op.
	 *
	 * @param string $dashboardUuid The dashboard UUID.
	 *
	 * @return integer The number of rows deleted.
	 */
	public function deleteByDashboardUuid(string $dashboardUuid): int {
		$qb = $this->deleteWhere(match: ['dashboard_uuid' => $dashboardUuid]);

		return $qb->executeStatement();
	}//end deleteByDashboardUuid()

	/**
	 * Resolve the lowest versionNumber that should survive pruning.
	 *
	 * Returns the (total - keep + 1)-th newest versionNumber. Anything
	 * strictly less than this value is older and gets dropped.
	 *
	 * @param string $dashboardUuid The dashboard UUID.
	 * @param integer $keepCount The maximum row count to retain.
	 *
	 * @return integer|null The cutoff versionNumber, or null if nothing to prune.
	 */
	private function findCutoffVersionNumber(
		string $dashboardUuid,
		int $keepCount,
	): ?int {
		$qb = $this->db->getQueryBuilder();
		$qb->select('version_number')
			->from(from: $this->getTableName());
		(new DashboardUuidCondition())->restrict(qb: $qb, dashboardUuid: $dashboardUuid)
			->orderBy(sort: 'version_number', order: 'DESC')
			->setMaxResults(maxResults: $keepCount);

		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();

		if (count($rows) < $keepCount) {
			return null;
		}

		$last = end($rows);
		if ($last === false || isset($last['version_number']) === false) {
			return null;
		}

		return (int)$last['version_number'];
	}//end findCutoffVersionNumber()
}//end class
