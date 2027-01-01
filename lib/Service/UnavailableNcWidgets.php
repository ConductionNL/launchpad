<?php

/**
 * UnavailableNcWidgets
 *
 * A Nextcloud widget whose app is missing is left out of the first paint,
 * and its row closes up (#3439, REQ-WDG-074). Mirrors
 * src/utils/unavailableNcWidgets.js, which does the same on the page.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * @spec openspec/specs/widgets/spec.md#requirement-a-nextcloud-widget-whose-app-is-missing-is-left-out-outside-edit-mode-req-wdg-074
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

/**
 * Leaves out the Nextcloud widgets the reader's catalogue does not list.
 *
 * @spec openspec/specs/widgets/spec.md#requirement-a-nextcloud-widget-whose-app-is-missing-is-left-out-outside-edit-mode-req-wdg-074
 */
class UnavailableNcWidgets {

	/**
	 * The placements without the Nextcloud widgets the catalogue does not
	 * list; the widgets left in such a row widen to fill it, when the row's
	 * widgets sat side by side without a gap. An empty catalogue is unknown,
	 * so nothing is left out.
	 *
	 * @param list<array<string, mixed>> $placements The placements.
	 * @param list<array<string, mixed>> $catalogue  The widgets the page carries.
	 *
	 * @return list<array<string, mixed>> The placements to show.
	 *
	 * @spec openspec/specs/widgets/spec.md#requirement-a-nextcloud-widget-whose-app-is-missing-is-left-out-outside-edit-mode-req-wdg-074
	 */
	public static function without(array $placements, array $catalogue): array {
		$missing = self::missingIndexes(placements: $placements, ids: self::catalogueIds(catalogue: $catalogue));
		if ($missing === []) {
			return $placements;
		}

		$moved = [];
		$rows  = [];
		foreach (array_keys($missing) as $index) {
			$rows[self::rowOf(placement: $placements[$index])] = true;
		}

		foreach (array_keys($rows) as $row) {
			$moved += self::closeUp(placements: $placements, row: (string) $row, missing: $missing);
		}

		$shown = [];
		foreach ($placements as $index => $placement) {
			if (isset($missing[$index]) === false) {
				$shown[] = ($moved[$index] ?? []) + $placement;
			}
		}

		return $shown;
	}//end without()

	/**
	 * The catalogue's widget ids, as keys.
	 *
	 * @param list<array<string, mixed>> $catalogue The widgets the page carries.
	 *
	 * @return array<string, true>
	 */
	private static function catalogueIds(array $catalogue): array {
		$ids = [];
		foreach ($catalogue as $entry) {
			if (is_string($entry['id'] ?? null) === true) {
				$ids[$entry['id']] = true;
			}
		}

		return $ids;
	}//end catalogueIds()

	/**
	 * The indexes of the Nextcloud widgets the catalogue does not list; none
	 * while the catalogue is unknown (empty).
	 *
	 * @param list<array<string, mixed>> $placements The placements.
	 * @param array<string, true>        $ids        The catalogue's widget ids.
	 *
	 * @return array<int, true>
	 */
	private static function missingIndexes(array $placements, array $ids): array {
		$missing = [];
		if ($ids === []) {
			return $missing;
		}

		foreach ($placements as $index => $placement) {
			if (self::isMissing(placement: $placement, ids: $ids) === true) {
				$missing[$index] = true;
			}
		}

		return $missing;
	}//end missingIndexes()

	/**
	 * Whether a placement is a Nextcloud widget the catalogue does not list.
	 *
	 * @param array<string, mixed> $placement The placement.
	 * @param array<string, true>  $ids       The catalogue's widget ids.
	 *
	 * @return bool
	 */
	private static function isMissing(array $placement, array $ids): bool {
		$widgetId = ((array) ($placement['content'] ?? []))['widgetId'] ?? null;

		return ($placement['widgetId'] ?? '') === 'nc-widget'
			&& is_string($widgetId) === true
			&& $widgetId !== ''
			&& isset($ids[$widgetId]) === false;
	}//end isMissing()

