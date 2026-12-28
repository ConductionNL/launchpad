<?php

/**
 * DashboardShareMapper
 *
 * Database mapper for DashboardShare entities. Covers the
 * oc_launchpad_dashboard_shares table. REQ-SHARE-001.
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
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IDBConnection;

/**
 * Mapper for DashboardShare entities.
 *
 * @extends QBMapper<DashboardShare>
 * @spec    openspec/changes/launchpad-legacy-quality-cleanup/tasks.md#task-1
 */
class DashboardShareMapper extends QBMapper {
	use ColumnMatchQueries;
	use OrphanRowQueries;

	/**
	 * Parent link for the orphan queries: alias, parent table, parent alias, foreign key.
	 */
	private const ORPHAN_LINK = ['s', 'launchpad_dashboards', 'd', 'dashboard_id'];

	/**
	 * Constructor
	 *
	 * @param IDBConnection $db The database connection.
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct(
			db: $db,
			tableName: 'launchpad_dashboard_shares',
			entityClass: DashboardShare::class
		);
	}//end __construct()

	/**
	 * Find a share by ID.
	 *
	 * @param int $id The share ID.
	 *
	 * @return DashboardShare The share.
	 *
	 * @throws DoesNotExistException When not found.
	 * @spec   openspec/changes/launchpad-legacy-quality-cleanup/tasks.md#task-1
	 */
	public function find(int $id): DashboardShare {
		$qb = $this->selectWhere(match: ['id' => $id]);

		return $this->findEntity(query: $qb);
	}//end find()

	/**
	 * Find all shares for a dashboard.
	 *
	 * @param int $dashboardId The dashboard ID.
	 *
	 * @return DashboardShare[] The shares.
	 * @spec   openspec/changes/launchpad-legacy-quality-cleanup/tasks.md#task-1
	 */
	public function findByDashboardId(int $dashboardId): array {
		$qb = $this->selectWhere(match: ['dashboard_id' => $dashboardId]);
		$qb->orderBy(sort: 'created_at', order: 'ASC');

		return $this->findEntities(query: $qb);
	}//end findByDashboardId()

	/**
	 * The shares of these dashboards, oldest first, in one query per 1000
	 * dashboards.
	 *
	 * @param list<int> $dashboardIds The dashboard ids.
	 *
	 * @return DashboardShare[] The shares.
	 * @spec   openspec/specs/dashboard-acknowledgements/spec.md
	 */
	public function findByDashboardIds(array $dashboardIds): array {
		return $this->findWhereIn(column: 'dashboard_id', values: array_map('intval', $dashboardIds), orderBy: 'created_at');
	}//end findByDashboardIds()

	/**
	 * The ids of every dashboard that has at least one share.
	 *
	 * @return list<int> The dashboard ids.
	 *
	 * @spec openspec/changes/openregister-leaf-integrations/tasks.md#task-4
	 */
	public function findSharedDashboardIds(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->selectDistinct('dashboard_id')->from(from: $this->getTableName());
		$result = $qb->executeQuery();
		$ids    = [];
		while (($row = $result->fetch()) !== false) {
			$id = (int)($row['dashboard_id'] ?? 0);
			if ($id > 0) {
				$ids[] = $id;
			}
		}

		$result->closeCursor();

		return $ids;
	}//end findSharedDashboardIds()

	/**
	 * Find shares for a dashboard with a specific permission level.
	 *
	 * @param int $dashboardId The dashboard ID.
	 * @param string $permissionLevel The required permission level.
	 *
	 * @return DashboardShare[] The shares.
	 * @spec   openspec/changes/launchpad-legacy-quality-cleanup/tasks.md#task-1
	 */
	public function findByDashboardAndLevel(
		int $dashboardId,
		string $permissionLevel,
	): array {
		$qb = $this->selectWhere(match: ['dashboard_id' => $dashboardId, 'permission_level' => $permissionLevel]);
		$qb->orderBy(sort: 'created_at', order: 'ASC');

		return $this->findEntities(query: $qb);
	}//end findByDashboardAndLevel()

