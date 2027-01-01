<?php

/**
 * FirstPaintRowShare
 *
 * The shared widths of side-by-side widgets on the medium grid, for
 * FirstPaintLayout::flowScaled(): widgets of one width stay one width
 * (#3436). Mirrors sharedRows() and shareRow() in
 * src/utils/narrowGridLayout.js.
 *
 * @category Service
 * @package  OCA\LaunchPad\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

/**
 * Shared row widths on the medium grid.
 *
 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
 */
final class FirstPaintRowShare {

	/**
	 * The shared widths of every row of side-by-side widgets (shareRow), by
	 * node index: the widgets that stood at one height touching each other,
	 * without the app tiles that flow under a heading. Mirrors sharedRows()
	 * in src/utils/narrowGridLayout.js.
	 *
	 * @param list<array<string, int|string>> $from        The wide-layout nodes, in reading order.
	 * @param array<int, int|null>            $owners      The heading each node flows under, or null.
	 * @param int                             $column      The new column count.
	 * @param int                             $fromColumns The column count the nodes come from.
	 *
	 * @return array<int, array{x: int, w: int}>
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	public function sharedRows(array $from, array $owners, int $column, int $fromColumns): array {
		$shares = [];
		foreach (self::rowsByHeight(from: $from, owners: $owners) as $indexes) {
			usort($indexes, static fn (int $a, int $b): int => ((int) $from[$a]['x'] <=> (int) $from[$b]['x']));
			$row = self::touchingRow(from: $from, indexes: $indexes);
			if ($row === null) {
				continue;
			}

			foreach ((array) $this->shareRow(row: $row, grid: ['column' => $column, 'fromColumns' => $fromColumns]) as $k => $cell) {
				$shares[$indexes[$k]] = $cell;
			}
		}

		return $shares;
	}//end sharedRows()

	/**
	 * The indexes of the widgets that stood at each height, app tiles left out.
	 *
	 * @param list<array<string, int|string>> $from   The wide-layout nodes, in reading order.
	 * @param array<int, int|null>            $owners The heading each node flows under, or null.
	 *
	 * @return array<int, list<int>> Node indexes by their old row.
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	private static function rowsByHeight(array $from, array $owners): array {
		$rows = [];
		foreach ($from as $i => $was) {
			if ($owners[$i] === null) {
				$rows[(int) $was['y']][] = $i;
			}
		}

		return $rows;
	}//end rowsByHeight()

	/**
	 * A row of two or more widgets that touch left to right, as shareRow()
	 * reads it, or null.
	 *
	 * @param list<array<string, int|string>> $from    The wide-layout nodes.
	 * @param list<int>                       $indexes The row's node indexes, left to right.
	 *
	 * @return list<array{x: int, w: int, min: int}>|null
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	private static function touchingRow(array $from, array $indexes): ?array {
		if (count($indexes) < 2 || self::touches(from: $from, indexes: $indexes) === false) {
			return null;
		}

		return array_map(
			static fn (int $index): array => ['x' => (int) $from[$index]['x'], 'w' => (int) $from[$index]['w'], 'min' => (int) ($from[$index]['minW'] ?? 1)],
			$indexes
		);
	}//end touchingRow()

	/**
	 * Whether each widget of a row starts where the one before it ends.
	 *
	 * @param list<array<string, int|string>> $from    The wide-layout nodes.
	 * @param list<int>                       $indexes The row's node indexes, left to right.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	private static function touches(array $from, array $indexes): bool {
		$count = count($indexes);
		for ($k = 1; $k < $count; $k++) {
			$before = $from[$indexes[($k - 1)]];
			if (((int) $before['x'] + (int) $before['w']) !== (int) $from[$indexes[$k]]['x']) {
				return false;
			}
		}

		return true;
	}//end touches()

	/**
	 * Widths for a row of widgets side by side on a medium grid, so widgets of
	 * one width stay one width (#3436): each gets its scaled width rounded
	 * down (at least its minimum), the columns left go first to widgets whose
	 * width and minimum no other shares,
	 * then one more to each widget of a shared width while the set fits. Null
	 * when equal widths cannot stay equal and still fill the row's columns.
	 * Mirrors shareRow() in src/utils/narrowGridLayout.js.
	 *
	 * @param list<array{x: int, w: int, min?: int}> $row The row, left to right, without gaps, with each minimum width.
	 * @param array{column: int, fromColumns: int}   $grid The new column count and the one the row comes from.
	 *
	 * @return list<array{x: int, w: int}>|null
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	public function shareRow(array $row, array $grid): ?array {
		$column = $grid['column'];
		$ratio  = ((float) $column / (float) $grid['fromColumns']);
		$left   = min(self::round(value: ((float) $row[0]['x'] * $ratio)), ($column - 1));
		$last   = $row[(count($row) - 1)];
		$budget = (min(self::round(value: ((float) ($last['x'] + $last['w']) * $ratio)), $column) - $left);
		$plan   = self::planFor(row: $row, scale: ['ratio' => $ratio, 'budget' => $budget]);
		if ($plan['rest'] < 0) {
			return null;
		}

		[$single, $shared] = self::widthGroups(row: $row);
		self::giveToSingles(plan: $plan, single: $single);
		self::giveToShared(plan: $plan, shared: $shared);

		return self::cellsFrom(left: $left, plan: $plan);
	}//end shareRow()

	/**
	 * Each cell's scaled width rounded down (at least its minimum), and the
	 * fraction rounding dropped, and the columns of the budget left over.
	 *
	 * @param list<array{x: int, w: int, min?: int}> $row   The row, left to right.
	 * @param array{ratio: float, budget: int}       $scale The new column count over the old, and the row's columns.
	 *
	 * @return array{widths: array<int, int>, fractions: list<float>, rest: int}
	 */
	private static function planFor(array $row, array $scale): array {
		$ratio  = $scale['ratio'];
		$widths = array_map(static fn (array $cell): int => max((int) floor((float) $cell['w'] * $ratio), (int) ($cell['min'] ?? 1), 1), $row);
		return [
			'widths'    => $widths,
			'fractions' => array_map(static fn (array $cell): float => fmod((float) $cell['w'] * $ratio, 1.0), $row),
			'rest'      => ($scale['budget'] - array_sum($widths)),
		];
	}//end planFor()

