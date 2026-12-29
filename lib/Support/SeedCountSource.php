<?php

/**
 * SeedCountSource: a catalogue count source in the shape a launcher tile reads.
 *
 * @category  Support
 * @package   OCA\LaunchPad\Support
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Support;

/**
 * Turns the count source a seed catalogue declares into the one a tile stores.
 *
 * @spec openspec/changes/archive/2026-11-25-icon-only-app-tiles/specs/tiles/spec.md#requirement-an-app-tile-shows-a-live-count-req-ict-002
 */
final class SeedCountSource {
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
	public function resolve(mixed $source): ?array {
		if (is_array($source) === false) {
			return null;
		}

		return ($this->widgetSource(source: $source) ?? $this->registerSource(source: $source));
	}//end resolve()

	/**
	 * The count source of a Nextcloud dashboard widget, when the catalogue names one.
	 *
	 * @param array<string, mixed> $source The catalogue's count source.
	 *
	 * @return array<string, mixed>|null The tile's count source, null for none.
	 */
	private function widgetSource(array $source): ?array {
		if (is_string($source['dashboardWidget'] ?? null) === true && $source['dashboardWidget'] !== '') {
			return ['type' => 'nc-widget', 'widgetId' => $source['dashboardWidget']];
		}

		return null;
	}//end widgetSource()

	/**
	 * The count source of a register and schema, with its filter when it has one.
	 *
	 * @param array<string, mixed> $source The catalogue's count source.
	 *
	 * @return array<string, mixed>|null The tile's count source, null for none.
	 */
	private function registerSource(array $source): ?array {
		if (is_string($source['register'] ?? null) === false || is_string($source['schema'] ?? null) === false) {
			return null;
		}

		$filter = [];
		if (is_array($source['filter'] ?? null) === true) {
			$filter = $source['filter'];
		}

		return ['type' => 'register', 'register' => $source['register'], 'schema' => $source['schema'], 'filter' => $filter];
	}//end registerSource()
}//end class
