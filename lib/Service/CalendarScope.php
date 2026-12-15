<?php

/**
 * Which of a person's calendars a calendar-widget placement shows.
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
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

/**
 * The calendars a placement names, matched by key, URI or display name.
 *
 * @spec openspec/changes/conduction-cloud-r1-calendar/specs/calendar-widget/spec.md
 */
final class CalendarScope {

	/**
	 * The calendars a placement names, or the person's default calendar (the
	 * first one Nextcloud lists) when none of the named ones exists for them.
	 *
	 * A template names `personal`, but an account whose calendars carry other
	 * URIs (an imported, renamed or deleted default calendar) would otherwise
	 * see an empty widget. While any named calendar exists the scope is kept
	 * exactly; when the person's calendars are unknown the names are kept.
	 *
	 * @param string[]                            $principals The calendar keys, URIs or names the placement names.
	 * @param array<string, array<string, mixed>> $calendars  The person's calendars by key, with calendar-uri and calendar-name.
	 *
	 * @return string[] The calendar keys, URIs or names to keep.
	 *
	 * @spec openspec/changes/conduction-cloud-r1-calendar/specs/calendar-widget/spec.md
	 */
	public function namedOrDefault(array $principals, array $calendars): array {
		if ($principals === [] || $calendars === []) {
			return $principals;
		}

		foreach ($calendars as $key => $calendar) {
			$identifiers = [(string)$key, (string)($calendar['calendar-uri'] ?? ''), (string)($calendar['calendar-name'] ?? '')];
			if (array_intersect($identifiers, $principals) !== []) {
				return $principals;
			}
		}

		return [(string)array_key_first($calendars)];
	}//end namedOrDefault()

	/**
	 * Whether the match's calendar (by key, URI such as `personal`, or name)
	 * is among the principals; all are when none are given.
	 *
	 * @param array<string, mixed> $match      One search match, with its calendar's URI and name when known.
	 * @param string[]             $principals Calendar keys, URIs or names to keep.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/calendar-widget/spec.md#requirement-req-cal-024-only-the-calendars-a-placement-names-are-searched
	 */
	public function contains(array $match, array $principals): bool {
		if ($principals === []) {
			return true;
		}

		$identifiers = [
			(string)($match['calendar-key'] ?? ''),
			(string)($match['calendar-uri'] ?? $match['calendarUri'] ?? ''),
			(string)($match['calendar-name'] ?? $match['calendarName'] ?? ''),
		];

		foreach ($identifiers as $identifier) {
			if ($identifier !== '' && in_array(needle: $identifier, haystack: $principals, strict: true) === true) {
				return true;
			}
		}

		return false;
	}//end contains()
}//end class
