<?php

/**
 * FirstPaintLayout
 *
 * The server-side twin of src/utils/narrowGridLayout.js
 * (first-paint-skeleton D3): where every frame of the first-paint shell sits
 * for each column count the dashboard grid can show: the dashboard's own
 * (1400 px and wider), 8 (from 1100 px, the section-keeping scale) and 4
 * (below 1100 px, the reading-order flow). The shell prints these positions so
 * it lays out exactly what the grid lays out after the hand-over. One fixture,
 * tests/fixtures/first-paint-layouts.json, runs in both PHPUnit and Vitest
 * (there against GridStack's own engine) so the two cannot drift. After the
 * move-and-scale or the reading-order flow, FirstPaintGridEngine pushes
 * overlapping widgets down and packs them up as GridStack does.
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
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

/**
 * Positions of the first-paint frames per column count.
 *
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
 */
class FirstPaintLayout {

	/**
	 * Grids this narrow or narrower lay the widgets out in reading order.
	 */
	public const NARROW_COLUMNS = 4;

	/**
	 * The middle breakpoint's column count (from 1100 px).
	 */
	public const MEDIUM_COLUMNS = 8;

	/**
	 * The column counts the grid shows for a dashboard of $columns columns,
	 * widest first: the dashboard's own, then 8 and 4 when they narrow it
	 * (dashboardGridColumnOpts()).
	 *
	 * @param int $columns The dashboard's column count.
	 *
	 * @return list<int>
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
	 */
	public static function columnCounts(int $columns): array {
		$max = 12;
		if ($columns > 0) {
			$max = $columns;
		}

		$counts = [$max];
		foreach ([self::MEDIUM_COLUMNS, self::NARROW_COLUMNS] as $count) {
			if (min($count, $max) < $counts[count($counts) - 1]) {
				$counts[] = min($count, $max);
			}
		}

		return $counts;
	}//end columnCounts()

	/**
	 * Every node's position for every column count the grid shows.
	 *
	 * @param list<array{id: string|int, x?: int, y?: int, w?: int, h?: int}> $nodes   The placements as stored, at the dashboard's columns.
	 * @param int                                                          $columns The dashboard's column count.
	 * @param string                                                       $firstId The node first on a narrow grid, the title (REQ-TTL-006).
	 *
	 * @return array<int, array<string, array{x: int, y: int, w: int, h: int}>> Column count => node id => position.
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
	 */
	public static function positions(array $nodes, int $columns, string $firstId=''): array {
		$counts = self::columnCounts(columns: $columns);
		$wide   = (new FirstPaintGridEngine(column: $counts[0]))->settle(
			nodes: array_map(static fn (array $node): array => self::normalise(node: $node), $nodes),
			direction: 1
		);
		$out    = [];
		foreach ($counts as $count) {
			$engine = new FirstPaintGridEngine(column: $count);
			$placed = $wide;
			if ($count !== $counts[0]) {
				// GridStack columnChanged(): the layout callback gets the nodes last to first, then the engine adds them back last to first.
				$placed = $engine->settle(
					nodes: self::columnLayout(column: $count, oldColumn: $counts[0], nodes: $engine->sorted(nodes: $wide, direction: -1), firstId: $firstId),
					direction: -1
				);
			}

			// Keyed top to bottom, left to right: the reading order on a narrow grid.
			foreach ($engine->sorted(nodes: $placed, direction: 1) as $node) {
				$out[$count][(string) $node['id']] = ['x' => (int) $node['x'], 'y' => (int) $node['y'], 'w' => (int) $node['w'], 'h' => (int) $node['h']];
			}
		}

		return $out;
	}//end positions()

	/**
	 * positions() for a caller that holds an instance.
	 *
	 * @param list<array<string, mixed>> $nodes   The placements as stored, at the dashboard's columns.
	 * @param int                        $columns The dashboard's column count.
	 * @param string                     $firstId The node that comes first on a narrow grid.
	 *
	 * @return array<int, array<string, array{x: int, y: int, w: int, h: int}>>
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
	 */
	public function layout(array $nodes, int $columns, string $firstId=''): array {
		return self::positions(nodes: $nodes, columns: $columns, firstId: $firstId);
	}//end layout()

