<?php

/**
 * Unit tests for Birthdate: stored birthdates to ISO, and days to the next one.
 *
 * @category Test
 * @package  OCA\LaunchPad\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace Unit\Service;

use DateTimeImmutable;
use OCA\LaunchPad\Service\Birthdate;
use PHPUnit\Framework\TestCase;

class BirthdateTest extends TestCase {
	/**
	 * ISO and the common locale formats come back as ISO; anything else is null.
	 *
	 * @return void
	 */
	public function testToIso(): void {
		$this->assertSame('1990-06-10', Birthdate::toIso(raw: '1990-06-10'));
		$this->assertSame('1990-06-10', Birthdate::toIso(raw: '10-06-1990'));
		$this->assertSame('1990-06-10', Birthdate::toIso(raw: '10/06/1990'));
		$this->assertSame('1990-06-10', Birthdate::toIso(raw: ' 10.06.1990 '));
		$this->assertNull(Birthdate::toIso(raw: null));
		$this->assertNull(Birthdate::toIso(raw: '31-02-1990'));
		$this->assertNull(Birthdate::toIso(raw: '10-06-90'));
	}//end testToIso()

	/**
	 * Today is zero days away, tomorrow one; invalid input is null.
	 *
	 * @return void
	 */
	public function testDaysToNext(): void {
		$today = new DateTimeImmutable('today');
		$this->assertSame(0, Birthdate::daysToNext(birthdate: '1980-'.$today->format('m-d')));
		$this->assertSame(1, Birthdate::daysToNext(birthdate: '1980-'.$today->modify('+1 day')->format('m-d')));
		$this->assertNull(Birthdate::daysToNext(birthdate: 'not-a-date'));
	}//end testDaysToNext()

	/**
	 * An ISO-shaped value that is not a real date has no next birthday.
	 *
	 * @return void
	 */
	public function testAnImpossibleIsoDateHasNoNextBirthday(): void {
		$this->assertSame('1990-13-45', Birthdate::toIso(raw: '1990-13-45'));
		$this->assertNull(Birthdate::daysToNext(birthdate: '1990-13-45'));
	}//end testAnImpossibleIsoDateHasNoNextBirthday()
}//end class
