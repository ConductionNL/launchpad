<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The calendar reads the Workspace page carries for the first screen: which
 * placements count and the day-aligned window each one asks for.
 */

declare(strict_types=1);

namespace Unit\Controller;

use DateTimeImmutable;
use DateTimeZone;
use OCA\LaunchPad\Controller\CalendarBootWindows;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Tests for {@see CalendarBootWindows}.
 */
class CalendarBootWindowsTest extends TestCase {

	/**
	 * A container whose IConfig answers the user's time zone, or throws.
	 *
	 * @param string|null $timezone The stored zone, or null to make the read throw.
	 *
	 * @return ContainerInterface
	 */
	private function container(?string $timezone): ContainerInterface {
		$config = $this->createMock(originalClassName: IConfig::class);
		if ($timezone === null) {
			$config->method('getUserValue')->willThrowException(new RuntimeException('config unavailable'));
		} else {
			$config->method('getUserValue')->willReturn($timezone);
		}

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($config);

		return $container;
	}//end container()

	/**
	 * Midnight today in a zone.
	 *
	 * @param string $zone The zone.
	 *
	 * @return DateTimeImmutable
	 */
	private static function today(string $zone): DateTimeImmutable {
		return (new DateTimeImmutable(timezone: new DateTimeZone($zone)))->setTime(hour: 0, minute: 0);
	}//end today()

	/**
	 * A calendar placement without content asks for the default 14 days, in the server's zone when the user has none.
	 *
	 * @return void
	 */
	public function testAPlacementWithoutContentAsksTheDefaultDaysInTheServerZone(): void {
		$windows = (new CalendarBootWindows(container: $this->container(timezone: '')))->forLayout(
			userId: 'admin',
			layout: [['id' => 8, 'widgetId' => 'calendar', 'gridY' => 0]]
		);

		$expected = CalendarBootWindows::calendarWindow(
			today: self::today(zone: date_default_timezone_get()),
			daysAhead: CalendarBootWindows::CALENDAR_DEFAULT_DAYS_AHEAD
		);
		$this->assertSame(expected: [8 => $expected], actual: $windows);
	}//end testAPlacementWithoutContentAsksTheDefaultDaysInTheServerZone()

	/**
	 * Unreadable content counts as none, and a time zone that cannot be read falls back to UTC.
	 *
	 * @return void
	 */
	public function testUnreadableContentAndAnUnreadableZoneFallBack(): void {
		$windows = (new CalendarBootWindows(container: $this->container(timezone: null)))->forLayout(
			userId: 'admin',
			layout: [['id' => 9, 'widgetId' => 'calendar', 'gridY' => 2, 'widgetContent' => '"not an object"']]
		);

		$expected = CalendarBootWindows::calendarWindow(today: self::today(zone: 'UTC'), daysAhead: CalendarBootWindows::CALENDAR_DEFAULT_DAYS_AHEAD);
		$this->assertSame(expected: [9 => $expected], actual: $windows);
	}//end testUnreadableContentAndAnUnreadableZoneFallBack()

	/**
	 * Placements below the first screen, hidden, of another type or not in agenda view are not carried.
	 *
	 * @return void
	 */
	public function testOnlyVisibleAgendaCalendarsOnTheFirstScreenAreCarried(): void {
		$layout = [
			['id' => 1, 'widgetId' => 'calendar', 'gridY' => CalendarBootWindows::CALENDAR_FIRST_SCREEN_ROWS],
			['id' => 2, 'widgetId' => 'calendar', 'gridY' => 0, 'isVisible' => 0],
			['id' => 3, 'widgetId' => 'weather', 'gridY' => 0],
			['id' => 4, 'widgetId' => 'calendar', 'gridY' => 0, 'widgetContent' => ['viewMode' => 'month']],
			'not a placement',
		];

		$windows = (new CalendarBootWindows(container: $this->container(timezone: 'UTC')))->forLayout(userId: 'admin', layout: $layout);
		$this->assertSame(expected: [], actual: $windows);
	}//end testOnlyVisibleAgendaCalendarsOnTheFirstScreenAreCarried()
}//end class