	/**
	 * GridStack's column change as dashboardColumnLayout() does it:
	 * reading-order flow on a narrow grid, the section-keeping scale when the
	 * grid narrows to a medium width (#3436), move-and-scale when it widens.
	 *
	 * @param int                             $column    The new column count.
	 * @param int                             $oldColumn The column count the nodes come from.
	 * @param list<array<string, int|string>> $nodes     The nodes.
	 * @param string                          $firstId   The node that comes first on a narrow grid.
	 *
	 * @return list<array<string, int|string>> The placed nodes.
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
	 */
	public static function columnLayout(int $column, int $oldColumn, array $nodes, string $firstId=''): array {
		if ($column <= self::NARROW_COLUMNS && $oldColumn > $column) {
			$ordered = self::readingOrder(nodes: $nodes, fromColumns: $oldColumn, firstId: $firstId);
			return self::flowNarrow(nodes: $ordered, column: $column, fromColumns: $oldColumn);
		}

		if ($oldColumn > $column) {
			$ordered = self::readingOrder(nodes: $nodes, fromColumns: $oldColumn, firstId: $firstId);
			return self::flowScaled(nodes: $ordered, column: $column, fromColumns: $oldColumn);
		}

		$ratio = ((float)$column / (float)$oldColumn);
		foreach ($nodes as $i => $node) {
			$nodes[$i]['x'] = min(self::round(value: ((float)$node['x'] * $ratio)), ($column - 1));
			$nodes[$i]['w'] = min(max(self::round(value: ((float)$node['w'] * $ratio)), 1), $column);
		}

		return $nodes;
	}//end columnLayout()

