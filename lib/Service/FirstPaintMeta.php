<?php

/**
 * FirstPaintMeta
 *
 * The rest of a page header's meta line as the first-paint shell prints it:
 * what the reader may do and when the dashboard last changed, "view only ·
 * Last changed today 11:43". It follows DashboardPageHeader.vue (rightsText,
 * lastChangedText): nothing extra with full rights; the time for a change
 * today, the weekday within the last week, the day and month before that,
 * in the reader's locale. The stored change time is read as the reader's
 * wall clock, as the browser reads it, so the shell and the page say the
 * same.
 *
 * @category Service
 * @package  OCA\LaunchPad\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-the-page-header-as-text-req-fps-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use DateTimeImmutable;
use Exception;
use IntlDateFormatter;
use IntlDatePatternGenerator;
use OCP\IL10N;

/**
 * Formats the rights and last-change part of the shell's meta line.
 *
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-the-page-header-as-text-req-fps-001
 */
class FirstPaintMeta {

	/**
	 * Days before today that still name the weekday.
	 */
	private const WEEKDAY_DAYS = 6;

	/**
	 * The chip icons of DashboardPageHeader (vue-material-design-icons
	 * AccountOutline, AccountGroupOutline, ShareVariant).
	 */
	private const ICON_PERSONAL = 'M12,4A4,4 0 0,1 16,8A4,4 0 0,1 12,12A4,4 0 0,1 8,8A4,4 0 0,1 12,4M12,6A2,2 0 0,0 10,8A2,2 0 0,0 12,10A2,2 0 0,'
		.'0 14,8A2,2 0 0,0 12,6M12,13C14.67,13 20,14.33 20,17V20H4V17C4,14.33 9.33,13 12,13M12,14.9C9.03,14.9 5.9,16.36 '
		.'5.9,17V18.1H18.1V17C18.1,16.36 14.97,14.9 12,14.9Z';
	private const ICON_GROUP = 'M12,5A3.5,3.5 0 0,0 8.5,8.5A3.5,3.5 0 0,0 12,12A3.5,3.5 0 0,0 15.5,8.5A3.5,3.5 0 0,0 12,5M12,7A1.5,1.5 0 0,1 1'
		.'3.5,8.5A1.5,1.5 0 0,1 12,10A1.5,1.5 0 0,1 10.5,8.5A1.5,1.5 0 0,1 12,7M5.5,8A2.5,2.5 0 0,0 3,10.5C3,11.44 3.53,'
		.'12.25 4.29,12.68C4.65,12.88 5.06,13 5.5,13C5.94,13 6.35,12.88 6.71,12.68C7.08,12.47 7.39,12.17 7.62,11.81C6.89'
		.',10.86 6.5,9.7 6.5,8.5C6.5,8.41 6.5,8.31 6.5,8.22C6.2,8.08 5.86,8 5.5,8M18.5,8C18.14,8 17.8,8.08 17.5,8.22C17.'
		.'5,8.31 17.5,8.41 17.5,8.5C17.5,9.7 17.11,10.86 16.38,11.81C16.5,12 16.63,12.15 16.78,12.3C16.94,12.45 17.1,12.'
		.'58 17.29,12.68C17.65,12.88 18.06,13 18.5,13C18.94,13 19.35,12.88 19.71,12.68C20.47,12.25 21,11.44 21,10.5A2.5,'
		.'2.5 0 0,0 18.5,8M12,14C9.66,14 5,15.17 5,17.5V19H19V17.5C19,15.17 14.34,14 12,14M4.71,14.55C2.78,14.78 0,15.76'
		.' 0,17.5V19H3V17.07C3,16.06 3.69,15.22 4.71,14.55M19.29,14.55C20.31,15.22 21,16.06 21,17.07V19H24V17.5C24,15.76'
		.' 21.22,14.78 19.29,14.55M12,16C13.53,16 15.24,16.5 16.23,17H7.77C8.76,16.5 10.47,16 12,16Z';
	private const ICON_SHARED = 'M18,16.08C17.24,16.08 16.56,16.38 16.04,16.85L8.91,12.7C8.96,12.47 9,12.24 9,12C9,11.76 8.96,11.53 8.91,11.3L1'
		.'5.96,7.19C16.5,7.69 17.21,8 18,8A3,3 0 0,0 21,5A3,3 0 0,0 18,2A3,3 0 0,0 15,5C15,5.24 15.04,5.47 15.09,5.7L8.0'
		.'4,9.81C7.5,9.31 6.79,9 6,9A3,3 0 0,0 3,12A3,3 0 0,0 6,15C6.79,15 7.5,14.69 8.04,14.19L15.16,18.34C15.11,18.55 '
		.'15.08,18.77 15.08,19C15.08,20.61 16.39,21.91 18,21.91C19.61,21.91 20.92,20.61 20.92,19A2.92,2.92 0 0,0 18,16.0'
		.'8Z';

