<?php

/**
 * FirstPaintReadingOrder
 *
 * The narrow-grid half of FirstPaintLayout: nodes in reading order (the title
 * widget first, a tile under the nearest heading above it) and the one-cell
 * flow that places them. The twin of the reading-order half of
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
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

/**
 * Reading order and flow of the first-paint frames on a narrow grid.
 *
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
 */
class FirstPaintReadingOrder {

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
	public function readingOrder(array $nodes, int $fromColumns, string $firstId=''): array {
		$headings = array_values(
			array_filter(
				$nodes,
				fn (array $node): bool => $node['h'] === 1 && $this->isCell(node: $node, fromColumns: $fromColumns) === false
			)
		);
		$keyed    = [];
		foreach ($nodes as $index => $node) {
			$key = [-1, -1, -1, -1];
			if ($firstId === '' || (string) $node['id'] !== $firstId) {
				$key = $this->keyOf(node: $node, headings: $headings, fromColumns: $fromColumns);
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
	public function flowNarrow(array $nodes, int $column, int $fromColumns): array {
		$col       = 0;
		$row       = 0;
		$rowHeight = 0;
		foreach ($nodes as $index => $node) {
			$cell = $this->isCell(node: $node, fromColumns: $fromColumns);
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
	private function keyOf(array $node, array $headings, int $fromColumns): array {
		if ($this->isCell(node: $node, fromColumns: $fromColumns) === true) {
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
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
	 */
	public function isCell(array $node, int $fromColumns): bool {
		return ((int) $node['w'] * 12) <= $fromColumns;
	}//end isCell()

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
	private function headingNodes(array $from, int $fromColumns): array {
		$headings = [];
		foreach ($from as $index => $node) {
			if ((int) $node['h'] === 1 && $this->isCell(node: $node, fromColumns: $fromColumns) === false) {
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
	public function cellOwners(array $from, int $fromColumns): array {
		$headings = $this->headingNodes(from: $from, fromColumns: $fromColumns);
		$owners   = [];
		foreach ($from as $index => $was) {
			$owners[$index] = null;
			if ($this->isCell(node: $was, fromColumns: $fromColumns) === true) {
				$owners[$index] = $this->ownerIndex(node: $was, headings: $headings);
			}
		}

		return $owners;
	}//end cellOwners()

	/**
	 * The index of the heading a tile belongs to: the nearest heading above
	 * it whose columns it falls in, null for none.
	 *
	 * @param array<string, int|string>            $node     The tile, in the wider layout.
	 * @param array<int, array<string, int|string>> $headings The headings by index, in the wider layout.
	 *
	 * @return int|null
	 */
	private function ownerIndex(array $node, array $headings): ?int {
		$owner = null;
		foreach ($headings as $index => $heading) {
			$covers = $heading['y'] < $node['y'] && $node['x'] >= $heading['x'] && $node['x'] < ($heading['x'] + $heading['w']);
			if ($covers === true && ($owner === null || $heading['y'] > $headings[$owner]['y'])) {
				$owner = $index;
			}
		}

		return $owner;
	}//end ownerIndex()
}//end class
