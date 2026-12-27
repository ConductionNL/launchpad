<?php

/**
 * SeedTileCountSource
 *
 * Turns the count source a seed tile declares (a dashboard widget, or a
 * register and schema with an optional filter) into the shape a launcher
 * tile stores. Split from DemoSeedWidgets.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

/**
 * The stored count source of a seeded launcher tile, or none.
 *
 * @spec openspec/specs/demo-data-showcases/spec.md
 */
class SeedTileCountSource {
	/**
	 * A catalogue count source in the shape a launcher tile reads: a
	 * register source with its register, schema and filter, or the items of
	 * a Nextcloud dashboard widget.
	 *
	 * @param mixed $source The catalogue's count source.
	 *
	 * @return array<string, mixed>|null The tile's count source, null for none.
	 *
 * @spec openspec/changes/archive/2026-11-25-icon-only-app-tiles/specs/tiles/spec.md#requirement-an-app-tile-shows-a-live-count-req-ict-002
	 */
	public function normalise(mixed $source): ?array {
		if (is_array($source) === false) {
			return null;
		}

		if (is_string($source['dashboardWidget'] ?? null) === true && $source['dashboardWidget'] !== '') {
			return ['type' => 'nc-widget', 'widgetId' => $source['dashboardWidget']];
		}

		if (is_string($source['register'] ?? null) === true && is_string($source['schema'] ?? null) === true) {
			$filter = [];
			if (is_array($source['filter'] ?? null) === true) {
				$filter = $source['filter'];
			}

			return ['type' => 'register', 'register' => $source['register'], 'schema' => $source['schema'], 'filter' => $filter];
		}

		return null;
	}//end normalise()

}//end class
