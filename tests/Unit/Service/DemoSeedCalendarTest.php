<?php

/**
 * DemoSeedCalendarTest
 *
 * The seed's appointments land in each named account's personal calendar on
 * the load day, as iCalendar objects with their times in UTC.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-010-demo-seed-of-the-boards
 */

declare(strict_types=1);

namespace Unit\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\LaunchPad\Service\DemoSeedCalendar;
use OCP\Calendar\Exceptions\CalendarException;
use OCP\Calendar\ICalendar;
use OCP\Calendar\ICreateFromString;
use OCP\Calendar\IManager;
use PHPUnit\Framework\TestCase;

/**
 * Checks the calendar step of the demo seed.
 */
class DemoSeedCalendarTest extends TestCase {
	/**
	 * Two events, one shared by two accounts, are written once per account into its personal calendar.
	 *
	 * @return void
	 */
	public function testEventsLandInEachNamedAccountsPersonalCalendarToday(): void {
		$written  = [];
		$calendar = $this->createStub(ICreateFromString::class);
		$calendar->method('createFromString')->willReturnCallback(
			static function (string $name, string $ics) use (&$written): void {
				$written[$name] = $ics;
			}
		);
		$manager = $this->createMock(IManager::class);
		$manager->expects($this->exactly(3))->method('getCalendarsForPrincipal')
			->with($this->stringStartsWith('principals/users/'), ['personal'])
			->willReturn([$calendar]);

		$result = (new DemoSeedCalendar(calendars: $manager))->seedToday(
			entry: [
				'events' => [
					['users' => ['pieter', 'marieke'], 'title' => 'Stand-up', 'start' => '09:00', 'minutes' => 15],
					['users' => ['pieter'], 'title' => 'Site visit', 'start' => '10:30', 'minutes' => 60, 'location' => 'Havenpark 14'],
				],
			],
			today: '2026-12-28'
		);

		$this->assertSame(['pieter' => 2, 'marieke' => 1], $result);
		$this->assertSame(
			['launchpad-demo-2026-12-28-0-pieter.ics', 'launchpad-demo-2026-12-28-0-marieke.ics', 'launchpad-demo-2026-12-28-1-pieter.ics'],
			array_keys($written)
		);
		$this->assertStringContainsString("DTSTART:20261228T080000Z\r\n", $written['launchpad-demo-2026-12-28-0-pieter.ics']);
		$this->assertStringContainsString("DTEND:20261228T103000Z\r\n", $written['launchpad-demo-2026-12-28-1-pieter.ics']);
		$this->assertStringContainsString("LOCATION:Havenpark 14\r\n", $written['launchpad-demo-2026-12-28-1-pieter.ics']);
	}//end testEventsLandInEachNamedAccountsPersonalCalendarToday()

	/**
	 * An account without a writable personal calendar, and an event already written today, count as not written.
	 *
	 * @return void
	 */
	public function testAMissingCalendarOrAnEventAlreadyWrittenIsSkipped(): void {
		$existing = $this->createStub(ICreateFromString::class);
		$existing->method('createFromString')->willThrowException(new CalendarException('exists'));
		$manager = $this->createStub(IManager::class);
		$manager->method('getCalendarsForPrincipal')->willReturnCallback(
			fn (string $principal): array => match ($principal) {
				'principals/users/pieter' => [$existing],
				'principals/users/marieke' => [$this->createStub(ICalendar::class)],
				default => [],
			}
		);

		$result = (new DemoSeedCalendar(calendars: $manager))->seedToday(
			entry: ['events' => [['users' => ['pieter', 'marieke', 'nobody'], 'title' => 'Stand-up', 'start' => '09:00']]],
			today: '2026-12-28'
		);

		$this->assertSame([], $result);
	}//end testAMissingCalendarOrAnEventAlreadyWrittenIsSkipped()

	/**
	 * Without a calendar manager or without events nothing is written.
	 *
	 * @return void
	 */
	public function testNothingIsSeededWithoutAManagerOrEvents(): void {
		$this->assertSame([], (new DemoSeedCalendar())->seedToday(entry: ['events' => [['users' => ['pieter']]]], today: '2026-12-28'));
		$manager = $this->createMock(IManager::class);
		$manager->expects($this->never())->method('getCalendarsForPrincipal');
		$this->assertSame([], (new DemoSeedCalendar(calendars: $manager))->seedToday(entry: [], today: '2026-12-28'));
	}//end testNothingIsSeededWithoutAManagerOrEvents()

	/**
	 * The iCalendar text escapes its TEXT values and reads times in the given zone, summer time included.
	 *
	 * @return void
	 */
	public function testTheEventTextIsEscapedAndItsTimesAreUtc(): void {
		$ics = DemoSeedCalendar::ics(
			event: [
				'title'   => 'Plan; review, part 1',
				'start'   => '14:15',
				'minutes' => 45,
				'day'     => new DateTimeImmutable('2026-07-01 00:00', new DateTimeZone('Europe/Amsterdam')),
				'uid'     => 'demo-1',
			]
		);

		$this->assertStringContainsString("SUMMARY:Plan\\; review\\, part 1\r\n", $ics);
		$this->assertStringContainsString("DTSTART:20260701T121500Z\r\n", $ics);
		$this->assertStringContainsString("DTEND:20260701T130000Z\r\n", $ics);
		$this->assertStringContainsString("UID:demo-1\r\n", $ics);
		$this->assertStringNotContainsString('LOCATION:', $ics);
	}//end testTheEventTextIsEscapedAndItsTimesAreUtc()

	/**
	 * The Zuiddrecht seed gives pieter, who opens board LpToday, appointments today.
	 *
	 * @return void
	 */
	public function testTheZuiddrechtSeedFillsPietersDay(): void {
		$seed   = json_decode(json: (string)file_get_contents(__DIR__.'/../../../data/demo-seed/zuiddrecht-boards.json'), associative: true);
		$pieter = array_filter($seed['calendar']['events'], static fn (array $event): bool => in_array('pieter', $event['users'], true));

		$this->assertGreaterThanOrEqual(3, count($pieter));
	}//end testTheZuiddrechtSeedFillsPietersDay()
}//end class
