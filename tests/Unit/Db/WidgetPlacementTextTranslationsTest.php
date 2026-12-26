<?php

/**
 * WidgetPlacementTextTranslationsTest
 *
 * A column text (custom title, tile title, acknowledgement prompt) keeps the
 * primary language in its column and its language map in `text_translations`,
 * and the API shows one shape (widget-texts-per-language task 1).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/widget-texts-per-language/tasks.md#task-1
 */

declare(strict_types=1);

namespace Unit\Db;

use InvalidArgumentException;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Service\PlacementUpdater;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the split and join of column texts and the refusal of stray maps.
 */
#[CoversClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
#[CoversClass(\OCA\LaunchPad\Service\PlacementUpdater::class)]
#[UsesClass(\OCA\LaunchPad\Db\ContainerChildKeys::class)]
#[UsesClass(\OCA\LaunchPad\Service\VideoContent::class)]
#[UsesClass(\OCA\LaunchPad\Support\WidgetTexts::class)]
#[UsesClass(\OCA\LaunchPad\Support\StrayLanguageMaps::class)]
#[UsesClass(\OCA\LaunchPad\Support\TextPaths::class)]
class WidgetPlacementTextTranslationsTest extends TestCase {

	/**
	 * A title in two languages round-trips: the column holds Dutch, the wire the map.
	 *
	 * @return void
	 */
	public function testTitleInTwoLanguagesRoundTrips(): void {
		$placement = new WidgetPlacement();
		$placement->setColumnText(field: 'customTitle', value: ['nl' => 'Wachttijd KCC', 'en' => 'KCC waiting time'], primary: 'nl');

		$this->assertSame('Wachttijd KCC', $placement->getCustomTitle());
		$this->assertSame(['nl' => 'Wachttijd KCC', 'en' => 'KCC waiting time'], $placement->jsonSerialize()['customTitle']);
		$this->assertSame(['customTitle' => ['nl' => 'Wachttijd KCC', 'en' => 'KCC waiting time']], json_decode((string)$placement->getTextTranslations(), true));
	}//end testTitleInTwoLanguagesRoundTrips()

	/**
	 * A plain string stays a plain string and drops the earlier map.
	 *
	 * @return void
	 */
	public function testPlainStringClearsTheMap(): void {
		$placement = new WidgetPlacement();
		$placement->setColumnText(field: 'customTitle', value: ['nl' => 'Welkom', 'en' => 'Welcome'], primary: 'nl');
		$placement->setColumnText(field: 'customTitle', value: 'Hallo', primary: 'nl');

		$this->assertSame('Hallo', $placement->jsonSerialize()['customTitle']);
		$this->assertNull($placement->getTextTranslations());
	}//end testPlainStringClearsTheMap()

	/**
	 * A map holding only the primary is stored as a plain column value.
	 *
	 * @return void
	 */
	public function testPrimaryOnlyMapIsPlain(): void {
		$placement = new WidgetPlacement();
		$placement->setColumnText(field: 'tileTitle', value: ['nl_NL' => 'Rooster', 'en' => ''], primary: 'nl');

		$this->assertSame('Rooster', $placement->getTileTitle());
		$this->assertNull($placement->getTextTranslations());
	}//end testPrimaryOnlyMapIsPlain()

	/**
	 * The display update writes a map title through the split.
	 *
	 * @return void
	 */
	public function testDisplayUpdateSplitsTheTitle(): void {
		$placement = new WidgetPlacement();
		$placement->setWidgetId('text');
		$updater = new PlacementUpdater();
		$updater->applyDisplayUpdates(
			placement: $placement,
			data: ['customTitle' => ['nl' => 'Nieuws', 'en' => 'News'], 'content' => ['text' => ['nl' => 'Hoi', 'en' => 'Hi']]],
			primary: 'nl'
		);

		$this->assertSame('Nieuws', $placement->getCustomTitle());
		$this->assertSame(['nl' => 'Hoi', 'en' => 'Hi'], $placement->getContentArray()['text']);
	}//end testDisplayUpdateSplitsTheTitle()

	/**
	 * A map on a URL is refused, naming the field.
	 *
	 * @return void
	 */
	public function testMapOnUrlIsRefused(): void {
		$placement = new WidgetPlacement();
		$placement->setWidgetId('link');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('content.url');
		(new PlacementUpdater())->applyDisplayUpdates(
			placement: $placement,
			data: ['content' => ['label' => ['nl' => 'Ga', 'en' => 'Go'], 'url' => ['nl' => 'https://a.nl', 'en' => 'https://a.com']]]
		);
	}//end testMapOnUrlIsRefused()
}//end class