	/**
	 * Place nodes on a medium grid without moving a widget out of its section
	 * (#3436), as flowScaled() in narrowGridLayout.js: each widget's left and
	 * right edges scale, so neighbours stay side by side; nothing moves above
	 * where it stood, above a widget that stood over it, or onto a widget
	 * placed before it in reading order (a
	 * colliding widget takes the highest free spot nearest its own column);
	 * app tiles flow one cell each inside their heading's columns, keeping
	 * their rows.
	 *
	 * @param list<array<string, int|string>> $nodes       The nodes in reading order.
	 * @param int                             $column      The new column count.
	 * @param int                             $fromColumns The column count the nodes come from.
	 *
	 * @return list<array<string, int|string>> The placed nodes.
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	public static function flowScaled(array $nodes, int $column, int $fromColumns): array {
		$from   = array_values($nodes);
		$owners = self::cellOwners(from: $from, fromColumns: $fromColumns);
		$state  = [
			'from'    => $from,
			'nodes'   => $from,
			'owners'  => $owners,
			'shares'  => self::sharedRows(from: $from, owners: $owners, column: $column, fromColumns: $fromColumns),
			'skyline' => array_fill(0, $column, 0),
			'flows'   => [],
			'placed'  => [],
			'column'  => $column,
			'ratio'   => ((float) $column / (float) $fromColumns),
		];
		foreach (array_keys($from) as $i) {
			self::placeOne(state: $state, i: $i);
			$state['placed'][] = $i;
		}

		return $state['nodes'];
	}//end flowScaled()

	/**
	 * The headings app tiles flow under: one row high and not a cell.
	 *
	 * @param list<array<string, int|string>> $from        The wide-layout nodes, in reading order.
	 * @param int                             $fromColumns The column count the nodes come from.
	 *
	 * @return array<int, array<string, int|string>> The headings by node index.
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	private static function headingNodes(array $from, int $fromColumns): array {
		$headings = [];
		foreach ($from as $i => $node) {
			if ((int) $node['h'] === 1 && self::isCell(node: $node, fromColumns: $fromColumns) === false) {
				$headings[$i] = $node;
			}
		}

		return $headings;
	}//end headingNodes()

	/**
	 * The heading each app tile flows under, by node index; null for a node
	 * that is not a cell.
	 *
	 * @param list<array<string, int|string>> $from        The wide-layout nodes, in reading order.
	 * @param int                             $fromColumns The column count the nodes come from.
	 *
	 * @return array<int, int|null> The owning heading's index, or null.
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	private static function cellOwners(array $from, int $fromColumns): array {
		$headings = self::headingNodes(from: $from, fromColumns: $fromColumns);
		$owners   = [];
		foreach ($from as $i => $was) {
			$owners[$i] = null;
			if (self::isCell(node: $was, fromColumns: $fromColumns) === true) {
				$owners[$i] = self::ownerIndex(node: $was, headings: $headings);
			}
		}

		return $owners;
	}//end cellOwners()

	/**
	 * Place node $i: an app tile flows under its heading, any other widget
	 * keeps its scaled edges at the highest free spot.
	 *
	 * @param array<string, mixed> $state The layout so far (see flowScaled()).
	 * @param int                  $i     The node index.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	private static function placeOne(array &$state, int $i): void {
		if ($state['owners'][$i] !== null) {
			self::placeCell(state: $state, i: $i);
			return;
		}

		self::placeWidget(state: $state, i: $i);
	}//end placeOne()

	/**
	 * The flow of node $i's heading before the tile is placed: started under
	 * the heading, or wrapped to the next line when the tile stood on another
	 * row or the line is full.
	 *
	 * @param array<string, mixed> $state The layout so far (see flowScaled()).
	 * @param int                  $i     The node index of the app tile.
	 *
	 * @return array{x: int, y: int, rowHeight: int, row: int} The flow.
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	private static function flowBefore(array $state, int $i): array {
		$was   = $state['from'][$i];
		$owner = $state['owners'][$i];
		$span  = $state['nodes'][$owner];
		$spanX = (int) $span['x'];
		$flow  = $state['flows'][$owner] ?? ['x' => $spanX, 'y' => ((int) $span['y'] + (int) $span['h']), 'rowHeight' => 0, 'row' => (int) $was['y']];
		if ($flow['x'] > $spanX && ((int) $was['y'] !== $flow['row'] || ($flow['x'] + 1) > ($spanX + (int) $span['w']))) {
			$flow['y']        += $flow['rowHeight'];
			$flow['x']         = $spanX;
			$flow['rowHeight'] = 0;
		}

		return $flow;
	}//end flowBefore()

	/**
	 * Place app tile $i one cell wide in its heading's flow.
	 *
	 * @param array<string, mixed> $state The layout so far (see flowScaled()).
	 * @param int                  $i     The node index of the app tile.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	private static function placeCell(array &$state, int $i): void {
		$was         = $state['from'][$i];
		$flow        = self::flowBefore(state: $state, i: $i);
		$flow['row'] = (int) $was['y'];
		$x           = min($flow['x'], ($state['column'] - 1));
		$y           = max($flow['y'], $state['skyline'][$x]);
		$state['nodes'][$i] = ['x' => $x, 'y' => $y, 'w' => 1] + $was;
		$flow['x']  += 1;
		$flow['rowHeight'] = max($flow['rowHeight'], ($y + (int) $was['h'] - $flow['y']));
		$state['flows'][$state['owners'][$i]] = $flow;
		$state['skyline'][$x] = max($state['skyline'][$x], ($y + (int) $was['h']));
	}//end placeCell()

	/**
	 * Node $i's scaled left and right edge, or its shared row's.
	 *
	 * @param array<string, mixed> $state The layout so far (see flowScaled()).
	 * @param int                  $i     The node index.
	 *
	 * @return array{0: int, 1: int} The left and right edge.
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	private static function scaledEdges(array $state, int $i): array {
		if (isset($state['shares'][$i]) === true) {
			$share = $state['shares'][$i];
			return [$share['x'], ($share['x'] + $share['w'])];
		}

		$was = $state['from'][$i];
		return [
			min(self::round(value: ((float) $was['x'] * $state['ratio'])), ($state['column'] - 1)),
			min(self::round(value: ((float) ((int) $was['x'] + (int) $was['w']) * $state['ratio'])), $state['column']),
		];
	}//end scaledEdges()

	/**
	 * The highest free spot for a widget of $want['width'], not above
	 * $want['floor'], nearest column $want['x'] on a tie.
	 *
	 * @param array<string, mixed>                  $state The layout so far (see flowScaled()).
	 * @param array{width: int, x: int, floor: int} $want  The width, wanted column and floor.
	 *
	 * @return array{x: int, y: int, distance: int} The spot.
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	private static function bestSpot(array $state, array $want): array {
		// Width never exceeds the column count, so column 0 is always tried.
		$best = ['x' => 0, 'y' => PHP_INT_MAX, 'distance' => PHP_INT_MAX];
		for ($x = 0; ($x + $want['width']) <= $state['column']; $x++) {
			$y        = max($want['floor'], max(array_slice($state['skyline'], $x, $want['width'])));
			$distance = abs($x - $want['x']);
			if ([$y, $distance] < [$best['y'], $best['distance']]) {
				$best = ['x' => $x, 'y' => $y, 'distance' => $distance];
			}
		}

		return $best;
	}//end bestSpot()

	/**
	 * Place widget $i with its scaled edges at the highest free spot nearest
	 * its own column, not above what stood over it.
	 *
	 * @param array<string, mixed> $state The layout so far (see flowScaled()).
	 * @param int                  $i     The node index.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	private static function placeWidget(array &$state, int $i): void {
		$was           = $state['from'][$i];
		[$left, $right] = self::scaledEdges(state: $state, i: $i);
		$width         = min(max(($right - $left), (int) ($was['minW'] ?? 1), 1), $state['column']);
		$floor         = self::floorOf(was: $was, from: $state['from'], nodes: $state['nodes'], placed: $state['placed']);
		$best          = self::bestSpot(state: $state, want: ['width' => $width, 'x' => min($left, ($state['column'] - $width)), 'floor' => $floor]);
		$state['nodes'][$i] = ['x' => $best['x'], 'y' => $best['y'], 'w' => $width] + $was;
		for ($c = $best['x']; $c < ($best['x'] + $width); $c++) {
			$state['skyline'][$c] = max($state['skyline'][$c], ($best['y'] + (int) $was['h']));
		}
	}//end placeWidget()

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
	private static function sharedRows(array $from, array $owners, int $column, int $fromColumns): array {
		$shares = [];
		foreach (self::rowsByHeight(from: $from, owners: $owners) as $indexes) {
			usort($indexes, static fn (int $a, int $b): int => ((int) $from[$a]['x'] <=> (int) $from[$b]['x']));
			$row = self::touchingRow(from: $from, indexes: $indexes);
			if ($row === null) {
				continue;
			}

			foreach ((array) self::shareRow(row: $row, column: $column, fromColumns: $fromColumns) as $k => $cell) {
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
			static fn (int $i): array => ['x' => (int) $from[$i]['x'], 'w' => (int) $from[$i]['w'], 'min' => (int) ($from[$i]['minW'] ?? 1)],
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
		for ($k = 1; $k < count($indexes); $k++) {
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
	 * @param int                         $column      The new column count.
	 * @param int                         $fromColumns The column count the row comes from.
	 *
	 * @return list<array{x: int, w: int}>|null
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	public static function shareRow(array $row, int $column, int $fromColumns): ?array {
		$ratio  = ((float) $column / (float) $fromColumns);
		$left   = min(self::round(value: ((float) $row[0]['x'] * $ratio)), ($column - 1));
		$last   = $row[(count($row) - 1)];
		$budget = (min(self::round(value: ((float) ($last['x'] + $last['w']) * $ratio)), $column) - $left);
		$plan   = [
			'widths'    => array_map(static fn (array $cell): int => max((int) floor((float) $cell['w'] * $ratio), (int) ($cell['min'] ?? 1), 1), $row),
			'fractions' => array_map(static fn (array $cell): float => fmod((float) $cell['w'] * $ratio, 1.0), $row),
		];
		$plan['rest'] = ($budget - array_sum($plan['widths']));
		if ($plan['rest'] < 0) {
			return null;
		}

		[$single, $shared] = self::widthGroups(row: $row);
		self::giveToSingles(plan: $plan, single: $single);
		self::giveToShared(plan: $plan, shared: $shared);

		return self::cellsFrom(left: $left, plan: $plan);
	}//end shareRow()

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
	 * @param array{widths: list<int>, fractions: list<float>, rest: int} $plan   The widths and the columns left.
	 * @param list<int>                                                   $single The single widgets' indexes.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	private static function giveToSingles(array &$plan, array $single): void {
		$fractions = $plan['fractions'];
		usort($single, static fn (int $a, int $b): int => ($fractions[$b] <=> $fractions[$a]));
		for ($k = 0; $plan['rest'] > 0 && count($single) > 0; $k = (($k + 1) % count($single))) {
			$plan['widths'][$single[$k]] += 1;
			$plan['rest']--;
		}
	}//end giveToSingles()

	/**
	 * Give one more column to every widget of a shared width while the whole
	 * group fits, largest fraction first.
	 *
	 * @param array{widths: list<int>, fractions: list<float>, rest: int} $plan   The widths and the columns left.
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
	 * @param array{widths: list<int>, rest: int}       $plan The widths and the columns left.
	 *
	 * @return list<array{x: int, w: int}>|null
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	private static function cellsFrom(int $left, array $plan): ?array {
		if ($plan['rest'] !== 0) {
			return null;
		}

		$x     = $left;
		$cells = [];
		foreach ($plan['widths'] as $width) {
			$cells[] = ['x' => $x, 'w' => $width];
			$x      += $width;
		}

		return $cells;
	}//end cellsFrom()

	/**
	 * The lowest row a widget may take: where it stood, and below every widget
	 * already placed that stood over it (above it, sharing a column).
	 *
	 * @param array<string, int|string>            $was    The widget, in the wider layout.
	 * @param list<array<string, int|string>>      $from   Every node, in the wider layout.
	 * @param list<array<string, int|string>>      $nodes  Every node, placed so far.
	 * @param list<int>                            $placed The indexes placed so far.
	 *
	 * @return int
	 */
	private static function floorOf(array $was, array $from, array $nodes, array $placed): int {
		$floor = (int) $was['y'];
		foreach ($placed as $index) {
			$other    = $from[$index];
			$above    = ((int) $other['y'] + (int) $other['h']) <= (int) $was['y'];
			$overlaps = (int) $other['x'] < ((int) $was['x'] + (int) $was['w']) && (int) $was['x'] < ((int) $other['x'] + (int) $other['w']);
			if ($above === true && $overlaps === true) {
				$floor = max($floor, ((int) $nodes[$index]['y'] + (int) $nodes[$index]['h']));
			}
		}

		return $floor;
	}//end floorOf()

