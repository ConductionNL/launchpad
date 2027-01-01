<?php
/**
 * StartPageRow
 *
 * The row under a start page's title, before it grows: the page's
 * placements, the row and its height (REQ-DWB-008).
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
 * Which cells of the row under the title are taken, without storage.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) StartPageTopLayout reads a placement's grid.
 *
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 */
final class StartPageRow {

	/**
	 * The row.
	 *
	 * @param array<int, WidgetPlacement> $placements The page.
	 * @param int                         $row        The row under the title.
	 * @param int                         $height     The row's height before it grows.
	 *
	 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
	 */
	public function __construct(
		public readonly array $placements,
		public readonly int $row,
		public readonly int $height=StartPageTopLayout::OLD_HEIGHT,
	) {
	}//end __construct()

	/**
	 * Whether a widget other than those in `except` covers a cell of the row
	 * (what stands lower moves down with the rest).
	 *
	 * @param int                         $column The column.
	 * @param array<int, WidgetPlacement> $except The widgets that move into the row.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
	 */
	public function isTaken(int $column, array $except): bool {
		foreach ($this->placements as $placement) {
			if (in_array($placement, $except, true) === false && $this->covers(placement: $placement, column: $column) === true) {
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
	 *
	 * @return bool
	 */
	private function covers(WidgetPlacement $placement, int $column): bool {
		[$left, $top, $width, $height] = StartPageTopLayout::grid(placement: $placement);

		return $column >= $left && $column < $left + $width && $top < $this->row + $this->height && $this->row < $top + $height;
	}//end covers()
}//end class
