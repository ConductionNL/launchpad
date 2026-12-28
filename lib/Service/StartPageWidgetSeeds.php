<?php

/**
 * StartPageWidgetSeeds
 *
 * The widgets of the organisation's start page, as board LpToday draws it:
 * the welcome banner with the organisation's tiles and the weather, what
 * needs attention today, the working day (mail, calendar, where you left
 * off), and news and colleagues.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCP\IL10N;

/**
 * The start page seed, in the seed shape of the default widget bundle.
 *
 * Every widget works on a plain Nextcloud without demo data or a case app:
 * no widget names a register, a wiki space or an organisation's own text.
 * The brand tiles are the default bundle's own tiles, so a change to their
 * look (REQ-DWB-007) reaches the start page as well.
 *
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 */
final class StartPageWidgetSeeds {
	/**
	 * The slug of the start page, which marks it as seeded by LaunchPad.
	 *
	 * @var string
	 */
	public const SLUG = 'start';

	/**
	 * The columns of the welcome banner; the brand tiles and the weather fill
	 * the rest of its row.
	 *
	 * @var int
	 */
	public const BANNER_WIDTH = 4;

	/**
	 * The columns of one brand tile beside the banner.
	 *
	 * @var int
	 */
	public const BRAND_TILE_WIDTH = 2;

	/**
	 * How many brand tiles stand beside the welcome banner.
	 *
	 * @var int
	 */
	public const BRAND_TILE_COUNT = 3;

	/**
	 * Rows of the first row (banner, brand tiles, weather): enough for the
	 * banner's kicker, greeting and date line.
	 */
	public const TOP_HEIGHT = 3;

	/**
	 * Whether a dashboard is the organisation's start page: the `default`
	 * group's dashboard with the slug `start`.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
	 */
	public static function isStartPage(Dashboard $dashboard): bool {
		return $dashboard->getSlug() === self::SLUG && $dashboard->getGroupId() === Dashboard::DEFAULT_GROUP_ID;
	}//end isStartPage()

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Translates the titles into the instance language.
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The start page seeds on a 12-column grid, in sort order.
	 *
	 * @param array<int, array<string, mixed>> $brandTiles The default bundle's tile seeds (their `tile` set).
	 * @param (callable(string): bool)|null    $isEnabled  Whether an app is enabled for anyone; null seeds every widget.
	 *
	 * @return array<int, array<string, mixed>> The seeds.
	 *
	 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
	 */
	public function seeds(array $brandTiles, ?callable $isEnabled=null): array {
		$seeds = array_merge(
			self::today(l10n: $this->l10n, brandTiles: $brandTiles),
			self::workingDay(l10n: $this->l10n, isEnabled: $isEnabled),
			self::newsAndColleagues(l10n: $this->l10n)
		);
		foreach (array_keys($seeds) as $order) {
			$seeds[$order]['sortOrder'] = $order;
		}

		return $seeds;
	}//end seeds()

	/**
	 * The content of the welcome banner (board LpIntranet's "Welkom"): the
	 * organisation as kicker, the greeting, and the date and week as its line.
	 *
	 * @param IL10N $l10n Translates the title.
	 *
	 * @return array<string, mixed> The header content.
	 *
	 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
	 */
	public static function welcomeBanner(IL10N $l10n): array {
		return [
			'title' => $l10n->t('Today'),
			'banner' => true,
			'greeting' => true,
			'showDate' => true,
			'showWeek' => true,
		];
	}//end welcomeBanner()

	/**
	 * The welcome banner with the brand tiles and the weather in its row, then
	 * what needs attention today.
	 *
	 * @param IL10N                            $l10n       Translates the titles.
	 * @param array<int, array<string, mixed>> $brandTiles The default bundle's seeds; those with a `tile` set are placed.
	 *
	 * @return array<int, array<string, mixed>> The seeds.
	 */
	private static function today(IL10N $l10n, array $brandTiles): array {
		return array_merge(
			[self::widget(type: 'header', grid: [0, 0, self::BANNER_WIDTH, self::TOP_HEIGHT], content: self::welcomeBanner(l10n: $l10n))],
			self::brandTiles(brandTiles: $brandTiles),
			[
				self::widget(type: 'weather', grid: [10, 0, 2, self::TOP_HEIGHT], content: ['location' => '', 'showActions' => false]),
				self::widget(type: 'attention', grid: [0, 3, 12, 3], content: [
					'title' => $l10n->t('First thing today'),
					'layout' => 'columns',
					'columns' => 2,
					'limit' => 2,
					'showActions' => false,
					'itemCards' => true,
				]),
			]
		);
	}//end today()

