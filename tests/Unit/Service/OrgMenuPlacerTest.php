<?php

/**
 * OrgMenuPlacerTest
 *
 * Unit coverage for placing a migrated organisation menu on a dashboard:
 * the grid rectangle per rail position, moving the widgets in its way
 * down, the target dashboard and the unpublished fallback.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/menu-widget/spec.md#requirement-req-menu-013-the-organisation-menu-becomes-a-menu-widget
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\DashboardFactory;
use OCA\LaunchPad\Service\OrgMenuPlacer;
use PHPUnit\Framework\TestCase;

/**
 * Tests for {@see OrgMenuPlacer}.
 */
class OrgMenuPlacerTest extends TestCase {
	/**
	 * The menu sits in the first column for left and hidden, the last column
	 * for right and across the first row for top.
	 *
	 * @return void
	 */
	public function testRectForPerPosition(): void {
		$this->assertSame(
			expected: ['x' => 0, 'y' => 0, 'w' => 3, 'h' => 8],
			actual: OrgMenuPlacer::rectFor(position: 'left', columns: 12)
		);
		$this->assertSame(
			expected: ['x' => 0, 'y' => 0, 'w' => 3, 'h' => 8],
			actual: OrgMenuPlacer::rectFor(position: 'hidden', columns: 12)
		);
		$this->assertSame(
			expected: ['x' => 9, 'y' => 0, 'w' => 3, 'h' => 8],
			actual: OrgMenuPlacer::rectFor(position: 'right', columns: 12)
		);
		$this->assertSame(
			expected: ['x' => 0, 'y' => 0, 'w' => 12, 'h' => 2],
			actual: OrgMenuPlacer::rectFor(position: 'top', columns: 12)
		);
	}//end testRectForPerPosition()

	/**
	 * A grid narrower than the side width shrinks the side column to fit.
	 *
	 * @return void
	 */
	public function testRectForNarrowGridClampsSideWidth(): void {
		$this->assertSame(
			expected: ['x' => 0, 'y' => 0, 'w' => 2, 'h' => 8],
			actual: OrgMenuPlacer::rectFor(position: 'right', columns: 2)
		);
	}//end testRectForNarrowGridClampsSideWidth()

	/**
	 * Widgets that overlap the menu move just below it; others stay put.
	 *
	 * @return void
	 */
	public function testMakeRoomMovesOnlyOverlappingPlacementsBelowTheMenu(): void {
		$rect    = OrgMenuPlacer::rectFor(position: 'left', columns: 12);
		$hit     = $this->placement(x: 0, y: 0, w: 4, h: 2);
		$beside  = $this->placement(x: 3, y: 0, w: 4, h: 2);
		$moved   = OrgMenuPlacer::makeRoom(rect: $rect, placements: [$hit, $beside]);

		$this->assertSame(expected: [$hit], actual: $moved);
		$this->assertSame(expected: 8, actual: (int) $hit->getGridY());
		$this->assertSame(expected: 0, actual: (int) $beside->getGridY());
	}//end testMakeRoomMovesOnlyOverlappingPlacementsBelowTheMenu()

	/**
	 * Moved widgets that would collide with each other stack in grid order.
	 *
	 * @return void
	 */
	public function testMakeRoomStacksCollidingMovedPlacementsInOrder(): void {
		$rect   = OrgMenuPlacer::rectFor(position: 'left', columns: 12);
		$upper  = $this->placement(x: 0, y: 0, w: 3, h: 3);
		$lower  = $this->placement(x: 0, y: 1, w: 3, h: 2);
		$moved  = OrgMenuPlacer::makeRoom(rect: $rect, placements: [$lower, $upper]);

		$this->assertSame(expected: [$upper, $lower], actual: $moved);
		$this->assertSame(expected: 8, actual: (int) $upper->getGridY());
		$this->assertSame(expected: 11, actual: (int) $lower->getGridY());
	}//end testMakeRoomStacksCollidingMovedPlacementsInOrder()

	/**
	 * With no placements nothing moves.
	 *
	 * @return void
	 */
	public function testMakeRoomOnEmptyDashboardMovesNothing(): void {
		$rect = OrgMenuPlacer::rectFor(position: 'top', columns: 12);

		$this->assertSame(expected: [], actual: OrgMenuPlacer::makeRoom(rect: $rect, placements: []));
	}//end testMakeRoomOnEmptyDashboardMovesNothing()

	/**
	 * The default group's default dashboard is the target when the rail shows.
	 *
	 * @return void
	 */
	public function testTargetIsTheDefaultGroupsDefaultDashboard(): void {
		$other   = $this->dashboard(isDefault: 0);
		$default = $this->dashboard(isDefault: 1);

		$dashboards = $this->createMock(type: DashboardMapper::class);
		$dashboards->method('findByGroup')->willReturn([$other, $default]);
		$dashboards->expects($this->never())->method('insert');
		$factory = $this->createMock(type: DashboardFactory::class);
		$factory->expects($this->never())->method('create');

		$placer = new OrgMenuPlacer(
			dashboards: $dashboards,
			factory: $factory,
			placements: $this->createStub(type: WidgetPlacementMapper::class)
		);

		$this->assertSame(expected: $default, actual: $placer->target(position: 'left'));
	}//end testTargetIsTheDefaultGroupsDefaultDashboard()

