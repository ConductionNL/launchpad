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
		$ratio    = ((float)$column / (float)$fromColumns);
		$from     = array_values($nodes);
		$nodes    = array_values($nodes);
		$headings = [];
		foreach ($from as $i => $node) {
			if ((int) $node['h'] === 1 && self::isCell(node: $node, fromColumns: $fromColumns) === false) {
				$headings[$i] = $node;
			}
		}

		$rowFit  = self::rowWidths(from: $from, column: $column, fromColumns: $fromColumns);
		$skyline = array_fill(0, $column, 0);
		$flows   = [];
		$placed  = [];
		foreach ($from as $i => $was) {
			$owner = null;
			if (self::isCell(node: $was, fromColumns: $fromColumns) === true) {
				$owner = self::ownerIndex(node: $was, headings: $headings);
			}

			if ($owner !== null) {
				$span = $nodes[$owner];
				if (isset($flows[$owner]) === false) {
					$flows[$owner] = ['x' => (int) $span['x'], 'y' => ((int) $span['y'] + (int) $span['h']), 'rowHeight' => 0, 'row' => (int) $was['y']];
				}

				$flow = $flows[$owner];
				if ($flow['x'] > (int) $span['x'] && ((int) $was['y'] !== $flow['row'] || ($flow['x'] + 1) > ((int) $span['x'] + (int) $span['w']))) {
					$flow['y']        += $flow['rowHeight'];
					$flow['x']         = (int) $span['x'];
					$flow['rowHeight'] = 0;
				}

				$flow['row'] = (int) $was['y'];
				$x           = min($flow['x'], ($column - 1));
				$y           = max($flow['y'], $skyline[$x]);
				$nodes[$i]   = ['x' => $x, 'y' => $y, 'w' => 1] + $was;
				$flow['x']  += 1;
				$flow['rowHeight'] = max($flow['rowHeight'], ($y + (int) $was['h'] - $flow['y']));
				$flows[$owner]     = $flow;
				$skyline[$x]       = max($skyline[$x], ($y + (int) $was['h']));
				$placed[]          = $i;
				continue;
			}

			[$left, $right] = self::scaledSpan(was: $was, fit: ($rowFit[$i] ?? null), ratio: $ratio, column: $column);
			$width = min(max(($right - $left), (int) ($was['minW'] ?? 1), 1), $column);
			$want  = min($left, ($column - $width));
			$floor = self::floorOf(was: $was, from: $from, nodes: $nodes, placed: $placed);
			$best  = null;
			for ($x = 0; ($x + $width) <= $column; $x++) {
				$y        = max($floor, max(array_slice($skyline, $x, $width)));
				$distance = abs($x - $want);
				if ($best === null || $y < $best['y'] || ($y === $best['y'] && $distance < $best['distance'])) {
					$best = ['x' => $x, 'y' => $y, 'distance' => $distance];
				}
			}

			$nodes[$i] = ['x' => $best['x'], 'y' => $best['y'], 'w' => $width] + $was;
			for ($c = $best['x']; $c < ($best['x'] + $width); $c++) {
				$skyline[$c] = max($skyline[$c], ($best['y'] + (int) $was['h']));
			}

			$placed[] = $i;
		}//end foreach

		return $nodes;
	}//end flowScaled()

	/**
	 * A widget's scaled left and right edge: its row's fit when it has one,
	 * else its own edges scaled.
	 *
	 * @param array<string, int|string> $was    The widget, in the wider layout.
	 * @param array{x: int, w: int}|null $fit    Its row's fit, from rowWidths().
	 * @param float                      $ratio  The new column count over the old.
	 * @param int                        $column The new column count.
	 *
	 * @return array{0: int, 1: int}
	 */
	private static function scaledSpan(array $was, ?array $fit, float $ratio, int $column): array {
		if ($fit !== null) {
			return [$fit['x'], ($fit['x'] + $fit['w'])];
		}

		return [
			min(self::round(value: ((float) $was['x'] * $ratio)), ($column - 1)),
			min(self::round(value: ((float) ((int) $was['x'] + (int) $was['w']) * $ratio)), $column),
		];
	}//end scaledSpan()

	/**
	 * The scaled column and width of the widgets of each row that sit side
	 * by side, when a widget's minimum width is more than its scaled width:
	 * the missing columns come from the neighbours that scaling gave the most
	 * over their exact share, so the row still fits on one line (#3436). Rows
	 * that need no such change, or whose minimums do not fit, are left out.
	 * Mirrors rowWidths() in src/utils/narrowGridLayout.js.
	 *
	 * @param list<array<string, int|string>> $from        The nodes in the wider layout.
	 * @param int                             $column      The new column count.
	 * @param int                             $fromColumns The column count the nodes come from.
	 *
	 * @return array<int, array{x: int, w: int}> By index into `$from`.
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	private static function rowWidths(array $from, int $column, int $fromColumns): array {
		$ratio = ((float) $column / (float) $fromColumns);
		$out   = [];
		foreach (self::sideBySideRows(from: $from, fromColumns: $fromColumns) as $row) {
			$out += self::fitRow(from: $from, row: $row, column: $column, ratio: $ratio);
		}

		return $out;
	}//end rowWidths()

	/**
	 * The rows of two or more widgets (not app tiles) that sit side by side
	 * without a gap, each as indexes into `$from`, left to right.
	 *
	 * @param list<array<string, int|string>> $from        The nodes in the wider layout.
	 * @param int                             $fromColumns The column count the nodes come from.
	 *
	 * @return list<list<int>>
	 */
	private static function sideBySideRows(array $from, int $fromColumns): array {
		$rows = [];
		foreach ($from as $i => $was) {
			if (self::isCell(node: $was, fromColumns: $fromColumns) === false) {
				$rows[(int) $was['y']][] = $i;
			}
		}

		$out = [];
		foreach ($rows as $row) {
			usort($row, static fn (int $a, int $b): int => (int) $from[$a]['x'] <=> (int) $from[$b]['x']);
			$edge = (int) $from[$row[0]]['x'];
			foreach ($row as $i) {
				if ((int) $from[$i]['x'] !== $edge) {
					continue 2;
				}

				$edge = ((int) $from[$i]['x'] + (int) $from[$i]['w']);
			}

			if (count($row) > 1) {
				$out[] = $row;
			}
		}

		return $out;
	}//end sideBySideRows()

	/**
	 * One side-by-side row's scaled column and width per widget, when a
	 * widget's minimum is more than its scaled width and the minimums fit;
	 * else none.
	 *
	 * @param list<array<string, int|string>> $from   The nodes in the wider layout.
	 * @param list<int>                       $row    The row, as sideBySideRows() gives it.
	 * @param int                             $column The new column count.
	 * @param float                           $ratio  The new column count over the old.
	 *
	 * @return array<int, array{x: int, w: int}> By index into `$from`.
	 */
	private static function fitRow(array $from, array $row, int $column, float $ratio): array {
		$left   = self::round(value: ((float) $from[$row[0]]['x'] * $ratio));
		$edge   = $left;
		$widths = [];
		$mins   = [];
		$exact  = [];
		foreach ($row as $k => $i) {
			$right      = min(self::round(value: ((float) ((int) $from[$i]['x'] + (int) $from[$i]['w']) * $ratio)), $column);
			$widths[$k] = ($right - $edge);
			$mins[$k]   = max((int) ($from[$i]['minW'] ?? 1), 1);
			$exact[$k]  = ((float) $from[$i]['w'] * $ratio);
			$edge       = $right;
		}

		$short = 0;
		foreach ($widths as $k => $width) {
			$short += max(($mins[$k] - $width), 0);
		}

		if ($short === 0 || array_sum($mins) > ($edge - $left)) {
			return [];
		}

		$widths = self::giveBack(widths: $widths, mins: $mins, exact: $exact, short: $short);
		$out    = [];
		$x      = $left;
		foreach ($row as $k => $i) {
			$out[$i] = ['x' => $x, 'w' => $widths[$k]];
			$x      += $widths[$k];
		}

		return $out;
	}//end fitRow()

	/**
	 * Raise every width to its minimum, then take the `$short` columns that
	 * costs, one at a time, from the widget furthest over its exact share
	 * (the leftmost on a tie) that is still above its own minimum.
	 *
	 * @param array<int, int>   $widths The scaled widths, left to right.
	 * @param array<int, int>   $mins   Each widget's minimum width.
	 * @param array<int, float> $exact  Each widget's exact scaled width.
	 * @param int               $short  The columns to take back.
	 *
	 * @return array<int, int>
	 */
	private static function giveBack(array $widths, array $mins, array $exact, int $short): array {
		foreach ($widths as $k => $width) {
			$widths[$k] = max($width, $mins[$k]);
		}

		for (; $short > 0; $short--) {
			$give = -1;
			$best = 0.0;
			foreach ($widths as $k => $width) {
				$over = ((float) $width - $exact[$k]);
				if ($width > $mins[$k] && ($give < 0 || $over > $best)) {
					$give = $k;
					$best = $over;
				}
			}

			$widths[$give]--;
		}

		return $widths;
	}//end giveBack()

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
	 *
	 * @param array<string, mixed> $node The node.
	 *
	 * @return array{id: string, x: int, y: int, w: int, h: int, minW: int}
	 */
	private static function normalise(array $node): array {
		return [
			'id'   => (string) ($node['id'] ?? ''),
			'x'    => (int) ($node['x'] ?? 0),
			'y'    => (int) ($node['y'] ?? 0),
			'w'    => (int) ($node['w'] ?? 1),
			'h'    => (int) ($node['h'] ?? 1),
			'minW' => (int) ($node['minW'] ?? 1),
		];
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
