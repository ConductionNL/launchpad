<?php

/**
 * WidgetTexts test
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Support
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Support;

use OCA\LaunchPad\Support\WidgetTexts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A widget text is a plain string in the primary language or a map of
 * languages; a reader gets theirs, then the primary, then any.
 *
 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-a-widget-text-is-stored-per-language-in-the-one-tree-req-wtl-001
 */
#[CoversClass(WidgetTexts::class)]
#[UsesClass(\OCA\LaunchPad\Support\StrayLanguageMaps::class)]
class WidgetTextsTest extends TestCase {

	/**
	 * A language code reads as its lower-cased base language.
	 *
	 * @param mixed  $code     The code.
	 * @param string $expected The base language.
	 *
	 * @return void
	 */
	#[DataProvider('baseLanguages')]
	public function testBaseLanguage(mixed $code, string $expected): void {
		self::assertSame($expected, WidgetTexts::baseLanguage(code: $code));
	}//end testBaseLanguage()

	/**
	 * Base language cases.
	 *
	 * @return array<string, array{mixed, string}> Cases.
	 */
	public static function baseLanguages(): array {
		return [
			'region with underscore' => ['nl_NL', 'nl'],
			'region with dash'       => ['en-GB', 'en'],
			'upper case'             => ['DE', 'de'],
			'blank'                  => ['  ', ''],
			'not a string'           => [5, ''],
		];
	}//end baseLanguages()

	/**
	 * Only a non-list map of language keys to texts is a language map.
	 *
	 * @return void
	 */
	public function testIsMap(): void {
		self::assertTrue(WidgetTexts::isMap(value: ['en' => 'Hello', 'nl_NL' => 'Hallo', 'de' => null]));
		self::assertFalse(WidgetTexts::isMap(value: []));
		self::assertFalse(WidgetTexts::isMap(value: ['Hello', 'Hallo']));
		self::assertFalse(WidgetTexts::isMap(value: ['en' => 5]));
		self::assertFalse(WidgetTexts::isMap(value: ['title' => 'Hello']));
		self::assertFalse(WidgetTexts::isMap(value: 'Hello'));
	}//end testIsMap()

	/**
	 * A map keeps one non-empty text per base language, the first one winning.
	 *
	 * @return void
	 */
	public function testNormaliseMapKeepsOneTextPerBaseLanguage(): void {
		self::assertSame(
			['nl' => 'Hallo', 'en' => 'Hello'],
			WidgetTexts::normaliseMap(map: ['nl_NL' => 'Hallo', 'nl_BE' => 'Allo', 'en' => 'Hello', 'de' => '', 'fr' => null])
		);
	}//end testNormaliseMapKeepsOneTextPerBaseLanguage()

	/**
	 * The reader's language wins, then the primary, then the first text there is.
	 *
	 * @return void
	 */
	public function testResolveFallsBackFromReaderToPrimaryToAny(): void {
		$map = ['en' => 'Hello', 'nl' => 'Hallo', 'de' => 'Hallo Welt'];

		self::assertSame('Hallo', WidgetTexts::resolve(value: $map, language: 'nl_NL', primary: 'en'));
		self::assertSame('Hello', WidgetTexts::resolve(value: $map, language: 'fr', primary: 'en'));
		self::assertSame('Hallo Welt', WidgetTexts::resolve(value: ['de' => 'Hallo Welt'], language: 'fr', primary: 'en'));
		self::assertSame('Plain', WidgetTexts::resolve(value: 'Plain', language: 'nl', primary: 'en'));
		self::assertSame('', WidgetTexts::resolve(value: 5, language: 'nl', primary: 'en'));
	}//end testResolveFallsBackFromReaderToPrimaryToAny()

	/**
	 * textIn answers only the asked language: a plain string counts as the primary language.
	 *
	 * @return void
	 */
	public function testTextInAnswersOnlyTheAskedLanguage(): void {
		self::assertSame('Plain', WidgetTexts::textIn(value: 'Plain', language: 'en_GB', primary: 'en'));
		self::assertSame('', WidgetTexts::textIn(value: 'Plain', language: 'nl', primary: 'en'));
		self::assertSame('Hallo', WidgetTexts::textIn(value: ['nl' => 'Hallo'], language: 'nl_NL', primary: 'en'));
		self::assertSame('', WidgetTexts::textIn(value: ['nl' => 'Hallo'], language: 'en', primary: 'en'));
		self::assertSame('', WidgetTexts::textIn(value: null, language: 'en', primary: 'en'));
	}//end testTextInAnswersOnlyTheAskedLanguage()

	/**
	 * A column text is split into its primary text and the map, which is kept only when it holds more than the primary.
	 *
	 * @return void
	 */
	public function testSplitColumnText(): void {
		self::assertSame([null, null], WidgetTexts::splitColumnText(value: null, primary: 'en'));
		self::assertSame(['Plain', null], WidgetTexts::splitColumnText(value: 'Plain', primary: 'en'));
		self::assertSame(['Hello', null], WidgetTexts::splitColumnText(value: ['en' => 'Hello'], primary: 'en'));
		self::assertSame(
			['Hello', ['en' => 'Hello', 'nl' => 'Hallo']],
			WidgetTexts::splitColumnText(value: ['en' => 'Hello', 'nl' => 'Hallo'], primary: 'en')
		);
	}//end testSplitColumnText()