	/**
	 * Find a specific share by (dashboardId, shareType, shareWith).
	 *
	 * Returns null when not found (no exception).
	 *
	 * @param int $dashboardId The dashboard ID.
	 * @param string $shareType The share type.
	 * @param string $shareWith The recipient.
	 *
	 * @return DashboardShare|null The share or null.
	 * @spec   openspec/changes/launchpad-legacy-quality-cleanup/tasks.md#task-1
	 */
	public function findShare(
		int $dashboardId,
		string $shareType,
		string $shareWith,
	): ?DashboardShare {
		$qb = $this->selectWhere(match: ['dashboard_id' => $dashboardId, 'share_type' => $shareType, 'share_with' => $shareWith]);

		try {
			return $this->findEntity(query: $qb);
		} catch (DoesNotExistException) {
			return null;
		}
	}//end findShare()

	/**
	 * Find every share that grants access to a given user, considering both
	 * direct user shares and group shares. REQ-SHARE-002.
	 *
	 * @param string $userId The recipient user id.
	 * @param string[] $groupIds The recipient's group ids.
	 *
	 * @return DashboardShare[] The shares.
	 * @spec   openspec/changes/launchpad-legacy-quality-cleanup/tasks.md#task-1
	 */
	public function findForRecipient(string $userId, array $groupIds): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from(from: $this->getTableName());

		$userClause = self::userRecipientClause(qb: $qb, userId: $userId);

		$qb->where($userClause);
		if (count($groupIds) > 0) {
			$groupClause = self::groupRecipientClause(qb: $qb, groupIds: $groupIds);
			$qb->where($qb->expr()->orX($userClause, $groupClause));
		}

