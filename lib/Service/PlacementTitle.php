<?php

/**
 * The title an acknowledged placement shows in reports and lists.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\LaunchPad\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dashboard-acknowledgements/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Db\WidgetPlacement;

/**
 * Picks the first non-blank title a placement carries, else its widget id.
 *
 * @spec openspec/specs/dashboard-acknowledgements/spec.md
 */
class PlacementTitle {

	/**
	 * The title of a placement: its custom title, a link tile's own title, its acknowledgement prompt, else its widget id.
	 *
	 * @param WidgetPlacement $placement The placement.
	 *
	 * @return string The trimmed title, or the widget id when every candidate is blank.
	 *
	 * @spec openspec/specs/dashboard-acknowledgements/spec.md
	 */
	public function titleOf(WidgetPlacement $placement): string {
		// REQ-TILE-PLACEMENT: a link tile made with the form keeps its title in content.
		$titles = [$placement->getCustomTitle(), $placement->linkTileField(field: 'title'), $placement->getAcknowledgementPrompt()];
		foreach ($titles as $candidate) {
			if (is_string($candidate) === true && trim($candidate) !== '') {
				return trim($candidate);
			}
		}

		return (string)$placement->getWidgetId();
	}//end titleOf()
}//end class
