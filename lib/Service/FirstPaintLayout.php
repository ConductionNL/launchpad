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
		foreach ($nodes as $index => $node) {
			$nodes[$index]['x'] = min(self::round(value: ((float)$node['x'] * $ratio)), ($column - 1));
			$nodes[$index]['w'] = min(max(self::round(value: ((float)$node['w'] * $ratio)), 1), $column);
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
			'shares'  => (new FirstPaintRowShare())->sharedRows(from: $from, owners: $owners, column: $column, fromColumns: $fromColumns),
			'skyline' => array_fill(0, $column, 0),
			'flows'   => [],
			'placed'  => [],
			'column'  => $column,
			'ratio'   => ((float) $column / (float) $fromColumns),
		];
		foreach (array_keys($from) as $index) {
			self::placeOne(state: $state, index: $index);
			$state['placed'][] = $index;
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
		foreach ($from as $index => $node) {
			if ((int) $node['h'] === 1 && self::isCell(node: $node, fromColumns: $fromColumns) === false) {
				$headings[$index] = $node;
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
		foreach ($from as $index => $was) {
			$owners[$index] = null;
			if (self::isCell(node: $was, fromColumns: $fromColumns) === true) {
				$owners[$index] = self::ownerIndex(node: $was, headings: $headings);
			}
		}

		return $owners;
	}//end cellOwners()

	/**
	 * Place node $index: an app tile flows under its heading, any other widget
	 * keeps its scaled edges at the highest free spot.
	 *
	 * @param array<string, mixed> $state The layout so far (see flowScaled()).
	 * @param int                  $index     The node index.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	private static function placeOne(array &$state, int $index): void {
		if ($state['owners'][$index] !== null) {
			self::placeCell(state: $state, index: $index);
			return;
		}

		self::placeWidget(state: $state, index: $index);
	}//end placeOne()

	/**
	 * The flow of node $index's heading before the tile is placed: started under
	 * the heading, or wrapped to the next line when the tile stood on another
	 * row or the line is full.
	 *
	 * @param array<string, mixed> $state The layout so far (see flowScaled()).
	 * @param int                  $index     The node index of the app tile.
	 *
	 * @return array{x: int, y: int, rowHeight: int, row: int} The flow.
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	private static function flowBefore(array $state, int $index): array {
		$was   = $state['from'][$index];
		$owner = $state['owners'][$index];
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
	 * Place app tile $index one cell wide in its heading's flow.
	 *
	 * @param array<string, mixed> $state The layout so far (see flowScaled()).
	 * @param int                  $index     The node index of the app tile.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	private static function placeCell(array &$state, int $index): void {
		$was         = $state['from'][$index];
		$flow        = self::flowBefore(state: $state, index: $index);
		$flow['row'] = (int) $was['y'];
		$spotX           = min($flow['x'], ($state['column'] - 1));
		$spotY           = max($flow['y'], $state['skyline'][$spotX]);
		$state['nodes'][$index] = ['x' => $spotX, 'y' => $spotY, 'w' => 1] + $was;
		$flow['x']  += 1;
		$flow['rowHeight'] = max($flow['rowHeight'], ($spotY + (int) $was['h'] - $flow['y']));
		$state['flows'][$state['owners'][$index]] = $flow;
		$state['skyline'][$spotX] = max($state['skyline'][$spotX], ($spotY + (int) $was['h']));
	}//end placeCell()

	/**
	 * Node $index's scaled left and right edge, or its shared row's.
	 *
	 * @param array<string, mixed> $state The layout so far (see flowScaled()).
	 * @param int                  $index     The node index.
	 *
	 * @return array{0: int, 1: int} The left and right edge.
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	private static function scaledEdges(array $state, int $index): array {
		if (isset($state['shares'][$index]) === true) {
			$share = $state['shares'][$index];
			return [$share['x'], ($share['x'] + $share['w'])];
		}

		$was = $state['from'][$index];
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
		for ($spotX = 0; ($spotX + $want['width']) <= $state['column']; $spotX++) {
			$spotY        = max($want['floor'], max(array_slice($state['skyline'], $spotX, $want['width'])));
			$distance = abs($spotX - $want['x']);
			if ([$spotY, $distance] < [$best['y'], $best['distance']]) {
				$best = ['x' => $spotX, 'y' => $spotY, 'distance' => $distance];
			}
		}

		return $best;
	}//end bestSpot()

	/**
	 * Place widget $index with its scaled edges at the highest free spot nearest
	 * its own column, not above what stood over it.
	 *
	 * @param array<string, mixed> $state The layout so far (see flowScaled()).
	 * @param int                  $index     The node index.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	private static function placeWidget(array &$state, int $index): void {
		$was           = $state['from'][$index];
		[$left, $right] = self::scaledEdges(state: $state, index: $index);
		$width         = min(max(($right - $left), (int) ($was['minW'] ?? 1), 1), $state['column']);
		$floor         = self::floorOf(was: $was, from: $state['from'], nodes: $state['nodes'], placed: $state['placed']);
		$best          = self::bestSpot(state: $state, want: ['width' => $width, 'x' => min($left, ($state['column'] - $width)), 'floor' => $floor]);
		$state['nodes'][$index] = ['x' => $best['x'], 'y' => $best['y'], 'w' => $width] + $was;
		for ($c = $best['x']; $c < ($best['x'] + $width); $c++) {
			$state['skyline'][$c] = max($state['skyline'][$c], ($best['y'] + (int) $was['h']));
		}
	}//end placeWidget()

	/**
	 * Widths for a row of widgets side by side on a medium grid; see
	 * FirstPaintRowShare::shareRow().
	 *
	 * @param list<array{x: int, w: int, min?: int}> $row         The row, left to right, without gaps, with each minimum width.
	 * @param int                                    $column      The new column count.
	 * @param int                                    $fromColumns The column count the row comes from.
	 *
	 * @return list<array{x: int, w: int}>|null
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	public static function shareRow(array $row, int $column, int $fromColumns): ?array {
		return (new FirstPaintRowShare())->shareRow(row: $row, grid: ['column' => $column, 'fromColumns' => $fromColumns]);
	}//end shareRow()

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
				foreach ($left['key'] as $index => $value) {
					if ($value !== $right['key'][$index]) {
						return ($value <=> $right['key'][$index]);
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
		foreach ($nodes as $index => $node) {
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
				$nodes[$index] = ['x' => $col, 'y' => $row, 'w' => 1] + $node;
				$col      += 1;
				$rowHeight = max($rowHeight, (int) $node['h']);
				continue;
			}

			$nodes[$index] = ['x' => 0, 'y' => $row, 'w' => $column] + $node;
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
