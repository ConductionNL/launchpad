<?php

/**
 * DemoSeedLanguagesTest
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/demo-data-showcases/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\DemoSeedLanguages;
use PHPUnit\Framework\TestCase;

/**
 * Merging the languages of a demo seed into language maps (REQ-DEMO-013).
 *
 * @spec openspec/specs/demo-data-showcases/spec.md
 */
class DemoSeedLanguagesTest extends TestCase {
	/**
	 * An English seed with a Dutch and a German translation.
	 *
	 * @return DemoSeedLanguages
	 */
	private static function languages(): DemoSeedLanguages {
		return new DemoSeedLanguages(
			source: 'en',
			translations: [
				'nl' => ['Today' => 'Vandaag', 'News' => 'Nieuws', 'Read it' => 'Gelezen', 'Desk' => 'Balie', 'Tab' => 'Tabblad', 'Calm' => 'Rustig'],
				'de' => ['Today' => 'Heute'],
			]
		);
	}//end languages()

	/**
	 * A text becomes a map of every language that translates it, the source first.
	 *
	 * @return void
	 */
	public function testATextIsAMapOfItsTranslations(): void {
		$languages = self::languages();

		$this->assertSame(expected: ['en', 'nl', 'de'], actual: $languages->languages());
		$this->assertSame(expected: ['en' => 'Today', 'nl' => 'Vandaag', 'de' => 'Heute'], actual: $languages->text(value: 'Today'));
		$this->assertSame(expected: ['en' => 'News', 'nl' => 'Nieuws'], actual: $languages->text(value: 'News'));
		$this->assertSame(expected: 'Untranslated', actual: $languages->text(value: 'Untranslated'));
		$this->assertSame(expected: 3, actual: $languages->text(value: 3));
	}//end testATextIsAMapOfItsTranslations()

	/**
	 * Column texts and declared paths become maps, children included; other
	 * texts take the display language.
	 *
	 * @return void
	 */
	public function testAPlacementGetsMapsOnItsTranslatablePaths(): void {
		$payload = [
			'widgetId'              => 'container',
			'customTitle'           => 'News',
			'acknowledgementPrompt' => 'Read it',
			'content'               => [
				'title'      => 'Desk',
				'caption'    => 'Calm',
				'placements' => [['widgetId' => 'header', 'content' => ['title' => 'Today', 'subtitle' => 'Calm']]],
			],
		];

		$out = self::languages()->placement(payload: $payload, display: ['Calm' => 'Rustig']);

		$this->assertSame(expected: ['en' => 'News', 'nl' => 'Nieuws'], actual: $out['customTitle']);
		$this->assertSame(expected: ['en' => 'Read it', 'nl' => 'Gelezen'], actual: $out['acknowledgementPrompt']);
		$this->assertSame(expected: ['en' => 'Desk', 'nl' => 'Balie'], actual: $out['content']['title']);
		$this->assertSame(expected: 'Rustig', actual: $out['content']['caption']);
		$child = $out['content']['placements'][0]['content'];
		$this->assertSame(expected: ['en' => 'Today', 'nl' => 'Vandaag', 'de' => 'Heute'], actual: $child['title']);
		$this->assertSame(expected: ['en' => 'Calm', 'nl' => 'Rustig'], actual: $child['subtitle']);
	}//end testAPlacementGetsMapsOnItsTranslatablePaths()

	/**
	 * A container child keyed by `type`, as the seed writes a well's cards,
	 * gets maps on the paths of its own type.
	 *
	 * @return void
	 */
	public function testAChildKeyedByTypeGetsMaps(): void {
		$payload = [
			'widgetId' => 'container',
			'content'  => ['placements' => [['type' => 'stat', 'content' => ['label' => 'Desk', 'caption' => 'Calm', 'icon' => 'Inbox']]]],
		];

		$child = self::languages()->placement(payload: $payload, display: [])['content']['placements'][0]['content'];

		$this->assertSame(expected: ['en' => 'Desk', 'nl' => 'Balie'], actual: $child['label']);
		$this->assertSame(expected: ['en' => 'Calm', 'nl' => 'Rustig'], actual: $child['caption']);
		$this->assertSame(expected: 'Inbox', actual: $child['icon']);
	}//end testAChildKeyedByTypeGetsMaps()