	/**
	 * The row a placement sits in: its top and height.
	 *
	 * @param array<string, mixed> $placement The placement.
	 *
	 * @return string
	 */
	private static function rowOf(array $placement): string {
		return (int) ($placement['gridY'] ?? 0) . ':' . (int) ($placement['gridHeight'] ?? 1);
	}//end rowOf()

	/**
	 * The new column and width of each widget left in a row, by index; none
	 * when the row's widgets did not sit side by side or none is left.
	 *
	 * @param list<array<string, mixed>> $placements The placements.
	 * @param string                     $row        The row, as rowOf gives it.
	 * @param array<int, true>           $missing    The indexes left out.
	 *
	 * @return array<int, array{gridX: int, gridWidth: int}>
	 */
	private static function closeUp(array $placements, string $row, array $missing): array {
		$band = self::bandOf(placements: $placements, row: $row);
		$run  = self::contiguousRun(band: $band);
		if ($run === null) {
			return [];
		}

		[$start, $span] = $run;

		$rest = array_diff_key($band, $missing);
		if ($rest === []) {
			return [];
		}

		$widths = self::shareOut(widths: array_map(static fn (array $cell): int => $cell[1], $rest), span: $span);
		$moved  = [];
		$column = $start;
		foreach (array_keys($rest) as $index) {
			$moved[$index] = ['gridX' => $column, 'gridWidth' => $widths[$index]];
			$column += $widths[$index];
		}

		return $moved;
	}//end closeUp()

	/**
	 * The placements of one row as [column, width] by placement index, in column order.
	 *
	 * @param array<int, array<string, mixed>> $placements The placements.
	 * @param string                           $row        The row key.
	 *
	 * @return array<int, array{0: int, 1: int}> The cells.
	 */
	private static function bandOf(array $placements, string $row): array {
		$band = [];
		foreach ($placements as $index => $placement) {
			if (self::rowOf(placement: $placement) === $row) {
				$band[$index] = [(int) ($placement['gridX'] ?? 0), (int) ($placement['gridWidth'] ?? 1)];
			}
		}

		asort($band);

		return $band;
	}//end bandOf()

	/**
	 * Where a band starts and how wide it is, or null when its cells leave a gap.
	 *
	 * @param array<int, array{0: int, 1: int}> $band The cells in column order.
	 *
	 * @return array{0: int, 1: int}|null The start column and total span.
	 */
	private static function contiguousRun(array $band): ?array {
		$span  = 0;
		$edge  = null;
		$start = 0;
		foreach ($band as [$column, $width]) {
			if ($edge === null) {
				$start = $column;
			} else if ($column !== $edge) {
				return null;
			}

			$edge  = ($column + $width);
			$span += $width;
		}

		return [$start, $span];
	}//end contiguousRun()

	/**
	 * Widths that keep their proportions and add up to `$span`: each scaled
	 * width rounded down, the rest handed out to the largest remainders,
	 * left first.
	 *
	 * @param array<int, int> $widths The widths, by index, left to right.
	 * @param int             $span   The total they should take.
	 *
	 * @return array<int, int>
	 */
	private static function shareOut(array $widths, int $span): array {
		$total = (float) array_sum($widths);
		$out   = [];
		$parts = [];
		$order = 0;
		foreach ($widths as $index => $width) {
			$exact         = ((float) ($width * $span) / $total);
			$out[$index]   = (int) floor($exact);
			$parts[$index] = [($exact - floor($exact)), $order];
			$order++;
		}

		uasort($parts, static fn (array $a, array $b): int => [$b[0], $a[1]] <=> [$a[0], $b[1]]);
		$left = ($span - array_sum($out));
		foreach (array_keys($parts) as $index) {
			if ($left <= 0) {
				break;
			}

			$out[$index]++;
			$left--;
		}

		return $out;
	}//end shareOut()
}//end class
