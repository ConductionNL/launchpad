<?php

/**
 * AnnouncementCategoryTextsTest
 *
 * Unit tests for AnnouncementCategoryTexts: the stored category names per
 * language and the category as a reader of a given language sees it.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Support
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/announcement-texts-per-language/spec.md#requirement-the-category-reads-in-the-readers-language-req-atl-007
 */

declare(strict_types=1);

namespace Unit\Support;

use OCA\LaunchPad\Db\Announcement;
use OCA\LaunchPad\Support\AnnouncementCategoryTexts;
use OCA\LaunchPad\Support\AnnouncementTexts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins how the category reads per language and what happens without stored names.
 */
#[CoversClass(\OCA\LaunchPad\Support\AnnouncementCategoryTexts::class)]
#[UsesClass(\OCA\LaunchPad\Db\Announcement::class)]
#[UsesClass(\OCA\LaunchPad\Support\WidgetTexts::class)]
class AnnouncementCategoryTextsTest extends TestCase {

	/**
	 * An announcement with a category column and stored translations.
	 *
	 * @param string|null $category     The category column.
	 * @param string|null $translations The stored translations JSON.
	 *
	 * @return Announcement The announcement.
	 */
	private function announcement(?string $category, ?string $translations): Announcement {
		$announcement = new Announcement();
		$announcement->setCategory($category);
		$announcement->setTextTranslations($translations);
		return $announcement;
	}

	/**
	 * The stored translations of an announcement whose category has two names.
	 *
	 * @return string The JSON.
	 */
	private function twoNames(): string {
		return json_encode([AnnouncementTexts::CATEGORY => ['en' => 'Trade register', 'nl' => 'Handelsregister']]);
	}

	/**
	 * The reader gets the category in their language.
	 *
	 * @return void
	 */
	public function testTheCategoryReadsInTheReadersLanguage(): void {
		$announcement = $this->announcement('Trade register', $this->twoNames());
		$this->assertSame('Handelsregister', AnnouncementCategoryTexts::categoryLabel($announcement, 'nl'));
		$this->assertSame('Trade register', AnnouncementCategoryTexts::categoryLabel($announcement, 'en'));
	}

	/**
	 * A regional language code reads as its base language.
	 *
	 * @return void
	 */
	public function testARegionalCodeReadsAsItsBaseLanguage(): void {
		$announcement = $this->announcement('Trade register', $this->twoNames());
		$this->assertSame('Handelsregister', AnnouncementCategoryTexts::categoryLabel($announcement, 'nl-NL'));
	}

	/**
	 * A language with no name falls back to the language the column holds.
	 *
	 * @return void
	 */
	public function testAnUnknownLanguageFallsBackToTheColumnsLanguage(): void {
		$announcement = $this->announcement('Handelsregister', $this->twoNames());
		$this->assertSame('Handelsregister', AnnouncementCategoryTexts::categoryLabel($announcement, 'de'));
	}

	/**
	 * Without stored names the column is shown as written.
	 *
	 * @return void
	 */
	public function testWithoutStoredNamesTheColumnIsShownAsWritten(): void {
		$this->assertSame('General', AnnouncementCategoryTexts::categoryLabel($this->announcement('General', null), 'nl'));
		$this->assertSame('General', AnnouncementCategoryTexts::categoryLabel($this->announcement('General', ''), 'nl'));
	}

	/**
	 * When the column no longer matches any stored name, the column wins.
	 *
	 * @return void
	 */
	public function testAColumnThatMatchesNoStoredNameIsShownAsWritten(): void {
		$announcement = $this->announcement('Edited by hand', $this->twoNames());
		$this->assertSame('Edited by hand', AnnouncementCategoryTexts::categoryLabel($announcement, 'nl'));
	}

	/**
	 * No category reads as an empty string.
	 *
	 * @return void
	 */
	public function testNoCategoryReadsAsEmpty(): void {
		$this->assertSame('', AnnouncementCategoryTexts::categoryLabel($this->announcement(null, $this->twoNames()), 'nl'));
	}

	/**
	 * Names keep only the filled string entries, under their base language.
	 *
	 * @return void
	 */
	public function testNamesKeepFilledStringEntriesUnderTheirBaseLanguage(): void {
		$json = json_encode([AnnouncementTexts::CATEGORY => ['nl-NL' => 'Handelsregister', 'en' => '', 'de' => 5]]);
		$this->assertSame(['nl' => 'Handelsregister'], AnnouncementCategoryTexts::names($this->announcement('x', $json)));
	}

	/**
	 * Missing, malformed or wrongly shaped translations give no names.
	 *
	 * @return void
	 */
	public function testMalformedTranslationsGiveNoNames(): void {
		$this->assertSame([], AnnouncementCategoryTexts::names($this->announcement('x', null)));
		$this->assertSame([], AnnouncementCategoryTexts::names($this->announcement('x', 'not json')));
		$this->assertSame([], AnnouncementCategoryTexts::names($this->announcement('x', '{"category":"flat"}')));
		$this->assertSame([], AnnouncementCategoryTexts::names($this->announcement('x', '{"title":{"en":"A"}}')));
	}
}//end class
