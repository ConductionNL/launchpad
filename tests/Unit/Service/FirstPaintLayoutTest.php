<?php

/**
 * FirstPaintLayoutTest
 *
 * The server's twin of the grid's column-change layout (first-paint-skeleton
 * D3) on the fixture src/utils/__tests__/narrowGridLayout.fixture.spec.js
 * reads too, and the column counts a dashboard shows.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\FirstPaintLayout;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for FirstPaintLayout.
 */
#[CoversClass(\OCA\LaunchPad\Service\FirstPaintLayout::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintGridEngine::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintRowShare::class)]
class FirstPaintLayoutTest extends TestCase {

	/**
	 * The shared fixture's cases.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function fixtureCases(): array {
		$fixture = json_decode((string) file_get_contents(__DIR__.'/../../fixtures/first-paint-layouts.json'), true);
		$cases   = [];
		foreach ($fixture['cases'] as $case) {
			$cases[$case['name']] = [$case];
		}

		return $cases;
	}//end fixtureCases()

	/**
	 * Every column count of every fixture case lays out as the grid does.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return void
	 */
	#[DataProvider('fixtureCases')]
	public function testTheFixtureLayouts(array $case): void {
		$expected = [];
		foreach ($case['expected'] as $count => $positions) {
			$expected[(int) $count] = $positions;
		}

		$actual = FirstPaintLayout::positions(nodes: $case['nodes'], columns: $case['columns']);

		// Where each widget goes counts, not the order of the keys (the Vitest twin compares the same way).
		$this->assertSame(expected: self::byId(layout: $expected), actual: self::byId(layout: $actual));
	}//end testTheFixtureLayouts()

	/**
	 * A layout with every column count's widgets sorted by id.
	 *
	 * @param array<int, array<string, mixed>> $layout Column count => id => position.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function byId(array $layout): array {
		foreach ($layout as $count => $byId) {
			ksort($byId);
			$layout[$count] = $byId;
		}

		return $layout;
	}//end byId()

	/**
	 * The column counts: the dashboard's own, then 8 and 4 when they narrow it.
	 *
	 * @return void
	 */
	public function testColumnCounts(): void {
		$this->assertSame(expected: [12, 8, 4], actual: FirstPaintLayout::columnCounts(columns: 12));
		$this->assertSame(expected: [10, 8, 4], actual: FirstPaintLayout::columnCounts(columns: 10));
		$this->assertSame(expected: [8, 4], actual: FirstPaintLayout::columnCounts(columns: 8));
		$this->assertSame(expected: [6, 4], actual: FirstPaintLayout::columnCounts(columns: 6));
		$this->assertSame(expected: [4], actual: FirstPaintLayout::columnCounts(columns: 4));
		$this->assertSame(expected: [12, 8, 4], actual: FirstPaintLayout::columnCounts(columns: 0));
		$this->assertSame(expected: [6, 4], actual: array_keys((new FirstPaintLayout())->layout(nodes: [['id' => 'a', 'w' => 6]], columns: 6)));
	}//end testColumnCounts()

	/**
	 * On four columns tiles flow four to a row under their own heading, and
	 * a wider widget takes a full row.
	 *
	 * @return void
	 */
	public function testTilesStayUnderTheirHeading(): void {
		$nodes = [
			['id' => 'left', 'x' => 0, 'y' => 0, 'w' => 6, 'h' => 1],
			['id' => 'right', 'x' => 6, 'y' => 0, 'w' => 6, 'h' => 1],
			['id' => 'r1', 'x' => 6, 'y' => 1, 'w' => 1, 'h' => 2],
			['id' => 'l1', 'x' => 0, 'y' => 1, 'w' => 1, 'h' => 2],
		];

		$narrow = FirstPaintLayout::positions(nodes: $nodes, columns: 12)[4];

		$this->assertSame(expected: ['left', 'l1', 'right', 'r1'], actual: array_keys($narrow));
		$this->assertSame(expected: ['x' => 0, 'y' => 1, 'w' => 1, 'h' => 2], actual: $narrow['l1']);
		$this->assertSame(expected: ['x' => 0, 'y' => 3, 'w' => 4, 'h' => 1], actual: $narrow['right']);
	}//end testTilesStayUnderTheirHeading()