	/**
	 * The brand tiles beside the welcome banner: two-column icon tiles, each
	 * its own widget (board LpToday).
	 *
	 * @param array<int, array<string, mixed>> $brandTiles The default bundle's seeds; those with a `tile` set are placed.
	 *
	 * @return array<int, array<string, mixed>> The seeds.
	 */
	private static function brandTiles(array $brandTiles): array {
		$seeds  = [];
		$column = self::BANNER_WIDTH;
		foreach ($brandTiles as $brand) {
			if (($brand['tile'] ?? null) === null || count($seeds) >= self::BRAND_TILE_COUNT) {
				continue;
			}

			$seeds[] = [
				'widgetId' => 'tile',
				'gridX' => $column,
				'gridY' => 0,
				'gridWidth' => self::BRAND_TILE_WIDTH,
				'gridHeight' => self::TOP_HEIGHT,
				'sortOrder' => 0,
				// Icon only: the name stays the tooltip and accessible name (REQ-ICT-001).
				'content' => ['iconOnly' => true],
				'tile' => $brand['tile'],
			];
			$column += self::BRAND_TILE_WIDTH;
		}

		return $seeds;
	}//end brandTiles()

	/**
	 * The working day: with Unread mail when the Mail app is enabled, or when nothing is checked.
	 *
	 * @param IL10N                         $l10n      Translates the titles.
	 * @param (callable(string): bool)|null $isEnabled Whether an app is enabled for anyone; null seeds every widget.
	 *
	 * @return array<int, array<string, mixed>> The seeds.
	 */
	private static function workingDay(IL10N $l10n, ?callable $isEnabled): array {
		$mailAnswer = true;
		if ($isEnabled !== null) {
			$mailAnswer = $isEnabled('mail');
		}

		if ($mailAnswer === true) {
			return self::workingDayWithMail(l10n: $l10n);
		}

		return self::workingDayWithoutMail(l10n: $l10n);
	}//end workingDay()

	/**
	 * The working day with the Mail app: unread mail, today's calendar and recent work.
	 *
	 * @param IL10N $l10n Translates the titles.
	 *
	 * @return array<int, array<string, mixed>> The seeds.
	 */
	private static function workingDayWithMail(IL10N $l10n): array {
		$mail = self::widget(type: 'nc-widget', grid: [0, 7, 4, 7], title: $l10n->t('Unread mail'), content: [
			'widgetId' => 'mail-unread',
			'displayMode' => 'vertical',
			'showActions' => false,
			'showHeader' => false,
		]);

		return self::workingDayRow(
			l10n: $l10n,
			layout: new WorkingDayLayout(heading: $l10n->t('Mail, calendar and where you left off'), lead: [$mail], width: 4, column: 4)
		);
	}//end workingDayWithMail()

	/**
	 * The working day without the Mail app: the calendar and recent work share the row (#3439).
	 *
	 * @param IL10N $l10n Translates the titles.
	 *
	 * @return array<int, array<string, mixed>> The seeds.
	 */
	private static function workingDayWithoutMail(IL10N $l10n): array {
		return self::workingDayRow(
			l10n: $l10n,
			layout: new WorkingDayLayout(heading: $l10n->t('Calendar and where you left off'), lead: [], width: 6, column: 0)
		);
	}//end workingDayWithoutMail()

	/**
	 * The working day's heading, the leading seeds, today's calendar and recent work.
	 *
	 * @param IL10N            $l10n   Translates the titles.
	 * @param WorkingDayLayout $layout The heading, the leading seeds and where the calendar and recent work stand.
	 *
	 * @return array<int, array<string, mixed>> The seeds.
	 */
	private static function workingDayRow(IL10N $l10n, WorkingDayLayout $layout): array {
		return [
			self::heading(grid: [0, 6, 12, 1], title: $l10n->t('At work today'), description: $layout->heading),
			...$layout->lead,
			self::calendarToday(l10n: $l10n, layout: $layout),
			self::recentWork(l10n: $l10n, layout: $layout),
		];
	}//end workingDayRow()

