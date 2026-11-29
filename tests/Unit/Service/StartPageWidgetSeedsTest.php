<?php

/**
 * StartPageWidgetSeeds test
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\StartPageWidgetSeeds;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * The start page follows board LpVandaag and works on a plain Nextcloud.
 *
 * @covers \OCA\LaunchPad\Service\StartPageWidgetSeeds
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 */
class StartPageWidgetSeedsTest extends TestCase {

	/**
	 * The strings the seeds asked to translate.
	 *
	 * @var array<int, string>
	 */
	private array $translated = [];

	/**
	 * The board's order: the welcome banner with the brand tiles and the
	 * weather, today's attention, the working day, news and colleagues, then
	 * the apps.
	 *
	 * @return void
	 */
	public function testTheStartPageFollowsTheBoard(): void {
		$seeds = $this->seeds();

		$this->assertSame(
			expected: [
				'header', 'tile', 'tile', 'tile', 'weather', 'attention',
				'section-heading', 'nc-widget', 'calendar', 'recent-work',
				'section-heading', 'announcements', 'people', 'section-heading',
				'tile', 'tile', 'tile', 'tile', 'tile', 'tile',
			],
			actual: array_column($seeds, 'widgetId')
		);
		$this->assertSame(expected: range(0, 19), actual: array_column($seeds, 'sortOrder'));
		$this->assertSame(expected: 'mail-unread', actual: $seeds[7]['content']['widgetId']);
		$this->assertSame(
			expected: ['Conduction', 'Sendent', 'Nextcloud'],
			actual: array_column(array_column(array_slice($seeds, 1, 3), 'tile'), 'title')
		);
	}//end testTheStartPageFollowsTheBoard()

	/**
	 * "My apps" is one row of square single App or link tiles, no well
	 * (board LpVandaag), each in its own column under the heading.
	 *
	 * @return void
	 */
	public function testMyAppsIsOneRowOfSingleAppTiles(): void {
		$tiles = array_slice($this->seeds(), 14, 6);

		$this->assertNotContains(needle: 'container', haystack: array_column($this->seeds(), 'widgetId'));
		$apps = array_column(array_column($tiles, 'content'), 'appId');
		$this->assertSame(expected: ['files', 'mail', 'calendar', 'spreed', 'contacts', 'deck'], actual: $apps);
		$this->assertSame(expected: range(0, 5), actual: array_column($tiles, 'gridX'));
		$this->assertSame(expected: [20], actual: array_values(array_unique(array_column($tiles, 'gridY'))));
		foreach ($tiles as $tile) {
			$this->assertSame(expected: 'tile', actual: $tile['widgetId']);
			$this->assertSame(expected: 'app', actual: $tile['content']['mode']);
			$this->assertSame(expected: [1, 2], actual: [$tile['gridWidth'], $tile['gridHeight']]);
		}
	}//end testMyAppsIsOneRowOfSingleAppTiles()

	/**
	 * The welcome banner takes seven columns of the first row; the brand tiles
	 * stand beside it as square single-cell tiles, then the weather (board
	 * LpVandaag with the screens welcome banner).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
	 */
	public function testTheWelcomeBannerSharesItsRowWithTheBrandTilesAndTheWeather(): void {
		$seeds = $this->seeds();
		$row   = array_slice($seeds, 0, 5);

		$this->assertSame(
			expected: [[0, 7], [7, 1], [8, 1], [9, 1], [10, 2]],
			actual: array_map(static fn (array $seed): array => [$seed['gridX'], $seed['gridWidth']], $row)
		);
		foreach ($row as $seed) {
			$this->assertSame(expected: [0, 2], actual: [$seed['gridY'], $seed['gridHeight']]);
		}

		foreach (array_slice($row, 1, 3) as $tile) {
			$this->assertSame(expected: ['iconOnly' => true], actual: $tile['content']);
		}

		$this->assertSame(
			expected: ['title' => 'Today', 'banner' => true, 'greeting' => true, 'showDate' => true, 'showWeek' => true],
			actual: $seeds[0]['content']
		);
		$this->assertNotContains(needle: 'Working together', haystack: array_column(array_column($seeds, 'content'), 'title'));
	}//end testTheWelcomeBannerSharesItsRowWithTheBrandTilesAndTheWeather()

