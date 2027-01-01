<?php

/**
 * LaunchPad LiveTileListMapper.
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

use Closure;

/**
 * Validates a tile's display, mapping and limit, and maps a source node onto them.
 *
 * @spec openspec/changes/archive/2026-11-19-integrations-live-tile-lists/specs/live-data-tile-widget/spec.md#requirement-a-live-tile-can-show-a-list-a-table-or-key-value-pairs-req-ltc-001
 */
class LiveTileListMapper {

	/**
	 * Evaluates a `$.path` expression on one item, for the map() call in progress.
	 *
	 * @var Closure(mixed, string): mixed
	 */
	private Closure $extract;

	/**
	 * Judges the mapping and the limit.
	 *
	 * @var LiveTileMappingRules
	 */
	private readonly LiveTileMappingRules $rules;

	/**
	 * The displays a tile can have; `value` is the single value of old tiles.
	 *
	 * @var array<int,string>
	 */
	public const DISPLAYS = ['value', 'list', 'table', 'keyvalue'];

	/**
	 * What a mapped field is for.
	 *
	 * @var array<int,string>
	 */
	public const ROLES = ['title', 'link', 'date', 'field'];

	/**
	 * The most fields a tile maps.
	 *
	 * @var integer
	 */
	public const MAX_FIELDS = 6;

	/**
	 * The rows a list or table shows when the tile names no limit.
	 *
	 * @var integer
	 */
	public const DEFAULT_LIMIT = 10;

	/**
	 * The most rows a list or table shows.
	 *
	 * @var integer
	 */
	public const MAX_LIMIT = 50;

	/**
	 * @param LiveTileMappingRules|null $rules The mapping rules; the standard ones when none is given.
	 */
	public function __construct(?LiveTileMappingRules $rules=null) {
		$this->rules = ($rules ?? new LiveTileMappingRules());
	}//end __construct()

	/**
	 * The display a config asks for; a config without one shows a single value.
	 *
	 * @param array<string,mixed> $config The tile config.
	 *
	 * @return string One of DISPLAYS.
	 *
	 * @spec openspec/changes/archive/2026-11-19-integrations-live-tile-lists/specs/live-data-tile-widget/spec.md#requirement-a-live-tile-can-show-a-list-a-table-or-key-value-pairs-req-ltc-001
	 */
	public function displayOf(array $config): string {
		$display = ($config['display'] ?? 'value');
		if (is_string($display) === true && in_array($display, self::DISPLAYS, true) === true) {
			return $display;
		}

		return 'value';

	}//end displayOf()

	/**
	 * The errors in a config's display, mapping and limit. An old config has none.
	 *
	 * @param array<string,mixed> $config The tile config.
	 *
	 * @return array<int,string> Error codes.
	 *
	 * @spec openspec/changes/archive/2026-11-19-integrations-live-tile-lists/specs/live-data-tile-widget/spec.md#requirement-a-live-tile-can-show-a-list-a-table-or-key-value-pairs-req-ltc-001
	 */
	public function configErrors(array $config): array {
		if ($this->hasInvalidDisplay(config: $config) === true) {
			return ['invalid_display'];
		}

		$errors = array_values(array_filter([$this->limitError(config: $config)]));
		if ($this->displayOf(config: $config) === 'value') {
			return $errors;
		}

		return [...$errors, ...array_filter([$this->rules->mappingError(mapping: ($config['mapping'] ?? []))])];

	}//end configErrors()

	/**
	 * Whether the config names a display the tile does not know.
	 *
	 * @param array<string,mixed> $config The tile config.
	 *
	 * @return bool
	 */
	private function hasInvalidDisplay(array $config): bool {
		return array_key_exists('display', $config) === true && $this->displayOf(config: $config) !== $config['display'];
	}//end hasInvalidDisplay()

	/**
	 * The limit's error code, or null when the limit is absent or valid.
	 *
	 * @param array<string,mixed> $config The tile config.
	 *
	 * @return string|null
	 */
	private function limitError(array $config): ?string {
		if (array_key_exists('limit', $config) === true && $this->rules->isValidLimit(limit: $config['limit']) === false) {
			return 'invalid_limit';
		}

		return null;
	}//end limitError()