	/**
	 * The rights and the last change joined by " · ", or '' when neither applies.
	 *
	 * @param IL10N                $l     The app's translations, in the reader's language.
	 * @param array<string, mixed> $input `permissionLevel` (full, add_only, view_only or ''), `updatedAt` (the stored
	 *                                    change time), `timezone` ('' for the server's), `locale` (nl_NL, en_US, ...)
	 *                                    and `now` (a DateTimeImmutable, for tests; the current time otherwise).
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-the-page-header-as-text-req-fps-001
	 */
	public static function rest(IL10N $l, array $input): string {
		$parts = [
			self::rights(l: $l, level: (string) ($input['permissionLevel'] ?? '')),
			self::changed(l: $l, input: $input),
		];

		return implode(' · ', array_values(array_filter($parts, static fn (string $part): bool => $part !== '')));
	}//end rest()

	/**
	 * The line under the title widget as TitleWidget writes it: the greeting
	 * line in greeting mode, the description, kind, rights and last change in
	 * description mode, nothing in none mode or at one row high.
	 *
	 * @param array<string, mixed>  $header The shell's page header in `title` mode (`content.subline`, `height`, `description`).
	 * @param array<string, string> $lines  `greeting` (the greeting line), `kind` and `rest` ({@see self::rest()}).
	 *
	 * @return string
	 *
	 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-the-subline-is-a-choice-per-dashboard-req-ttl-005
	 */
	public static function titleSubline(array $header, array $lines): string {
		$subline = (string) ($header['content']['subline'] ?? 'greeting');
		if ((int) ($header['height'] ?? 2) <= 1 || $subline === 'none') {
			return '';
		}

		if ($subline !== 'description') {
			return (string) ($lines['greeting'] ?? '');
		}

		$parts = [trim((string) ($header['description'] ?? '')), (string) ($lines['kind'] ?? ''), (string) ($lines['rest'] ?? '')];

		return implode(' · ', array_values(array_filter($parts, static fn (string $part): bool => $part !== '')));
	}//end titleSubline()

	/**
	 * The kind chip in the title widget as TitleWidget draws it: in
	 * description mode from two rows high, else none.
	 *
	 * @param array<string, mixed> $header The shell's page header in `title` mode (`content.subline`, `height`).
	 * @param string               $kind   The kind of dashboard ({@see self::kind()}).
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-29-title-widget-holds-more/specs/dashboard-title-widget/spec.md#requirement-the-subline-is-a-choice-per-dashboard-req-ttl-005
	 */
	public static function titleChip(array $header, string $kind): string {
		if ((int) ($header['height'] ?? 2) <= 1 || ($header['content']['subline'] ?? 'greeting') !== 'description') {
			return '';
		}

		return $kind;
	}//end titleChip()

	/**
	 * The kind chip as DashboardPageHeader's kindLabel words it: personal,
	 * shared, the group it belongs to, or '' for the organisation-wide one.
	 *
	 * @param IL10N                $l     The translations.
	 * @param array<string, mixed> $input `source` (user, shared, group, default), `isDefault` (the reader's own
	 *                                    start dashboard) and `dashboard` (its `groupId` and `groupDisplayName`).
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-the-page-header-as-text-req-fps-001
	 */
	public static function kind(IL10N $l, array $input): string {
		$source = (string) ($input['source'] ?? '');
		if ($source === 'user') {
			if (($input['isDefault'] ?? false) === true) {
				return $l->t('Personal dashboard · opens first');
			}

			return $l->t('Personal dashboard');
		}

		if ($source === 'shared') {
			return $l->t('Shared with you');
		}

		$dashboard = (array) ($input['dashboard'] ?? []);
		$group     = trim((string) ($dashboard['groupId'] ?? ''));
		if ($source !== 'group' || $group === '' || $group === 'default') {
			return '';
		}

		$display = trim((string) ($dashboard['groupDisplayName'] ?? ''));
		if ($display !== '') {
			$group = $display;
		}

		return self::fill(text: $l->t('Group dashboard of {group}'), key: 'group', value: $group);
	}//end kind()