	/**
	 * A hidden rail creates the unpublished admin-group fallback dashboard.
	 *
	 * @return void
	 */
	public function testTargetForHiddenRailCreatesUnpublishedFallback(): void {
		$created = $this->dashboard(isDefault: 1);

		$dashboards = $this->createMock(type: DashboardMapper::class);
		$dashboards->expects($this->never())->method('findByGroup');
		$dashboards->expects($this->once())->method('insert')->willReturnArgument(0);
		$factory = $this->createMock(type: DashboardFactory::class);
		$factory->expects($this->once())
			->method('create')
			->with(null, OrgMenuPlacer::FALLBACK_NAME, ['type' => Dashboard::TYPE_GROUP_SHARED, 'groupId' => 'admin'])
			->willReturn($created);

		$placer = new OrgMenuPlacer(
			dashboards: $dashboards,
			factory: $factory,
			placements: $this->createStub(type: WidgetPlacementMapper::class)
		);

		$result = $placer->target(position: 'hidden');

		$this->assertSame(expected: $created, actual: $result);
		$this->assertSame(expected: Dashboard::STATUS_DRAFT, actual: $result->getPublicationStatus());
		$this->assertSame(expected: Dashboard::PERMISSION_VIEW_ONLY, actual: $result->getPermissionLevel());
		$this->assertSame(expected: 0, actual: (int) $result->getIsDefault());
	}//end testTargetForHiddenRailCreatesUnpublishedFallback()

	/**
	 * Without a default dashboard the fallback is created too.
	 *
	 * @return void
	 */
	public function testTargetWithoutDefaultDashboardCreatesFallback(): void {
		$dashboards = $this->createMock(type: DashboardMapper::class);
		$dashboards->method('findByGroup')->willReturn([$this->dashboard(isDefault: 0)]);
		$dashboards->expects($this->once())->method('insert')->willReturnArgument(0);
		$factory = $this->createMock(type: DashboardFactory::class);
		$factory->expects($this->once())->method('create')->willReturn($this->dashboard(isDefault: 1));

		$placer = new OrgMenuPlacer(
			dashboards: $dashboards,
			factory: $factory,
			placements: $this->createStub(type: WidgetPlacementMapper::class)
		);

		$this->assertSame(expected: Dashboard::STATUS_DRAFT, actual: $placer->target(position: 'left')->getPublicationStatus());
	}//end testTargetWithoutDefaultDashboardCreatesFallback()

	/**
	 * The menu is stored at the rail's rectangle with the content, and the
	 * widget in its way moves down.
	 *
	 * @return void
	 */
	public function testPlaceStoresTheMenuAndMovesTheBlockedWidget(): void {
		$dashboard = $this->dashboard(isDefault: 1);
		$dashboard->setId(5);
		$dashboard->setGridColumns(12);
		$blocked = $this->placement(x: 8, y: 0, w: 4, h: 2);

		$placements = $this->createMock(type: WidgetPlacementMapper::class);
		$placements->method('findByDashboardId')->with(5)->willReturn([$blocked]);
		$placements->expects($this->once())->method('update')->with($blocked);
		$placements->expects($this->once())->method('insert')->willReturnArgument(0);

		$placer = new OrgMenuPlacer(
			dashboards: $this->createStub(type: DashboardMapper::class),
			factory: $this->createStub(type: DashboardFactory::class),
			placements: $placements
		);

		$placed = $placer->place(dashboard: $dashboard, content: ['items' => []], position: 'right');

		$this->assertSame(expected: OrgMenuPlacer::WIDGET_ID, actual: $placed->getWidgetId());
		$this->assertSame(expected: 5, actual: (int) $placed->getDashboardId());
		$this->assertSame(expected: 9, actual: (int) $placed->getGridX());
		$this->assertSame(expected: 3, actual: (int) $placed->getGridWidth());
		$this->assertSame(expected: 8, actual: (int) $placed->getGridHeight());
		$this->assertSame(expected: 1, actual: (int) $placed->getIsVisible());
		$this->assertSame(expected: 8, actual: (int) $blocked->getGridY());
	}//end testPlaceStoresTheMenuAndMovesTheBlockedWidget()

	/**
	 * A placement at the given grid rectangle.
	 *
	 * @param int $x Grid column.
	 * @param int $y Grid row.
	 * @param int $w Width in columns.
	 * @param int $h Height in rows.
	 *
	 * @return WidgetPlacement
	 */
	private function placement(int $x, int $y, int $w, int $h): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setGridX($x);
		$placement->setGridY($y);
		$placement->setGridWidth($w);
		$placement->setGridHeight($h);

		return $placement;
	}//end placement()

	/**
	 * A dashboard with the given default flag.
	 *
	 * @param int $isDefault The default flag.
	 *
	 * @return Dashboard
	 */
	private function dashboard(int $isDefault): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setIsDefault($isDefault);

		return $dashboard;
	}//end dashboard()
}//end class
