<?php

/**
 * DashboardSubtreeDeleter
 *
 * The cascade-delete walk of a dashboard subtree (REQ-DASH-030): leaves
 * first, widget placements with each dashboard, one transaction, and the
 * cascade event per removed dashboard (REQ-CSC-001). DashboardTreeService
 * hands its deleteSubtree() to this class.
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
 * @spec openspec/specs/dashboards/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use DateTimeImmutable;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Event\DashboardDeletedEvent;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IDBConnection;

/**
 * Deletes a dashboard subtree with its widget placements.
 *
 * @spec openspec/specs/dashboards/spec.md
 */
class DashboardSubtreeDeleter {

	/**
	 * Constructor.
	 *
	 * @param IDBConnection         $db              The connection that wraps the cascade in a transaction.
	 * @param DashboardMapper       $dashboardMapper The dashboard mapper.
	 * @param WidgetPlacementMapper $placementMapper The widget placement mapper.
	 * @param IEventDispatcher|null $eventDispatcher Dispatcher for DashboardDeletedEvent; none skips the event.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly DashboardMapper $dashboardMapper,
		private readonly WidgetPlacementMapper $placementMapper,
		private readonly ?IEventDispatcher $eventDispatcher = null,
	) {
	}//end __construct()

	/**
	 * Cascade-delete a dashboard subtree (REQ-DASH-030).
	 *
	 * Deletes the dashboard plus every descendant (breadth-first). All
	 * widget placements on every removed dashboard are cascaded via
	 * {@see WidgetPlacementMapper::deleteByDashboardId()} per REQ-DASH-005.
	 * Wrapped in a single transaction so a mid-walk failure leaves no
	 * orphan placements.
	 *
	 * @param Dashboard $dashboard The root of the subtree to delete.
	 *
	 * @return int The total number of dashboards removed (root + descendants).
	 *
	 * @spec openspec/specs/dashboards/spec.md
	 */
	public function deleteSubtree(Dashboard $dashboard): int {
		$this->db->beginTransaction();
		try {
			$deleted = $this->deleteLeavesFirst(dashboard: $dashboard);

			$this->db->commit();
		} catch (\Throwable $t) {
			$this->db->rollBack();
			throw $t;
		}//end try

		return $deleted;
	}//end deleteSubtree()

	/**
	 * Delete the descendants of a dashboard, leaves first, then the
	 * dashboard itself.
	 *
	 * Leaves go first (descendants in reverse order) so that the
	 * adjacency-list invariants stay consistent during the walk.
	 *
	 * @param Dashboard $dashboard The subtree root.
	 *
	 * @return int The number of dashboards deleted.
	 */
	private function deleteLeavesFirst(Dashboard $dashboard): int {
		$rootUuid = (string)$dashboard->getUuid();
		$descendants = [];
		if ($rootUuid !== '') {
			$descendants = $this->dashboardMapper->findDescendants(
				ancestorUuid: $rootUuid
			);
		}

		$deletion = new SubtreeDeletion(root: $dashboard, deletedAt: new DateTimeImmutable());
		foreach (array_reverse($descendants) as $child) {
			$this->deleteDashboardWithPlacements(target: $child, deletion: $deletion);
		}

		$this->deleteDashboardWithPlacements(target: $dashboard, deletion: $deletion);

		return (count($descendants) + 1);
	}//end deleteLeavesFirst()

	/**
	 * Delete one dashboard, its widget placements, and announce the removal.
	 *
	 * Shared by the descendant walk and the subtree root. Owner and type
	 * are read off the target and fall back to the subtree root when the
	 * row does not carry them — for the root itself that collapses to
	 * reading its own values.
	 *
	 * The event is only dispatched when a dispatcher is wired and the
	 * dashboard carries a non-empty UUID (REQ-CSC-001).
	 *
	 * @param Dashboard       $target   The dashboard to remove.
	 * @param SubtreeDeletion $deletion The subtree root and the timestamp shared by the whole cascade.
	 *
	 * @return void
	 */
	private function deleteDashboardWithPlacements(Dashboard $target, SubtreeDeletion $deletion): void {
		$targetId = $target->getId();
		if ($targetId !== null) {
			$this->placementMapper->deleteByDashboardId(
				dashboardId: $targetId
			);
		}

		$this->dashboardMapper->delete(entity: $target);

		// SB1 fix: dispatch cascade event (REQ-CSC-001).
		$this->dispatchDeleted(target: $target, deletion: $deletion);
	}//end deleteDashboardWithPlacements()

	/**
	 * Dispatch the cascade event of a deleted dashboard; skipped without
	 * a dispatcher or a UUID. The owner and type fall back to the subtree
	 * root's.
	 *
	 * @param Dashboard       $target   The deleted dashboard.
	 * @param SubtreeDeletion $deletion The subtree delete it is part of.
	 *
	 * @return void
	 */
	private function dispatchDeleted(Dashboard $target, SubtreeDeletion $deletion): void {
		$targetUuid = (string)$target->getUuid();
		if ($this->eventDispatcher === null || $targetUuid === '') {
			return;
		}

		$fallback = $deletion->root;
		$this->eventDispatcher->dispatchTyped(
			new DashboardDeletedEvent(
				dashboardUuid: $targetUuid,
				ownerUserId:   (string)($target->getUserId() ?? $fallback->getUserId() ?? ''),
				type:          (string)($target->getType() ?? $fallback->getType() ?? Dashboard::TYPE_USER),
				deletedAt:     $deletion->deletedAt,
				dashboardId:   $target->getId()
			)
		);
	}//end dispatchDeleted()
}//end class
