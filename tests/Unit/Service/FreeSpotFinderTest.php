<?php

/**
 * Unit tests for the grid free-spot finder.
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

use OCA\LaunchPad\Service\FreeSpotFinder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FreeSpotFinder::class)]
class FreeSpotFinderTest extends TestCase {
	private static function rect(int $x, int $y, int $w, int $h): array {
		return ['gridX' => $x, 'gridY' => $y, 'gridWidth' => $w, 'gridHeight' => $h];
	}

	public function testTheWantedSpotIsKeptWhenFree(): void {
		$spot = (new FreeSpotFinder())->place([], 12, self::rect(2, 3, 4, 2));

		$this->assertSame(self::rect(2, 3, 4, 2), $spot);
	}

	public function testAnOccupiedSpotMovesToTheFirstFreeOneInReadingOrder(): void {
		$occupied = [self::rect(0, 0, 4, 2)];

		$spot = (new FreeSpotFinder())->place($occupied, 12, self::rect(0, 0, 4, 2));

		$this->assertSame(self::rect(4, 0, 4, 2), $spot);
	}

	public function testAFullRowFallsToTheRowBelow(): void {
		$occupied = [self::rect(0, 0, 12, 2)];

		$spot = (new FreeSpotFinder())->place($occupied, 12, self::rect(0, 0, 6, 2));

		$this->assertSame(self::rect(0, 2, 6, 2), $spot);
	}

	public function testTouchingEdgesDoNotCountAsOverlap(): void {
		$occupied = [self::rect(0, 0, 6, 2)];

		$spot = (new FreeSpotFinder())->place($occupied, 12, self::rect(6, 0, 6, 2));

		$this->assertSame(self::rect(6, 0, 6, 2), $spot);
	}

	public function testAWidthWiderThanTheGridIsClamped(): void {
		$spot = (new FreeSpotFinder())->place([], 6, self::rect(0, 0, 20, 2));

		$this->assertSame(6, $spot['gridWidth']);
		$this->assertSame(0, $spot['gridX']);
	}

	public function testASpotThatRunsPastTheRightEdgeIsMoved(): void {
		$spot = (new FreeSpotFinder())->place([], 12, self::rect(10, 0, 4, 2));

		$this->assertSame(self::rect(0, 0, 4, 2), $spot);
	}

	public function testNegativeCoordinatesAndZeroSizesAreNormalised(): void {
		$spot = (new FreeSpotFinder())->place([], 12, self::rect(-3, -1, 0, 0));

		$this->assertSame(self::rect(0, 0, 1, 1), $spot);
	}

	public function testAGapBetweenWidgetsIsUsedBeforeTheBottom(): void {
		$occupied = [self::rect(0, 0, 4, 2), self::rect(8, 0, 4, 2), self::rect(0, 2, 12, 2)];

		$spot = (new FreeSpotFinder())->place($occupied, 12, self::rect(0, 0, 4, 2));

		$this->assertSame(self::rect(4, 0, 4, 2), $spot);
	}

	public function testAZeroColumnGridIsTreatedAsOneColumn(): void {
		$spot = (new FreeSpotFinder())->place([], 0, self::rect(0, 0, 3, 1));

		$this->assertSame(self::rect(0, 0, 1, 1), $spot);
	}
}