	/**
	 * The index of the heading a tile belongs to: the nearest heading above
	 * it whose columns it falls in, null for none.
	 *
	 * @param array<string, int|string>            $node     The tile, in the wider layout.
	 * @param array<int, array<string, int|string>> $headings The headings by index, in the wider layout.
	 *
	 * @return int|null
	 */
	private static function ownerIndex(array $node, array $headings): ?int {
		$owner = null;
		foreach ($headings as $index => $heading) {
			$covers = $heading['y'] < $node['y'] && $node['x'] >= $heading['x'] && $node['x'] < ($heading['x'] + $heading['w']);
			if ($covers === true && ($owner === null || $heading['y'] > $headings[$owner]['y'])) {
				$owner = $index;
			}
		}

		return $owner;
	}//end ownerIndex()

	/**
	 * Reading order on a narrow grid: the title widget first (REQ-TTL-006),
	 * then top to bottom, left to right, except that a tile belongs to the
	 * nearest heading above it whose columns it falls in, so two tile groups
	 * side by side each stay under their heading.
	 *
	 * @param list<array<string, int|string>> $nodes       The nodes in the wider layout.
	 * @param int                             $fromColumns The column count of that layout.
	 * @param string                          $firstId     The node that comes first, '' for none.
	 *
	 * @return list<array<string, int|string>> The nodes in reading order.
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
	 */
	public static function readingOrder(array $nodes, int $fromColumns, string $firstId=''): array {
		$headings = array_values(
			array_filter(
				$nodes,
				static fn (array $node): bool => $node['h'] === 1 && self::isCell(node: $node, fromColumns: $fromColumns) === false
			)
		);
		$keyed    = [];
		foreach ($nodes as $index => $node) {
			$key = [-1, -1, -1, -1];
			if ($firstId === '' || (string) $node['id'] !== $firstId) {
				$key = self::keyOf(node: $node, headings: $headings, fromColumns: $fromColumns);
			}

			$keyed[] = ['node' => $node, 'key' => $key, 'index' => $index];
		}

		usort(
			$keyed,
			static function (array $left, array $right): int {
				foreach ($left['key'] as $i => $value) {
					if ($value !== $right['key'][$i]) {
						return ($value <=> $right['key'][$i]);
					}
				}

				// Array.prototype.sort is stable: equal keys keep their order.
				return ($left['index'] <=> $right['index']);
			}
		);

		return array_map(static fn (array $entry): array => $entry['node'], $keyed);
	}//end readingOrder()

