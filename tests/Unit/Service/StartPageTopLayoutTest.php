<?php

/**
 * StartPageTopLayout test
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

use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Service\StartPageRow;
use OCA\LaunchPad\Service\StartPageTopLayout;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The grid questions about a start page's first row.
 */
#[CoversClass(\OCA\LaunchPad\Service\StartPageTopLayout::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
#[UsesClass(\OCA\LaunchPad\Service\StartPageRow::class)]
class StartPageTopLayoutTest extends TestCase {

	/**
	 * The grid comes back as integers [x, y, w, h].
	 *
	 * @return void
	 */
	public function testGridReturnsTheFourCoordinates(): void {
		$this->assertSame(
			expected: [3, 4, 5, 6],
			actual: StartPageTopLayout::grid(placement: $this->placement(type: 'tile', grid: [3, 4, 5, 6]))
		);
	}//end testGridReturnsTheFourCoordinates()

	/**
	 * A title at the top left gives its height as the row under it.
	 *
	 * @return void
	 */
	public function testTitleBottomIsTheTitleHeight(): void {
		$page = [
			$this->placement(type: 'weather', grid: [10, 2, 2, 2]),
			$this->placement(type: 'title', grid: [0, 0, 12, 3]),
		];

		$this->assertSame(expected: 3, actual: StartPageTopLayout::titleBottom(placements: $page));
	}//end testTitleBottomIsTheTitleHeight()

	/**
	 * A title moved away from the top left, or no title at all, gives null.
	 *
	 * @return void
	 */
	public function testTitleBottomIsNullForAMovedOrMissingTitle(): void {
		$this->assertNull(StartPageTopLayout::titleBottom(placements: [$this->placement(type: 'title', grid: [1, 0, 11, 2])]));
		$this->assertNull(StartPageTopLayout::titleBottom(placements: [$this->placement(type: 'title', grid: [0, 1, 12, 2])]));
		$this->assertNull(StartPageTopLayout::titleBottom(placements: [$this->placement(type: 'weather', grid: [0, 0, 2, 2])]));
		$this->assertNull(StartPageTopLayout::titleBottom(placements: []));
	}//end testTitleBottomIsNullForAMovedOrMissingTitle()

	/**
	 * The lowest left section heading is the "My apps" row; a right one or
	 * another widget does not count.
	 *
	 * @return void
	 */
	public function testMyAppsRowIsTheLowestLeftHeading(): void {
		$page = [
			$this->placement(type: 'section-heading', grid: [0, 5, 6, 1]),
			$this->placement(type: 'section-heading', grid: [0, 21, 6, 1]),
			$this->placement(type: 'section-heading', grid: [6, 30, 6, 1]),
			$this->placement(type: 'tile', grid: [0, 40, 1, 1]),
		];

		$this->assertSame(expected: 21, actual: StartPageTopLayout::myAppsRow(placements: $page));
		$this->assertSame(expected: 0, actual: StartPageTopLayout::myAppsRow(placements: [$this->placement(type: 'section-heading', grid: [0, 0, 6, 1])]));
		$this->assertNull(StartPageTopLayout::myAppsRow(placements: [$this->placement(type: 'tile', grid: [0, 4, 1, 1])]));
	}//end testMyAppsRowIsTheLowestLeftHeading()

	/**
	 * Brand tiles get their place in BRAND_ORDER; other tiles and widgets null.
	 *
	 * @return void
	 */
	public function testBrandOrder(): void {
		$this->assertSame(expected: 0, actual: StartPageTopLayout::brandOrder(placement: $this->tile(title: 'Conduction')));
		$this->assertSame(expected: 1, actual: StartPageTopLayout::brandOrder(placement: $this->tile(title: 'Sendent')));
		$this->assertSame(expected: 2, actual: StartPageTopLayout::brandOrder(placement: $this->tile(title: 'Nextcloud')));
		$this->assertNull(StartPageTopLayout::brandOrder(placement: $this->tile(title: 'Files')));

		$heading = $this->placement(type: 'section-heading', grid: [0, 0, 1, 1]);
		$heading->setTileTitle('Conduction');
		$this->assertNull(StartPageTopLayout::brandOrder(placement: $heading));
	}//end testBrandOrder()

	/**
	 * A one-wide tile beside the legacy banner on the row is a seeded place.
	 *
	 * @return void
	 */
	public function testIsSeededBrandPlaceBesideTheBanner(): void {
		$this->assertTrue(StartPageTopLayout::isSeededBrandPlace(placement: $this->tile(title: 'Conduction', grid: [7, 2, 1, 2]), row: 2, appsRow: null));
		$this->assertTrue(StartPageTopLayout::isSeededBrandPlace(placement: $this->tile(title: 'Conduction', grid: [9, 2, 1, 2]), row: 2, appsRow: null));
		$this->assertFalse(StartPageTopLayout::isSeededBrandPlace(placement: $this->tile(title: 'Conduction', grid: [10, 2, 1, 2]), row: 2, appsRow: null));
		$this->assertFalse(StartPageTopLayout::isSeededBrandPlace(placement: $this->tile(title: 'Conduction', grid: [6, 2, 1, 2]), row: 2, appsRow: null));
		$this->assertFalse(StartPageTopLayout::isSeededBrandPlace(placement: $this->tile(title: 'Conduction', grid: [7, 2, 2, 2]), row: 2, appsRow: null));
		$this->assertFalse(StartPageTopLayout::isSeededBrandPlace(placement: $this->tile(title: 'Conduction', grid: [7, 3, 1, 2]), row: 2, appsRow: null));
	}//end testIsSeededBrandPlaceBesideTheBanner()

