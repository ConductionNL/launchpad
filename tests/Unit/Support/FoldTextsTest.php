<?php

/**
 * FoldTextsTest
 *
 * How the language fold reads a widget tree copy and merges one of its
 * texts into a live value (widget-texts-per-language REQ-WTL-004).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Support;

use OCA\LaunchPad\Support\FoldTexts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for FoldTexts.
 */
#[CoversClass(\OCA\LaunchPad\Support\FoldTexts::class)]
#[UsesClass(\OCA\LaunchPad\Support\WidgetTexts::class)]
class FoldTextsTest extends TestCase {

	/**
	 * A list tree keeps its array entries and drops scalars.
	 *
	 * @return void
	 */
	public function testCopiesOfAListTree(): void {
		$this->assertSame(
			expected: [['id' => 1], ['id' => 2]],
			actual: FoldTexts::copies(json: '[{"id":1},"junk",3,{"id":2}]')
		);
	}//end testCopiesOfAListTree()

	/**
	 * An object tree reads `placements`, else `widgets`, else nothing.
	 *
	 * @return void
	 */
	public function testCopiesOfAnObjectTree(): void {
		$this->assertSame(expected: [['id' => 'p']], actual: FoldTexts::copies(json: '{"placements":[{"id":"p"}],"widgets":[{"id":"w"}]}'));
		$this->assertSame(expected: [['id' => 'w']], actual: FoldTexts::copies(json: '{"widgets":[{"id":"w"}]}'));
		$this->assertSame(expected: [], actual: FoldTexts::copies(json: '{"other":[{"id":"x"}]}'));
		$this->assertSame(expected: [], actual: FoldTexts::copies(json: '{"placements":"nope"}'));
	}//end testCopiesOfAnObjectTree()

	/**
	 * Invalid or scalar JSON has no copies.
	 *
	 * @return void
	 */
	public function testCopiesOfInvalidJson(): void {
		$this->assertSame(expected: [], actual: FoldTexts::copies(json: 'not json'));
		$this->assertSame(expected: [], actual: FoldTexts::copies(json: '"a string"'));
	}//end testCopiesOfInvalidJson()

	/**
	 * The content blob, or [] when it is absent or not an array.
	 *
	 * @return void
	 */
	public function testContentOf(): void {
		$this->assertSame(expected: ['title' => 'T'], actual: FoldTexts::contentOf(copy: ['content' => ['title' => 'T']]));
		$this->assertSame(expected: [], actual: FoldTexts::contentOf(copy: ['content' => '{"title":"T"}']));
		$this->assertSame(expected: [], actual: FoldTexts::contentOf(copy: []));
	}//end testContentOf()

	/**
	 * A plain string is trimmed; a map yields the copy's language entry.
	 *
	 * @return void
	 */
	public function testCopiedText(): void {
		$this->assertSame(expected: 'Hallo', actual: FoldTexts::copiedText(value: '  Hallo ', language: 'de'));
		$this->assertSame(expected: 'Bonjour', actual: FoldTexts::copiedText(value: ['nl' => 'Hoi', 'fr' => ' Bonjour '], language: 'fr'));
		$this->assertSame(expected: '', actual: FoldTexts::copiedText(value: ['nl' => 'Hoi'], language: 'fr'));
		$this->assertSame(expected: '', actual: FoldTexts::copiedText(value: 42, language: 'fr'));
	}//end testCopiedText()

	/**
	 * The text is already there as the primary value or the language's value.
	 *
	 * @return void
	 */
	public function testAlreadyThere(): void {
		$this->assertTrue(FoldTexts::alreadyThere(value: 'Welkom', text: 'Welkom', language: 'en', primary: 'nl'));
		$this->assertTrue(FoldTexts::alreadyThere(value: ['nl' => 'Welkom', 'en' => 'Welcome'], text: 'Welcome', language: 'en', primary: 'nl'));
		$this->assertFalse(FoldTexts::alreadyThere(value: ['nl' => 'Welkom'], text: 'Welcome', language: 'en', primary: 'nl'));
		$this->assertFalse(FoldTexts::alreadyThere(value: 'Welkom', text: 'Welcome', language: 'en', primary: 'nl'));
	}//end testAlreadyThere()

	/**
	 * A plain live string becomes the primary entry of the new map.
	 *
	 * @return void
	 */
	public function testWithLanguageFromAPlainString(): void {
		$this->assertSame(
			expected: ['nl' => 'Welkom', 'en' => 'Welcome'],
			actual: FoldTexts::withLanguage(value: 'Welkom', language: 'en', primary: 'nl', text: 'Welcome')
		);
	}//end testWithLanguageFromAPlainString()

	/**
	 * A plain string without a primary language, or an empty one, is dropped.
	 *
	 * @return void
	 */
	public function testWithLanguageDropsAStringWithoutPrimary(): void {
		$this->assertSame(expected: ['en' => 'Welcome'], actual: FoldTexts::withLanguage(value: 'Welkom', language: 'en', primary: '', text: 'Welcome'));
		$this->assertSame(expected: ['en' => 'Welcome'], actual: FoldTexts::withLanguage(value: '', language: 'en', primary: 'nl', text: 'Welcome'));
	}//end testWithLanguageDropsAStringWithoutPrimary()

	/**
	 * A live map is normalised and the language's entry overwritten.
	 *
	 * @return void
	 */
	public function testWithLanguageExtendsAMap(): void {
		$this->assertSame(
			expected: ['nl' => 'Welkom', 'en' => 'Welcome'],
			actual: FoldTexts::withLanguage(value: ['nl_NL' => 'Welkom', 'de' => '', 'en' => 'Old'], language: 'en', primary: 'nl', text: 'Welcome')
		);
		$this->assertSame(
			expected: ['de' => 'Hallo'],
			actual: FoldTexts::withLanguage(value: ['not a map'], language: 'de', primary: 'nl', text: 'Hallo')
		);
	}//end testWithLanguageExtendsAMap()
}//end class