	/**
	 * Map a source node onto the tile's display.
	 *
	 * @param mixed               $node    What the tile's expression selected.
	 * @param array<string,mixed> $config  The tile config, already valid.
	 * @param callable            $extract Evaluates a `$.path` expression on one item: fn (mixed $item, string $expr): mixed.
	 *
	 * @return array<string,mixed>|null `{items: [[{label, role, value}]]}` for a list or table,
	 *                                  `{pairs: [{label, role, value}]}` for key-value, or null when the node does not fit.
	 *
	 * @spec openspec/changes/archive/2026-11-19-integrations-live-tile-lists/specs/live-data-tile-widget/spec.md#requirement-mapping-happens-on-the-server-and-drops-unmapped-data-req-ltc-002
	 */
	public function map(mixed $node, array $config, callable $extract): ?array {
		if (is_array($node) === false) {
			return null;
		}

		$this->extract = $extract(...);
		$mapping       = array_values((array)($config['mapping'] ?? []));
		if ($this->displayOf(config: $config) === 'keyvalue') {
			return $this->pairsOf(node: $node, mapping: $mapping);
		}

		return $this->itemsOf(node: $node, config: ['mapping' => $mapping] + $config);

	}//end map()

	/**
	 * A key-value display: one object's mapped fields; null for a list.
	 *
	 * @param array<mixed>                   $node    What the tile's expression selected.
	 * @param array<int,array<string,mixed>> $mapping The mapping.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-11-19-integrations-live-tile-lists/specs/live-data-tile-widget/spec.md#requirement-mapping-happens-on-the-server-and-drops-unmapped-data-req-ltc-002
	 */
	private function pairsOf(array $node, array $mapping): ?array {
		if (array_is_list($node) === true && $node !== []) {
			return null;
		}

		return ['pairs' => $this->mapItem(item: $node, mapping: $mapping)];

	}//end pairsOf()

	/**
	 * A list or table display: the first rows of a list, each mapped; null for an object.
	 *
	 * @param array<mixed>        $node   What the tile's expression selected.
	 * @param array<string,mixed> $config The tile config, its mapping as a list.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-11-19-integrations-live-tile-lists/specs/live-data-tile-widget/spec.md#requirement-mapping-happens-on-the-server-and-drops-unmapped-data-req-ltc-002
	 */
	private function itemsOf(array $node, array $config): ?array {
		if (array_is_list($node) === false) {
			return null;
		}

		$items = [];
		foreach (array_slice($node, 0, $this->limitOf(config: $config)) as $item) {
			$items[] = $this->mapItem(item: $item, mapping: $config['mapping']);
		}

		return ['items' => $items];

	}//end itemsOf()

	/**
	 * The rows a list or table shows.
	 *
	 * @param array<string,mixed> $config The tile config.
	 *
	 * @return integer
	 */
	private function limitOf(array $config): int {
		if ($this->rules->isValidLimit(limit: ($config['limit'] ?? null)) === false) {
			return self::DEFAULT_LIMIT;
		}

		return (int)$config['limit'];

	}//end limitOf()

	/**
	 * One item's mapped fields, in mapping order.
	 *
	 * @param mixed                          $item    One item of the source.
	 * @param array<int,array<string,mixed>> $mapping The mapping.
	 *
	 * @return array<int,array{label: string, role: string, value: string|int|float|bool|null}>
	 */
	private function mapItem(mixed $item, array $mapping): array {
		$fields = [];
		foreach ($mapping as $field) {
			$expression = $this->rules->expressionOf(path: ($field['path'] ?? null));
			$value = null;
			if ($expression !== null) {
				$value = $this->scalar(value: ($this->extract)($item, $expression));
			}

			if (($field['role'] ?? '') === 'link' && $this->isHttps(value: $value) === false) {
				$value = null;
			}

			$fields[] = ['label' => (string)($field['label'] ?? ''), 'role' => (string)($field['role'] ?? 'field'), 'value' => $value];
		}

		return $fields;

	}//end mapItem()

	/**
	 * A value a tile can show: a scalar, or null for anything nested.
	 *
	 * @param mixed $value The extracted value.
	 *
	 * @return string|integer|float|boolean|null
	 */
	private function scalar(mixed $value): string|int|float|bool|null {
		if (is_scalar($value) === true) {
			return $value;
		}

		return null;

	}//end scalar()

	/**
	 * Whether a value is an https address.
	 *
	 * @param mixed $value The mapped link.
	 *
	 * @return boolean
	 */
	private function isHttps(mixed $value): bool {
		return is_string($value) === true
			&& strtolower((string)parse_url($value, PHP_URL_SCHEME)) === 'https'
			&& (string)parse_url($value, PHP_URL_HOST) !== '';

	}//end isHttps()
}//end class
