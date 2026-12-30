<?php

/**
 * LaunchPad LiveTileMappingRules.
 *
 * Turns what a live tile's source returned into a list, a table or key-value
 * pairs. The author maps up to six fields (a label, a path and a role:
 * title, link, date or field); only those fields leave the server, and a
 * list or table is cut to the tile's limit. A link that is not an https
 * address is dropped. A tile without a display keeps its single value.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-19-integrations-live-tile-lists/specs/live-data-tile-widget/spec.md#requirement-mapping-happens-on-the-server-and-drops-unmapped-data-req-ltc-002
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

/**
 * Judges a live tile's mapping and limit, and turns a mapped path into an expression.
 *
 * @spec openspec/changes/archive/2026-11-19-integrations-live-tile-lists/specs/live-data-tile-widget/spec.md#requirement-a-live-tile-can-show-a-list-a-table-or-key-value-pairs-req-ltc-001
 */
final class LiveTileMappingRules {

	/**
	 * The mapping's error code for a list, table or key-value display, or null
	 * when it is valid.
	 *
	 * @param mixed $mapping The configured mapping.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/archive/2026-11-19-integrations-live-tile-lists/specs/live-data-tile-widget/spec.md#requirement-a-live-tile-can-show-a-list-a-table-or-key-value-pairs-req-ltc-001
	 */
	public function mappingError(mixed $mapping): ?string {
		if (is_array($mapping) === false || $mapping === []) {
			return 'mapping_required';
		}

		if ($this->fitsMapping(mapping: $mapping) === false) {
			return 'invalid_mapping';
		}

		return null;
	}//end mappingError()

	/**
	 * Whether a limit is a whole number from 1 to MAX_LIMIT.
	 *
	 * @param mixed $limit The limit.
	 *
	 * @return boolean
	 *
	 * @spec openspec/changes/archive/2026-11-19-integrations-live-tile-lists/specs/live-data-tile-widget/spec.md#requirement-a-live-tile-can-show-a-list-a-table-or-key-value-pairs-req-ltc-001
	 */
	public function isValidLimit(mixed $limit): bool {
		if (is_int($limit) === false && (is_string($limit) === false || ctype_digit($limit) === false)) {
			return false;
		}

		return (int)$limit >= 1 && (int)$limit <= LiveTileListMapper::MAX_LIMIT;

	}//end isValidLimit()

	/**
	 * A mapping path as a `$.` expression: `name`, `.name`, `$.name` and `$name` all read `name`.
	 *
	 * @param mixed $path The mapped path.
	 *
	 * @return string|null The expression, or null when the path is not a usable string.
	 *
	 * @spec openspec/changes/archive/2026-11-19-integrations-live-tile-lists/specs/live-data-tile-widget/spec.md#requirement-a-live-tile-can-show-a-list-a-table-or-key-value-pairs-req-ltc-001
	 */
	public function expressionOf(mixed $path): ?string {
		if (is_string($path) === false) {
			return null;
		}

		$path = ltrim(trim($path), '$');
		if ($path === '' || preg_match('/^(?:\.?[A-Za-z0-9_]+|\[\d+\])(?:\.[A-Za-z0-9_]+|\[\d+\])*$/', $path) !== 1) {
			return null;
		}

		if ($path[0] !== '.' && $path[0] !== '[') {
			$path = '.'.$path;
		}

		return '$'.$path;

	}//end expressionOf()

	/**
	 * Whether a filled mapping stays within the field cap and every field is valid.
	 *
	 * @param array<mixed> $mapping The configured mapping, not empty.
	 *
	 * @return bool
	 */
	private function fitsMapping(array $mapping): bool {
		return count($mapping) <= LiveTileListMapper::MAX_FIELDS && $this->allFieldsValid(mapping: $mapping);
	}//end fitsMapping()

	/**
	 * Whether every mapped field has a string label, a path and a known role.
	 *
	 * @param array<mixed> $mapping The mapping.
	 *
	 * @return boolean
	 */
	private function allFieldsValid(array $mapping): bool {
		foreach ($mapping as $field) {
			if (is_array($field) === false
				|| is_string($field['label'] ?? null) === false
				|| $this->expressionOf(path: ($field['path'] ?? null)) === null
				|| in_array(($field['role'] ?? null), LiveTileListMapper::ROLES, true) === false
			) {
				return false;
			}
		}

		return true;

	}//end allFieldsValid()
}//end class
