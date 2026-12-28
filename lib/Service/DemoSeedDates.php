<?php

/**
 * DemoSeedDates
 *
 * The moments a seeded demo announcement carries: when it was written,
 * published, must be confirmed and stops showing. Kept apart from
 * DemoSeedContent, which writes the seed.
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

use DateTime;
use DateTimeZone;

/**
 * The dates of a seeded announcement.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) DateTimeZone::listIdentifiers() is PHP's own list of zone names; it has no instance form.
 *
 * @spec openspec/specs/demo-data-showcases/spec.md
 */
class DemoSeedDates {
	/**
	 * The current moment, in the server's zone.
	 *
	 * @return DateTime Now.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	public function now(): DateTime {
		return new DateTime();
	}//end now()

	/**
	 * The date a seeded announcement asks to be confirmed before: `confirmBeforeDays` whole days from now, or none
	 * without a positive offset or without `requiresConfirmation` (REQ-ANN-007: the deadline lies after publication).
	 *
	 * @param array<string, mixed> $entry The seed announcement.
	 *
	 * @return DateTime|null The deadline.
	 *
	 * @spec openspec/changes/archive/2026-12-05-demo-seed-today-announcement-card/specs/announcements/spec.md
	 */
	public function confirmBefore(array $entry): ?DateTime {
		$days = (int)($entry['confirmBeforeDays'] ?? 0);
		if ((int)($entry['requiresConfirmation'] ?? 0) !== 1 || $days <= 0) {
			return null;
		}

		$moment = new DateTime();
		$moment->modify(modifier: '+'.$days.' days');
		return $moment;
	}//end confirmBefore()

	/**
	 * When a seeded announcement was published: now, or `publishedDaysAgo` whole days back, so a compact news list
	 * reads "vandaag", "vrijdag", ... as the boards draw it (REQ-ANN-010). A past day may carry `publishedAtTime`
	 * ("17:20", in `timezone`, else the server's zone), so a label with the time ("gisteren 17:20") reads as the
	 * board; today keeps now, because a later time today would not be published yet.
	 *
	 * @param array<string, mixed> $entry The seed announcement.
	 *
	 * @return DateTime The publication moment.
	 *
	 * @spec openspec/changes/archive/2026-12-04-announcement-meta-author-and-time/specs/announcements/spec.md
	 */
	public function publishedAt(array $entry): DateTime {
		$moment = new DateTime();
		$days   = max(0, (int)($entry['publishedDaysAgo'] ?? 0));
		if ($days === 0) {
			return $moment;
		}

		$time  = (string)($entry['publishedAtTime'] ?? '');
		$parts = [];
		if (preg_match(pattern: '/^([01]\d|2[0-3]):([0-5]\d)$/', subject: $time, matches: $parts) === 1) {
			$zone   = $this->zone(name: (string)($entry['timezone'] ?? ''));
			$moment = new DateTime(datetime: 'now', timezone: $zone);
			$moment->setTime(hour: (int)$parts[1], minute: (int)$parts[2]);
		}

		$moment->modify(modifier: '-'.$days.' days');
		// The table stores the wall time without its zone, so hand it over in the server's zone.
		$moment->setTimezone(timezone: new DateTimeZone(timezone: date_default_timezone_get()));
		return $moment;
	}//end publishedAt()

	/**
	 * The named time zone, or the server's own for an empty or unknown name.
	 *
	 * @param string $name An IANA zone name such as Europe/Amsterdam.
	 *
	 * @return DateTimeZone The zone.
	 */
	private function zone(string $name): DateTimeZone {
		if ($name !== '' && in_array(needle: $name, haystack: DateTimeZone::listIdentifiers(), strict: true) === true) {
			return new DateTimeZone(timezone: $name);
		}

		return new DateTimeZone(timezone: date_default_timezone_get());
	}//end zone()

	/**
	 * Until when a seeded announcement shows: `showForDays` whole days from now, by default
	 * SHOW_FOR_DAYS, so every seeded announcement has the end time the form requires (REQ-ANN-001).
	 *
	 * @param array<string, mixed> $entry The seed announcement.
	 *
	 * @return DateTime The end time.
	 *
	 * @spec openspec/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
	 */
	public function showUntil(array $entry): DateTime {
		$days = max(1, (int)($entry['showForDays'] ?? DemoSeedContent::SHOW_FOR_DAYS));

		return (new DateTime())->modify(modifier: '+'.$days.' days');
	}//end showUntil()
}//end class