	/**
	 * Column maps are stored as JSON for the known columns only, and nothing is stored for none.
	 *
	 * @return void
	 */
	public function testColumnMapsRoundTripForKnownColumnsOnly(): void {
		self::assertNull(WidgetTexts::encodeColumnMaps(maps: []));

		$json = WidgetTexts::encodeColumnMaps(maps: ['customTitle' => ['en' => 'Hello', 'nl' => 'Hallo']]);
		self::assertSame(['customTitle' => ['en' => 'Hello', 'nl' => 'Hallo']], WidgetTexts::decodeColumnMaps(json: $json));

		self::assertSame([], WidgetTexts::decodeColumnMaps(json: null));
		self::assertSame([], WidgetTexts::decodeColumnMaps(json: ''));
		self::assertSame(
			['tileTitle' => ['nl' => 'Tegel']],
			WidgetTexts::decodeColumnMaps(json: '{"tileTitle":{"nl_NL":"Tegel"},"secret":{"en":"x"},"customTitle":{"en":""}}')
		);
	}//end testColumnMapsRoundTripForKnownColumnsOnly()

	/**
	 * Dotted paths are read and written inside the content tree.
	 *
	 * @return void
	 */
	public function testPathsReadAndWriteTheTree(): void {
		$content = ['headerLink' => ['label' => 'Open'], 'size' => 3];

		self::assertTrue(WidgetTexts::hasPath(content: $content, path: 'headerLink.label'));
		self::assertFalse(WidgetTexts::hasPath(content: $content, path: 'headerLink.url'));
		self::assertFalse(WidgetTexts::hasPath(content: $content, path: 'size.value'));
		self::assertSame('Open', WidgetTexts::valueAt(content: $content, path: 'headerLink.label'));
		self::assertNull(WidgetTexts::valueAt(content: $content, path: 'headerLink.missing'));

		$changed = WidgetTexts::setAt(content: $content, path: 'headerLink.label', value: ['en' => 'Open']);
		self::assertSame(['en' => 'Open'], $changed['headerLink']['label']);
		self::assertSame('Open', $content['headerLink']['label']);

		$deep = WidgetTexts::setAt(content: ['size' => 3], path: 'size.inner.text', value: 'x');
		self::assertSame(['inner' => ['text' => 'x']], $deep['size']);
	}//end testPathsReadAndWriteTheTree()

	/**
	 * The declared paths of a widget type are read from the paths file; an unknown type and an unreadable file have none.
	 *
	 * @return void
	 */
	public function testPathsComeFromTheDeclaredFile(): void {
		$file = sys_get_temp_dir() . '/widget-text-paths-' . bin2hex(random_bytes(6)) . '.json';
		file_put_contents($file, '{"paths":{"announcements":["headerLink.label",""],"app-tile":[],"bad":"x"}}');

		try {
			$texts = new WidgetTexts(path: $file);
			self::assertSame(['headerLink.label'], $texts->paths(type: 'announcements'));
			self::assertSame([], $texts->paths(type: 'app-tile'));
			self::assertSame([], $texts->paths(type: 'bad'));
			self::assertSame([], $texts->paths(type: 'unknown'));
		} finally {
			unlink($file);
		}

		self::assertSame([], (new WidgetTexts(path: '/nonexistent/paths.json'))->paths(type: 'announcements'));
	}//end testPathsComeFromTheDeclaredFile()

	/**
	 * A placement gets its column texts and its declared content texts in the reader's language.
	 *
	 * @return void
	 */
	public function testResolvePlacementReadsTheReadersLanguage(): void {
		$file = sys_get_temp_dir() . '/widget-text-paths-' . bin2hex(random_bytes(6)) . '.json';
		file_put_contents($file, '{"paths":{"announcements":["headerLink.label"]}}');

		try {
			$placement = [
				'widgetId'    => 'announcements',
				'customTitle' => ['en' => 'News', 'nl' => 'Nieuws'],
				'content'     => ['headerLink' => ['label' => ['en' => 'More', 'nl' => 'Meer']], 'other' => ['en' => 'Keep', 'nl' => 'Houd']],
			];

			$out = (new WidgetTexts(path: $file))->resolvePlacement(placement: $placement, language: 'nl_NL', primary: 'en');
		} finally {
			unlink($file);
		}

		self::assertSame('Nieuws', $out['customTitle']);
		self::assertSame('Meer', $out['content']['headerLink']['label']);
		self::assertSame(['en' => 'Keep', 'nl' => 'Houd'], $out['content']['other']);
	}//end testResolvePlacementReadsTheReadersLanguage()
}//end class
