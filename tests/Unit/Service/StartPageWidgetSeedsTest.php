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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The start page follows board LpToday and works on a plain Nextcloud.
 *
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 */
#[CoversClass(\OCA\LaunchPad\Service\StartPageWidgetSeeds::class)]
#[UsesClass(\OCA\LaunchPad\Service\WorkingDayLayout::class)]
class StartPageWidgetSeedsTest extends TestCase {

	/**
	 * The strings the seeds asked to translate.
	 *
	 * @var array<int, string>
	 */
	private array $translated = [];

	/**
	 * The board's order: the welcome banner with the brand tiles and the
	 * weather, today's attention, the working day, and news and colleagues;
	 * no apps bar at the bottom.
	 *
	 * @return void
	 */
	public function testTheStartPageFollowsTheBoard(): void {
		$seeds = $this->seeds();

		$this->assertSame(
			expected: [
				'header', 'tile', 'tile', 'tile', 'weather', 'attention',
				'section-heading', 'nc-widget', 'calendar', 'recent-work',
				'section-heading', 'announcements', 'people',
			],
			actual: array_column($seeds, 'widgetId')
		);
		$this->assertSame(expected: range(0, 12), actual: array_column($seeds, 'sortOrder'));
		$this->assertSame(expected: 'mail-unread', actual: $seeds[7]['content']['widgetId']);
		$this->assertSame(
			expected: ['Conduction', 'Sendent', 'Nextcloud'],
			actual: array_column(array_column(array_slice($seeds, 1, 3), 'tile'), 'title')
		);
	}//end testTheStartPageFollowsTheBoard()

	/**
	 * The welcome banner takes four columns of the first row; the brand tiles
	 * stand beside it two columns each, then the weather (board LpToday).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
	 */
	public function testTheWelcomeBannerSharesItsRowWithTheBrandTilesAndTheWeather(): void {
		$seeds = $this->seeds();
		$row   = array_slice($seeds, 0, 5);

		$this->assertSame(
			expected: [[0, 4], [4, 2], [6, 2], [8, 2], [10, 2]],
			actual: array_map(static fn (array $seed): array => [$seed['gridX'], $seed['gridWidth']], $row)
		);
		foreach ($row as $seed) {
			$this->assertSame(expected: [0, 3], actual: [$seed['gridY'], $seed['gridHeight']]);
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
	 * Every placement sits inside the 12 columns and none overlaps another.
	 *
	 * @return void
	 */
	public function testPlacementsFitTheGridWithoutOverlap(): void {
		$cells = [];
		foreach ($this->seeds() as $index => $seed) {
			$this->assertGreaterThanOrEqual(minimum: 0, actual: $seed['gridX']);
			$this->assertLessThanOrEqual(maximum: 12, actual: ($seed['gridX'] + $seed['gridWidth']));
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
		$seeds = (new StartPageWidgetSeeds(l10n: $this->l10n()))->seeds(brandTiles: [['widgetId' => 'files', 'tile' => null]]);

		$this->assertCount(expectedCount: 10, haystack: $seeds);
		$this->assertSame(expected: [], actual: array_filter(array_column($seeds, 'tile')));
	}//end testWithoutBrandTilesTheRestStays()

	/**
	 * Without the Mail app no Unread mail is seeded; the calendar and recent
	 * work share the row, and the heading no longer names mail (#3439).
	 *
	 * @return void
	 */
	public function testWithoutTheMailAppNoUnreadMailIsSeeded(): void {
		$seeds = (new StartPageWidgetSeeds(l10n: $this->l10n()))->seeds(
			brandTiles: [],
			isEnabled: static fn (string $appId): bool => $appId !== 'mail'
		);

		$this->assertNotContains(needle: 'nc-widget', haystack: array_column($seeds, 'widgetId'));
		$byType = array_column($seeds, null, 'widgetId');
		$this->assertSame(expected: [0, 7, 6, 7], actual: $this->grid(seed: $byType['calendar']));
		$this->assertSame(expected: [6, 7, 6, 7], actual: $this->grid(seed: $byType['recent-work']));
		$headings = array_values(array_filter($seeds, static fn (array $seed): bool => $seed['widgetId'] === 'section-heading'));
		$this->assertSame(expected: 'Calendar and where you left off', actual: $headings[0]['content']['description']);
		$this->assertSame(expected: range(0, count($seeds) - 1), actual: array_column($seeds, 'sortOrder'));
	}//end testWithoutTheMailAppNoUnreadMailIsSeeded()

	/**
	 * With the Mail app enabled, Unread mail is seeded as on the board.
	 *
	 * @return void
	 */
	public function testWithTheMailAppUnreadMailIsSeeded(): void {
		$seeds = (new StartPageWidgetSeeds(l10n: $this->l10n()))->seeds(brandTiles: [], isEnabled: static fn (string $appId): bool => true);

		$this->assertContains(needle: 'nc-widget', haystack: array_column($seeds, 'widgetId'));
	}//end testWithTheMailAppUnreadMailIsSeeded()

	/**
	 * The calendar card shows its header, and the card alone decides the
	 * calendar's own title: the content stores no `showTitle` (#3441).
	 *
	 * @return void
	 */
	public function testTheCalendarShowsOneTitle(): void {
		$calendar = array_column($this->seeds(), null, 'widgetId')['calendar'];

		$this->assertSame(expected: 1, actual: $calendar['showTitle']);
		$this->assertArrayNotHasKey(key: 'showTitle', array: $calendar['content']);
	}//end testTheCalendarShowsOneTitle()

	/**
	 * A seed's x, y, width and height.
	 *
	 * @param array<string, mixed> $seed The seed.
	 *
	 * @return array<int, int>
	 */
	private function grid(array $seed): array {
		return [$seed['gridX'], $seed['gridY'], $seed['gridWidth'], $seed['gridHeight']];
	}//end grid()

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

		return (new StartPageWidgetSeeds(l10n: $this->l10n()))->seeds(brandTiles: $brands);
	}//end seeds()

	/**
	 * An IL10N that records what it translates and answers unchanged.
	 *
	 * @return IL10N
	 */
	private function l10n(): IL10N {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(function (string $text): string {
			$this->translated[] = $text;
			return $text;
		});

		return $l10n;
	}//end l10n()
}//end class