	/**
	 * A section heading's link label is a reader text, as its title is.
	 *
	 * @return void
	 */
	public function testASectionHeadingsLinkLabelGetsAMap(): void {
		$payload = [
			'widgetId' => 'section-heading',
			'content'  => ['title' => 'Desk', 'link' => ['label' => 'News', 'href' => '/index.php/apps/launchpad/']],
		];

		$content = self::languages()->placement(payload: $payload, display: [])['content'];

		$this->assertSame(expected: ['en' => 'News', 'nl' => 'Nieuws'], actual: $content['link']['label']);
		$this->assertSame(expected: '/index.php/apps/launchpad/', actual: $content['link']['href']);
	}//end testASectionHeadingsLinkLabelGetsAMap()

	/**
	 * The value a column's row rule names is a reader text, so a badge reads
	 * it in the reader's language; the rule's condition stays as written.
	 *
	 * @return void
	 */
	public function testAColumnsValueWhenValueGetsAMap(): void {
		$payload = [
			'widgetId' => 'object-list',
			'content'  => [
				'columns' => [
					[
						'key'       => 'status',
						'label'     => 'Desk',
						'valueWhen' => [
							['when' => ['field' => 'status', 'op' => 'eq', 'value' => 'Calm'], 'value' => 'Calm'],
						],
					],
				],
			],
		];

		$rule = self::languages()->placement(payload: $payload, display: [])['content']['columns'][0]['valueWhen'][0];

		$this->assertSame(expected: ['en' => 'Calm', 'nl' => 'Rustig'], actual: $rule['value']);
		$this->assertSame(expected: 'Calm', actual: $rule['when']['value']);
	}//end testAColumnsValueWhenValueGetsAMap()

	/**
	 * A date column's deadline labels and a people strip's presence line and
	 * header link are reader texts too.
	 *
	 * @return void
	 */
	public function testDueLabelsAndThePresenceLineGetMaps(): void {
		$languages = self::languages();
		$list      = [
			'widgetId' => 'object-list',
			'content'  => [
				'columns' => [
					[
						'key'         => 'dueDate',
						'widgetProps' => ['due' => ['todayLabel' => 'Today', 'upcomingLabel' => ['one' => 'Calm', 'other' => 'News']]],
					],
				],
			],
		];
		$people    = [
			'widgetId' => 'people',
			'content'  => [
				'presenceSummaryText' => 'Desk',
				'headerLink'          => ['label' => 'News', 'lead' => 'Tab', 'href' => '/index.php/apps/calendar/'],
			],
		];

		$due   = $languages->placement(payload: $list, display: [])['content']['columns'][0]['widgetProps']['due'];
		$strip = $languages->placement(payload: $people, display: [])['content'];

		$this->assertSame(expected: ['en' => 'Today', 'nl' => 'Vandaag', 'de' => 'Heute'], actual: $due['todayLabel']);
		$this->assertSame(expected: ['en' => 'Calm', 'nl' => 'Rustig'], actual: $due['upcomingLabel']['one']);
		$this->assertSame(expected: ['en' => 'News', 'nl' => 'Nieuws'], actual: $due['upcomingLabel']['other']);
		$this->assertSame(expected: ['en' => 'Desk', 'nl' => 'Balie'], actual: $strip['presenceSummaryText']);
		$this->assertSame(expected: ['en' => 'News', 'nl' => 'Nieuws'], actual: $strip['headerLink']['label']);
		$this->assertSame(expected: ['en' => 'Tab', 'nl' => 'Tabblad'], actual: $strip['headerLink']['lead']);
		$this->assertSame(expected: '/index.php/apps/calendar/', actual: $strip['headerLink']['href']);
	}//end testDueLabelsAndThePresenceLineGetMaps()

