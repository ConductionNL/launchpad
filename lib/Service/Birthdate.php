<?php

/**
 * Birthdate
 *
 * Reads the birthdates people store in their Nextcloud profile, in ISO or a
 * common locale format, and counts the days to the next birthday. Used by
 * the People widget (capability `people-widget`, REQ-PPL-005).
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use DateTimeImmutable;
use Exception;

/**
 * Stored birthdates: parse them and count the days to the next one.
 *
 * @spec openspec/specs/people-widget/spec.md
 */
final class Birthdate {

	/**
	 * Days between today and the next birthday of a stored birthdate, today
	 * itself counting as zero; null for missing or invalid input. Feb-29
	 * birthdays fall on Feb-28 in non-leap years.
	 *
	 * @param string|null $birthdate ISO-8601 (e.g. "1990-06-10") or
	 *                               locale-formatted (e.g. "10-06-1990").
	 *
	 * @return int|null Days until the next birthday, or null.
	 *
	 * @spec openspec/specs/people-widget/spec.md
	 */
	public static function daysToNext(?string $birthdate): ?int {
		$birth = self::parseBirthdate(birthdate: $birthdate);
		if ($birth === null) {
			return null;
		}

		return self::daysUntilNext(monthDay: $birth->format(format: 'm-d'));
	}//end daysToNext()

	/**
	 * Parse a stored birthdate, null when it is missing or not a date.
	 *
	 * @param string|null $birthdate The stored birthdate.
	 *
	 * @return DateTimeImmutable|null The date, or null.
	 */
	private static function parseBirthdate(?string $birthdate): ?DateTimeImmutable {
		$iso = self::toIso(raw: $birthdate);
		if ($iso === null) {
			return null;
		}

		try {
			return new DateTimeImmutable(datetime: $iso);
		} catch (Exception $e) {
			return null;
		}
	}//end parseBirthdate()

	/**
	 * Days from today to the next occurrence of a month-day, today itself
	 * counting as zero.
	 *
	 * @param string $monthDay `MM-DD` slug.
	 *
	 * @return int Days until the next occurrence.
	 */
	private static function daysUntilNext(string $monthDay): int {
		$today = new DateTimeImmutable(datetime: 'today');

		// Feb-29 guard: in non-leap target years, fall back to Feb-28.
		$candidate = self::buildBirthdayInYear(
			year: (int)$today->format(format: 'Y'),
			monthDay: $monthDay
		);

		if ($candidate < $today) {
			$candidate = self::buildBirthdayInYear(
				year: ((int)$today->format(format: 'Y')) + 1,
				monthDay: $monthDay
			);
		}

		return (int)$today->diff(targetObject: $candidate)->days;
	}//end daysUntilNext()

	/**
	 * Best-effort conversion of a stored birthdate string to ISO-8601
	 * (`YYYY-MM-DD`). Accepts common locale formats (`DD-MM-YYYY`,
	 * `DD/MM/YYYY`, `DD.MM.YYYY`, `YYYY-MM-DD`). Returns null on failure
	 * so callers can omit the field cleanly.
	 *
	 * @param string|null $raw Stored birthdate value.
	 *
	 * @return string|null ISO date string or null when the input cannot
	 *                     be parsed.
	 *
	 * @spec openspec/specs/people-widget/spec.md
	 */
	public static function toIso(?string $raw): ?string {
		$trimmed = trim(string: (string)$raw);
		if ($trimmed === '') {
			return null;
		}

		// Already ISO?
		if (preg_match(pattern: '/^\d{4}-\d{2}-\d{2}$/', subject: $trimmed) === 1) {
			return $trimmed;
		}

		return self::isoFromSeparatedDate(date: $trimmed);
	}//end toIso()

	/**
	 * Try each of the `-`, `/` and `.` separators on a date string and
	 * answer the first split into three segments that forms a real date.
	 *
	 * @param string $date The trimmed stored date.
	 *
	 * @return string|null `YYYY-MM-DD`, or null when no separator fits.
	 */
	private static function isoFromSeparatedDate(string $date): ?string {
		foreach (['-', '/', '.'] as $sep) {
			$parts = explode(separator: $sep, string: $date);
			if (count(value: $parts) !== 3) {
				continue;
			}

			$iso = self::isoFromDateParts(parts: $parts);
			if ($iso !== null) {
				return $iso;
			}
		}

		return null;
	}//end isoFromSeparatedDate()

	/**
	 * Assemble an ISO-8601 date from three already-split date segments.
	 *
	 * Heuristic: the 4-digit segment is the year, and its position decides
	 * whether the input is DMY (`DD-MM-YYYY`) or YMD (`YYYY-MM-DD`). Any
	 * triple that carries no 4-digit year, holds a non-numeric segment, or
	 * does not denote a real calendar date yields null so the caller can
	 * try the next separator.
	 *
	 * @param array $parts Exactly three segments from a single `explode()`.
	 *
	 * @return string|null `YYYY-MM-DD`, or null when the triple is not a
	 *                     valid date.
	 */
	private static function isoFromDateParts(array $parts): ?string {
		$yearMonthDay = self::yearMonthDayOrder(parts: $parts);
		if ($yearMonthDay === null || self::allDigits(segments: $yearMonthDay) === false) {
			return null;
		}

		[$year, $month, $day] = $yearMonthDay;
		if (checkdate(month: (int)$month, day: (int)$day, year: (int)$year) === false) {
			return null;
		}

		return sprintf('%04d-%02d-%02d', (int)$year, (int)$month, (int)$day);
	}//end isoFromDateParts()

	/**
	 * The segments in year, month, day order: YMD when the first segment
	 * has four characters, else DMY when the last one has; null when
	 * neither does.
	 *
	 * @param array $parts Exactly three date segments.
	 *
	 * @return array<int,string>|null The year, month and day segments, or null.
	 */
	private static function yearMonthDayOrder(array $parts): ?array {
		if (strlen(string: $parts[0]) === 4) {
			return [$parts[0], $parts[1], $parts[2]];
		}

		if (strlen(string: $parts[2]) === 4) {
			return [$parts[2], $parts[1], $parts[0]];
		}

		return null;
	}//end yearMonthDayOrder()

	/**
	 * Whether every segment consists of digits only.
	 *
	 * @param array<int,string> $segments The date segments.
	 *
	 * @return bool True when all are digit strings.
	 */
	private static function allDigits(array $segments): bool {
		foreach ($segments as $segment) {
			if (ctype_digit(text: $segment) === false) {
				return false;
			}
		}

		return true;
	}//end allDigits()

	/**
	 * Construct a `DateTimeImmutable` for the given month-day in the
	 * supplied year, falling back to Feb-28 when the requested year is
	 * not a leap year and the input is Feb-29.
	 *
	 * @param int $year Target year.
	 * @param string $monthDay `MM-DD` slug (no validation; trusted caller).
	 *
	 * @return DateTimeImmutable
	 */
	private static function buildBirthdayInYear(
		int $year,
		string $monthDay,
	): DateTimeImmutable {
		[$month, $day] = explode(separator: '-', string: $monthDay);
		$monthInt = (int)$month;
		$dayInt = (int)$day;

		if ($monthInt === 2 && $dayInt === 29
			&& checkdate(month: 2, day: 29, year: $year) === false
		) {
			$dayInt = 28;
		}

		return new DateTimeImmutable(
			datetime: sprintf('%04d-%02d-%02d', $year, $monthInt, $dayInt)
		);
	}//end buildBirthdayInYear()
}//end class