	/**
	 * The row's widgets whose width and minimum no other shares, and the
	 * groups of widgets that share one.
	 *
	 * @param list<array{x: int, w: int, min?: int}> $row The row, left to right.
	 *
	 * @return array{0: list<int>, 1: list<list<int>>} The single indexes and the shared groups.
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	private static function widthGroups(array $row): array {
		$groups = [];
		foreach ($row as $i => $cell) {
			$groups[$cell['w'].'/'.($cell['min'] ?? 1)][] = $i;
		}

		$single = array_filter($groups, static fn (array $group): bool => count($group) === 1);
		$shared = array_filter($groups, static fn (array $group): bool => count($group) > 1);

		return [array_values(array_map(static fn (array $group): int => $group[0], $single)), array_values($shared)];
	}//end widthGroups()

	/**
	 * Give the columns left one by one to the single widgets, largest
	 * fraction first, round and round.
	 *
	 * @param array{widths: array<int, int>, fractions: list<float>, rest: int} $plan   The widths and the columns left.
	 * @param list<int>                                                   $single The single widgets' indexes.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	private static function giveToSingles(array &$plan, array $single): void {
		$fractions = $plan['fractions'];
		usort($single, static fn (int $a, int $b): int => ($fractions[$b] <=> $fractions[$a]));
		$count = count($single);
		for ($k = 0; $plan['rest'] > 0 && $count > 0; $k = (($k + 1) % $count)) {
			$plan['widths'][$single[$k]] += 1;
			$plan['rest']--;
		}
	}//end giveToSingles()

	/**
	 * Give one more column to every widget of a shared width while the whole
	 * group fits, largest fraction first.
	 *
	 * @param array{widths: array<int, int>, fractions: list<float>, rest: int} $plan   The widths and the columns left.
	 * @param list<list<int>>                                             $shared The groups of one shared width.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	private static function giveToShared(array &$plan, array $shared): void {
		$fractions = $plan['fractions'];
		usort($shared, static fn (array $a, array $b): int => ($fractions[$b[0]] <=> $fractions[$a[0]]));
		foreach ($shared as $group) {
			if (count($group) > $plan['rest']) {
				continue;
			}

			foreach ($group as $i) {
				$plan['widths'][$i] += 1;
			}

			$plan['rest'] -= count($group);
		}
	}//end giveToShared()

	/**
	 * The cells side by side from $left, or null while columns are left over.
	 *
	 * @param int                                       $left The row's left edge.
	 * @param array{widths: array<int, int>, rest: int}       $plan The widths and the columns left.
	 *
	 * @return list<array{x: int, w: int}>|null
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	private static function cellsFrom(int $left, array $plan): ?array {
		if ($plan['rest'] !== 0) {
			return null;
		}

		$offset = $left;
		$cells = [];
		foreach ($plan['widths'] as $width) {
			$cells[] = ['x' => $offset, 'w' => $width];
			$offset += $width;
		}

		return $cells;
	}//end cellsFrom()

	/**
	 * Round half up, as Math.round does for the positive values here.
	 *
	 * @param float $value The value.
	 *
	 * @return int
	 */
	private static function round(float $value): int {
		return (int) floor($value + 0.5);
	}//end round()
}//end class
