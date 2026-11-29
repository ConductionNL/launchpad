<?php

/**
 * ReaderTextsTest
 *
 * A public, kiosk or embed reader gets the widget texts in their language,
 * else the primary, as plain strings (widget-texts-per-language REQ-WTL-003).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/widget-texts-per-language/tasks.md#task-3
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\DashboardLanguages;
use OCA\LaunchPad\Service\ReaderTexts;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ReaderTexts.
 *
 * @covers \OCA\LaunchPad\Service\ReaderTexts
 * @covers \OCA\LaunchPad\Support\WidgetTexts
 */
class ReaderTextsTest extends TestCase {

	/**
	 * The service for a dashboard with Dutch (primary) and English.
	 *
	 * @return ReaderTexts
	 */
	private function texts(): ReaderTexts {
		$languages = $this->createMock(DashboardLanguages::class);
		$languages->method('primaryFor')->willReturn('nl');
		$languages->method('availableFor')->willReturn(['nl', 'en']);
		return new ReaderTexts(languages: $languages);
	}//end texts()

	/**
	 * A header and a tabs widget whose child has a title in two languages.
	 *
	 * @return array{placements: list<array<string, mixed>>}
	 */
	private static function payload(): array {
		return [
			'placements' => [
				[
					'widgetId' => 'header',
					'customTitle' => ['nl' => 'Kop', 'en' => 'Heading'],
					'content' => ['title' => ['nl' => 'Welkom', 'en' => 'Welcome'], 'backgroundImageUrl' => 'https://example.org/a.png'],
				],
				[
					'widgetId' => 'tabs',
					'customTitle' => 'Tabbladen',
					'content' => ['tabs' => [['title' => ['nl' => 'Team', 'en' => 'Team EN'], 'placements' => [
						['widgetId' => 'text', 'customTitle' => ['nl' => 'Nieuws', 'en' => 'News'], 'content' => ['text' => ['nl' => 'Hoi', 'en' => 'Hi']]],
					]]]],
				],
			],
		];
	}//end payload()

	/**
	 * An English browser sees English, children included, and no map leaves.
	 *
	 * @return void
	 */
	public function testEnglishReader(): void {
		$out = $this->texts()->resolvePayload(payload: self::payload(), dashboardId: 1, requested: '', acceptLanguage: 'en-GB,en;q=0.9');

		$this->assertSame('Heading', $out['placements'][0]['customTitle']);
		$this->assertSame('Welcome', $out['placements'][0]['content']['title']);
		$this->assertSame('Team EN', $out['placements'][1]['content']['tabs'][0]['title']);
		$this->assertSame('News', $out['placements'][1]['content']['tabs'][0]['placements'][0]['customTitle']);
		$this->assertSame('Hi', $out['placements'][1]['content']['tabs'][0]['placements'][0]['content']['text']);
		$this->assertFalse($out['languages']['isFallback']);
		$this->assertStringNotContainsString('Welkom', (string)json_encode($out));
	}//end testEnglishReader()

	/**
	 * A German browser sees Dutch, the payload holds no English, and it says so.
	 *
	 * @return void
	 */
	public function testGermanReaderFallsBackToPrimary(): void {
		$out = $this->texts()->resolvePayload(payload: self::payload(), dashboardId: 1, requested: null, acceptLanguage: 'de-DE,de;q=0.9');

		$this->assertSame('Welkom', $out['placements'][0]['content']['title']);
		$this->assertStringNotContainsString('Welcome', (string)json_encode($out));
		$this->assertTrue($out['languages']['isFallback']);
		$this->assertSame('nl', $out['languages']['currentLanguage']);
		$this->assertSame(['nl', 'en'], $out['languages']['availableLanguages']);
	}//end testGermanReaderFallsBackToPrimary()

	/**
	 * `?lang=` wins over the browser.
	 *
	 * @return void
	 */
	public function testLangParameterWins(): void {
		$this->assertSame('en', $this->texts()->readerLanguage(dashboardId: 1, requested: 'en', acceptLanguage: 'nl'));
		$this->assertSame('nl', $this->texts()->readerLanguage(dashboardId: 1, requested: 'fr', acceptLanguage: null));
	}//end testLangParameterWins()
}//end class
