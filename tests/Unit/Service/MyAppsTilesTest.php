<?php

/**
 * MyAppsTiles test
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

use OCA\LaunchPad\Service\MyAppsTiles;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The single tiles of "My apps" and the unpacking of the well.
 *
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 */
#[CoversClass(\OCA\LaunchPad\Service\MyAppsTiles::class)]
class MyAppsTilesTest extends TestCase {

	/**
	 * Each app gets a square app tile, side by side on one row.
	 *
	 * @return void
	 */
	public function testTileSeedsPlaceTheAppsSideBySide(): void {
		$seeds = MyAppsTiles::tileSeeds(appIds: [3 => 'files', 7 => 'mail'], gridX: 2, gridY: 5);

		$this->assertSame(
			expected: [
				[
					'widgetId' => 'tile', 'gridX' => 2, 'gridY' => 5, 'gridWidth' => 1, 'gridHeight' => 2, 'sortOrder' => 0,
					'tile' => null, 'showTitle' => 0,
					'content' => ['mode' => 'app', 'appId' => 'files', 'colour' => '', 'textColour' => 'white', 'showCount' => true],
				],
				[
					'widgetId' => 'tile', 'gridX' => 3, 'gridY' => 5, 'gridWidth' => 1, 'gridHeight' => 2, 'sortOrder' => 0,
					'tile' => null, 'showTitle' => 0,
					'content' => ['mode' => 'app', 'appId' => 'mail', 'colour' => '', 'textColour' => 'white', 'showCount' => true],
				],
			],
			actual: $seeds
		);
		$this->assertSame(expected: [], actual: MyAppsTiles::tileSeeds(appIds: [], gridX: 0, gridY: 0));
	}//end testTileSeedsPlaceTheAppsSideBySide()

	/**
	 * A non-tile child keeps its size clamped to the well's width; a child
	 * without an array content gets empty content; non-array children and
	 * a non-list of placements are dropped; stored id lists that are not
	 * arrays count as empty.
	 *
	 * @return void
	 */
	public function testUnpackPromotesTheAddedWidgets(): void {
		$content = [
			'appList'    => ['pinned' => 'files', 'exclude' => 'launchpad', 'mostUsedLimit' => 0],
			'placements' => [
				['type' => 'notes', 'gridWidth' => 9, 'gridHeight' => 0, 'content' => ['text' => 'Hi']],
				'not a child',
				['widgetId' => 'tile', 'content' => 'broken'],
				['type' => 'clock'],
			],
		];

		$this->assertSame(
			expected: [
				['widgetId' => 'notes', 'gridWidth' => 4, 'gridHeight' => 1, 'content' => ['text' => 'Hi'], 'gridX' => 1, 'gridY' => 10],
				['widgetId' => 'tile', 'gridWidth' => 1, 'gridHeight' => 2, 'content' => [], 'gridX' => 1, 'gridY' => 11],
				['widgetId' => 'clock', 'gridWidth' => 1, 'gridHeight' => 2, 'content' => [], 'gridX' => 2, 'gridY' => 11],
			],
			actual: MyAppsTiles::unpack(content: $content, grid: [1, 10, 4])
		);
	}//end testUnpackPromotesTheAddedWidgets()

	/**
	 * Placements that are not a list leave only the app tiles.
	 *
	 * @return void
	 */
	public function testUnpackIgnoresPlacementsThatAreNotAList(): void {
		$content = [
			'appList'    => ['pinned' => ['mail'], 'exclude' => ['launchpad'], 'mostUsedLimit' => 0],
			'placements' => 'nope',
		];

		$this->assertSame(
			expected: [
				[
					'widgetId' => 'tile', 'gridWidth' => 1, 'gridHeight' => 2,
					'content' => ['mode' => 'app', 'appId' => 'mail', 'colour' => '', 'textColour' => 'white', 'showCount' => true],
					'gridX' => 0, 'gridY' => 0,
				],
			],
			actual: MyAppsTiles::unpack(content: $content, grid: [0, 0, 6])
		);
	}//end testUnpackIgnoresPlacementsThatAreNotAList()
}//end class