	/**
	 * The path of the chip's icon, as DashboardPageHeader's kindIcon picks it.
	 *
	 * @param string $source The dashboard's source.
	 *
	 * @return string An SVG path for a 24 px view box.
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-the-page-header-as-text-req-fps-001
	 */
	public static function kindIcon(string $source): string {
		return match ($source) {
			'shared' => self::ICON_SHARED,
			'group' => self::ICON_GROUP,
			default => self::ICON_PERSONAL,
		};
	}//end kindIcon()

	/**
	 * What the reader may do: "view only", "you may add widgets", or ''.
	 *
	 * @param IL10N  $l     The translations.
	 * @param string $level The reader's level.
	 *
	 * @return string
	 */
	private static function rights(IL10N $l, string $level): string {
		return match ($level) {
			'view_only' => $l->t('view only'),
			'add_only' => $l->t('you may add widgets'),
			default => '',
		};
	}//end rights()

	/**
	 * When the dashboard last changed, or '' without a usable time.
	 *
	 * @param IL10N                $l     The translations.
	 * @param array<string, mixed> $input See rest().
	 *
	 * @return string
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FirstPaintGreeting holds the reader's zone and locale as pure functions.
	 */
	private static function changed(IL10N $l, array $input): string {
		$zone = FirstPaintGreeting::zone(timezone: (string) ($input['timezone'] ?? ''));
		$now  = ($input['now'] ?? null);
		if ($now instanceof DateTimeImmutable === false) {
			$now = new DateTimeImmutable();
		}

		$stored = trim((string) ($input['updatedAt'] ?? ''));
		if ($stored === '') {
			return '';
		}

		$now = $now->setTimezone($zone);
		try {
			$changed = new DateTimeImmutable($stored, $zone);
		} catch (Exception) {
			return '';
		}

		$locale = FirstPaintGreeting::locale(input: $input);
		$today = $now->setTime(0, 0);
		if ($changed >= $today) {
			$time = self::format(moment: $changed, locale: $locale, skeleton: 'jjmm');
			return self::fill(text: $l->t('Last changed today {time}'), key: 'time', value: $time);
		}

		$skeleton = 'MMMMd';
		if ($changed >= $today->modify('-'.self::WEEKDAY_DAYS.' days')) {
			$skeleton = 'EEEE';
		}

		$when = self::format(moment: $changed, locale: $locale, skeleton: $skeleton);
		return self::fill(text: $l->t('Last changed {when}'), key: 'when', value: $when);
	}//end changed()

	/**
	 * A moment in the locale's own pattern for a skeleton, as the browser's
	 * Intl formats the same fields.
	 *
	 * @param DateTimeImmutable $moment   The moment, in the reader's zone.
	 * @param string            $locale   The locale.
	 * @param string            $skeleton The fields, e.g. `jjmm` (2-digit hour and minute).
	 *
	 * @return string
	 */
	private static function format(DateTimeImmutable $moment, string $locale, string $skeleton): string {
		$pattern = (new IntlDatePatternGenerator($locale))->getBestPattern($skeleton);
		if (is_string($pattern) === false) {
			return '';
		}

		// The browser asks for a 2-digit hour ("09:43 AM"); the generator
		// gives the locale's own width ("h:mm a").
		$pattern   = (string) preg_replace('/(?<![hHkK])([hHkK])(?![hHkK])/', '$1$1', $pattern);
		$formatter = new IntlDateFormatter($locale, IntlDateFormatter::NONE, IntlDateFormatter::NONE, $moment->getTimezone(), null, $pattern);
		$text      = $formatter->format($moment);
		if (is_string($text) === false) {
			return '';
		}

		// ICU puts a narrow no-break space before AM/PM; browsers print a plain one.
		return str_replace("\u{202F}", ' ', $text);
	}//end format()

	/**
	 * Fill one `{key}` placeholder; IL10N::t() fills `%s` only and these
	 * strings keep the browser's form so both sides share one wording.
	 *
	 * @param string $text  The translated text.
	 * @param string $key   The placeholder name.
	 * @param string $value The value.
	 *
	 * @return string
	 */
	private static function fill(string $text, string $key, string $value): string {
		return str_replace('{'.$key.'}', $value, $text);
	}//end fill()
}//end class
