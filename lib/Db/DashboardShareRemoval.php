<?php

/**
 * DashboardShareRemoval
 *
 * The bulk delete, orphan-count and owner-scope methods of DashboardShareMapper, kept in
 * a trait so the mapper stays within the public-method limit.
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

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;

/**
 * Removes and counts DashboardShare rows. Used by DashboardShareMapper, which
 * supplies deleteWhere(), findByDashboardId(), whereOwnerSharesWith(), the
 * orphan queries and ORPHAN_LINK.
 */
trait DashboardShareRemoval {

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
	 * @param OwnerShareRecipient $scope The owner and the recipient.
	 *
	 * @return int The number of rows deleted.
	 * @spec   openspec/changes/launchpad-legacy-quality-cleanup/tasks.md#task-1
	 */
	public function deleteByOwnerAndRecipient(OwnerShareRecipient $scope): int {
		// Every value is bound on this one builder: a second builder for the
		// subquery would number its parameters from 1 as well and collide.
		$qb = $this->db->getQueryBuilder();
		$qb->delete(delete: $this->getTableName());
		$this->whereOwnerSharesWith(qb: $qb, scope: $scope);

		return $qb->executeStatement();
	}//end deleteByOwnerAndRecipient()

	/**
	 * The ids of the dashboards one owner shares with the named recipient.
	 *
	 * @param OwnerShareRecipient $scope The owner and the recipient.
	 *
	 * @return list<int> The dashboard ids.
	 *
	 * @spec openspec/specs/dashboard-sharing/spec.md
	 */
	public function findDashboardIdsByOwnerAndRecipient(OwnerShareRecipient $scope): array {
		$qb = $this->db->getQueryBuilder();
		$qb->selectDistinct('dashboard_id')->from(from: $this->getTableName());
		$this->whereOwnerSharesWith(qb: $qb, scope: $scope);

		$result = $qb->executeQuery();
		$ids    = [];
		while (($row = $result->fetch()) !== false) {
			$ids[] = (int)$row['dashboard_id'];
		}

		$result->closeCursor();

		return $ids;
	}//end findDashboardIdsByOwnerAndRecipient()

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

	/**
	 * Limit a builder to the shares of one owner's dashboards with one recipient.
	 *
	 * @param IQueryBuilder       $qb    The builder, which binds every value.
	 * @param OwnerShareRecipient $scope The owner and the recipient.
	 *
	 * @return void
	 */
	private function whereOwnerSharesWith(IQueryBuilder $qb, OwnerShareRecipient $scope): void {
		$qb->where(
			$qb->expr()->in(
				x: 'dashboard_id',
				y: $this->dashboardIdsOwnedBy(qb: $qb, ownerId: $scope->ownerId)
			)
		)
			->andWhere($this->columnEquals(qb: $qb, column: 'share_type', value: $scope->shareType))
			->andWhere($this->columnEquals(qb: $qb, column: 'share_with', value: $scope->shareWith));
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
}//end trait
