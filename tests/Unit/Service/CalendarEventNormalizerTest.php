<?php

/**
 * Tests for CalendarEventNormalizer: one calendar event in the widget's shape.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/calendar-widget/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use DateTimeImmutable;
use OCA\LaunchPad\Service\CalendarEventNormalizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Internal search results and external VEVENTs, normalised.
 */
#[CoversClass(CalendarEventNormalizer::class)]
class CalendarEventNormalizerTest extends TestCase {

	/**
	 * A search result's [value, parameters] pairs are unwrapped, a repeatable
	 * property once more, and a VALUE=DATE start makes the event all-day.
	 *
	 * @return void
	 */
	public function testASearchResultIsUnwrapped(): void {
		$raw = [
			'calendar-key' => 'personal',
			'calendar-name' => 'Persoonlijk',
			'calendar-color' => '#0082c9',
			'objects' => [
				[
					'UID' => ['ev-7', []],
					'SUMMARY' => ['Raadsvergadering', []],
					'DTSTART' => [new DateTimeImmutable('2026-05-04T00:00:00+02:00'), ['VALUE' => 'DATE']],
					'DTEND' => [new DateTimeImmutable('2026-05-05T00:00:00+02:00'), []],
					'LOCATION' => [['Stadhuis', []], ['Zaal 2', []]],
					'DESCRIPTION' => ['', []],
					'URL' => ['https://meet.example.nl/raad', []],
				],
			],
		];

		self::assertSame(
			expected: [
				'uid' => 'ev-7',
				'title' => 'Raadsvergadering',
				'start' => '2026-05-04T00:00:00+02:00',
				'end' => '2026-05-05T00:00:00+02:00',
				'allDay' => true,
				'location' => 'Stadhuis',
				'description' => null,
				'url' => 'https://meet.example.nl/raad',
				'calendarId' => 'personal',
				'calendarName' => 'Persoonlijk',
				'color' => '#0082c9',
				'source' => 'internal',
			],
			actual: (new CalendarEventNormalizer())->normalizeInternalEvent(raw: $raw)
		);
	}//end testASearchResultIsUnwrapped()

	/**
	 * A flat result without objects falls back to the flat keys and is untitled
	 * when it has no summary.
	 *
	 * @return void
	 */
	public function testAFlatResultUsesTheFlatKeys(): void {
		$event = (new CalendarEventNormalizer())->normalizeInternalEvent(
			raw: ['uid' => 'flat-1', 'start' => '2026-05-03T09:00:00Z', 'url' => 'javascript:alert(1)']
		);

		self::assertSame(
			expected: ['flat-1', 'Untitled', '2026-05-03T09:00:00Z', '', false, null, 'internal'],
			actual: [$event['uid'], $event['title'], $event['start'], $event['end'], $event['allDay'], $event['url'], $event['source']]
		);
	}//end testAFlatResultUsesTheFlatKeys()

	/**
	 * A VEVENT keeps its text properties and its http address, and is marked external.
	 *
	 * @return void
	 */
	public function testAVeventIsExternal(): void {
		$event = (new CalendarEventNormalizer())->normalizeVevent(
			vevent: (object) ['UID' => 'ics-1', 'SUMMARY' => 'Spreekuur', 'LOCATION' => '', 'URL' => ' https://meet.example.nl/x ']
		);

		self::assertSame(
			expected: ['ics-1', 'Spreekuur', null, 'https://meet.example.nl/x', 'external', ''],
			actual: [$event['uid'], $event['title'], $event['location'], $event['url'], $event['source'], $event['calendarId']]
		);
	}//end testAVeventIsExternal()
}//end class