	/**
	 * Place nodes on a narrow grid in reading order: tiles flow one cell
	 * each, as many to a row as fit; every other widget takes a full row.
	 *
	 * @param list<array<string, int|string>> $nodes       The nodes in reading order.
	 * @param int                             $column      The narrow column count.
	 * @param int                             $fromColumns The column count the nodes come from.
	 *
	 * @return list<array<string, int|string>> The placed nodes.
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
	 */
	public static function flowNarrow(array $nodes, int $column, int $fromColumns): array {
		$col       = 0;
		$row       = 0;
		$rowHeight = 0;
		foreach ($nodes as $i => $node) {
			$cell = self::isCell(node: $node, fromColumns: $fromColumns);
			if ($cell === false || ($col + 1) > $column) {
				// A new row: below the tiles placed so far.
				if ($col > 0) {
					$row += $rowHeight;
				}

				$col       = 0;
				$rowHeight = 0;
			}

			if ($cell === true) {
				$nodes[$i] = ['x' => $col, 'y' => $row, 'w' => 1] + $node;
				$col      += 1;
				$rowHeight = max($rowHeight, (int) $node['h']);
				continue;
			}

			$nodes[$i] = ['x' => 0, 'y' => $row, 'w' => $column] + $node;
			$row      += (int) $node['h'];
		}

		return $nodes;
	}//end flowNarrow()