	/**
	 * Widening scales x and w by the column ratio, keeps x inside the grid,
	 * w at least one column and at most the grid.
	 *
	 * @return void
	 */
	public function testWideningScalesAndClamps(): void {
		$nodes = [
			['id' => 'a', 'x' => 2, 'y' => 0, 'w' => 3, 'h' => 2],
			['id' => 'b', 'x' => 6, 'y' => 1, 'w' => 7, 'h' => 2],
			['id' => 'c', 'x' => 0, 'y' => 2, 'w' => 0, 'h' => 2],
		];

		$wide = FirstPaintLayout::columnLayout(column: 12, oldColumn: 6, nodes: $nodes);

		$this->assertSame(expected: ['x' => 4, 'w' => 6], actual: ['x' => $wide[0]['x'], 'w' => $wide[0]['w']]);
		$this->assertSame(expected: ['x' => 11, 'w' => 12], actual: ['x' => $wide[1]['x'], 'w' => $wide[1]['w']]);
		$this->assertSame(expected: ['x' => 0, 'w' => 1], actual: ['x' => $wide[2]['x'], 'w' => $wide[2]['w']]);
		$this->assertSame(expected: [0, 1, 2], actual: array_column($wide, 'y'));
	}//end testWideningScalesAndClamps()

	/**
	 * Two widgets on the same cell keep their input order, either way round.
	 *
	 * @return void
	 */
	public function testEqualKeysKeepTheirInputOrder(): void {
		$a = ['id' => 'a', 'x' => 0, 'y' => 0, 'w' => 2, 'h' => 2];
		$b = ['id' => 'b', 'x' => 0, 'y' => 0, 'w' => 2, 'h' => 2];

		$this->assertSame(expected: ['a', 'b'], actual: array_column(FirstPaintLayout::readingOrder(nodes: [$a, $b], fromColumns: 12), 'id'));
		$this->assertSame(expected: ['b', 'a'], actual: array_column(FirstPaintLayout::readingOrder(nodes: [$b, $a], fromColumns: 12), 'id'));
	}//end testEqualKeysKeepTheirInputOrder()

	/**
	 * On the medium grid a widget that finds two free spots at the same
	 * height, equally far from its own column, takes the left one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	public function testATieBetweenTwoFreeSpotsGoesLeft(): void {
		$nodes = [
			['id' => 'band', 'x' => 3, 'y' => 1, 'w' => 8, 'h' => 1],
			['id' => 'small', 'x' => 6, 'y' => 1, 'w' => 1, 'h' => 1],
		];

		$placed = FirstPaintLayout::flowScaled(nodes: $nodes, column: 8, fromColumns: 12);

		$this->assertSame(expected: ['x' => 2, 'y' => 1, 'w' => 5], actual: array_intersect_key($placed[0], ['x' => 0, 'y' => 0, 'w' => 0]));
		// Column 1 and column 7 are both free on row 1 and both three columns from column 4.
		$this->assertSame(expected: ['x' => 1, 'y' => 1, 'w' => 1], actual: array_intersect_key($placed[1], ['x' => 0, 'y' => 0, 'w' => 0]));
	}//end testATieBetweenTwoFreeSpotsGoesLeft()

	/**
	 * App tiles under a heading flow one cell each; a tile that stood on a
	 * later row starts a new line under the tallest tile of the line before.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	public function testATileOnALaterRowStartsANewLineUnderItsHeading(): void {
		$nodes = [
			['id' => 'heading', 'x' => 0, 'y' => 0, 'w' => 12, 'h' => 1],
			['id' => 'first', 'x' => 5, 'y' => 1, 'w' => 1, 'h' => 2],
			['id' => 'second', 'x' => 6, 'y' => 3, 'w' => 1, 'h' => 2],
			['id' => 'third', 'x' => 10, 'y' => 3, 'w' => 1, 'h' => 2],
		];

		$placed = FirstPaintLayout::flowScaled(nodes: $nodes, column: 8, fromColumns: 12);
		$cells  = array_map(static fn (array $node): array => [$node['id'], $node['x'], $node['y'], $node['w']], $placed);

		$this->assertSame(
			expected: [['heading', 0, 0, 8], ['first', 0, 1, 1], ['second', 0, 3, 1], ['third', 1, 3, 1]],
			actual: $cells
		);
	}//end testATileOnALaterRowStartsANewLineUnderItsHeading()

	/**
	 * Two pairs of equal widths on the medium grid: the pair with the larger
	 * fraction takes the two columns left, exactly as many as it needs, so
	 * both pairs keep equal widths and the row stays filled.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	public function testAPairThatFitsTheColumnsLeftExactlyTakesThem(): void {
		$row = [['x' => 0, 'w' => 4], ['x' => 4, 'w' => 4], ['x' => 8, 'w' => 2], ['x' => 10, 'w' => 2]];

		$this->assertSame(
			expected: [['x' => 0, 'w' => 3], ['x' => 3, 'w' => 3], ['x' => 6, 'w' => 1], ['x' => 7, 'w' => 1]],
			actual: FirstPaintLayout::shareRow(row: $row, column: 8, fromColumns: 12)
		);
	}//end testAPairThatFitsTheColumnsLeftExactlyTakesThem()

}//end class
