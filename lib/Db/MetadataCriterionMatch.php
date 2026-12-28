<?php

/**
 * MetadataCriterionMatch
 *
 * Decides whether a dashboard's stored metadata value satisfies one
 * `?metadata.<key>=…` filter criterion (REQ-MDFL filter resolution).
 *
 * @category  Database
 * @package   OCA\LaunchPad\Db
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

namespace OCA\LaunchPad\Db;

/**
 * One metadata filter criterion against one stored value.
 *
 * Split out of MetadataService so that class stays within phpmd's method count;
 * reached through MetadataField::matches().
 *
 * @spec openspec/specs/dashboard-metadata-fields/spec.md
 */
class MetadataCriterionMatch {

	/**
	 * Whether a stored value satisfies one filter criterion: a range for a
	 * number or a date, membership for a multi-select, else equality.
	 *
	 * @param MetadataField        $field     The field definition.
	 * @param array<string, mixed> $candidate The persisted value string (`stored`) and the raw filter value (`criterion`).
	 *
	 * @psalm-param array{stored: string, criterion: mixed} $candidate
	 *
	 * @return bool True when the value satisfies the criterion.
	 *
	 * @spec openspec/specs/dashboard-metadata-fields/spec.md
	 */
	public function matches(MetadataField $field, array $candidate): bool {
		$stored = $candidate['stored'];
		$criterion = $candidate['criterion'];

		return match ($field->getType()) {
			MetadataField::TYPE_NUMBER => self::matchesNumberRange(stored: $stored, criterion: $criterion),
			MetadataField::TYPE_DATE => self::matchesDateRange(stored: $stored, criterion: $criterion),
			MetadataField::TYPE_MULTI_SELECT => self::matchesMultiSelect(stored: $stored, criterion: $criterion),
			default => self::matchesExact(stored: $stored, criterion: $criterion),
		};
	}//end matches()

	/**
	 * Exact-string match for text / select / boolean.
	 *
	 * @param string $stored The persisted value.
	 * @param mixed $criterion The filter value.
	 *
	 * @return bool True on equality.
	 */
	private static function matchesExact(string $stored, mixed $criterion): bool {
		if (is_array($criterion) === true) {
			return false;
		}

		return ($stored === (string)$criterion);
	}//end matchesExact()

	/**
	 * Numeric range filter — supports `min` / `max` (inclusive) or
	 * scalar exact-match.
	 *
	 * @param string $stored The persisted decimal string.
	 * @param mixed $criterion The filter value.
	 *
	 * @return bool True on match.
	 */
	private static function matchesNumberRange(string $stored, mixed $criterion): bool {
		if (is_numeric(value: $stored) === false) {
			return false;
		}

		$value = (float)$stored;

		if (is_array($criterion) === true) {
			return self::withinNumberRange(value: $value, range: $criterion);
		}

		if (is_numeric(value: $criterion) === false) {
			return false;
		}

		return ($value === (float)$criterion);
	}//end matchesNumberRange()

	/**
	 * Whether a number lies inside an inclusive `min` / `max` range;
	 * a missing bound does not limit.
	 *
	 * @param float                $value The stored number.
	 * @param array<string, mixed> $range The `min` / `max` criterion.
	 *
	 * @return bool True when inside the range.
	 */
	private static function withinNumberRange(float $value, array $range): bool {
		if (array_key_exists(key: 'min', array: $range) === true
			&& $value < (float)$range['min']
		) {
			return false;
		}

		if (array_key_exists(key: 'max', array: $range) === true
			&& $value > (float)$range['max']
		) {
			return false;
		}

		return true;
	}//end withinNumberRange()

	/**
	 * Date range filter — supports `after` / `before` (inclusive) or
	 * exact-match.
	 *
	 * @param string $stored The persisted ISO-8601 date.
	 * @param mixed $criterion The filter value.
	 *
	 * @return bool True on match.
	 */
	private static function matchesDateRange(string $stored, mixed $criterion): bool {
		if (is_array($criterion) === true) {
			return self::withinDateRange(stored: $stored, range: $criterion);
		}

		return ($stored === (string)$criterion);
	}//end matchesDateRange()

	/**
	 * Whether an ISO-8601 date lies inside an inclusive `after` / `before`
	 * range; a missing bound does not limit.
	 *
	 * @param string               $stored The persisted ISO-8601 date.
	 * @param array<string, mixed> $range  The `after` / `before` criterion.
	 *
	 * @return bool True when inside the range.
	 */
	private static function withinDateRange(string $stored, array $range): bool {
		return self::isOnOrAfter(stored: $stored, range: $range) === true
			&& self::isOnOrBefore(stored: $stored, range: $range) === true;
	}//end withinDateRange()

	/**
	 * Whether an ISO-8601 date is not before the range's `after` bound.
	 *
	 * @param string               $stored The persisted ISO-8601 date.
	 * @param array<string, mixed> $range  The `after` / `before` criterion.
	 *
	 * @return bool True when there is no bound or the date is on or after it.
	 */
	private static function isOnOrAfter(string $stored, array $range): bool {
		if (array_key_exists(key: 'after', array: $range) === false) {
			return true;
		}

		return strcmp(string1: $stored, string2: (string)$range['after']) >= 0;
	}//end isOnOrAfter()

	/**
	 * Whether an ISO-8601 date is not after the range's `before` bound.
	 *
	 * @param string               $stored The persisted ISO-8601 date.
	 * @param array<string, mixed> $range  The `after` / `before` criterion.
	 *
	 * @return bool True when there is no bound or the date is on or before it.
	 */
	private static function isOnOrBefore(string $stored, array $range): bool {
		if (array_key_exists(key: 'before', array: $range) === false) {
			return true;
		}

		return strcmp(string1: $stored, string2: (string)$range['before']) <= 0;
	}//end isOnOrBefore()

	/**
	 * Multi-select containment: the stored value is a JSON array;
	 * the criterion is matched as substring of the JSON encoding so
	 * `?metadata.tags=news` matches an array containing `"news"`.
	 *
	 * Documented limitation in design.md (D6 risks): the substring
	 * match is sufficient for the MVP; v2 will switch to JSON_CONTAINS
	 * or PHP-side array containment.
	 *
	 * @param string $stored The persisted JSON-array string.
	 * @param mixed $criterion The filter value.
	 *
	 * @return bool True on match.
	 */
	private static function matchesMultiSelect(string $stored, mixed $criterion): bool {
		if (is_array($criterion) === true) {
			return false;
		}

		$needle = (string)$criterion;
		$decoded = json_decode(json: $stored, associative: true);
		if (is_array($decoded) === true) {
			return in_array(needle: $needle, haystack: $decoded, strict: true);
		}

		return str_contains(haystack: $stored, needle: $needle);
	}//end matchesMultiSelect()
}//end class
