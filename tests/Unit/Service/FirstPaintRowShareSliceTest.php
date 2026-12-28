<?php

/**
 * FirstPaintRowShareSliceTest
 *
 * Shared row widths on the medium grid (REQ-GRID-007). The shareRow cases
 * are the ones narrowGridLayout.spec.js asserts for its JavaScript twin.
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
class FirstPaintRowShareSliceTest extends TestCase {

	private FirstPaintRowShare $share;

	protected function setUp(): void {
		parent::setUp();
		$this->share = new FirstPaintRowShare();
	}

	public function testWidgetsOfOneWidthStayOneWidthAndFillTheRow(): void {
		$row = [
			['x' => 0, 'w' => 4, 'min' => 2],
			['x' => 4, 'w' => 2, 'min' => 1],
			['x' => 6, 'w' => 2, 'min' => 1],
			['x' => 8, 'w' => 2, 'min' => 1],
			['x' => 10, 'w' => 2, 'min' => 2],
		];

		$this->assertSame(
			[
				['x' => 0, 'w' => 3],
				['x' => 3, 'w' => 1],
				['x' => 4, 'w' => 1],
				['x' => 5, 'w' => 1],
				['x' => 6, 'w' => 2],
			],
			$this->share->shareRow(row: $row, grid: ['column' => 8, 'fromColumns' => 12])
		);
	}

	public function testTheColumnsLeftGoToTheOneWidgetOfItsWidth(): void {
		$row = [
			['x' => 0, 'w' => 4],
			['x' => 4, 'w' => 2],
			['x' => 6, 'w' => 2],
			['x' => 8, 'w' => 2],
			['x' => 10, 'w' => 2],
		];

		$cells = $this->share->shareRow(row: $row, grid: ['column' => 8, 'fromColumns' => 12]);

		$this->assertSame([4, 1, 1, 1, 1], array_column($cells, 'w'));
	}

	public function testNoSharingWhenEqualWidthsCannotStayEqualAndFillTheRow(): void {
		$row = [['x' => 0, 'w' => 4], ['x' => 4, 'w' => 4], ['x' => 8, 'w' => 4]];

		$this->assertNull($this->share->shareRow(row: $row, grid: ['column' => 8, 'fromColumns' => 12]));
	}

	public function testNoSharingWhenTheMinimumsDoNotFit(): void {
		$row = [['x' => 0, 'w' => 4, 'min' => 4], ['x' => 4, 'w' => 4, 'min' => 4], ['x' => 8, 'w' => 4, 'min' => 4]];

		$this->assertNull($this->share->shareRow(row: $row, grid: ['column' => 8, 'fromColumns' => 12]));
	}

	public function testOnlyRowsOfTouchingWidgetsOutsideAHeadingAreShared(): void {
		$from = [
			['x' => 6, 'y' => 0, 'w' => 6],
			['x' => 0, 'y' => 0, 'w' => 6],
			['x' => 0, 'y' => 2, 'w' => 12],
			['x' => 0, 'y' => 4, 'w' => 4],
			['x' => 8, 'y' => 4, 'w' => 4],
			['x' => 0, 'y' => 6, 'w' => 6],
			['x' => 6, 'y' => 6, 'w' => 6],
		];
		$owners = [null, null, null, null, null, 1, null];

		$shares = $this->share->sharedRows(from: $from, owners: $owners, column: 6, fromColumns: 12);

		$this->assertSame(
			[1 => ['x' => 0, 'w' => 3], 0 => ['x' => 3, 'w' => 3]],
			$shares
		);
	}

	public function testNothingIsSharedWithoutAnyRowOfTwo(): void {
		$from = [['x' => 0, 'y' => 0, 'w' => 12]];

		$this->assertSame([], $this->share->sharedRows(from: $from, owners: [null], column: 6, fromColumns: 12));
	}
}
