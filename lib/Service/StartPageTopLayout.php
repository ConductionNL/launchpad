<?php
/**
 * StartPageTopLayout
 *
 * Where the placements of a start page's first row stand: the grid
 * questions ArrangeStartPageTop asks before it moves anything (REQ-DWB-008).
 *
 * @category Service
 * @package  OCA\LaunchPad\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Db\WidgetPlacement;

/**
 * Grid geometry of a start page's first row, without storage.
 *
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 */
final class StartPageTopLayout {

	/**
	 * The brand tiles in the order the row shows them.
	 */
	public const BRAND_ORDER = ['Conduction', 'Sendent', 'Nextcloud'];

	/**
	 * The banner's and the weather's seeded height before the row grew.
	 */
	public const OLD_HEIGHT = 2;

	/**
	 * The banner's width before the brand tiles grew to two columns: the
	 * tiles stood beside it one column each.
	 */
	public const LEGACY_BANNER_WIDTH = 7;

	/**
	 * Where the weather stands on the row.
	 */
	public const WEATHER_COLUMN = 10;

	/**
	 * The first column of the "Working together" half under "My apps".
	 */
	public const RIGHT_HALF = 6;

	/**
	 * A placement's grid as [x, y, w, h].
	 *
	 * @param WidgetPlacement $placement The placement.
	 *
	 * @return array{0: int, 1: int, 2: int, 3: int}
	 *
	 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
	 */
	public static function grid(WidgetPlacement $placement): array {
		return [
			(int) $placement->getGridX(),
			(int) $placement->getGridY(),
			(int) $placement->getGridWidth(),
			(int) $placement->getGridHeight(),
		];
	}//end grid()

	/**
	 * The row under a title widget at the top left, or null when the title
	 * stands elsewhere (someone moved it: the page is theirs).
	 *
	 * @param array<int, WidgetPlacement> $placements The page.
	 *
	 * @return int|null
	 *
	 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
	 */
	public static function titleBottom(array $placements): ?int {
		foreach ($placements as $placement) {
			if ($placement->getWidgetId() !== TitlePlacementService::WIDGET_ID) {
				continue;
			}

			[$column, $top, , $height] = self::grid(placement: $placement);
			if ($column !== 0 || $top !== 0) {
				return null;
			}

			return $height;
		}

		return null;
	}//end titleBottom()

	/**
	 * The row of the "My apps" heading (the left section heading lowest on
	 * the page), or null when there is none.
	 *
	 * @param array<int, WidgetPlacement> $placements The page.
	 *
	 * @return int|null
	 *
	 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
	 */
	public static function myAppsRow(array $placements): ?int {
		$row = null;
		foreach ($placements as $placement) {
			if ($placement->getWidgetId() === 'section-heading' && (int) $placement->getGridX() === 0) {
				$row = max($row ?? 0, (int) $placement->getGridY());
			}
		}

		return $row;
	}//end myAppsRow()

	/**
	 * The place of a brand tile in BRAND_ORDER, or null for any other widget.
	 *
	 * @param WidgetPlacement $placement The placement.
	 *
	 * @return int|null
	 *
	 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
	 */
	public static function brandOrder(WidgetPlacement $placement): ?int {
		if ($placement->getWidgetId() !== 'tile') {
			return null;
		}

		$order = array_search($placement->getTileTitle(), self::BRAND_ORDER, true);
		if ($order === false) {
			return null;
		}

		return $order;
	}//end brandOrder()

	/**
	 * Whether a brand tile is still where a seed or a repair step put it:
	 * one column wide beside the seven-column banner on its row, or under
	 * "Working together".
	 *
	 * @param WidgetPlacement $placement The tile.
	 * @param int             $row       The row under the title.
	 * @param int|null        $appsRow   The row of the "My apps" heading.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
	 */
	public static function isSeededBrandPlace(WidgetPlacement $placement, int $row, ?int $appsRow): bool {
		[$column, $top, $width] = self::grid(placement: $placement);
		if ($top === $row && $width === 1 && $column >= self::LEGACY_BANNER_WIDTH && $column < self::WEATHER_COLUMN) {
			return true;
		}

		return $appsRow !== null && $top >= $appsRow && $column >= self::RIGHT_HALF;
	}//end isSeededBrandPlace()

	/**
	 * Whether a widget other than those in `except` covers a cell of the row
	 * (what stands lower moves down with the rest).
	 *
	 * @param array<int, WidgetPlacement> $placements The page.
	 * @param int                         $column     The column.
	 * @param int                         $row        The row under the title.
	 * @param array<int, WidgetPlacement> $except     The widgets that move into the row.
	 * @param int                         $height     The row's height before it grows.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
	 */
	public static function isTaken(array $placements, int $column, int $row, array $except, int $height=self::OLD_HEIGHT): bool {
		foreach ($placements as $placement) {
			if (in_array($placement, $except, true) === false
				&& self::covers(placement: $placement, column: $column, row: $row, rows: $height) === true
			) {
				return true;
			}
		}

		return false;
	}//end isTaken()

	/**
	 * Whether a placement covers a column of the row before it grows.
	 *
	 * @param WidgetPlacement $placement The placement.
	 * @param int             $column    The column.
	 * @param int             $row       The row under the title.
	 * @param int             $rows      The row's height before it grows.
	 *
	 * @return bool
	 */
	private static function covers(WidgetPlacement $placement, int $column, int $row, int $rows): bool {
		[$left, $top, $width, $height] = self::grid(placement: $placement);

		return $column >= $left && $column < $left + $width && $top < $row + $rows && $row < $top + $height;
	}//end covers()
}//end class
