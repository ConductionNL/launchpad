<?php

/**
 * FirstPaintReadingOrderTest
 *
 * The narrow grid's reading order and one-cell flow (first-paint-skeleton D3).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\FirstPaintReadingOrder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for FirstPaintReadingOrder.
 */
#[CoversClass(\OCA\LaunchPad\Service\FirstPaintReadingOrder::class)]
class FirstPaintReadingOrderTest extends TestCase {

	/**
	 * Two widgets on the same cell keep their input order, either way round.
	 *
	 * @return void
	 */
	public function testEqualKeysKeepTheirInputOrder(): void {
		$a = ['id' => 'a', 'x' => 0, 'y' => 0, 'w' => 2, 'h' => 2];
		$b = ['id' => 'b', 'x' => 0, 'y' => 0, 'w' => 2, 'h' => 2];

		$this->assertSame(expected: ['a', 'b'], actual: array_column((new FirstPaintReadingOrder())->readingOrder(nodes: [$a, $b], fromColumns: 12), 'id'));
		$this->assertSame(expected: ['b', 'a'], actual: array_column((new FirstPaintReadingOrder())->readingOrder(nodes: [$b, $a], fromColumns: 12), 'id'));
	}//end testEqualKeysKeepTheirInputOrder()

	/**
	 * A tile sorts under the nearest heading above it that covers its column,
	 * so two tile groups side by side each stay under their heading.
	 *
	 * @return void
	 */
	public function testTilesStayUnderTheirHeading(): void {
		$left    = ['id' => 'hl', 'x' => 0, 'y' => 0, 'w' => 6, 'h' => 1];
		$right   = ['id' => 'hr', 'x' => 6, 'y' => 0, 'w' => 6, 'h' => 1];
		$leftT   = ['id' => 'tl', 'x' => 0, 'y' => 1, 'w' => 1, 'h' => 1];
		$rightT  = ['id' => 'tr', 'x' => 6, 'y' => 1, 'w' => 1, 'h' => 1];
		$leftT2  = ['id' => 'tl2', 'x' => 0, 'y' => 2, 'w' => 1, 'h' => 1];

		$ordered = (new FirstPaintReadingOrder())->readingOrder(nodes: [$rightT, $leftT2, $right, $leftT, $left], fromColumns: 12);

		$this->assertSame(expected: ['hl', 'tl', 'tl2', 'hr', 'tr'], actual: array_column($ordered, 'id'));
	}//end testTilesStayUnderTheirHeading()

	/**
	 * The node named first comes before everything else.
	 *
	 * @return void
	 */
	public function testTheFirstNodeComesFirst(): void {
		$top    = ['id' => 'top', 'x' => 0, 'y' => 0, 'w' => 12, 'h' => 2];
		$bottom = ['id' => 'title', 'x' => 0, 'y' => 5, 'w' => 12, 'h' => 1];

		$ordered = (new FirstPaintReadingOrder())->readingOrder(nodes: [$top, $bottom], fromColumns: 12, firstId: 'title');

		$this->assertSame(expected: ['title', 'top'], actual: array_column($ordered, 'id'));
	}//end testTheFirstNodeComesFirst()

	/**
	 * Tiles flow one cell each, as many to a row as fit; every other widget
	 * takes a full row below the tiles placed so far.
	 *
	 * @return void
	 */
	public function testFlowNarrowPacksTilesAndGivesWidgetsAFullRow(): void {
		$nodes = [
			['id' => 'a', 'x' => 0, 'y' => 0, 'w' => 1, 'h' => 1],
			['id' => 'b', 'x' => 1, 'y' => 0, 'w' => 1, 'h' => 2],
			['id' => 'c', 'x' => 2, 'y' => 0, 'w' => 1, 'h' => 1],
			['id' => 'wide', 'x' => 0, 'y' => 2, 'w' => 12, 'h' => 3],
			['id' => 'd', 'x' => 0, 'y' => 5, 'w' => 1, 'h' => 1],
		];

		$placed = (new FirstPaintReadingOrder())->flowNarrow(nodes: $nodes, column: 2, fromColumns: 12);

		$this->assertSame(expected: [0, 0, 1], actual: [$placed[0]['x'], $placed[0]['y'], $placed[0]['w']]);
		$this->assertSame(expected: [1, 0, 1], actual: [$placed[1]['x'], $placed[1]['y'], $placed[1]['w']]);
		// The third tile does not fit the two columns: a new row below the tallest tile (2).
		$this->assertSame(expected: [0, 2, 1], actual: [$placed[2]['x'], $placed[2]['y'], $placed[2]['w']]);
		// The wide widget takes the full narrow width on its own row, below the tile row (height 1).
		$this->assertSame(expected: [0, 3, 2], actual: [$placed[3]['x'], $placed[3]['y'], $placed[3]['w']]);
		// The next tile starts a fresh row below the wide widget (3 + 3).
		$this->assertSame(expected: [0, 6, 1], actual: [$placed[4]['x'], $placed[4]['y'], $placed[4]['w']]);
	}//end testFlowNarrowPacksTilesAndGivesWidgetsAFullRow()

	/**
	 * A node is a tile when it is one cell wide in the layout it comes from.
	 *
	 * @return void
	 */
	public function testIsCellComparesTheWidthWithTheSourceColumns(): void {
		$this->assertTrue(condition: (new FirstPaintReadingOrder())->isCell(node: ['w' => 1], fromColumns: 12));
		$this->assertFalse(condition: (new FirstPaintReadingOrder())->isCell(node: ['w' => 2], fromColumns: 12));
		$this->assertFalse(condition: (new FirstPaintReadingOrder())->isCell(node: ['w' => 1], fromColumns: 8));
	}//end testIsCellComparesTheWidthWithTheSourceColumns()
}//end class