	/**
	 * Only enabled apps get a tile; LaunchPad never does.
	 *
	 * @return void
	 */
	public function testMyAppsOnlyNamesEnabledApps(): void {
		$enabled = ['files', 'deck', 'launchpad', 'notes'];
		$apps = StartPageWidgetSeeds::myApps(isEnabled: static fn (string $id): bool => in_array($id, $enabled, true));

		$this->assertSame(expected: ['files', 'deck', 'notes'], actual: $apps);
		$seeds = StartPageWidgetSeeds::seeds(l10n: $this->l10n(), brandTiles: [], appIds: $apps);
		$this->assertSame(expected: ['files', 'deck', 'notes'], actual: array_values(array_filter(array_column(array_column($seeds, 'content'), 'appId'))));
	}//end testMyAppsOnlyNamesEnabledApps()

	/**
	 * Every placement sits inside the 12 columns and none overlaps another.
	 *
	 * @return void
	 */
	public function testPlacementsFitTheGridWithoutOverlap(): void {
		$cells = [];
		foreach ($this->seeds() as $index => $seed) {
			$this->assertGreaterThanOrEqual(expected: 0, actual: $seed['gridX']);
			$this->assertLessThanOrEqual(expected: 12, actual: ($seed['gridX'] + $seed['gridWidth']));
			for ($x = $seed['gridX']; $x < $seed['gridX'] + $seed['gridWidth']; $x++) {
				for ($y = $seed['gridY']; $y < $seed['gridY'] + $seed['gridHeight']; $y++) {
					$this->assertArrayNotHasKey(key: $x.':'.$y, array: $cells, message: 'seed '.$index.' overlaps');
					$cells[$x.':'.$y] = true;
				}
			}
		}
	}//end testPlacementsFitTheGridWithoutOverlap()

	/**
	 * No seed names a register, a wiki space or an organisation's own text,
	 * and every visible title is translated.
	 *
	 * @return void
	 */
	public function testNothingIsDemoContentAndEveryTitleIsTranslated(): void {
		$seeds = $this->seeds();
		$encoded = (string)json_encode($seeds);
		$this->assertStringNotContainsString(needle: 'register', haystack: $encoded);
		$this->assertStringNotContainsString(needle: 'dossiq', haystack: $encoded);
		$this->assertStringNotContainsString(needle: 'Zuiddrecht', haystack: $encoded);

		foreach ($seeds as $seed) {
			if (isset($seed['customTitle']) === true) {
				$this->assertSame(expected: 1, actual: $seed['showTitle']);
				$this->assertContains(needle: $seed['customTitle'], haystack: $this->translated);
			}

			if ($seed['widgetId'] === 'section-heading') {
				$this->assertSame(expected: 0, actual: $seed['showTitle']);
				$this->assertContains(needle: $seed['content']['title'], haystack: $this->translated);
				$this->assertContains(needle: $seed['content']['description'], haystack: $this->translated);
			}
		}
	}//end testNothingIsDemoContentAndEveryTitleIsTranslated()

	/**
	 * Without brand tiles the start page still seeds, just without them.
	 *
	 * @return void
	 */
	public function testWithoutBrandTilesTheRestStays(): void {
		$seeds = StartPageWidgetSeeds::seeds(l10n: $this->l10n(), brandTiles: [['widgetId' => 'files', 'tile' => null]]);

		$this->assertCount(expectedCount: 17, haystack: $seeds);
		$this->assertSame(expected: [], actual: array_filter(array_column($seeds, 'tile')));
	}//end testWithoutBrandTilesTheRestStays()

	/**
	 * The seeds with the three brand tiles of the default bundle.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function seeds(): array {
		$brands = [];
		foreach (['Conduction', 'Sendent', 'Nextcloud'] as $title) {
			$brands[] = ['widgetId' => 'tile', 'tile' => ['title' => $title]];
		}

		$brands[] = ['widgetId' => 'files', 'tile' => null];

		return StartPageWidgetSeeds::seeds(l10n: $this->l10n(), brandTiles: $brands);
	}//end seeds()

	/**
	 * An IL10N that records what it translates and answers unchanged.
	 *
	 * @return IL10N
	 */
	private function l10n(): IL10N {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(function (string $text): string {
			$this->translated[] = $text;
			return $text;
		});

		return $l10n;
	}//end l10n()
}//end class
