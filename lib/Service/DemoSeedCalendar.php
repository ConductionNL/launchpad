<?php

/**
 * DemoSeedCalendar
 *
 * Puts a demo seed's appointments in the personal calendar of the accounts it
 * names, on the day the seed loads, so the "Calendar today" widget of the demo
 * boards shows a current day. Each event is a time of day and a length; the
 * date is always the load day.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 * @spec      openspec/specs/demo-data-showcases/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use OCP\Calendar\ICreateFromString;
use OCP\Calendar\IManager;
use Psr\Log\LoggerInterface;

/**
 * Writes a seed's `calendar.events` into the named accounts' personal calendars.
 *
 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-010-demo-seed-of-the-boards
 */
class DemoSeedCalendar {
	/**
	 * The calendar Nextcloud makes for every account at its first login.
	 *
	 * @var string
	 */
	public const CALENDAR = 'personal';

	/**
	 * The time zone event times are read in when the seed names none.
	 *
	 * @var string
	 */
	public const TIME_ZONE = 'Europe/Amsterdam';

	/**
	 * Constructor.
	 *
	 * @param IManager|null        $calendars The calendars of an account; without it nothing is seeded.
	 * @param LoggerInterface|null $logger    Notes an event that could not be written.
	 */
	public function __construct(
		private readonly ?IManager $calendars=null,
		private readonly ?LoggerInterface $logger=null,
	) {
	}//end __construct()

	/**
	 * Write the seed's events into each named account's personal calendar, dated today.
	 *
	 * An account without a personal calendar yet (it has never signed in) is
	 * skipped. An event already written today (a second load on the same day)
	 * is kept as it is.
	 *
	 * @param array<string, mixed> $entry The seed's `calendar`: `{timeZone?, events: [{users, title, start, minutes, location?}]}`.
	 * @param string               $today The load day, as `Y-m-d`.
	 *
	 * @return array<string, int> The number of events written, per account.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-010-demo-seed-of-the-boards
	 */
	public function seedToday(array $entry, string $today): array {
		$events = (array)($entry['events'] ?? []);
		if ($this->calendars === null || $events === []) {
			return [];
		}

		$zone    = new DateTimeZone((string)($entry['timeZone'] ?? self::TIME_ZONE));
		$written = [];
		foreach (array_values($events) as $index => $event) {
			foreach ((array)($event['users'] ?? []) as $userId) {
				$name = 'launchpad-demo-'.$today.'-'.$index.'-'.$userId;
				$ics  = self::ics(event: $event, day: new DateTimeImmutable($today.' 00:00', $zone), uid: $name);
				if ($this->write(userId: (string)$userId, object: ['name' => $name.'.ics', 'ics' => $ics]) === true) {
					$written[(string)$userId] = (($written[(string)$userId] ?? 0) + 1);
				}
			}
		}

		return $written;
	}//end seedToday()

	/**
	 * One event as an iCalendar object, its times in UTC.
	 *
	 * @param array<string, mixed> $event The event: `{title, start: "HH:MM", minutes, location?}`.
	 * @param DateTimeImmutable    $day   Midnight of the event's day, in the seed's time zone.
	 * @param string               $uid   The event's unique id.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-010-demo-seed-of-the-boards
	 */
	public static function ics(array $event, DateTimeImmutable $day, string $uid): string {
		[$hour, $minute] = array_map('intval', explode(':', (string)($event['start'] ?? '09:00')) + [1 => '0']);
		$start = $day->setTime($hour, $minute);
		$end   = $start->modify('+'.max(1, (int)($event['minutes'] ?? 30)).' minutes');
		$utc   = new DateTimeZone('UTC');
		$lines = [
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//Conduction//LaunchPad demo seed//EN',
			'BEGIN:VEVENT',
			'UID:'.$uid,
			'DTSTAMP:'.$start->setTimezone($utc)->format('Ymd\THis\Z'),
			'DTSTART:'.$start->setTimezone($utc)->format('Ymd\THis\Z'),
			'DTEND:'.$end->setTimezone($utc)->format('Ymd\THis\Z'),
			'SUMMARY:'.self::text(value: (string)($event['title'] ?? '')),
		];
		if (trim((string)($event['location'] ?? '')) !== '') {
			$lines[] = 'LOCATION:'.self::text(value: (string)$event['location']);
		}

		$lines[] = 'END:VEVENT';
		$lines[] = 'END:VCALENDAR';

		return implode("\r\n", $lines)."\r\n";
	}//end ics()

	/**
	 * Write one calendar object into an account's personal calendar.
	 *
	 * @param string                              $userId The account.
	 * @param array{name: string, ics: string}    $object The object's file name and its iCalendar text.
	 *
	 * @return bool Whether it was written.
	 */
	private function write(string $userId, array $object): bool {
		foreach ($this->calendars->getCalendarsForPrincipal('principals/users/'.$userId, [self::CALENDAR]) as $calendar) {
			if ($calendar instanceof ICreateFromString === false) {
				continue;
			}

			try {
				$calendar->createFromString($object['name'], $object['ics']);
				return true;
			} catch (Exception $exception) {
				$this->logger?->info('Demo seed calendar event not written for {user}: {reason}', ['user' => $userId, 'reason' => $exception->getMessage()]);
				return false;
			}
		}

		return false;
	}//end write()

	/**
	 * A value as iCalendar TEXT: backslash, semicolon, comma and line breaks escaped.
	 *
	 * @param string $value The text.
	 *
	 * @return string
	 */
	private static function text(string $value): string {
		return str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\\;', '\\,', '\\n', '\\n'], $value);
	}//end text()
}//end class