	/**
	 * A tile on the right half at or below "My apps" is a seeded place.
	 *
	 * @return void
	 */
	public function testIsSeededBrandPlaceUnderWorkingTogether(): void {
		$this->assertTrue(StartPageTopLayout::isSeededBrandPlace(placement: $this->tile(title: 'Sendent', grid: [6, 21, 2, 3]), row: 2, appsRow: 21));
		$this->assertTrue(StartPageTopLayout::isSeededBrandPlace(placement: $this->tile(title: 'Sendent', grid: [8, 22, 2, 3]), row: 2, appsRow: 21));
		$this->assertFalse(StartPageTopLayout::isSeededBrandPlace(placement: $this->tile(title: 'Sendent', grid: [5, 22, 2, 3]), row: 2, appsRow: 21));
		$this->assertFalse(StartPageTopLayout::isSeededBrandPlace(placement: $this->tile(title: 'Sendent', grid: [8, 20, 2, 3]), row: 2, appsRow: 21));
		$this->assertFalse(StartPageTopLayout::isSeededBrandPlace(placement: $this->tile(title: 'Sendent', grid: [8, 22, 2, 3]), row: 2, appsRow: null));
	}//end testIsSeededBrandPlaceUnderWorkingTogether()

	/**
	 * A cell is taken by a widget covering it, not by one in `except`, and
	 * the row's height decides how far down a widget may start.
	 *
	 * @return void
	 */
	public function testIsTaken(): void {
		$banner = $this->placement(type: 'banner', grid: [0, 2, 7, 2]);
		$weather = $this->placement(type: 'weather', grid: [10, 2, 2, 2]);
		$below = $this->placement(type: 'attention', grid: [0, 5, 12, 3]);
		$page = [$banner, $weather, $below];

		$this->assertTrue((new StartPageRow(placements: $page, row: 2))->isTaken(column: 0, except: []));
		$this->assertTrue((new StartPageRow(placements: $page, row: 2))->isTaken(column: 6, except: []));
		$this->assertFalse((new StartPageRow(placements: $page, row: 2))->isTaken(column: 7, except: []));
		$this->assertTrue((new StartPageRow(placements: $page, row: 2))->isTaken(column: 11, except: []));
		$this->assertFalse((new StartPageRow(placements: $page, row: 2))->isTaken(column: 12, except: []));
		$this->assertFalse((new StartPageRow(placements: $page, row: 2))->isTaken(column: 0, except: [$banner]));
		// The attention widget starts at row 5: outside a row of 2 or 3, inside a row of 4.
		$this->assertFalse((new StartPageRow(placements: [$below], row: 2))->isTaken(column: 0, except: []));
		$this->assertFalse((new StartPageRow(placements: [$below], row: 2, height: 3))->isTaken(column: 0, except: []));
		$this->assertTrue((new StartPageRow(placements: [$below], row: 2, height: 4))->isTaken(column: 0, except: []));
		// A widget ending exactly where the row starts does not cover it.
		$this->assertFalse((new StartPageRow(placements: [$this->placement(type: 'x', grid: [0, 0, 12, 2])], row: 2))->isTaken(column: 0, except: []));
		$this->assertTrue((new StartPageRow(placements: [$this->placement(type: 'x', grid: [0, 0, 12, 3])], row: 2))->isTaken(column: 0, except: []));
		$this->assertFalse((new StartPageRow(placements: [], row: 2))->isTaken(column: 0, except: []));
	}//end testIsTaken()

	/**
	 * A tile with a title.
	 *
	 * @param string          $title The tile title.
	 * @param array<int, int> $grid  x, y, width, height.
	 *
	 * @return WidgetPlacement
	 */
	private function tile(string $title, array $grid=[0, 0, 1, 1]): WidgetPlacement {
		$tile = $this->placement(type: 'tile', grid: $grid);
		$tile->setTileTitle($title);

		return $tile;
	}//end tile()

	/**
	 * A placement of a type.
	 *
	 * @param string          $type The widget type.
	 * @param array<int, int> $grid x, y, width, height.
	 *
	 * @return WidgetPlacement
	 */
	private function placement(string $type, array $grid): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setWidgetId($type);
		$placement->setGridX($grid[0]);
		$placement->setGridY($grid[1]);
		$placement->setGridWidth($grid[2]);
		$placement->setGridHeight($grid[3]);

		return $placement;
	}//end placement()
}//end class
