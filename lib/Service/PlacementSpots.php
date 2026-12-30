<?php

/**
 * PlacementSpots
 *
 * Finds the free spot for a new widget on one dashboard: reads the saved
 * placements and the dashboard's column count, then asks the free-spot
 * search where the widget fits (building-edit-a-dashboard-together, task 1.3).
 *
 * @category Service
 * @package  OCA\LaunchPad\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dashboard-co-editing/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use Throwable;

/**
 * The free spot on a dashboard for a widget of a given size.
 *
 * @spec openspec/specs/dashboard-co-editing/spec.md
 */
class PlacementSpots {

	/**
	 * The column count used when the dashboard cannot be read.
	 */
	private const DEFAULT_COLUMNS = 12;

	/**
	 * Constructor
	 *
	 * @param WidgetPlacementMapper $placementMapper Reads the dashboard's saved placements.
	 * @param DashboardMapper|null  $dashboardMapper Reads the dashboard's grid width; without it the grid is 12 columns.
	 * @param FreeSpotFinder        $freeSpots       The free-spot search.
	 */
	public function __construct(
		private readonly WidgetPlacementMapper $placementMapper,
		private readonly ?DashboardMapper $dashboardMapper = null,
		private readonly FreeSpotFinder $freeSpots = new FreeSpotFinder(),
	) {
	}//end __construct()

	/**
	 * The spot for a new widget: the one asked for when it is free, else the
	 * first free one.
	 *
	 * @param int   $dashboardId The dashboard.
	 * @param array $wanted      `gridX`, `gridY`, `gridWidth` and `gridHeight` asked for.
	 *
	 * @return array{gridX:int,gridY:int,gridWidth:int,gridHeight:int}
	 *
	 * @spec openspec/specs/dashboard-co-editing/spec.md
	 */
	public function freeSpot(int $dashboardId, array $wanted): array {
		$occupied = array_map(
			static fn (WidgetPlacement $saved): array => [
				'gridX'      => (int)$saved->getGridX(),
				'gridY'      => (int)$saved->getGridY(),
				'gridWidth'  => (int)$saved->getGridWidth(),
				'gridHeight' => (int)$saved->getGridHeight(),
			],
			array_filter(
				(array)$this->placementMapper->findByDashboardId(dashboardId: $dashboardId),
				static fn ($saved): bool => $saved instanceof WidgetPlacement
			)
		);

		return $this->freeSpots->place(
			occupied: array_values($occupied),
			columns: $this->columnsOf(dashboardId: $dashboardId),
			wanted: [
				'gridX'      => (int)$wanted['gridX'],
				'gridY'      => (int)$wanted['gridY'],
				'gridWidth'  => (int)$wanted['gridWidth'],
				'gridHeight' => (int)$wanted['gridHeight'],
			]
		);
	}//end freeSpot()

	/**
	 * A new, visible, non-compulsory placement at a grid spot, stamped with the time.
	 *
	 * @param int                  $dashboardId The dashboard it belongs to.
	 * @param array<string, mixed> $grid        Holds gridX, gridY, gridWidth and gridHeight.
	 * @param string               $now         The creation time.
	 *
	 * @return WidgetPlacement The unsaved placement.
	 *
	 * @spec openspec/specs/dashboard-co-editing/spec.md
	 */
	public function placementAt(int $dashboardId, array $grid, string $now): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setDashboardId($dashboardId);
		$placement->setGridX($grid['gridX']);
		$placement->setGridY($grid['gridY']);
		$placement->setGridWidth($grid['gridWidth']);
		$placement->setGridHeight($grid['gridHeight']);
		$placement->setIsCompulsory(0);
		$placement->setIsVisible(1);
		$placement->setShowTitle(1);
		$placement->setCreatedAt($now);
		$placement->setUpdatedAt($now);

		return $placement;
	}//end placementAt()

	/**
	 * The dashboard's column count, 12 when it cannot be read.
	 *
	 * @param int $dashboardId The dashboard.
	 *
	 * @return int
	 */
	private function columnsOf(int $dashboardId): int {
		if ($this->dashboardMapper === null) {
			return self::DEFAULT_COLUMNS;
		}

		try {
			return max(1, (int)$this->dashboardMapper->find(id: $dashboardId)->getGridColumns());
		} catch (Throwable) {
			return self::DEFAULT_COLUMNS;
		}
	}//end columnsOf()
}//end class
