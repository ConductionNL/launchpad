<?php

/**
 * Unit tests for the placement layout helper used by the template re-sync.
 *
 * @category Test
 * @package  Unit\Service
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Service\PlacementLayout;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PlacementLayout::class)]
#[UsesClass(WidgetPlacement::class)]
class PlacementLayoutTest extends TestCase {
	private static function placement(int $x, int $y, int $w, int $h): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setGridX($x);
		$placement->setGridY($y);
		$placement->setGridWidth($w);
		$placement->setGridHeight($h);
		return $placement;
	}

	public function testLayoutOfJoinsTheFourGridFields(): void {
		$this->assertSame('1,2,3,4', (new PlacementLayout())->layoutOf(self::placement(1, 2, 3, 4)));
	}

	public function testRectOfReturnsTheGridFieldsAsIntegers(): void {
		$this->assertSame(
			['gridX' => 1, 'gridY' => 2, 'gridWidth' => 3, 'gridHeight' => 4],
			(new PlacementLayout())->rectOf(self::placement(1, 2, 3, 4))
		);
	}

	public function testAPlacementWithNoBaselineWasNotMoved(): void {
		$this->assertFalse((new PlacementLayout())->ownerMoved(self::placement(1, 2, 3, 4)));
	}

	public function testAPlacementMatchingItsBaselineWasNotMoved(): void {
		$layout    = new PlacementLayout();
		$placement = self::placement(1, 2, 3, 4);
		$placement->setSyncedLayout($layout->layoutOf($placement));

		$this->assertFalse($layout->ownerMoved($placement));
	}

	public function testMovingOrResizingAfterTheBaselineCountsAsMoved(): void {
		$layout    = new PlacementLayout();
		$placement = self::placement(1, 2, 3, 4);
		$placement->setSyncedLayout($layout->layoutOf($placement));

		$placement->setGridX(5);
		$this->assertTrue($layout->ownerMoved($placement));

		$placement->setGridX(1);
		$placement->setGridHeight(9);
		$this->assertTrue($layout->ownerMoved($placement));
	}

	public function testApplyWritesARectOntoAPlacement(): void {
		$placement = self::placement(0, 0, 1, 1);

		(new PlacementLayout())->apply($placement, ['gridX' => 4, 'gridY' => 5, 'gridWidth' => 6, 'gridHeight' => 7]);

		$this->assertSame('4,5,6,7', (new PlacementLayout())->layoutOf($placement));
	}

	public function testStampRecordsTheCurrentLayoutAsTheBaseline(): void {
		$layout    = new PlacementLayout();
		$placement = self::placement(1, 2, 3, 4);

		$layout->stamp($placement);

		$this->assertSame('1,2,3,4', $placement->getSyncedLayout());
		$this->assertFalse($layout->ownerMoved($placement));
	}
}
