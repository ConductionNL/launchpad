<?php

/**
 * AnnouncementCategoryListSliceTest
 *
 * The list of categories an announcement takes (REQ-ANN-020).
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
class AnnouncementCategoryListSliceTest extends TestCase {

	public function testANameIsTrimmed(): void {
		$this->assertSame('News', AnnouncementCategoryList::name(value: "  News \n"));
	}

	public function testAnEmptyOrTooLongNameIsRefused(): void {
		foreach (['', '   ', str_repeat('a', AnnouncementCategoryList::MAX_NAME + 1)] as $value) {
			try {
				AnnouncementCategoryList::name(value: $value);
				$this->fail('The name was accepted: ' . $value);
			} catch (InvalidArgumentException $e) {
				$this->assertStringContainsString('1 to 64 characters', $e->getMessage());
			}
		}
	}

	public function testANameOfExactlyTheLongestLengthIsAccepted(): void {
		$name = str_repeat('é', AnnouncementCategoryList::MAX_NAME);

		$this->assertSame($name, AnnouncementCategoryList::name(value: $name));
	}

	public function testNoListMeansNoCategories(): void {
		$this->assertSame([], AnnouncementCategoryList::parse(value: null));
		$this->assertSame([], AnnouncementCategoryList::parse(value: []));
	}

	public function testAListIsTrimmedWithoutBlanksOrDoubles(): void {
		$this->assertSame(
			['News', 'HR'],
			AnnouncementCategoryList::parse(value: [' News', '', '  ', 'HR', 'News'])
		);
	}

	public function testAValueThatIsNotAListOfStringsIsRefused(): void {
		foreach (['News', ['News', 3], [['News']]] as $value) {
			try {
				AnnouncementCategoryList::parse(value: $value);
				$this->fail('The categories were accepted');
			} catch (InvalidArgumentException $e) {
				$this->assertSame('categories must be a list of names', $e->getMessage());
			}
		}
	}

	public function testATooLongNameInTheListIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		AnnouncementCategoryList::parse(value: [str_repeat('a', AnnouncementCategoryList::MAX_NAME + 1)]);
	}

	public function testTenCategoriesAreTheMostAnAnnouncementTakes(): void {
		$ten = array_map(static fn (int $i): string => 'c' . $i, range(1, AnnouncementCategoryList::MAX));
		$this->assertCount(10, AnnouncementCategoryList::parse(value: $ten));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('at most 10 categories');
		AnnouncementCategoryList::parse(value: [...$ten, 'c11']);
	}

	public function testDoublesAreDroppedBeforeTheLimitIsCounted(): void {
		$list = array_merge(range(1, 10), range(1, 10));

		$this->assertCount(10, AnnouncementCategoryList::parse(value: array_map('strval', $list)));
	}
}
