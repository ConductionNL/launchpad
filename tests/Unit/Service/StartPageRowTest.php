<?php

/**
 * StartPageRowTest
 *
 * Which cells of the row under the title are taken, so the arrangement of the
 * start page knows where a widget may move in (REQ-DWB-008).
 *
 * @category  Test
 * @package   Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Service\StartPageRow;
use OCA\LaunchPad\Service\StartPageTopLayout;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(StartPageRow::class)]
#[UsesClass(StartPageTopLayout::class)]
#[UsesClass(WidgetPlacement::class)]
class StartPageRowTest extends TestCase {

	/**
	 * A placement at a place of the grid.
	 *
	 * @param int $x      The left column.
	 * @param int $y      The top row.
	 * @param int $width  The width in columns.
	 * @param int $height The height in rows.
	 *
	 * @return WidgetPlacement
	 */
	private static function at(int $x, int $y, int $width, int $height): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setGridX($x);
		$placement->setGridY($y);
		$placement->setGridWidth($width);
		$placement->setGridHeight($height);

		return $placement;
	}//end at()

	/**
	 * A row of the old height is two rows tall.
	 *
	 * @return void
	 */
	public function testTheRowDefaultsToTheOldHeight(): void {
		$row = new StartPageRow(placements: [], row: 1);

		$this->assertSame(StartPageTopLayout::OLD_HEIGHT, $row->height);
		$this->assertFalse($row->isTaken(column: 0, except: []));
	}//end testTheRowDefaultsToTheOldHeight()

	/**
	 * A widget that covers a column of the row takes it; a column beside it stays free.
	 *
	 * @return void
	 */
	public function testAWidgetInTheRowTakesItsColumns(): void {
		$row = new StartPageRow(placements: [self::at(x: 2, y: 1, width: 3, height: 2)], row: 1, height: 2);

		$this->assertFalse($row->isTaken(column: 1, except: []));
		$this->assertTrue($row->isTaken(column: 2, except: []));
		$this->assertTrue($row->isTaken(column: 4, except: []));
		$this->assertFalse($row->isTaken(column: 5, except: []), 'The column after the widget is free.');
	}//end testAWidgetInTheRowTakesItsColumns()

	/**
	 * A widget that moves into the row does not take it from itself.
	 *
	 * @return void
	 */
	public function testAWidgetThatMovesInDoesNotTakeTheRowFromItself(): void {
		$mover = self::at(x: 0, y: 1, width: 4, height: 2);
		$row   = new StartPageRow(placements: [$mover], row: 1);

		$this->assertTrue($row->isTaken(column: 0, except: []));
		$this->assertFalse($row->isTaken(column: 0, except: [$mover]));
	}//end testAWidgetThatMovesInDoesNotTakeTheRowFromItself()

	/**
	 * A widget above the row, or below its old height, does not take its cells.
	 *
	 * @return void
	 */
	public function testWidgetsAboveOrBelowTheRowDoNotTakeIt(): void {
		$above = self::at(x: 0, y: 0, width: 6, height: 1);
		$below = self::at(x: 0, y: 3, width: 6, height: 2);
		$row   = new StartPageRow(placements: [$above, $below], row: 1, height: 2);

		$this->assertFalse($row->isTaken(column: 0, except: []));
	}//end testWidgetsAboveOrBelowTheRowDoNotTakeIt()

	/**
	 * A tall widget that starts above the row but reaches into it takes the row.
	 *
	 * @return void
	 */
	public function testATallWidgetReachingIntoTheRowTakesIt(): void {
		$tall = self::at(x: 0, y: 0, width: 2, height: 2);
		$row  = new StartPageRow(placements: [$tall], row: 1, height: 2);

		$this->assertTrue($row->isTaken(column: 1, except: []));
	}//end testATallWidgetReachingIntoTheRowTakesIt()
}//end class
