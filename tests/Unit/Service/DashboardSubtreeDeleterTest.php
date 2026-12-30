<?php

/**
 * DashboardSubtreeDeleterTest
 *
 * The cascade-delete walk of a dashboard subtree (REQ-DASH-030, REQ-CSC-001).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboards/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Event\DashboardDeletedEvent;
use OCA\LaunchPad\Service\DashboardSubtreeDeleter;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests for DashboardSubtreeDeleter.
 */
#[CoversClass(\OCA\LaunchPad\Service\DashboardSubtreeDeleter::class)]
#[UsesClass(\OCA\LaunchPad\Service\SubtreeDeletion::class)]
#[UsesClass(Dashboard::class)]
#[UsesClass(DashboardDeletedEvent::class)]
class DashboardSubtreeDeleterTest extends TestCase {

	/**
	 * A dashboard with an id, a UUID and an owner.
	 *
	 * @param int    $id   The id.
	 * @param string $uuid The UUID.
	 *
	 * @return Dashboard
	 */
	private function dashboard(int $id, string $uuid): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setId($id);
		$dashboard->setUuid($uuid);
		$dashboard->setUserId('alice');
		$dashboard->setType(Dashboard::TYPE_USER);

		return $dashboard;
	}//end dashboard()

	/**
	 * Descendants go first (deepest last in the list goes first), the root last,
	 * each with its placements, in one transaction, one event each.
	 *
	 * @return void
	 */
	public function testTheWalkDeletesLeavesFirstInOneTransaction(): void {
		$root  = $this->dashboard(id: 1, uuid: 'root');
		$child = $this->dashboard(id: 2, uuid: 'child');
		$leaf  = $this->dashboard(id: 3, uuid: 'leaf');

		$dashboards = $this->createMock(DashboardMapper::class);
		$dashboards->expects($this->once())->method('findDescendants')->with('root')->willReturn([$child, $leaf]);
		$deleted = [];
		$dashboards->method('delete')->willReturnCallback(
			function (Dashboard $entity) use (&$deleted): Dashboard {
				$deleted[] = $entity->getUuid();
				return $entity;
			}
		);

		$placements = $this->createMock(WidgetPlacementMapper::class);
		$cleared    = [];
		$placements->method('deleteByDashboardId')->willReturnCallback(
			function (int $id) use (&$cleared): int {
				$cleared[] = $id;
				return 0;
			}
		);

		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->once())->method('beginTransaction');
		$db->expects($this->once())->method('commit');
		$db->expects($this->never())->method('rollBack');

		$events     = [];
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (object $event) use (&$events): void {
				$events[] = $event;
			}
		);

		$count = (new DashboardSubtreeDeleter($db, $dashboards, $placements, $dispatcher))->deleteSubtree(dashboard: $root);

		$this->assertSame(expected: 3, actual: $count);
		$this->assertSame(expected: ['leaf', 'child', 'root'], actual: $deleted);
		$this->assertSame(expected: [3, 2, 1], actual: $cleared);
		$this->assertCount(expectedCount: 3, haystack: $events);
		$this->assertContainsOnlyInstancesOf(className: DashboardDeletedEvent::class, haystack: $events);
		$this->assertSame(expected: 'leaf', actual: $events[0]->getDashboardUuid());
	}//end testTheWalkDeletesLeavesFirstInOneTransaction()

	/**
	 * A failure rolls the transaction back and is rethrown.
	 *
	 * @return void
	 */
	public function testAFailureRollsBackAndRethrows(): void {
		$dashboards = $this->createMock(DashboardMapper::class);
		$dashboards->method('findDescendants')->willReturn([]);
		$dashboards->method('delete')->willThrowException(new RuntimeException('disk full'));

		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->once())->method('beginTransaction');
		$db->expects($this->never())->method('commit');
		$db->expects($this->once())->method('rollBack');

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'disk full');

		(new DashboardSubtreeDeleter($db, $dashboards, $this->createMock(WidgetPlacementMapper::class)))->deleteSubtree(
			dashboard: $this->dashboard(id: 1, uuid: 'root')
		);
	}//end testAFailureRollsBackAndRethrows()

	/**
	 * Without a dispatcher the delete runs and no event is sent; a dashboard
	 * without a UUID has no descendant lookup and sends none either.
	 *
	 * @return void
	 */
	public function testWithoutADispatcherNothingIsAnnounced(): void {
		$dashboards = $this->createMock(DashboardMapper::class);
		$dashboards->expects($this->never())->method('findDescendants');
		$dashboards->expects($this->once())->method('delete');

		$root = new Dashboard();
		$root->setId(5);

		$deleter = new DashboardSubtreeDeleter($this->createMock(IDBConnection::class), $dashboards, $this->createMock(WidgetPlacementMapper::class));
		$count   = $deleter->deleteSubtree(dashboard: $root);

		$this->assertSame(expected: 1, actual: $count);
	}//end testWithoutADispatcherNothingIsAnnounced()
}//end class