	/**
	 * The sort key of a node: its own place, or for a tile its heading's place first.
	 *
	 * @param array<string, int|string>       $node        The node.
	 * @param list<array<string, int|string>> $headings    The one-row headings.
	 * @param int                             $fromColumns The column count of the layout.
	 *
	 * @return array{0: int, 1: int, 2: int, 3: int}
	 */
	private static function keyOf(array $node, array $headings, int $fromColumns): array {
		if (self::isCell(node: $node, fromColumns: $fromColumns) === true) {
			$owner = null;
			foreach ($headings as $heading) {
				$covers = $heading['y'] < $node['y'] && $node['x'] >= $heading['x'] && $node['x'] < ($heading['x'] + $heading['w']);
				if ($covers === true && ($owner === null || $heading['y'] > $owner['y'])) {
					$owner = $heading;
				}
			}

			if ($owner !== null) {
				return [(int) $owner['y'], (int) $owner['x'], (int) $node['y'], (int) $node['x']];
			}
		}

		return [(int) $node['y'], (int) $node['x'], -1, -1];
	}//end keyOf()

	/**
	 * Whether a node is one cell wide in the layout it comes from: an app tile.
	 *
	 * @param array<string, int|string> $node        The node.
	 * @param int                       $fromColumns The column count of that layout.
	 *
	 * @return bool
	 */
	private static function isCell(array $node, int $fromColumns): bool {
		return ((int) $node['w'] * 12) <= $fromColumns;
	}//end isCell()

	/**
	 * A node with every field set as the JS defaults do (x, y 0; w, h 1).
	 * A minimum width (`minW`, as GridStack's node carries it) is kept when set.
	 *
	 * @param array<string, mixed> $node The node.
	 *
	 * @return array{id: string, x: int, y: int, w: int, h: int, minW?: int}
	 */
	private static function normalise(array $node): array {
		$normal = [
			'id' => (string) ($node['id'] ?? ''),
			'x'  => (int) ($node['x'] ?? 0),
			'y'  => (int) ($node['y'] ?? 0),
			'w'  => (int) ($node['w'] ?? 1),
			'h'  => (int) ($node['h'] ?? 1),
		];
		if (isset($node['minW']) === true) {
			$normal['minW'] = (int) $node['minW'];
		}

		return $normal;
	}//end normalise()

	/**
	 * Math.round: half rounds up (towards +infinity), as the browser does.
	 *
	 * @param float $value The value.
	 *
	 * @return int
	 */
	private static function round(float $value): int {
		return (int) floor($value + 0.5);
	}//end round()
}//end class