		return $this->findEntities(query: $qb);
	}//end findForRecipient()

	/**
	 * The condition of a share with one user.
	 *
	 * @param IQueryBuilder $qb     The query.
	 * @param string        $userId The recipient user.
	 *
	 * @return ICompositeExpression The condition.
	 */
	private static function userRecipientClause(IQueryBuilder $qb, string $userId): ICompositeExpression {
		return $qb->expr()->andX(
			$qb->expr()->eq(
				x: 'share_type',
				y: $qb->createNamedParameter(value: DashboardShare::SHARE_TYPE_USER)
			),
			$qb->expr()->eq(
				x: 'share_with',
				y: $qb->createNamedParameter(value: $userId)
			)
		);
	}//end userRecipientClause()

	/**
	 * The condition of a share with one of the groups.
	 *
	 * @param IQueryBuilder $qb       The query.
	 * @param string[]      $groupIds The recipient's groups.
	 *
	 * @return ICompositeExpression The condition.
	 */
	private static function groupRecipientClause(IQueryBuilder $qb, array $groupIds): ICompositeExpression {
		return $qb->expr()->andX(
			$qb->expr()->eq(
				x: 'share_type',
				y: $qb->createNamedParameter(value: DashboardShare::SHARE_TYPE_GROUP)
			),
			$qb->expr()->in(
				x: 'share_with',
				y: $qb->createNamedParameter(
					value: $groupIds,
					type: IQueryBuilder::PARAM_STR_ARRAY
				)
			)
		);
	}//end groupRecipientClause()

	/**
	 * Delete all shares for a dashboard.
	 *
	 * Keyed on the integer id, so it works after the dashboard row itself
	 * has been deleted, which is when `DashboardDeletedEvent` fires.
	 *
	 * @param int $dashboardId The dashboard ID.
	 *
	 * @return int The number of rows deleted.
	 * @spec   openspec/changes/launchpad-legacy-quality-cleanup/tasks.md#task-1
	 */
	public function deleteByDashboardId(int $dashboardId): int {
		$qb = $this->deleteWhere(match: ['dashboard_id' => $dashboardId]);

		return $qb->executeStatement();
	}//end deleteByDashboardId()

	/**
	 * Delete all shares where the recipient is a specific user.
	 *
	 * Only removes user-type shares (group membership cleanup is handled
	 * by Nextcloud's own group management hooks). REQ-SHARE-012.
	 *
	 * @param string $userId The recipient user ID.
	 *
	 * @return int The number of rows deleted.
	 * @spec   openspec/changes/launchpad-legacy-quality-cleanup/tasks.md#task-1
	 */
	public function deleteByRecipientUser(string $userId): int {
		$qb = $this->deleteWhere(match: ['share_type' => DashboardShare::SHARE_TYPE_USER, 'share_with' => $userId]);

		return $qb->executeStatement();
	}//end deleteByRecipientUser()

	/**
	 * Delete all shares not in the given set for a dashboard.
	 *
	 * Used by the bulk-replace endpoint to remove shares not in the new
	 * payload. REQ-SHARE-009.
	 *
	 * @param int $dashboardId The dashboard ID.
	 * @param string[] $keepKeys Keys of form "{shareType}:{shareWith}"
	 *                           to preserve.
	 *
	 * @return int The number of rows deleted.
	 * @spec   openspec/changes/launchpad-legacy-quality-cleanup/tasks.md#task-1
	 */
	public function deleteNotIn(int $dashboardId, array $keepKeys): int {
		// Load existing rows and delete those whose composite key is not in keepKeys.
		$existing = $this->findByDashboardId(dashboardId: $dashboardId);
		$deleted = 0;
		foreach ($existing as $share) {
			$key = $share->getShareType() . ':' . $share->getShareWith();
			if (in_array(needle: $key, haystack: $keepKeys, strict: true) === false) {
				$this->delete(entity: $share);
				$deleted++;
			}
		}

		return $deleted;
	}//end deleteNotIn()

	/**
	 * Count share rows whose `dashboard_id` no longer points at any
	 * row in `launchpad_dashboards`.
	 *
	 * Used by the orphaned-data-cleanup scan path (REQ-CLN-001)
	 * to surface the count of dangling shares that survived a manual
	 * SQL delete or a corrupted cascade. Shares are normally cleared
	 * by `DashboardService::delete()` in-band, so this number SHOULD
	 * be 0 on a healthy install.
	 *
	 * @return int The number of orphaned share rows.
	 * @spec   openspec/changes/launchpad-legacy-quality-cleanup/tasks.md#task-1
	 */
	public function countOrphaned(): int {
		return $this->countOrphanRows(link: self::ORPHAN_LINK);
	}//end countOrphaned()

	/**
	 * Delete share rows whose `dashboard_id` no longer points at any
	 * row in `launchpad_dashboards`.
	 *
	 * Companion to {@see self::countOrphaned()} on the purge path
	 * (REQ-CLN-002). Resolves the orphan IDs first via a SELECT and
	 * then deletes them by primary key — Doctrine DBAL doesn't
	 * support DELETE…JOIN portably across MySQL/Postgres/SQLite.
	 *
	 * @return int The number of rows deleted.
	 * @spec   openspec/changes/launchpad-legacy-quality-cleanup/tasks.md#task-1
	 */
	public function deleteOrphaned(): int {
		return $this->deleteOrphanRows(link: self::ORPHAN_LINK);
	}//end deleteOrphaned()

	/**
	 * Delete all shares the caller owns that target a specific recipient.
	 *
	 * Joins logically: finds dashboards owned by $ownerId via DashboardMapper
	 * query. Uses a subquery on the dashboard table. REQ-SHARE-010.
	 *
	 * @param string $shareType The share type.
	 * @param string $shareWith The recipient.
	 * @param string $ownerId The dashboard owner.
	 *
	 * @return int The number of rows deleted.
	 * @spec   openspec/changes/launchpad-legacy-quality-cleanup/tasks.md#task-1
	 */
	public function deleteByOwnerAndRecipient(
		string $shareType,
		string $shareWith,
		string $ownerId,
	): int {
		// Every value is bound on this one builder: a second builder for the
		// subquery would number its parameters from 1 as well and collide.
		$qb = $this->db->getQueryBuilder();
		$qb->delete(delete: $this->getTableName());
		$this->whereOwnerSharesWith(qb: $qb, shareType: $shareType, shareWith: $shareWith, ownerId: $ownerId);

		return $qb->executeStatement();
	}//end deleteByOwnerAndRecipient()

	/**
	 * The ids of the dashboards one owner shares with the named recipient.
	 *
	 * @param string $shareType The share type.
	 * @param string $shareWith The recipient user/group ID.
	 * @param string $ownerId   The dashboard owner.
	 *
	 * @return list<int> The dashboard ids.
	 *
	 * @spec openspec/specs/dashboard-sharing/spec.md
	 */
	public function findDashboardIdsByOwnerAndRecipient(
		string $shareType,
		string $shareWith,
		string $ownerId,
	): array {
		$qb = $this->db->getQueryBuilder();
		$qb->selectDistinct('dashboard_id')->from(from: $this->getTableName());
		$this->whereOwnerSharesWith(qb: $qb, shareType: $shareType, shareWith: $shareWith, ownerId: $ownerId);

		$result = $qb->executeQuery();
		$ids    = [];
		while (($row = $result->fetch()) !== false) {
			$ids[] = (int)$row['dashboard_id'];
		}

		$result->closeCursor();

		return $ids;
	}//end findDashboardIdsByOwnerAndRecipient()

	/**
	 * Limit a builder to the shares of one owner's dashboards with one recipient.
	 *
	 * @param IQueryBuilder $qb        The builder, which binds every value.
	 * @param string        $shareType The share type.
	 * @param string        $shareWith The recipient user/group ID.
	 * @param string        $ownerId   The dashboard owner.
	 *
	 * @return void
	 */
	private function whereOwnerSharesWith(IQueryBuilder $qb, string $shareType, string $shareWith, string $ownerId): void {
		$qb->where(
			$qb->expr()->in(
				x: 'dashboard_id',
				y: $this->dashboardIdsOwnedBy(qb: $qb, ownerId: $ownerId)
			)
		)
			->andWhere($this->columnEquals(qb: $qb, column: 'share_type', value: $shareType))
			->andWhere($this->columnEquals(qb: $qb, column: 'share_with', value: $shareWith));
	}//end whereOwnerSharesWith()

	/**
	 * The subquery of the dashboards one user owns, bound on the caller's builder.
	 *
	 * @param IQueryBuilder $qb      The builder the value is bound on.
	 * @param string        $ownerId The dashboard owner.
	 *
	 * @return IQueryFunction The subquery.
	 */
	private function dashboardIdsOwnedBy(IQueryBuilder $qb, string $ownerId): IQueryFunction {
		return $qb->createFunction(
			call: '(SELECT `id` FROM `*PREFIX*launchpad_dashboards` WHERE `user_id` = '
				. (string)$qb->createNamedParameter(value: $ownerId) . ')'
		);
	}//end dashboardIdsOwnedBy()

	/**
	 * A `column = :value` condition with the value bound on the caller's builder.
	 *
	 * @param IQueryBuilder $qb     The builder the value is bound on.
	 * @param string        $column The column.
	 * @param string        $value  The value.
	 *
	 * @return string The condition.
	 */
	private function columnEquals(IQueryBuilder $qb, string $column, string $value): string {
		return (string)$qb->expr()->eq(x: $column, y: $qb->createNamedParameter(value: $value));
	}//end columnEquals()

	/**
	 * Delete all shares for a dashboard identified by UUID.
	 *
	 * Uses a subquery to translate the UUID to an integer dashboard_id.
	 *
	 * ⚠️ ONLY WHILE THE DASHBOARD ROW STILL EXISTS. This used to say it was
	 * triggered by cascade-event processing. Nothing called it, and it could
	 * not have worked there: `DashboardDeletedEvent` fires after the row is
	 * gone, so the subquery matches nothing and zero rows are deleted.
	 * `DashboardSharesListener` deletes by id and uses this only as the
	 * fallback for an event that carries no id.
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
}//end class
