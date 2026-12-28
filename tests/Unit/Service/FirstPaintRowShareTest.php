<?php

/**
 * FirstPaintRowShareTest
 *
 * The shared widths of a row of side-by-side widgets on the medium grid
 * (grid-layout REQ-GRID-007): widgets of one width stay one width, columns
 * left over go to the largest rounding loss, and a row that cannot fill its
 * columns is left to the caller.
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
 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\FirstPaintRowShare;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FirstPaintRowShare::class)]
class FirstPaintRowShareTest extends TestCase {

	/**
	 * Two widgets of one width halve with the grid and stay equal.
	 *
	 * @return void
	 */
	public function testTwoEqualWidgetsHalveAndStayEqual(): void {
		$cells = (new FirstPaintRowShare())->shareRow(
			row: [['x' => 0, 'w' => 6], ['x' => 6, 'w' => 6]],
			grid: ['column' => 6, 'fromColumns' => 12]
		);

		$this->assertSame([['x' => 0, 'w' => 3], ['x' => 3, 'w' => 3]], $cells);
	}//end testTwoEqualWidgetsHalveAndStayEqual()

	/**
	 * The column left over goes to the single widget that lost the most to rounding.
	 *
	 * @return void
	 */
	public function testALeftOverColumnGoesToTheLargestRoundingLoss(): void {
		$cells = (new FirstPaintRowShare())->shareRow(
			row: [['x' => 0, 'w' => 5], ['x' => 5, 'w' => 7]],
			grid: ['column' => 8, 'fromColumns' => 12]
		);

		$this->assertSame([['x' => 0, 'w' => 3], ['x' => 3, 'w' => 5]], $cells);
	}//end testALeftOverColumnGoesToTheLargestRoundingLoss()

	/**
	 * Equal widths that cannot stay equal and still fill the row leave the row to the caller.
	 *
	 * @return void
	 */
	public function testEqualWidthsThatCannotFillTheRowGiveNull(): void {
		$cells = (new FirstPaintRowShare())->shareRow(
			row: [['x' => 0, 'w' => 4], ['x' => 4, 'w' => 4], ['x' => 8, 'w' => 4]],
			grid: ['column' => 8, 'fromColumns' => 12]
		);

		$this->assertNull($cells);
	}//end testEqualWidthsThatCannotFillTheRowGiveNull()

	/**
	 * A group of equal widths takes one more column each when the whole group fits.
	 *
	 * @return void
	 */
	public function testAGroupOfEqualWidthsGrowsTogether(): void {
		$cells = (new FirstPaintRowShare())->shareRow(
			row: [['x' => 0, 'w' => 4], ['x' => 4, 'w' => 4], ['x' => 8, 'w' => 4]],
			grid: ['column' => 9, 'fromColumns' => 12]
		);

		$this->assertSame([['x' => 0, 'w' => 3], ['x' => 3, 'w' => 3], ['x' => 6, 'w' => 3]], $cells);
	}//end testAGroupOfEqualWidthsGrowsTogether()

	/**
	 * A widget never gets less than its minimum; minimums that overrun the row give null.
	 *
	 * @return void
	 */
	public function testMinimumWidthsAreKeptOrTheRowIsLeftToTheCaller(): void {
		$this->assertNull((new FirstPaintRowShare())->shareRow(
			row: [['x' => 0, 'w' => 2, 'min' => 4], ['x' => 2, 'w' => 10]],
			grid: ['column' => 6, 'fromColumns' => 12]
		));

		$lifted = (new FirstPaintRowShare())->shareRow(
			row: [['x' => 0, 'w' => 3, 'min' => 2], ['x' => 3, 'w' => 3]],
			grid: ['column' => 6, 'fromColumns' => 12]
		);
		$this->assertSame([['x' => 0, 'w' => 2], ['x' => 2, 'w' => 1]], $lifted, 'The first widget is lifted to its minimum of two.');
	}//end testMinimumWidthsAreKeptOrTheRowIsLeftToTheCaller()

	/**
	 * A row starting off the left edge is moved with the grid, and its right edge is kept inside it.
	 *
	 * @return void
	 */
	public function testARowKeepsItsScaledLeftEdge(): void {
		$cells = (new FirstPaintRowShare())->shareRow(
			row: [['x' => 6, 'w' => 2], ['x' => 8, 'w' => 4]],
			grid: ['column' => 6, 'fromColumns' => 12]
		);

		$this->assertSame([['x' => 3, 'w' => 1], ['x' => 4, 'w' => 2]], $cells);
	}//end testARowKeepsItsScaledLeftEdge()

	/**
	 * Shared rows are found per old height: touching widgets share, a widget alone, a gap and an app tile do not.
	 *
	 * @return void
	 */
	public function testOnlyTouchingRowsOfTwoOrMoreAreShared(): void {
		$from = [
			['x' => 0, 'y' => 0, 'w' => 6],
			['x' => 6, 'y' => 0, 'w' => 6],
			['x' => 0, 'y' => 2, 'w' => 12],
			['x' => 0, 'y' => 4, 'w' => 4],
			['x' => 8, 'y' => 4, 'w' => 4],
			['x' => 0, 'y' => 6, 'w' => 6],
			['x' => 6, 'y' => 6, 'w' => 6],
		];
		$owners = [null, null, null, null, null, null, 5];

		$shares = (new FirstPaintRowShare())->sharedRows(from: $from, owners: $owners, column: 6, fromColumns: 12);

		$this->assertSame(
			[0 => ['x' => 0, 'w' => 3], 1 => ['x' => 3, 'w' => 3]],
			$shares
		);
	}//end testOnlyTouchingRowsOfTwoOrMoreAreShared()

	/**
	 * A row's nodes are read left to right whatever order they come in.
	 *
	 * @return void
	 */
	public function testNodesOfARowAreReadLeftToRight(): void {
		$from   = [
			['x' => 6, 'y' => 0, 'w' => 6],
			['x' => 0, 'y' => 0, 'w' => 6],
		];
		$shares = (new FirstPaintRowShare())->sharedRows(from: $from, owners: [null, null], column: 6, fromColumns: 12);

		$this->assertSame([1 => ['x' => 0, 'w' => 3], 0 => ['x' => 3, 'w' => 3]], $shares);
	}//end testNodesOfARowAreReadLeftToRight()
}//end class
