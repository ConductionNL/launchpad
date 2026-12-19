<?php

/**
 * CalendarBootWindows
 *
 * The windows the first-screen calendar widgets ask their events for while
 * the Workspace mounts, worked out on the server so WorkspaceApiReads can
 * carry those reads in the page under the very key the browser asks.
 *
 * @category  Controller
 * @package   OCA\LaunchPad\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/widgets-below-first-screen-wait-for-view/specs/widgets/spec.md#requirement-the-widgets-on-the-first-screen-render-in-the-first-pass-req-wdg-047
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use DateTimeImmutable;
use DateTimeZone;
use OCP\IConfig;
use Psr\Container\ContainerInterface;

/**
 * Which calendar placements get their events carried, and the window each asks.
 *
 * @spec openspec/changes/widgets-below-first-screen-wait-for-view/specs/widgets/spec.md#requirement-the-widgets-on-the-first-screen-render-in-the-first-pass-req-wdg-047
 */
class CalendarBootWindows {

	/**
	 * At most this many calendar widgets get their events carried; the rest
	 * ask, so a crowded dashboard cannot make the page itself slow.
	 */
	public const MAX_CALENDAR_WIDGETS = 2;

	/**
	 * A calendar widget whose top row lies below this row is not on the first
	 * screen (a 720 px screen holds about ten 68 px rows); it mounts later
	 * (widgets-below-first-screen-wait-for-view), so its events are not carried.
	 */
	public const CALENDAR_FIRST_SCREEN_ROWS = 10;

	/**
	 * The look-ahead CnCalendarWidget uses when its content names none.
	 */
	public const CALENDAR_DEFAULT_DAYS_AHEAD = 14;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The app container (the user config is read lazily).
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The `{from, to}` query of each carried calendar placement, by placement id.
	 *
	 * @param string $userId The viewer.
	 * @param array  $layout The dashboard's serialised placements.
	 *
	 * @return array<int, array{from: string, to: string}> The windows.
	 *
	 * @spec openspec/changes/widgets-below-first-screen-wait-for-view/specs/widgets/spec.md#requirement-the-widgets-on-the-first-screen-render-in-the-first-pass-req-wdg-047
	 */
	public function forLayout(string $userId, array $layout): array {
		$placements = $this->placements(layout: $layout);
		if ($placements === []) {
			return [];
		}

		$today   = (new DateTimeImmutable(timezone: $this->userTimeZone(userId: $userId)))->setTime(hour: 0, minute: 0);
		$windows = [];
		foreach ($placements as $placement) {
			$windows[(int)$placement['id']] = self::calendarWindow(today: $today, daysAhead: self::daysAhead(placement: $placement));
		}

		return $windows;
	}//end forLayout()

	/**
	 * The visible agenda calendar placements on the first screen, at most
	 * {@see self::MAX_CALENDAR_WIDGETS}, in layout order.
	 *
	 * @param array $layout The serialised placements.
	 *
	 * @return list<array> The placements.
	 *
	 * @spec openspec/changes/widgets-below-first-screen-wait-for-view/specs/widgets/spec.md#requirement-the-widgets-on-the-first-screen-render-in-the-first-pass-req-wdg-047
	 */
	private function placements(array $layout): array {
		$found = array_filter(
			$layout,
			static fn (mixed $placement): bool => self::isVisibleCalendar(placement: $placement)
				&& (int)($placement['gridY'] ?? 0) < self::CALENDAR_FIRST_SCREEN_ROWS
				&& (self::widgetContent(placement: $placement)['viewMode'] ?? 'agenda') === 'agenda'
		);

		return array_slice(array_values($found), 0, self::MAX_CALENDAR_WIDGETS);
	}//end calendarPlacements()

	/**
	 * The window CnCalendarWidget's agenda asks: from today 00:00 to
	 * 23:59:59.999 of today + daysAhead, as `Date.toISOString()` writes them.
	 *
	 * @param DateTimeImmutable $today     Today 00:00 in the user's zone.
	 * @param int               $daysAhead The look-ahead in days.
	 *
	 * @return array{from: string, to: string} The query.
	 *
	 * @spec openspec/changes/widgets-below-first-screen-wait-for-view/specs/widgets/spec.md#requirement-the-widgets-on-the-first-screen-render-in-the-first-pass-req-wdg-047
	 */
	public static function calendarWindow(DateTimeImmutable $today, int $daysAhead): array {
		$utc = new DateTimeZone(timezone: 'UTC');
		$end = $today->modify(modifier: '+'.$daysAhead.' days')->setTime(hour: 23, minute: 59, second: 59, microsecond: 999000);

		return [
			'from' => $today->setTimezone(timezone: $utc)->format(format: 'Y-m-d\TH:i:s.v\Z'),
			'to' => $end->setTimezone(timezone: $utc)->format(format: 'Y-m-d\TH:i:s.v\Z'),
		];
	}//end calendarWindow()

	/**
	 * A calendar placement's look-ahead as CnCalendarWidget reads it: a whole
	 * number of 0 or more, else 14.
	 *
	 * @param array $placement The serialised placement.
	 *
	 * @return int The days.
	 */
	private static function daysAhead(array $placement): int {
		$value = self::widgetContent(placement: $placement)['daysAhead'] ?? null;
		if (is_int($value) === true || (is_string($value) === true && preg_match('/^\s*\d+/', $value) === 1)) {
			return (int)$value;
		}

		return self::CALENDAR_DEFAULT_DAYS_AHEAD;
	}//end daysAhead()

	/**
	 * A serialised placement's widget content as an array (decoded when it is
	 * JSON text; empty when unreadable).
	 *
	 * @param mixed $placement The placement.
	 *
	 * @return array The content.
	 */
	private static function widgetContent(mixed $placement): array {
		$content = [];
		if (is_array($placement) === true) {
			$content = ($placement['widgetContent'] ?? $placement['content'] ?? []);
		}

		if (is_string($content) === true) {
			$content = json_decode($content, true);
		}

		if (is_object($content) === true) {
			$content = (array)$content;
		}

		if (is_array($content) === false) {
			return [];
		}

		return $content;
	}//end widgetContent()

	/**
	 * The user's stored time zone (Nextcloud keeps the browser's on login),
	 * else the server's.
	 *
	 * @param string $userId The user.
	 *
	 * @return DateTimeZone The zone.
	 */
	private function userTimeZone(string $userId): DateTimeZone {
		try {
			$name = (string)$this->container->get(IConfig::class)->getUserValue($userId, 'core', 'timezone', '');
			if ($name === '') {
				$name = date_default_timezone_get();
			}

			return new DateTimeZone(timezone: $name);
		} catch (\Throwable $exception) {
			unset($exception);
			return new DateTimeZone(timezone: 'UTC');
		}
	}//end userTimeZone()

	/**
	 * Whether a serialised placement is a visible, stored calendar widget.
	 *
	 * @param mixed $placement The placement.
	 *
	 * @return bool True when it is.
	 */
	private static function isVisibleCalendar(mixed $placement): bool {
		return is_array($placement) === true
			&& ($placement['widgetId'] ?? '') === 'calendar'
			&& (int)($placement['isVisible'] ?? 1) === 1
			&& (int)($placement['id'] ?? 0) > 0;
	}//end isVisibleCalendar()
}//end class
