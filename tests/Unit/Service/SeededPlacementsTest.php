<?php

/**
 * Unit tests for SeededPlacements.
 *
 * @category Test
 * @package  OCA\LaunchPad\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Tests\Unit\Service;

use OCA\LaunchPad\Db\RoleLayoutDefault;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Service\SeededPlacements;
use PHPUnit\Framework\TestCase;

/**
 * The placements seeded from a role's layout defaults.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
class SeededPlacementsTest extends TestCase {

	/**
	 * A placement at a position.
	 *
	 * @param string $widgetId The widget.
	 * @param int    $gridY    The grid row.
	 * @param int    $height   The grid height.
	 *
	 * @return WidgetPlacement
	 */
	private function placed(string $widgetId, int $gridY, int $height): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setWidgetId($widgetId);
		$placement->setGridY($gridY);
		$placement->setGridHeight($height);

		return $placement;
	}//end placed()

	/**
	 * A user without placements starts at row 0.
	 *
	 * @return void
	 */
	public function testNoPlacementsStartsAtRowZero(): void {
		self::assertSame(0, (new SeededPlacements())->firstFreeRow([]));
	}//end testNoPlacementsStartsAtRowZero()

	/**
	 * Only title placements: seeding starts below the lowest one.
	 *
	 * @return void
	 */
	public function testTitlesOnlyStartsBelowTheLowestTitle(): void {
		$titles = [
			$this->placed(WidgetPlacement::TITLE_WIDGET_ID, 0, 1),
			$this->placed(WidgetPlacement::TITLE_WIDGET_ID, 2, 3),
		];

		self::assertSame(5, (new SeededPlacements())->firstFreeRow($titles));
	}//end testTitlesOnlyStartsBelowTheLowestTitle()

	/**
	 * A user who already holds a real widget is not seeded again.
	 *
	 * @return void
	 */
	public function testARealPlacementMeansNoSeeding(): void {
		$existing = [
			$this->placed(WidgetPlacement::TITLE_WIDGET_ID, 0, 1),
			$this->placed('weather', 1, 2),
		];

		self::assertNull((new SeededPlacements())->firstFreeRow($existing));
	}//end testARealPlacementMeansNoSeeding()

	/**
	 * The seeded placement copies the role default, shifted down by the first free row.
	 *
	 * @return void
	 */
	public function testPlacementCopiesTheDefaultBelowTheTitleRows(): void {
		$default = new RoleLayoutDefault();
		$default->setWidgetId('weather');
		$default->setGridX(2);
		$default->setGridY(1);
		$default->setGridWidth(4);
		$default->setGridHeight(3);
		$default->setSortOrder(7);
		$default->setIsCompulsory(1);

		$placement = (new SeededPlacements())->placement(11, $default, 5, '2026-12-26 10:00:00');

		self::assertSame(11, $placement->getDashboardId());
		self::assertSame('weather', $placement->getWidgetId());
		self::assertSame(2, $placement->getGridX());
		self::assertSame(6, $placement->getGridY());
		self::assertSame(4, $placement->getGridWidth());
		self::assertSame(3, $placement->getGridHeight());
		self::assertSame(7, $placement->getSortOrder());
		self::assertSame(1, $placement->getIsCompulsory());
		self::assertSame(1, $placement->getShowTitle());
		self::assertSame(1, $placement->getIsVisible());
		self::assertSame('2026-12-26 10:00:00', $placement->getCreatedAt());
		self::assertSame('2026-12-26 10:00:00', $placement->getUpdatedAt());
	}//end testPlacementCopiesTheDefaultBelowTheTitleRows()

	/**
	 * A default that is not compulsory seeds as removable.
	 *
	 * @return void
	 */
	public function testANonCompulsoryDefaultSeedsAsRemovable(): void {
		$default = new RoleLayoutDefault();
		$default->setWidgetId('news');
		$default->setGridX(0);
		$default->setGridY(0);
		$default->setGridWidth(2);
		$default->setGridHeight(2);
		$default->setSortOrder(1);
		$default->setIsCompulsory(0);

		$placement = (new SeededPlacements())->placement(1, $default, 0, 'now');

		self::assertSame(0, $placement->getIsCompulsory());
		self::assertSame(0, $placement->getGridY());
	}//end testANonCompulsoryDefaultSeedsAsRemovable()
}//end class
