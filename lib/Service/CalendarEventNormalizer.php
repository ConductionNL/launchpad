<?php

/**
 * CalendarEventNormalizer
 *
 * Turns one calendar event, either a sabre VEVENT from an external ICS feed
 * or a result of Nextcloud's calendar search, into the event shape the
 * calendar widget renders.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/calendar-widget/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use Throwable;

/**
 * Normalises internal and external calendar events into one shape.
 *
 * @spec openspec/specs/calendar-widget/spec.md
 */
final class CalendarEventNormalizer {

	/**
	 * The flat key that carries each VEVENT property in older search result shapes.
	 *
	 * @var array<string, string>
	 */
	private const FLAT_EVENT_KEYS = [
		'SUMMARY' => 'title',
		'DTSTART' => 'start',
		'DTEND' => 'end',
		'LOCATION' => 'location',
		'DESCRIPTION' => 'description',
		'UID' => 'uid',
		'URL' => 'url',
	];

	/**
	 * Normalise a sabre VEVENT into the canonical event object shape.
	 *
	 * @param object $vevent The sabre VEVENT component.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/calendar-widget/spec.md
	 */
	public function normalizeVevent(object $vevent): array {
		$uid = (string)($vevent->UID ?? '');
		$summary = (string)($vevent->SUMMARY ?? '');
		$loc = (string)($vevent->LOCATION ?? '');
		$desc = (string)($vevent->DESCRIPTION ?? '');
		$url = (string)($vevent->URL ?? '');

		$startIso = $this->veventDateToIso(prop: $vevent->DTSTART ?? null);
		$endIso = $this->veventDateToIso(prop: $vevent->DTEND ?? null);
		$allDay = $this->veventIsAllDay(prop: $vevent->DTSTART ?? null);

		$title = 'Untitled';
		if ($summary !== '') {
			$title = $summary;
		}

		$location = null;
		if ($loc !== '') {
			$location = $loc;
		}

		$description = null;
		if ($desc !== '') {
			$description = $desc;
		}

		return [
			'uid' => $uid,
			'title' => $title,
			'start' => $startIso,
			'end' => $endIso,
			'allDay' => $allDay,
			'location' => $location,
			'description' => $description,
			'url' => $this->httpUrlOrNull(value: $url),
			'calendarId' => '',
			'calendarName' => '',
			'color' => null,
			'source' => 'external',
		];
	}//end normalizeVevent()

	/**
	 * Extract an ISO 8601 string from a sabre VEVENT date property.
	 *
	 * @param object|null $prop The DTSTART/DTEND property (or null).
	 *
	 * @return string ISO 8601 string or empty string.
	 */
	private function veventDateToIso(?object $prop): string {
		if ($prop === null) {
			return '';
		}

		try {
			if (method_exists(object_or_class: $prop, method: 'getDateTime') === true) {
				// The DateTime instance returned implements DateTimeInterface.
				$dateTime = $prop->getDateTime();
				return $dateTime->format(format: \DATE_ATOM);
			}
		} catch (Throwable $exception) {
			// Fall through to string cast on any extraction error.
			unset($exception);
		}

		return (string)$prop;
	}//end veventDateToIso()

	/**
	 * Detect whether a VEVENT DTSTART represents an all-day event.
	 *
	 * @param object|null $prop The DTSTART property.
	 *
	 * @return bool True when VALUE=DATE (no time component).
	 */
	private function veventIsAllDay(?object $prop): bool {
		if ($prop === null) {
			return false;
		}

		try {
			if (method_exists(object_or_class: $prop, method: 'hasTime') === true) {
				return $prop->hasTime() === false;
			}
		} catch (Throwable $exception) {
			unset($exception);
		}

		return false;
	}//end veventIsAllDay()

	/**
	 * Unwrap one property value from an NC CalDAV search result.
	 *
	 * `CalDavBackend::transformSearchProperty()` stores every property as a
	 * `[value, parameters]` pair, and a repeatable property nests one level
	 * deeper (`[[value, parameters], …]`). A naive `(string)` cast of either
	 * shape yields the literal `"Array"` — the bug this unwraps. Plain scalar
	 * inputs (older NC versions / unit-test fixtures) pass straight through.
	 *
	 * @param mixed $prop The raw property as returned by IManager::search().
	 *
	 * @return mixed The first scalar/object value, or null when absent.
	 *
	 * @spec openspec/specs/calendar-widget/spec.md
	 */
	private function extractSearchValue(mixed $prop): mixed {
		if (is_array(value: $prop) === false) {
			return $prop;
		}

		$first = ($prop[0] ?? null);
		// Repeatable property: [[value, parameters], …] → unwrap once more.
		if (is_array(value: $first) === true) {
			return ($first[0] ?? null);
		}

		return $first;
	}//end extractSearchValue()