	/**
	 * A source's per-record title and line, on Today first and on the
	 * attention list, and a column's secondary line are reader texts: each
	 * row reads them in the reader's language.
	 *
	 * @return void
	 */
	public function testRecordLinesAndASecondaryLineGetMaps(): void {
		$languages = self::languages();
		$source    = ['id' => 'a', 'title' => 'Today', 'recordTitle' => 'Desk', 'recordReason' => 'Calm', 'source' => ['schema' => 'Desk']];

		foreach (['today-first', 'attention'] as $type) {
			$out = $languages->placement(payload: ['widgetId' => $type, 'content' => ['sources' => [$source]]], display: [])['content']['sources'][0];
			$this->assertSame(expected: ['en' => 'Desk', 'nl' => 'Balie'], actual: $out['recordTitle'], message: $type);
			$this->assertSame(expected: ['en' => 'Calm', 'nl' => 'Rustig'], actual: $out['recordReason'], message: $type);
			$this->assertSame(expected: 'Desk', actual: $out['source']['schema'], message: $type);
		}

		foreach (['object-list', 'table'] as $type) {
			$payload = ['widgetId' => $type, 'content' => ['columns' => [['key' => 'title', 'secondary' => 'News']]]];
			$column  = $languages->placement(payload: $payload, display: [])['content']['columns'][0];
			$this->assertSame(expected: ['en' => 'News', 'nl' => 'Nieuws'], actual: $column['secondary'], message: $type);
			$this->assertSame(expected: 'title', actual: $column['key'], message: $type);
		}
	}//end testRecordLinesAndASecondaryLineGetMaps()

	/**
	 * The placements of each tab of a tabs widget get maps too.
	 *
	 * @return void
	 */
	public function testTabChildrenGetMaps(): void {
		$payload = [
			'widgetId' => 'tabs',
			'content'  => ['tabs' => [['title' => 'Tab', 'placements' => [['widgetId' => 'container', 'content' => ['title' => 'News']]]]]],
		];

		$tab = self::languages()->placement(payload: $payload, display: [])['content']['tabs'][0];

		$this->assertSame(expected: ['en' => 'Tab', 'nl' => 'Tabblad'], actual: $tab['title']);
		$this->assertSame(expected: ['en' => 'News', 'nl' => 'Nieuws'], actual: $tab['placements'][0]['content']['title']);
	}//end testTabChildrenGetMaps()

	/**
	 * A dashboard gets one variant per language, the source primary, an
	 * untranslated name kept.
	 *
	 * @return void
	 */
	public function testADashboardHasOneVariantPerLanguage(): void {
		$variants = self::languages()->variants(definition: ['name' => 'Today', 'description' => 'News']);

		$this->assertSame(
			expected: [
				'en' => ['name' => 'Today', 'description' => 'News', 'isPrimary' => true],
				'nl' => ['name' => 'Vandaag', 'description' => 'Nieuws', 'isPrimary' => false],
				'de' => ['name' => 'Heute', 'description' => 'News', 'isPrimary' => false],
			],
			actual: $variants
		);
	}//end testADashboardHasOneVariantPerLanguage()

	/**
	 * One language only: plain texts and one primary variant.
	 *
	 * @return void
	 */
	public function testOneLanguageKeepsPlainTexts(): void {
		$single = new DemoSeedLanguages(source: 'nl');

		$this->assertSame(expected: 'Vandaag', actual: $single->text(value: 'Vandaag'));
		$this->assertSame(
			expected: ['nl' => ['name' => 'Vandaag', 'description' => null, 'isPrimary' => true]],
			actual: $single->variants(definition: ['name' => 'Vandaag'])
		);
	}//end testOneLanguageKeepsPlainTexts()
}//end class
