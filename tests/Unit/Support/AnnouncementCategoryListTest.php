<?php

/**
 * AnnouncementCategoryListTest
 *
 * The checks on an announcement's categories (REQ-ANN-020): names are trimmed,
 * blanks and doubles dropped, and the list is bounded.
 *
 * @category  Test
 * @package   Unit\Support
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/announcements/spec.md#requirement-an-announcement-has-several-categories-req-ann-020
 */

declare(strict_types=1);

namespace Unit\Support;

use InvalidArgumentException;
use OCA\LaunchPad\Support\AnnouncementCategoryList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AnnouncementCategoryList::class)]
class AnnouncementCategoryListTest extends TestCase {

	/**
	 * A name is trimmed.
	 *
	 * @return void
	 */
	public function testANameIsTrimmed(): void {
		$this->assertSame('Nieuws', AnnouncementCategoryList::name(value: '  Nieuws '));
	}//end testANameIsTrimmed()

	/**
	 * An empty name, and one past the longest, are refused; the longest is allowed.
	 *
	 * @return void
	 */
	public function testAnEmptyOrTooLongNameIsRefused(): void {
		$this->assertSame(
			str_repeat('x', AnnouncementCategoryList::MAX_NAME),
			AnnouncementCategoryList::name(value: str_repeat('x', AnnouncementCategoryList::MAX_NAME))
		);

		$this->expectException(InvalidArgumentException::class);
		AnnouncementCategoryList::name(value: '   ');
	}//end testAnEmptyOrTooLongNameIsRefused()

	/**
	 * A name past the longest is refused.
	 *
	 * @return void
	 */
	public function testANameOverTheLimitIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		AnnouncementCategoryList::name(value: str_repeat('x', (AnnouncementCategoryList::MAX_NAME + 1)));
	}//end testANameOverTheLimitIsRefused()

	/**
	 * No list is an empty list.
	 *
	 * @return void
	 */
	public function testNoListIsAnEmptyList(): void {
		$this->assertSame([], AnnouncementCategoryList::parse(value: null));
	}//end testNoListIsAnEmptyList()

	/**
	 * Names are trimmed, blanks skipped and doubles dropped, in first-seen order.
	 *
	 * @return void
	 */
	public function testBlanksAndDoublesAreDropped(): void {
		$this->assertSame(
			['Nieuws', 'Agenda'],
			AnnouncementCategoryList::parse(value: [' Nieuws', '', '  ', 'Agenda', 'Nieuws'])
		);
	}//end testBlanksAndDoublesAreDropped()

	/**
	 * Something that is not a list of strings is refused.
	 *
	 * @return void
	 */
	public function testAnythingButAListOfStringsIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		AnnouncementCategoryList::parse(value: 'Nieuws');
	}//end testAnythingButAListOfStringsIsRefused()

	/**
	 * A non-string entry in the list is refused.
	 *
	 * @return void
	 */
	public function testANonStringEntryIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		AnnouncementCategoryList::parse(value: ['Nieuws', 7]);
	}//end testANonStringEntryIsRefused()

	/**
	 * Ten categories are allowed, eleven are not.
	 *
	 * @return void
	 */
	public function testMoreThanTheMostIsRefused(): void {
		$names = [];
		for ($i = 1; $i <= AnnouncementCategoryList::MAX; $i++) {
			$names[] = 'c' . $i;
		}

		$this->assertCount(AnnouncementCategoryList::MAX, AnnouncementCategoryList::parse(value: $names));

		$names[] = 'one too many';
		$this->expectException(InvalidArgumentException::class);
		AnnouncementCategoryList::parse(value: $names);
	}//end testMoreThanTheMostIsRefused()
}//end class
