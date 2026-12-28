<?php

/**
 * DemoSeedDates Test
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/demo-data-showcases/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use DateTime;
use DateTimeZone;
use OCA\LaunchPad\Service\DemoSeedContent;
use OCA\LaunchPad\Service\DemoSeedDates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The moments a seeded announcement carries.
 */
#[CoversClass(DemoSeedDates::class)]
class DemoSeedDatesTest extends TestCase {

	/**
	 * Whole days between now and a moment, rounded.
	 *
	 * @param DateTime $moment The moment.
	 *
	 * @return int Days ahead (negative for the past).
	 */
	private static function daysFromNow(DateTime $moment): int {
		return (int)round(($moment->getTimestamp() - time()) / 86400);
	}//end daysFromNow()

	/**
	 * Without showForDays an announcement shows SHOW_FOR_DAYS days; with it, that many, at least one.
	 *
	 * @return void
	 */
	public function testShowUntil(): void {
		$dates = new DemoSeedDates();
		$this->assertSame(DemoSeedContent::SHOW_FOR_DAYS, self::daysFromNow($dates->showUntil(entry: [])));
		$this->assertSame(14, self::daysFromNow($dates->showUntil(entry: ['showForDays' => 14])));
		$this->assertSame(1, self::daysFromNow($dates->showUntil(entry: ['showForDays' => 0])));
	}//end testShowUntil()

	/**
	 * A deadline needs requiresConfirmation and a positive offset.
	 *
	 * @return void
	 */
	public function testConfirmBefore(): void {
		$dates = new DemoSeedDates();
		$this->assertNull($dates->confirmBefore(entry: ['confirmBeforeDays' => 5]));
		$this->assertNull($dates->confirmBefore(entry: ['requiresConfirmation' => 1, 'confirmBeforeDays' => 0]));
		$deadline = $dates->confirmBefore(entry: ['requiresConfirmation' => 1, 'confirmBeforeDays' => 5]);
		$this->assertNotNull($deadline);
		$this->assertSame(5, self::daysFromNow($deadline));
	}//end testConfirmBefore()

	/**
	 * Today is now; a past day with a time keeps that wall time in the named zone, handed over in the server's zone.
	 *
	 * @return void
	 */
	public function testPublishedAt(): void {
		$dates = new DemoSeedDates();
		$this->assertSame(0, self::daysFromNow($dates->publishedAt(entry: [])));

		$moment = $dates->publishedAt(entry: ['publishedDaysAgo' => 1, 'publishedAtTime' => '17:20', 'timezone' => 'Europe/Amsterdam']);
		$this->assertSame(date_default_timezone_get(), $moment->getTimezone()->getName());
		$local = (clone $moment)->setTimezone(new DateTimeZone('Europe/Amsterdam'));
		$this->assertSame('17:20', $local->format('H:i'));
		$this->assertSame((new DateTime('yesterday', new DateTimeZone('Europe/Amsterdam')))->format('Y-m-d'), $local->format('Y-m-d'));
	}//end testPublishedAt()

	/**
	 * An unknown zone name falls back to the server's zone.
	 *
	 * @return void
	 */
	public function testAnUnknownZoneIsTheServersZone(): void {
		$moment = (new DemoSeedDates())->publishedAt(entry: ['publishedDaysAgo' => 2, 'publishedAtTime' => '08:00', 'timezone' => 'Mars/Olympus']);
		$this->assertSame('08:00', $moment->format('H:i'));
	}//end testAnUnknownZoneIsTheServersZone()
}//end class
