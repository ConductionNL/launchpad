<?php

/**
 * PlacementSpotsTest
 *
 * The free spot for a new widget is found on the dashboard's own column count,
 * on 12 columns without a dashboard reader, and a placement built at a spot is
 * visible, not compulsory and stamped with the time.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/dashboard-co-editing/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\PlacementSpots;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Service\PlacementSpots::class)]
#[UsesClass(\OCA\LaunchPad\Service\FreeSpotFinder::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
class PlacementSpotsTest extends TestCase {

	/**
	 * A saved placement filling the top left four by four.
	 *
	 * @return WidgetPlacement
	 */
	private static function topLeft(): WidgetPlacement {
		$saved = new WidgetPlacement();
		$saved->setGridX(0);
		$saved->setGridY(0);
		$saved->setGridWidth(4);
		$saved->setGridHeight(4);
		return $saved;
	}

	public function testTheSpotAskedForIsKeptWhenItIsFree(): void {
		$mapper = $this->createMock(WidgetPlacementMapper::class);
		$mapper->method('findByDashboardId')->willReturn([]);

		$spot = (new PlacementSpots(placementMapper: $mapper))
			->freeSpot(dashboardId: 7, wanted: ['gridX' => 2, 'gridY' => 3, 'gridWidth' => 4, 'gridHeight' => 2]);

		$this->assertSame(['gridX' => 2, 'gridY' => 3, 'gridWidth' => 4, 'gridHeight' => 2], $spot);
	}

	public function testATakenSpotMovesToTheFirstFreeOneOnTwelveColumns(): void {
		$mapper = $this->createMock(WidgetPlacementMapper::class);
		$mapper->expects($this->once())->method('findByDashboardId')->with(dashboardId: 7)->willReturn([self::topLeft()]);

		$spot = (new PlacementSpots(placementMapper: $mapper))
			->freeSpot(dashboardId: 7, wanted: ['gridX' => 0, 'gridY' => 0, 'gridWidth' => 4, 'gridHeight' => 4]);

		$this->assertSame(['gridX' => 4, 'gridY' => 0, 'gridWidth' => 4, 'gridHeight' => 4], $spot);
	}

	public function testTheDashboardsOwnColumnCountBoundsTheSpot(): void {
		$mapper = $this->createMock(WidgetPlacementMapper::class);
		$mapper->method('findByDashboardId')->willReturn([self::topLeft()]);
		$dashboard = new Dashboard();
		$dashboard->setGridColumns(6);
		$dashboards = $this->createMock(DashboardMapper::class);
		$dashboards->expects($this->once())->method('find')->with(id: 7)->willReturn($dashboard);

		$spot = (new PlacementSpots(placementMapper: $mapper, dashboardMapper: $dashboards))
			->freeSpot(dashboardId: 7, wanted: ['gridX' => 0, 'gridY' => 0, 'gridWidth' => 4, 'gridHeight' => 4]);

		$this->assertSame(['gridX' => 0, 'gridY' => 4, 'gridWidth' => 4, 'gridHeight' => 4], $spot);
	}

	public function testAPlacementAtASpotIsVisibleAndStamped(): void {
		$placement = (new PlacementSpots(placementMapper: $this->createMock(WidgetPlacementMapper::class)))
			->placementAt(dashboardId: 9, grid: ['gridX' => 1, 'gridY' => 2, 'gridWidth' => 3, 'gridHeight' => 4], now: '2026-12-30 12:00:00');

		$this->assertSame(9, (int)$placement->getDashboardId());
		$this->assertSame([1, 2, 3, 4], [(int)$placement->getGridX(), (int)$placement->getGridY(), (int)$placement->getGridWidth(), (int)$placement->getGridHeight()]);
		$this->assertSame(0, (int)$placement->getIsCompulsory());
		$this->assertSame(1, (int)$placement->getIsVisible());
		$this->assertSame(1, (int)$placement->getShowTitle());
		$this->assertSame('2026-12-30 12:00:00', $placement->getCreatedAt());
		$this->assertSame('2026-12-30 12:00:00', $placement->getUpdatedAt());
	}
}