	/**
	 * Normalise a NC IManager::search() result into the canonical shape.
	 *
	 * @param array<string, mixed> $raw Raw event from IManager.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/calendar-widget/spec.md
	 */
	public function normalizeInternalEvent(array $raw): array {
		// NC Calendar search results vary across versions; the VEVENT
		// properties live under objects[0], each as a [value, parameters]
		// pair (see extractSearchValue). Fall back to flat keys for other
		// shapes (older NC / test fixtures).
		$titleVal = $this->searchProperty(raw: $raw, name: 'SUMMARY');
		$startVal = $this->searchProperty(raw: $raw, name: 'DTSTART');
		$endVal = $this->searchProperty(raw: $raw, name: 'DTEND');
		$locVal = $this->searchProperty(raw: $raw, name: 'LOCATION');
		$descVal = $this->searchProperty(raw: $raw, name: 'DESCRIPTION');
		$uidVal = $this->searchProperty(raw: $raw, name: 'UID');
		$urlVal = $this->searchProperty(raw: $raw, name: 'URL');

		$title = (string)($titleVal ?? '');
		$resolvedTitle = 'Untitled';
		if ($title !== '') {
			$resolvedTitle = $title;
		}

		return [
			'uid' => (string)($uidVal ?? ''),
			'title' => $resolvedTitle,
			'start' => $this->scalarDateToIso(value: $startVal),
			'end' => $this->scalarDateToIso(value: $endVal),
			'allDay' => ((bool)($raw['allDay'] ?? false) || $this->startsOnADate(raw: $raw)),
			'location' => $this->filledOrNull(value: $locVal),
			'description' => $this->filledOrNull(value: $descVal),
			'url' => $this->httpUrlOrNull(value: $urlVal),
			'calendarId' => (string)($raw['calendar-key'] ?? $raw['calendarUri'] ?? ''),
			'calendarName' => (string)($raw['calendar-name'] ?? $raw['calendarName'] ?? ''),
			'color' => $raw['calendar-color'] ?? null,
			'source' => 'internal',
		];
	}//end normalizeInternalEvent()

	/**
	 * One VEVENT property of an internal search result.
	 *
	 * NC Calendar search results vary across versions; the VEVENT
	 * properties live under objects[0], each as a [value, parameters]
	 * pair (see extractSearchValue). The result's own property wins, then
	 * the object's, then the flat key of other shapes (older NC / test
	 * fixtures).
	 *
	 * @param array<string, mixed> $raw  The raw search result.
	 * @param string               $name The VEVENT property name (a key of {@see self::FLAT_EVENT_KEYS}).
	 *
	 * @return mixed The value, or NULL.
	 */
	private function searchProperty(array $raw, string $name): mixed {
		$obj = ($raw['objects'][0] ?? $raw);
		$fromRaw = $this->extractSearchValue(prop: $raw[$name] ?? null);
		$fromObj = $this->extractSearchValue(prop: $obj[$name] ?? null);

		return ($fromRaw ?? $fromObj ?? ($raw[self::FLAT_EVENT_KEYS[$name]] ?? null));
	}//end searchProperty()

	/**
	 * Whether the result's DTSTART is a date without a time (`VALUE=DATE`),
	 * which makes the event all-day.
	 *
	 * @param array<string, mixed> $raw The raw search result.
	 *
	 * @return bool
	 */
	private function startsOnADate(array $raw): bool {
		$start = ($raw['objects'][0]['DTSTART'] ?? null);
		if (is_array(value: $start) === false || is_array(value: ($start[1] ?? null)) === false) {
			return false;
		}

		return strtoupper(string: (string)($start[1]['VALUE'] ?? '')) === 'DATE';
	}//end startsOnADate()

	/**
	 * The value as a string, or NULL when it is NULL or empty.
	 *
	 * @param mixed $value A search property value or a calendar's display colour.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/calendar-widget/spec.md
	 */
	public function filledOrNull(mixed $value): string|null {
		if ($value === null || $value === '') {
			return null;
		}

		return (string)$value;
	}//end filledOrNull()

	/**
	 * The value when it is an http or https address, else NULL: the address
	 * an event's Join button opens (REQ-CAL-021).
	 *
	 * @param mixed $value The event's URL property value.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/calendar-widget/spec.md
	 */
	private function httpUrlOrNull(mixed $value): string|null {
		if (is_scalar(value: $value) === false) {
			return null;
		}

		$url = trim(string: (string)$value);
		if (preg_match(pattern: '#^https?://\S+$#i', subject: $url) !== 1) {
			return null;
		}

		return $url;
	}//end httpUrlOrNull()

	/**
	 * Coerce a search-result date value to an ISO 8601 string.
	 *
	 * Expanded recurrences arrive as `\DateTimeInterface`; raw scalars (test
	 * fixtures, pre-formatted strings) pass through unchanged.
	 *
	 * @param mixed $value The DTSTART/DTEND value.
	 *
	 * @return string The ISO 8601 timestamp, or '' when unset.
	 *
	 * @spec openspec/specs/calendar-widget/spec.md
	 */
	private function scalarDateToIso(mixed $value): string {
		if ($value instanceof \DateTimeInterface) {
			return $value->format(format: 'c');
		}

		if (is_string(value: $value) === true) {
			return $value;
		}

		return '';
	}//end scalarDateToIso()
}//end class