	/**
	 * Today's calendar, as an agenda list of the personal calendar.
	 *
	 * @param IL10N            $l10n   Translates the title.
	 * @param WorkingDayLayout $layout Where the calendar stands.
	 *
	 * @return array<string, mixed> The seed.
	 */
	private static function calendarToday(IL10N $l10n, WorkingDayLayout $layout): array {
		return self::widget(type: 'calendar', grid: [$layout->column, 7, $layout->width, 7], title: $l10n->t('Calendar today'), content: [
			'viewMode' => 'agenda',
			'daysAhead' => 0,
			'internalCalendars' => ['personal'],
			'externalIcsUrls' => [],
			'showActions' => false,
			'agendaLayout' => 'list',
		]);
	}//end calendarToday()

	/**
	 * Recent work, right of the calendar.
	 *
	 * @param IL10N            $l10n   Translates the title.
	 * @param WorkingDayLayout $layout Where the calendar stands; recent work follows it.
	 *
	 * @return array<string, mixed> The seed.
	 */
	private static function recentWork(IL10N $l10n, WorkingDayLayout $layout): array {
		$grid = [($layout->column + $layout->width), 7, $layout->width, 7];

		return self::widget(type: 'recent-work', grid: $grid, title: $l10n->t('Pick up where you left off'), content: [
			'limit' => 6,
			'showActions' => false,
			'apps' => ['files', 'deck', 'dav'],
		]);
	}//end recentWork()

	/**
	 * The organisation's news and its people.
	 *
	 * @param IL10N $l10n Translates the titles.
	 *
	 * @return array<int, array<string, mixed>> The seeds.
	 */
	private static function newsAndColleagues(IL10N $l10n): array {
		$description = $l10n->t('The organisation\'s news and who works here');

		return [
			self::heading(grid: [0, 14, 12, 1], title: $l10n->t('News and colleagues'), description: $description),
			self::widget(
				type: 'announcements',
				grid: [0, 15, 6, 5],
				title: $l10n->t('News'),
				content: ['category' => '', 'limit' => 4, 'showActions' => false]
			),
			self::widget(type: 'people', grid: [6, 15, 6, 5], title: $l10n->t('Find a colleague'), content: [
				'layout' => 'list',
				'filters' => [],
				'excludeDisabled' => true,
				'sortBy' => 'displayName',
				'columns' => 2,
				'showActions' => false,
			]),
		];
	}//end newsAndColleagues()

	/**
	 * One widget seed.
	 *
	 * @param string               $type    The widget type.
	 * @param array<int, int>      $grid    x, y, width, height.
	 * @param array<string, mixed> $content The widget content.
	 * @param string|null          $title   The card title, or null for none.
	 *
	 * @return array<string, mixed> The seed.
	 */
	private static function widget(string $type, array $grid, array $content, ?string $title=null): array {
		$seed = [
			'widgetId' => $type,
			'gridX' => $grid[0],
			'gridY' => $grid[1],
			'gridWidth' => $grid[2],
			'gridHeight' => $grid[3],
			'sortOrder' => 0,
			'tile' => null,
			'showTitle' => 0,
			'content' => $content,
		];
		if ($title !== null) {
			$seed['showTitle'] = 1;
			$seed['customTitle'] = $title;
			$seed['content']['title'] = $title;
		}

		return $seed;
	}//end widget()

	/**
	 * A section heading seed.
	 *
	 * @param array<int, int> $grid        x, y, width, height.
	 * @param string          $title       The heading.
	 * @param string          $description The line under it.
	 *
	 * @return array<string, mixed> The seed.
	 */
	private static function heading(array $grid, string $title, string $description): array {
		return self::widget(type: 'section-heading', grid: $grid, content: ['title' => $title, 'description' => $description]);
	}//end heading()
}//end class
