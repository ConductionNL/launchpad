<?php

/**
 * DemoSeedTileGaps test
 *
 * Pins how tiles close the holes left by left-out tiles: within their
 * section, and never past another widget.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\DemoSeedTileGaps;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Service\DemoSeedTileGaps::class)]
class DemoSeedTileGapsTest extends TestCase {

	public function testTilesRightOfAGapMoveLeft(): void {
		$placed = [
			['widgetId' => 'tile', 'gridX' => 0, 'gridY' => 2],
			['widgetId' => 'tile', 'gridX' => 2, 'gridY' => 2],
			['widgetId' => 'tile', 'gridX' => 3, 'gridY' => 4],
		];

		$closed = (new DemoSeedTileGaps())->close(placed: $placed, tiles: [0, 1, 2], gaps: [['x' => 1, 'y' => 2, 'w' => 1]]);

		$this->assertSame(expected: [0, 1, 3], actual: array_column($closed, 'gridX'));
	}//end testTilesRightOfAGapMoveLeft()

	public function testATileNeverMovesPastAnotherWidget(): void {
		$placed = [
			['widgetId' => 'text', 'gridX' => 2, 'gridY' => 1, 'gridWidth' => 1, 'gridHeight' => 3],
			['widgetId' => 'tile', 'gridX' => 3, 'gridY' => 2],
		];

		$closed = (new DemoSeedTileGaps())->close(placed: $placed, tiles: [1], gaps: [['x' => 1, 'y' => 2, 'w' => 1]]);

		$this->assertSame(expected: 3, actual: $closed[1]['gridX']);
	}//end testATileNeverMovesPastAnotherWidget()

	public function testATileNeverMovesIntoAnotherSection(): void {
		$placed = [
			['widgetId' => 'section-heading', 'gridX' => 0, 'gridY' => 0, 'gridWidth' => 2],
			['widgetId' => 'section-heading', 'gridX' => 2, 'gridY' => 0, 'gridWidth' => 2],
			['widgetId' => 'tile', 'gridX' => 2, 'gridY' => 1],
		];

		$closed = (new DemoSeedTileGaps())->close(placed: $placed, tiles: [2], gaps: [['x' => 1, 'y' => 1, 'w' => 1]]);

		$this->assertSame(expected: 2, actual: $closed[2]['gridX']);
	}//end testATileNeverMovesIntoAnotherSection()
}//end class
