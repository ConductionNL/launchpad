<?php

/**
 * DemoSeedScenarioFactsTest
 *
 * The demo-seed scenarios that state a fact of a seed file: the Zuiddrecht
 * Start dashboard's title options, its cards that keep their own height and
 * its four count cards, and the kvk team lead's Team vandaag list.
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
 * @spec openspec/specs/demo-seed/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use PHPUnit\Framework\TestCase;

/**
 * Reads the seed files the demo-seed scenarios name.
 */
class DemoSeedScenarioFactsTest extends TestCase {

	/**
	 * The folder of the seed files.
	 *
	 * @var string
	 */
	private const SEEDS = __DIR__ . '/../../../data/demo-seed/';

	/**
	 * The widgets of one dashboard of a seed, by the dashboard's name.
	 *
	 * @param string $seed The seed file name without `.json`.
	 * @param string $name The dashboard name.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function widgetsOf(string $seed, string $name): array {
		$data = json_decode(json: (string)file_get_contents(self::SEEDS . $seed . '.json'), associative: true);
		foreach ($data['dashboards'] as $dashboard) {
			if ($dashboard['name'] === $name) {
				return $dashboard['widgets'];
			}
		}

		self::fail(message: 'No dashboard ' . $name . ' in ' . $seed);
	}//end widgetsOf()

	/**
	 * The widgets of one type on the zuiddrecht Start dashboard.
	 *
	 * @param string $type The widget type.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function startWidgets(string $type): array {
		return array_values(
			array_filter(
				self::widgetsOf(seed: 'zuiddrecht-boards', name: 'Start'),
				static fn (array $widget): bool => $widget['widgetId'] === $type
			)
		);
	}//end startWidgets()

	/**
	 * The kvk team lead's "Team vandaag" placement.
	 *
	 * @return array<string, mixed>
	 */
	private static function teamToday(): array {
		foreach (self::widgetsOf(seed: 'kvk-boards', name: 'Mijn team') as $widget) {
			if (($widget['customTitle'] ?? null) === 'Team vandaag') {
				return $widget;
			}
		}

		self::fail(message: 'No Team vandaag placement on Mijn team');
	}//end teamToday()

	/**
	 * The Start dashboard's title carries the board's offset and gap.
	 *
	 * @return void
	 * @spec openspec/specs/demo-seed/spec.md#requirement-the-zuiddrecht-start-dashboards-title-sits-at-the-boards-height
	 */
	public function testTheTitleOptionsAreSeeded(): void {
		$content = self::startWidgets(type: 'header')[0]['content'];

		$this->assertSame(expected: -16, actual: $content['blockOffset']);
		$this->assertSame(expected: 6, actual: $content['textGap']);
	}//end testTheTitleOptionsAreSeeded()

	/**
	 * The attention, stat, calendar, recent-work and announcements cards keep
	 * the height of their content.
	 *
	 * @return void
	 * @spec openspec/specs/demo-seed/spec.md#requirement-the-zuiddrecht-start-dashboards-cards-keep-the-height-of-their-content
	 */
	public function testTheCardsAreSeededToKeepTheirOwnHeight(): void {
		foreach (['attention', 'stat', 'calendar', 'recent-work', 'announcements'] as $type) {
			$widgets = self::startWidgets(type: $type);
			$this->assertNotSame(expected: [], actual: $widgets, message: $type);
			foreach ($widgets as $widget) {
				$this->assertTrue(condition: $widget['content']['sizeToContent'], message: $type);
			}
		}
	}//end testTheCardsAreSeededToKeepTheirOwnHeight()

	/**
	 * The Start dashboard holds four count cards: dossiq, pipelinq, decidiq and Tasks.
	 *
	 * @return void
	 * @spec openspec/specs/demo-seed/spec.md#requirement-the-zuiddrecht-start-dashboard-shows-one-count-card-per-app-under-my-work
	 */
	public function testTheFourCardsAreSeeded(): void {
		$labels = array_map(
			static fn (array $widget): string => explode(separator: ' · ', string: $widget['content']['label'])[0],
			self::startWidgets(type: 'stat')
		);

		$this->assertSame(expected: ['dossiq', 'pipelinq', 'decidiq', 'Tasks'], actual: $labels);
	}//end testTheFourCardsAreSeeded()

	/**
	 * The count cards carry the board's labels.
	 *
	 * @return void
	 * @spec openspec/specs/demo-seed/spec.md#requirement-the-zuiddrecht-start-dashboards-my-work-cards-follow-the-boards-card-layout
	 */
	public function testTheCardsAreSeededWithTheBoardLabels(): void {
		$this->assertSame(
			expected: ['dossiq · Cases', 'pipelinq · Customer contact', 'decidiq · Decision-making', 'Tasks · From all apps'],
			actual: array_map(static fn (array $widget): string => $widget['content']['label'], self::startWidgets(type: 'stat'))
		);
	}//end testTheCardsAreSeededWithTheBoardLabels()

	/**
	 * The dossiq card counts the open cases of register dossiq, schema case.
	 *
	 * @return void
	 * @spec openspec/specs/demo-seed/spec.md#requirement-the-zuiddrecht-start-dashboard-shows-one-count-card-per-app-under-my-work
	 */
	public function testTheDossiqCardCountsLive(): void {
		$source = self::startWidgets(type: 'stat')[0]['content']['source'];

		$this->assertSame(
			expected: ['register' => 'dossiq', 'schema' => 'case', 'metric' => 'count'],
			actual: array_intersect_key($source, array_flip(['register', 'schema', 'metric']))
		);
	}//end testTheDossiqCardCountsLive()

	/**
	 * Calendar today is a list with its link in the header.
	 *
	 * @return void
	 * @spec openspec/specs/demo-seed/spec.md#requirement-the-zuiddrecht-start-dashboard-draws-calendar-today-as-a-ruled-time-list
	 */
	public function testTheCalendarIsSeededAsAListWithAHeaderLink(): void {
		$content = self::startWidgets(type: 'calendar')[0]['content'];

		$this->assertSame(expected: 'list', actual: $content['agendaLayout']);
		$this->assertSame(expected: 'header', actual: $content['headerLink']['placement']);
	}//end testTheCalendarIsSeededAsAListWithAHeaderLink()

	/**
	 * Team vandaag names its seven people in the board's order and shows
	 * organisation and status.
	 *
	 * @return void
	 * @spec openspec/specs/demo-seed/spec.md#requirement-team-vandaag-lists-team-registratie-in-the-boards-order
	 */
	public function testTeamTodayListsSevenInOrder(): void {
		$content = self::teamToday()['content'];

		$this->assertSame(
			expected: ['sanne.verhoeven', 'yusuf.demir', 'iris.brouwer', 'petra.kwakman', 'lotte.degraaf', 'noor.elidrissi', 'thomas.akkerman'],
			actual: $content['order']
		);
		$this->assertSame(expected: 7, actual: $content['limit']);
		$this->assertSame(expected: ['organisation' => true, 'status' => true], actual: $content['showFields']);
	}//end testTeamTodayListsSevenInOrder()

	/**
	 * Team vandaag draws initials rows with the board's row padding.
	 *
	 * @return void
	 * @spec openspec/specs/demo-seed/spec.md#requirement-the-kvk-team-leads-team-vandaag-list-draws-initials-rows
	 */
	public function testTeamTodayDrawsInitialsRows(): void {
		$placement = self::teamToday();

		$this->assertSame(expected: 'initials', actual: $placement['content']['listAvatar']);
		$this->assertSame(expected: '9px 0', actual: $placement['styleConfig']['cssVars']['--cn-people-list-row-padding']);
	}//end testTeamTodayDrawsInitialsRows()

	/**
	 * The one placement of a widget type on a seed's dashboard.
	 *
	 * @param string $seed The seed file name without `.json`.
	 * @param string $name The dashboard name.
	 * @param string $type The widget type.
	 *
	 * @return array<string, mixed> The placement's content.
	 */
	private static function contentOf(string $seed, string $name, string $type): array {
		$found = array_values(
			array_filter(self::widgetsOf(seed: $seed, name: $name), static fn (array $widget): bool => ($widget['widgetId'] ?? null) === $type)
		);
		self::assertCount(expectedCount: 1, haystack: $found, message: $type . ' on ' . $name);

		return $found[0]['content'];
	}//end contentOf()

	/**
	 * The zuiddrecht Today Wiki is compact, with the board's "Recently viewed" heading.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-seed/spec.md#requirement-todays-wiki-is-compact
	 */
	public function testTheTodayWikiIsCompact(): void {
		$wiki = self::contentOf(seed: 'zuiddrecht-boards', name: 'Today', type: 'wiki-pages');
		$this->assertSame(expected: 'compact', actual: $wiki['layout']);
		$this->assertSame(expected: 'Recently viewed', actual: $wiki['recentTitle']);
	}//end testTheTodayWikiIsCompact()

	/**
	 * Without a wiki, the zuiddrecht Today Wiki shows the board's three favourites and three recent pages.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-seed/spec.md#requirement-the-zuiddrecht-today-wiki-shows-the-boards-pages-without-a-wiki
	 */
	public function testTheTodayWikiCarriesTheBoardsPages(): void {
		$pages = self::contentOf(seed: 'zuiddrecht-boards', name: 'Today', type: 'wiki-pages')['pagesWhenNotConnected'];
		$this->assertCount(expectedCount: 3, haystack: $pages['favourites']);
		$this->assertCount(expectedCount: 3, haystack: $pages['recent']);
	}//end testTheTodayWikiCarriesTheBoardsPages()

	/**
	 * The kvk Dashboard's Recente bestanden lists three files and no "Show all".
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-seed/spec.md#requirement-recente-bestanden-shows-the-boards-three-files
	 */
	public function testRecentFilesListsThree(): void {
		$files = array_values(
			array_filter(
				self::widgetsOf(seed: 'kvk-boards', name: 'Dashboard'),
				static fn (array $widget): bool => ($widget['customTitle'] ?? null) === 'Recente bestanden'
			)
		);
		$this->assertCount(expectedCount: 1, haystack: $files);
		$this->assertSame(expected: 3, actual: $files[0]['content']['limit']);
		$this->assertFalse(condition: $files[0]['content']['showAll']);
	}//end testRecentFilesListsThree()

	/**
	 * Every placement of a seed whose title is the given one.
	 *
	 * @param string $seed  The seed file name without `.json`.
	 * @param string $title The placement's custom title.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function titled(string $seed, string $title): array {
		$data  = json_decode(json: (string)file_get_contents(self::SEEDS . $seed . '.json'), associative: true);
		$found = [];
		foreach ($data['dashboards'] as $dashboard) {
			foreach ($dashboard['widgets'] as $widget) {
				if (($widget['customTitle'] ?? null) === $title) {
					$found[] = $widget;
				}
			}
		}

		return $found;
	}//end titled()

	/**
	 * The zuiddrecht Today's unread mail draws initials tiles.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-seed/spec.md#requirement-todays-unread-mail-shows-initials-tiles
	 */
	public function testTodaysUnreadMailShowsInitials(): void {
		// The unread mail is Nextcloud's dashboard widget `mail-unread`, placed through nc-widget.
		$mail = array_values(
			array_filter(
				self::widgetsOf(seed: 'zuiddrecht-boards', name: 'Today'),
				static fn (array $widget): bool => ($widget['content']['widgetId'] ?? null) === 'mail-unread'
			)
		);
		$this->assertCount(expectedCount: 1, haystack: $mail);
		$this->assertSame(expected: 'initials', actual: $mail[0]['content']['itemIcon']);
	}//end testTodaysUnreadMailShowsInitials()

	/**
	 * Every zuiddrecht "New colleagues" list draws picture placeholders.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-seed/spec.md#requirement-new-colleagues-show-picture-placeholders
	 */
	public function testNewColleaguesShowPictures(): void {
		$lists = self::titled(seed: 'zuiddrecht-boards', title: 'New colleagues');
		$this->assertCount(expectedCount: 2, haystack: $lists);
		foreach ($lists as $list) {
			$this->assertSame(expected: 'people', actual: $list['widgetId']);
			$this->assertSame(expected: 'picture', actual: $list['content']['listAvatar']);
		}
	}//end testNewColleaguesShowPictures()

	/**
	 * The kvk team strip holds the board's four spacing values.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-seed/spec.md#requirement-the-kvk-registratie-team-strip-starts-its-initials-after-the-presence-line
	 */
	public function testTheTeamStripHoldsTheBoardSpacing(): void {
		$strips = self::titled(seed: 'kvk-boards', title: 'Team registratie Utrecht');
		$this->assertCount(expectedCount: 1, haystack: $strips);
		$vars = $strips[0]['styleConfig']['cssVars'];
		$this->assertSame(
			expected: ['0', '-6px', '18px 22px', '14px'],
			actual: [
				$vars['--cn-widget-single-row-title-grow'],
				$vars['--cn-widget-single-row-body-offset'],
				$vars['--cn-widget-single-row-padding'],
				$vars['--cn-widget-head-note-font-size'],
			]
		);
	}//end testTheTeamStripHoldsTheBoardSpacing()

	/**
	 * The kvk registratie "Snel naar" tiles draw the board's glyphs: Werkvoorraad three lines with the last one
	 * short (Material Design `text`), Afspraken balie a plain calendar (`calendar-blank-outline`, no check or
	 * dot) and Tarieven 2026 a currency sign with a vertical stroke (`currency-usd`).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-seed/spec.md#requirement-the-kvk-registratie-quick-tiles-draw-the-boards-glyphs
	 */
	public function testTheKvkQuickTilesDrawTheBoardGlyphs(): void {
		$icons = [];
		foreach (self::widgetsOf(seed: 'kvk-boards', name: 'Vandaag') as $widget) {
			if ($widget['widgetId'] !== 'links') {
				continue;
			}

			foreach ($widget['content']['sections'] ?? [] as $section) {
				foreach ($section['links'] ?? [] as $link) {
					$icons[$link['label']] = $link['icon'] ?? '';
				}
			}
		}

		// Material Design `text`: a full line at 6-8, a full line at 11-13 and a line to x=12 at 16-18.
		$this->assertSame(
			expected: 'M21,6V8H3V6H21M3,18H12V16H3V18M3,13H21V11H3V13Z',
			actual: $icons['Werkvoorraad'] ?? null
		);
		// Material Design `calendar-blank-outline`: the frame, its rings and the header band only.
		$this->assertSame(
			expected: 'M19 3H18V1H16V3H8V1H6V3H5C3.89 3 3 3.9 3 5V19C3 20.11 3.9 21 5 21H19C20.11 21 21 20.11 21 19V5C21 3.'
				.'9 20.11 3 19 3M19 19H5V9H19V19M19 7H5V5H19V7Z',
			actual: $icons['Afspraken balie'] ?? null
		);
		// Material Design `currency-usd`: the S with its stroke above (V3) and below (V21).
		$this->assertSame(
			expected: 'M7,15H9C9,16.08 10.37,17 12,17C13.63,17 15,16.08 15,15C15,13.9 13.96,13.5 11.76,12.97C9.64,12.44 7,1'
				.'1.78 7,9C7,7.21 8.47,5.69 10.5,5.18V3H13.5V5.18C15.53,5.69 17,7.21 17,9H15C15,7.92 13.63,7 12,7C10.3'
				.'7,7 9,7.92 9,9C9,10.1 10.04,10.5 12.24,11.03C14.36,11.56 17,12.22 17,15C17,16.79 15.53,18.31 13.5,18'
				.'.82V21H10.5V18.82C8.47,18.31 7,16.79 7,15Z',
			actual: $icons['Tarieven 2026'] ?? null
		);
	}//end testTheKvkQuickTilesDrawTheBoardGlyphs()

	/**
	 * The kvk registratie top cards keep their content's height and the "Snel naar" heading clears them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-seed/spec.md#requirement-the-kvk-registratie-top-blocks-keep-the-height-of-their-content
	 */
	public function testTheKvkTopBlocksKeepTheirContentHeight(): void {
		$widgets = self::widgetsOf(seed: 'kvk-boards', name: 'Vandaag');
		foreach (['Vandaag eerst', 'Mijn werkvoorraad', 'Agenda'] as $title) {
			$cards = array_values(
				array_filter(
					$widgets,
					static fn (array $widget): bool => ($widget['customTitle'] ?? null) === $title
				)
			);
			$this->assertCount(expectedCount: 1, haystack: $cards, message: $title);
			$this->assertTrue(condition: $cards[0]['content']['sizeToContent'], message: $title);
		}

		$headings = array_values(
			array_filter(
				$widgets,
				static fn (array $widget): bool => $widget['widgetId'] === 'section-heading'
					&& ($widget['content']['title'] ?? null) === 'Snel naar'
			)
		);
		$this->assertCount(expectedCount: 1, haystack: $headings);
		$this->assertTrue(condition: $headings[0]['content']['clear']);
	}//end testTheKvkTopBlocksKeepTheirContentHeight()

	/**
	 * The kvk team lead's placement with this title on "Mijn team".
	 *
	 * @param string $title The placement's custom title.
	 *
	 * @return array<string, mixed>
	 */
	private static function teamLeadCard(string $title): array {
		$cards = array_values(
			array_filter(
				self::widgetsOf(seed: 'kvk-boards', name: 'Mijn team'),
				static fn (array $widget): bool => ($widget['customTitle'] ?? null) === $title
			)
		);
		self::assertCount(expectedCount: 1, haystack: $cards, message: $title);

		return $cards[0];
	}//end teamLeadCard()

	/**
	 * Every card below the kvk team lead's title band keeps the height of its content,
	 * so Doorlooptijd ends under its footnote and Termijnen in gevaar shows all six rows.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/kvk-team-lead-cards-own-height/spec.md#requirement-the-team-leads-cards-keep-the-height-of-their-content
	 */
	public function testTheKvkTeamLeadCardsKeepTheirContentHeight(): void {
		$cards = array_values(
			array_filter(
				self::widgetsOf(seed: 'kvk-boards', name: 'Mijn team'),
				static fn (array $widget): bool => $widget['widgetId'] !== 'title'
			)
		);
		$this->assertCount(expectedCount: 6, haystack: $cards);
		foreach ($cards as $card) {
			$this->assertTrue(condition: $card['content']['sizeToContent'] ?? false, message: (string)($card['customTitle'] ?? $card['widgetId']));
		}

		$this->assertSame(expected: 6, actual: self::teamLeadCard(title: 'Termijnen in gevaar')['content']['limit']);
	}//end testTheKvkTeamLeadCardsKeepTheirContentHeight()

	/**
	 * Termijnen in gevaar counts its rows after the title and draws each next action as an outlined button.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/kvk-team-lead-termijnen-count/spec.md#requirement-the-team-leads-deadline-card-shows-its-total-and-outlined-actions
	 */
	public function testTheKvkTeamLeadDeadlinesCountAndOutlineTheirActions(): void {
		$content = self::teamLeadCard(title: 'Termijnen in gevaar')['content'];
		$this->assertTrue(condition: $content['headerCount']);

		$actions = array_values(
			array_filter(
				$content['columns'],
				static fn (array $column): bool => $column['label'] === 'Actie'
			)
		);
		$this->assertCount(expectedCount: 1, haystack: $actions);
		$this->assertSame(expected: 'nextAction', actual: $actions[0]['widget']);
		$this->assertTrue(condition: $actions[0]['widgetProps']['bordered']);
	}//end testTheKvkTeamLeadDeadlinesCountAndOutlineTheirActions()

	/**
	 * The Zaak cell: the case type's title, else the case title, as plain bold text with the
	 * case number muted under it; the company stays in its own column; the row opens the case.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/kvk-team-lead-case-type-title/spec.md#requirement-the-team-leads-zaak-cell-names-the-case-type
	 * @spec openspec/specs/kvk-team-lead-case-title-plain/spec.md#requirement-the-team-leads-case-title-is-plain-bold-text
	 */
	public function testTheKvkTeamLeadZaakCellNamesTheCaseType(): void {
		$content = self::teamLeadCard(title: 'Termijnen in gevaar')['content'];
		$this->assertSame(expected: 'plain', actual: $content['rowTitle']);
		$this->assertContains(needle: 'caseType', haystack: $content['extend']);

		$columns = array_column(array: $content['columns'], column_key: null, index_key: 'label');
		$this->assertSame(expected: ['caseType.title', 'title'], actual: $columns['Zaak']['firstOf']);
		$this->assertSame(expected: '{identifier}', actual: $columns['Zaak']['secondary']);
		$this->assertSame(expected: 'initiatorDisplayName', actual: $columns['Onderneming']['key']);
		$this->assertSame(expected: '/index.php/apps/dossiq/#/cases/{id}', actual: $columns['Actie']['widgetProps']['href']);
	}//end testTheKvkTeamLeadZaakCellNamesTheCaseType()

	/**
	 * The kvk placement with this title on one page.
	 *
	 * @param string $page  The dashboard name.
	 * @param string $title The placement's custom title.
	 *
	 * @return array<string, mixed>
	 */
	private static function kvkCard(string $page, string $title): array {
		$cards = array_values(
			array_filter(
				self::widgetsOf(seed: 'kvk-boards', name: $page),
				static fn (array $widget): bool => ($widget['customTitle'] ?? null) === $title
			)
		);
		self::assertCount(expectedCount: 1, haystack: $cards, message: $page . ' / ' . $title);

		return $cards[0];
	}//end kvkCard()

	/**
	 * No card on the kvk KCC page draws the overflow menu.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-kvk-kcc-page-cards-carry-no-overflow-menu
	 */
	public function testTheKvkKccCardsCarryNoOverflowMenu(): void {
		$cards = array_values(
			array_filter(
				self::widgetsOf(seed: 'kvk-boards', name: 'Dashboard'),
				static fn (array $widget): bool => $widget['widgetId'] !== 'title'
			)
		);
		$this->assertCount(expectedCount: 6, haystack: $cards);
		foreach ($cards as $card) {
			$this->assertFalse(condition: $card['content']['showActions'], message: (string)$card['customTitle']);
		}
	}//end testTheKvkKccCardsCarryNoOverflowMenu()

	/**
	 * The KCC page writes a mail as one line, "{title}: {subtitle}", with the sent time as its meta.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-kvk-dashboard-writes-mail-and-file-rows-as-the-board
	 */
	public function testTheKvkMailIsOneLine(): void {
		$content = self::kvkCard(page: 'Dashboard', title: 'Mail')['content'];
		$this->assertSame(expected: ['{title}: {subtitle}', '{title}'], actual: $content['itemTitle']);
		$this->assertSame(expected: '{since|relative:time-today}', actual: $content['itemMeta']);
		$this->assertSame(expected: '{since|ago}', actual: self::kvkCard(page: 'Dashboard', title: 'Recente bestanden')['content']['itemMeta']);
	}//end testTheKvkMailIsOneLine()

	/**
	 * The KCC Mijn werk title takes the spare width, and its tags draw at the board's weight.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-kvk-dashboards-mijn-werk-title-takes-the-spare-width
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-029-kvk-mijn-werk-tags-draw-at-the-boards-weight
	 */
	public function testTheKvkMijnWerkTitleFitsAndItsTagsWeigh500(): void {
		$card = self::kvkCard(page: 'Dashboard', title: 'Mijn werk');
		$this->assertTrue(condition: $card['content']['fitWidth']);
		$this->assertSame(expected: '500', actual: $card['styleConfig']['cssVars']['--cn-board-tag-font-weight']);
	}//end testTheKvkMijnWerkTitleFitsAndItsTagsWeigh500()

	/**
	 * The team lead's Termijnen in gevaar is read-only and links to Dossiq.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-team-leads-deadlines-list-is-read-only
	 */
	public function testTheKvkTeamLeadDeadlinesAreReadOnly(): void {
		$content = self::kvkCard(page: 'Mijn team', title: 'Termijnen in gevaar')['content'];
		$this->assertFalse(condition: $content['allowCreate']);
		$this->assertSame(expected: 'Open in Dossiq', actual: $content['headerLink']['label']);
	}//end testTheKvkTeamLeadDeadlinesAreReadOnly()

	/**
	 * The registratie Werkinstructies draw compact text cards with dark titles.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-kvk-registratie-werkinstructies-are-compact-cards-with-dark-titles
	 */
	public function testTheKvkWerkinstructiesAreCompactWithDarkTitles(): void {
		$vars = self::kvkCard(page: 'Vandaag', title: 'Werkinstructies')['styleConfig']['cssVars'];
		$this->assertSame(expected: 'normal', actual: $vars['--cn-links-widget-text-card-line-height']);
		$this->assertSame(expected: 'var(--color-main-text)', actual: $vars['--cn-links-widget-text-card-label-color']);
	}//end testTheKvkWerkinstructiesAreCompactWithDarkTitles()

	/**
	 * The registratie work list: plain rows, one column with the meta line under the title,
	 * at most four rows, no pager and no create button.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-kvk-registratie-work-list-draws-the-boards-plain-rows
	 */
	public function testTheKvkWorkListDrawsPlainRows(): void {
		$content = self::kvkCard(page: 'Vandaag', title: 'Mijn werkvoorraad')['content'];
		$this->assertSame(expected: 'plain', actual: $content['rowTitle']);
		$this->assertCount(expectedCount: 1, haystack: $content['columns']);
		$this->assertSame(expected: '{identifier} · termijn {deadline|longdate}', actual: $content['columns'][0]['secondary']);
		$this->assertSame(expected: 4, actual: $content['limit']);
		$this->assertFalse(condition: $content['pager']);
		$this->assertFalse(condition: $content['allowCreate']);
	}//end testTheKvkWorkListDrawsPlainRows()

	/**
	 * The teamleider and registratie Agendas draw the board's start rows.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/kvk-agenda-start-rows/spec.md#requirement-the-kvk-start-pages-draw-the-agenda-rows-of-their-boards
	 */
	public function testTheKvkStartAgendasDrawTheBoardsRows(): void {
		foreach (['Mijn team', 'Vandaag'] as $page) {
			$card = self::kvkCard(page: $page, title: 'Agenda');
			$this->assertSame(expected: 'start', actual: $card['content']['agendaLayout'], message: $page);
			$vars  = $card['styleConfig']['cssVars'];
			$start = array_filter(
				$vars,
				static fn (string $name): bool => str_starts_with($name, '--cn-calendar-start-') && $name !== '--cn-calendar-start-time-color',
				ARRAY_FILTER_USE_KEY
			);
			$this->assertSame(
				expected: [
					'--cn-calendar-start-row-padding' => '12px 0',
					'--cn-calendar-start-row-gap'     => '4px',
					'--cn-calendar-start-time-width'  => '46px',
					'--cn-calendar-start-time-size'   => '13px',
					'--cn-calendar-start-time-weight' => '500',
					'--cn-calendar-start-title-weight' => '500',
					'--cn-calendar-start-text-gap'    => '2px',
				],
				actual: $start,
				message: $page
			);
			$this->assertStringStartsWith(
				prefix: 'var(--kvk-basis-color-accent-1-color-default',
				string: $vars['--cn-calendar-start-time-color'],
				message: $page
			);
		}
	}//end testTheKvkStartAgendasDrawTheBoardsRows()

	/**
	 * The KCC Agenda draws as a marked list.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/kvk-kcc-agenda-marked/spec.md#requirement-the-kvk-kcc-agenda-draws-as-a-marked-list
	 */
	public function testTheKvkKccAgendaIsMarked(): void {
		$this->assertSame(expected: 'marked', actual: self::kvkCard(page: 'Dashboard', title: 'Agenda')['content']['agendaLayout']);
	}//end testTheKvkKccAgendaIsMarked()

	/**
	 * The teamleider page is KVK grey, like the registratie and kcc pages.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/kvk-team-lead-grey-ground/spec.md#requirement-the-team-leads-page-is-kvk-grey-below-the-band
	 */
	public function testTheKvkTeamLeadPageIsGrey(): void {
		$data = json_decode(json: (string)file_get_contents(self::SEEDS . 'kvk-boards.json'), associative: true);
		$grounds = array_column(array: $data['dashboards'], column_key: 'themeBackgroundColor', index_key: 'key');
		$this->assertSame(expected: ['registratie' => '#efefef', 'teamleider' => '#efefef', 'kcc' => '#efefef'], actual: $grounds);
	}//end testTheKvkTeamLeadPageIsGrey()

	/**
	 * Team vandaag lists at most seven people, without profile links.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/kvk-team-lead-team-plain/spec.md#requirement-the-kvk-team-leads-team-card-lists-seven-people-as-plain-text
	 */
	public function testTheKvkTeamLeadTeamIsSevenPlainRows(): void {
		$content = self::teamToday()['content'];
		$this->assertSame(expected: 7, actual: $content['limit']);
		$this->assertCount(expectedCount: 7, haystack: $content['order']);
		$this->assertFalse(condition: $content['profileLinks']);
	}//end testTheKvkTeamLeadTeamIsSevenPlainRows()

	/**
	 * The team lead greeting band ends 3.4px before its grid cell and offsets its centred block by -3.8px,
	 * and the Agenda card sets a 10.4px header gap, so the greeting sits at y 135 and the Agenda's first row
	 * starts 25px under its title. The measured pixels are compared by compdiff, not asserted here.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/kvk-team-lead-board/spec.md#requirement-the-kvk-team-lead-greeting-and-agenda-follow-the-board
	 */
	public function testTheKvkTeamLeadGreetingAndAgendaCarryTheBoardsOffsets(): void {
		$band = self::widgetsOf(seed: 'kvk-boards', name: 'Mijn team')[0];
		$this->assertSame(expected: 'title', actual: $band['widgetId']);
		$this->assertSame(expected: -3.8, actual: $band['content']['blockOffset']);
		$this->assertSame(expected: 3.4, actual: $band['content']['cellEndTrim']);

		$agenda = self::teamLeadCard(title: 'Agenda');
		$this->assertSame(expected: '10.4px', actual: $agenda['styleConfig']['cssVars']['--cn-widget-header-gap']);
	}//end testTheKvkTeamLeadGreetingAndAgendaCarryTheBoardsOffsets()

	/**
	 * Both team lead bar lists draw 12px square tracks and a 56px value column at 500, rows 20px apart;
	 * no chart on another page sets those variables.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/kvk-team-lead-bar-rows/spec.md#requirement-the-team-leads-bar-lists-keep-the-boards-row-rhythm
	 */
	public function testTheKvkTeamLeadBarListsKeepTheBoardsRhythm(): void {
		foreach (['Werkvoorraad per medewerker', 'Doorlooptijd per zaaktype'] as $title) {
			$vars = self::teamLeadCard(title: $title)['styleConfig']['cssVars'];
			$this->assertSame(expected: '20px', actual: $vars['--cn-chart-bar-list-gap'], message: $title);
			$this->assertSame(expected: '12px', actual: $vars['--cn-chart-bar-track-height'], message: $title);
			$this->assertSame(expected: '0', actual: $vars['--cn-chart-bar-track-radius'], message: $title);
			$this->assertSame(expected: '500', actual: $vars['--cn-chart-bar-value-weight'], message: $title);
			$this->assertStringEndsWith(suffix: ' 56px', string: $vars['--cn-chart-bar-line-columns'], message: $title);
		}

		$data = json_decode(json: (string)file_get_contents(self::SEEDS . 'kvk-boards.json'), associative: true);
		foreach ($data['dashboards'] as $dashboard) {
			if ($dashboard['key'] === 'teamleider') {
				continue;
			}

			foreach ($dashboard['widgets'] as $widget) {
				$names = array_keys($widget['styleConfig']['cssVars'] ?? []);
				$bars  = array_filter($names, static fn (string $name): bool => str_starts_with($name, '--cn-chart-bar-'));
				$this->assertSame(expected: [], actual: array_values($bars));
			}
		}
	}//end testTheKvkTeamLeadBarListsKeepTheBoardsRhythm()

	/**
	 * Doorlooptijd per zaaktype lists fast to slow with the board's short labels, a 7-day track,
	 * a norm of 5 without a mark.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/kvk-team-lead-lead-time-rows/spec.md#requirement-the-kvk-team-leads-lead-time-list-reads-fast-to-slow-with-short-labels
	 */
	public function testTheKvkTeamLeadLeadTimesReadFastToSlow(): void {
		$content = self::teamLeadCard(title: 'Doorlooptijd per zaaktype')['content'];
		$this->assertSame(expected: 'asc', actual: $content['endpointSource']['sort']);
		$this->assertSame(expected: 'Buitenlandse rechtspersoon', actual: $content['endpointSource']['labels']['Inschrijving buitenlandse rechtspersoon']);
		$this->assertSame(expected: 7, actual: $content['barMax']);
		$this->assertSame(expected: ['value' => 5, 'mark' => false], actual: $content['barNorm']);
	}//end testTheKvkTeamLeadLeadTimesReadFastToSlow()

	/**
	 * The zuiddrecht Permits team page opens with a two-row title in description mode whose chip
	 * names it a department dashboard shared by Marieke Jansen, without the greeting.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard-title-widget/spec.md#requirement-req-ttl-017-a-title-can-carry-its-own-kind-chip-text
	 */
	public function testThePermitsTeamTitleNamesItsKind(): void {
		$titles = array_values(
			array_filter(
				self::widgetsOf(seed: 'zuiddrecht-boards', name: 'Permits team'),
				static fn (array $widget): bool => ($widget['widgetId'] ?? null) === 'title'
			)
		);
		$this->assertCount(expectedCount: 1, haystack: $titles);
		$this->assertGreaterThanOrEqual(minimum: 2, actual: $titles[0]['gridHeight']);
		$content = $titles[0]['content'];
		$this->assertSame(expected: 'description', actual: $content['subline']);
		$this->assertFalse(condition: $content['greeting']);
		$this->assertSame(expected: 'Department dashboard · shared by Marieke Jansen', actual: $content['kindText']);
	}//end testThePermitsTeamTitleNamesItsKind()

	/**
	 * Werkvoorraad per medewerker ends with the board's two-clause footnote.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/kvk-team-lead-board/spec.md#requirement-the-kvk-team-lead-workload-footnote-follows-the-board
	 */
	public function testTheKvkTeamLeadWorkloadFootnoteFollowsTheBoard(): void {
		$this->assertSame(
			expected: 'Balk: open zaken. Het eerste getal is het aantal over tijd; Petra en Lotte dragen de ambtshalve zaken en de deponeringen.',
			actual: self::teamLeadCard(title: 'Werkvoorraad per medewerker')['content']['footnote']
		);
	}//end testTheKvkTeamLeadWorkloadFootnoteFollowsTheBoard()

	/**
	 * Termijnen in gevaar draws its warning deadlines, and their dots, in the KVK warning colour.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/kvk-team-lead-board/spec.md#requirement-upcoming-deadlines-on-the-kvk-team-lead-page-are-kvk-orange
	 */
	public function testTheKvkTeamLeadWarningDeadlinesAreKvkOrange(): void {
		$vars = self::teamLeadCard(title: 'Termijnen in gevaar')['styleConfig']['cssVars'];
		$this->assertStringStartsWith(prefix: 'var(--kvk-basis-color-warning-color-default', string: $vars['--cn-cell-date-warning-color']);
	}//end testTheKvkTeamLeadWarningDeadlinesAreKvkOrange()

	/**
	 * Doorlooptijd per zaaktype fills a bar past the norm with the KVK warning token and writes its value in the main text
	 * colour (the seeded half; drawing a bar over the norm is nextcloud-vue's).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/widget-style-config/spec.md
	 */
	public function testTheKvkTeamLeadOverNormBarsUseTheWarningToken(): void {
		$card = self::teamLeadCard(title: 'Doorlooptijd per zaaktype');
		$vars = $card['styleConfig']['cssVars'];
		$this->assertSame(expected: 5, actual: $card['content']['barNorm']['value']);
		$this->assertStringStartsWith(prefix: 'var(--kvk-basis-color-warning-color-default', string: $vars['--cn-chart-bar-over-norm-fill']);
		$this->assertSame(expected: 'var(--color-main-text)', actual: $vars['--cn-chart-bar-over-norm-value-color']);
	}//end testTheKvkTeamLeadOverNormBarsUseTheWarningToken()

	/**
	 * The workload chart groups by assignee as users and counts assigned cases only.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-025-the-kvk-workload-chart-names-people-not-accounts
	 */
	public function testTheKvkWorkloadChartNamesPeopleAndCountsAssignedCasesOnly(): void {
		$source = self::teamLeadCard(title: 'Werkvoorraad per medewerker')['content']['dataSource'];

		$this->assertSame(expected: 'assignee', actual: $source['groupBy']['field']);
		$this->assertTrue(condition: $source['groupBy']['users']);
		$this->assertSame(expected: ['isnull' => false], actual: $source['filter']['assignee']);
	}//end testTheKvkWorkloadChartNamesPeopleAndCountsAssignedCasesOnly()

	/**
	 * Both object lists of the kvk start page set the pager off.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-026-the-kvk-kcc-page-lists-have-no-pager
	 */
	public function testTheKvkStartPageListsHaveNoPager(): void {
		foreach (['Mijn werk', 'Vragen van het KCC'] as $title) {
			$card = self::kvkCard(page: 'Dashboard', title: $title);
			$this->assertSame(expected: 'object-list', actual: $card['widgetId'], message: $title);
			$this->assertFalse(condition: $card['content']['pager'], message: $title);
		}
	}//end testTheKvkStartPageListsHaveNoPager()

	/**
	 * Neither KCC list draws an Add button.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-kvk-kcc-page-lists-draw-no-add-button
	 */
	public function testTheKvkKccListsDrawNoAddButton(): void {
		foreach (['Mijn werk', 'Vragen van het KCC'] as $title) {
			$card = self::kvkCard(page: 'Dashboard', title: $title);
			$this->assertFalse(condition: $card['content']['allowCreate'], message: $title);
		}
	}//end testTheKvkKccListsDrawNoAddButton()

	/**
	 * Neither KCC list shows a visible column header row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-kvk-kcc-page-lists-draw-no-column-header
	 */
	public function testTheKvkKccListsDrawNoColumnHeader(): void {
		foreach (['Mijn werk', 'Vragen van het KCC'] as $title) {
			$card = self::kvkCard(page: 'Dashboard', title: $title);
			$this->assertTrue(condition: $card['content']['hideHeader'], message: $title);
		}
	}//end testTheKvkKccListsDrawNoColumnHeader()

	/**
	 * Both KCC lists mark a row by its due date field, red when overdue and orange within a week.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-kvk-kcc-page-list-rows-carry-a-due-mark
	 */
	public function testTheKvkKccListRowsCarryADueMark(): void {
		$fields = ['Mijn werk' => 'deadline', 'Vragen van het KCC' => 'slaDeadline'];
		foreach ($fields as $title => $field) {
			$mark = self::kvkCard(page: 'Dashboard', title: $title)['content']['rowMark'];
			$this->assertSame(expected: $field, actual: $mark['field'], message: $title);
			$this->assertSame(
				expected: [['lt', 1, 'error'], ['lte', 7, 'warning']],
				actual: array_map(
					static fn (array $rule): array => [$rule['op'], $rule['value'], $rule['variant']],
					$mark['variantWhen']
				),
				message: $title
			);
		}
	}//end testTheKvkKccListRowsCarryADueMark()

	/**
	 * The registratie Agenda starts rows with the start time and the team strip hides its overflow menu.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-kvk-registratie-agenda-shows-start-times
	 */
	public function testTheKvkRegistratieAgendaShowsStartTimes(): void {
		$agenda = self::kvkCard(page: 'Vandaag', title: 'Agenda');
		$this->assertSame(expected: 'start', actual: $agenda['content']['agendaLayout']);
		$team = self::kvkCard(page: 'Vandaag', title: 'Team registratie Utrecht');
		$this->assertFalse(condition: $team['content']['showActions']);
	}//end testTheKvkRegistratieAgendaShowsStartTimes()

	/**
	 * The registratie start page sits on the KVK grey ground.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-kvk-registratie-start-page-sits-on-the-kvk-grey-ground
	 */
	public function testTheKvkRegistratiePageSitsOnKvkGrey(): void {
		$data = json_decode(json: (string)file_get_contents(self::SEEDS . 'kvk-boards.json'), associative: true);
		$grounds = array_column(array: $data['dashboards'], column_key: 'themeBackgroundColor', index_key: 'key');
		$this->assertSame(expected: '#efefef', actual: $grounds['registratie']);
	}//end testTheKvkRegistratiePageSitsOnKvkGrey()

	/**
	 * The team lead's Agenda draws start-time rows without a per-calendar colour.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-team-leads-agenda-uses-the-start-page-agenda-rows
	 */
	public function testTheKvkTeamLeadAgendaDrawsStartPageRows(): void {
		$agenda = self::kvkCard(page: 'Mijn team', title: 'Agenda');
		$this->assertSame(expected: 'start', actual: $agenda['content']['agendaLayout']);
		$this->assertFalse(condition: $agenda['content']['colorByCalendar']);
	}//end testTheKvkTeamLeadAgendaDrawsStartPageRows()

	/**
	 * The team lead's lead-time figure reads the average in days with one decimal.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-kvk-team-lead-figure-shows-the-processing-time-to-one-decimal
	 */
	public function testTheKvkTeamLeadFigureShowsProcessingTimeToOneDecimal(): void {
		$band = self::widgetsOf(seed: 'kvk-boards', name: 'Mijn team')[0];
		$figures = array_values(
			array_filter(
				$band['content']['figures'],
				static fn (array $figure): bool => $figure['caption'] === 'werkdagen doorlooptijd'
			)
		);
		$this->assertCount(expectedCount: 1, haystack: $figures);
		$this->assertSame(expected: 'summary.avgDaysDecimal', actual: $figures[0]['valueField']);
		$this->assertSame(expected: 1, actual: $figures[0]['format']['decimals']);
	}//end testTheKvkTeamLeadFigureShowsProcessingTimeToOneDecimal()

	/**
	 * The registratie team strip lists nine people in the board's order as 38px badges.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-kvk-registratie-team-strip-draws-the-boards-nine-badges
	 */
	public function testTheKvkRegistratieTeamStripDrawsNineBadges(): void {
		$strip = self::kvkCard(page: 'Vandaag', title: 'Team registratie Utrecht');
		$this->assertSame(
			expected: [
				'sanne.verhoeven',
				'yusuf.demir',
				'iris.brouwer',
				'marco.hendriks',
				'petra.kwakman',
				'thomas.akkerman',
				'noor.elidrissi',
				'lotte.degraaf',
				'ruud.hofstede',
			],
			actual: $strip['content']['order']
		);
		$this->assertSame(expected: 9, actual: $strip['content']['limit']);
		$this->assertSame(expected: '38px', actual: $strip['styleConfig']['cssVars']['--cn-people-avatars-size']);
	}//end testTheKvkRegistratieTeamStripDrawsNineBadges()

	/**
	 * The Werkinstructies descriptions use a normal line height.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-kvk-registratie-werkinstructies-descriptions-use-a-normal-line-height
	 */
	public function testTheKvkRegistratieWerkinstructiesUseANormalLineHeight(): void {
		$card = self::kvkCard(page: 'Vandaag', title: 'Werkinstructies');
		$this->assertSame(
			expected: 'normal',
			actual: $card['styleConfig']['cssVars']['--cn-links-widget-text-card-description-line-height']
		);
	}//end testTheKvkRegistratieWerkinstructiesUseANormalLineHeight()

	/**
	 * The "Snel naar" section heading reads the kvk accent-1 token before the Nextcloud colour.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-kvk-registratie-snel-naar-heading-uses-the-kvk-petrol-token
	 */
	public function testTheKvkRegistratieSnelNaarHeadingUsesThePetrolToken(): void {
		$headings = array_values(
			array_filter(
				self::widgetsOf(seed: 'kvk-boards', name: 'Vandaag'),
				static fn (array $widget): bool => $widget['widgetId'] === 'section-heading'
			)
		);
		$this->assertCount(expectedCount: 1, haystack: $headings);
		$this->assertSame(
			expected: 'var(--kvk-basis-color-accent-1-color-default, var(--color-primary-element))',
			actual: $headings[0]['styleConfig']['cssVars']['--cn-widget-section-heading-color']
		);
	}//end testTheKvkRegistratieSnelNaarHeadingUsesThePetrolToken()

	/**
	 * The registratie band shows its four figures in order and the summary names the balie appointments first.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-kvk-registratie-start-page-counts-the-balie-appointments-of-today
	 */
	public function testTheKvkRegistratieBandCountsTheBalieAppointmentsFirst(): void {
		$band = self::widgetsOf(seed: 'kvk-boards', name: 'Vandaag')[0]['content'];
		$this->assertSame(
			expected: ['zaken op mijn naam', 'afspraak balie', 'termijnen deze week', 'vragen van het KCC'],
			actual: array_column(array: $band['figures'], column_key: 'caption')
		);
		$this->assertStringStartsWith(prefix: 'Je hebt vandaag {appointments}', string: $band['summary']['text']);
		$counts = array_column(array: $band['summary']['counts'], column_key: null, index_key: 'name');
		$this->assertSame(expected: 'appointmentBooking', actual: $counts['appointments']['schema']);
		$this->assertSame(expected: '@today', actual: $counts['appointments']['filter']['startAt[gte]']);
		$this->assertSame(expected: '@today+1d', actual: $counts['appointments']['filter']['startAt[lt]']);
	}//end testTheKvkRegistratieBandCountsTheBalieAppointmentsFirst()

	/**
	 * The registratie figure counts only the reader's own balie appointments, the team page counts every one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-kvk-registratie-start-page-counts-the-balie-appointments-of-today
	 */
	public function testTheKvkBalieFigureCountsTheReadersOwnAppointmentsAndTheTeamPageAll(): void {
		$own = self::widgetsOf(seed: 'kvk-boards', name: 'Vandaag')[0]['content']['figures'][1];
		$this->assertSame(expected: 'afspraak balie', actual: $own['caption']);
		$this->assertSame(expected: '@me', actual: $own['source']['filter']['assignee']);

		$team = array_values(
			array: array_filter(
				array: self::widgetsOf(seed: 'kvk-boards', name: 'Mijn team')[0]['content']['figures'],
				callback: static fn (array $figure): bool => $figure['caption'] === 'afspraken balie vandaag'
			)
		);
		$this->assertCount(expectedCount: 1, haystack: $team);
		$this->assertSame(expected: 'appointmentBooking', actual: $team[0]['source']['schema']);
		$this->assertArrayNotHasKey(key: 'assignee', array: $team[0]['source']['filter']);
	}//end testTheKvkBalieFigureCountsTheReadersOwnAppointmentsAndTheTeamPageAll()

	/**
	 * Every card of the team lead page hides the overflow menu.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-team-leads-cards-carry-no-overflow-menu
	 */
	public function testTheKvkTeamLeadCardsCarryNoOverflowMenu(): void {
		$cards = array_values(
			array_filter(
				self::widgetsOf(seed: 'kvk-boards', name: 'Mijn team'),
				static fn (array $widget): bool => $widget['widgetId'] !== 'title'
			)
		);
		$this->assertCount(expectedCount: 6, haystack: $cards);
		foreach ($cards as $card) {
			$this->assertFalse(condition: $card['content']['showActions'], message: (string)$card['customTitle']);
		}
	}//end testTheKvkTeamLeadCardsCarryNoOverflowMenu()

	/**
	 * Both KCC lists draw stacked rows: a plain title, a meta line and no due column.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-kvk-kcc-page-lists-draw-the-boards-stacked-rows
	 */
	public function testTheKvkKccListsDrawStackedRows(): void {
		foreach (['Mijn werk', 'Vragen van het KCC'] as $title) {
			$card = self::kvkCard(page: 'Dashboard', title: $title);
			$this->assertSame(expected: 'plain', actual: $card['content']['rowTitle'], message: $title);
			$this->assertNotEmpty(actual: $card['content']['columns'][0]['secondary'], message: $title);
			foreach ($card['content']['columns'] as $column) {
				$this->assertStringNotContainsString(needle: 'deadline', haystack: strtolower($column['key']), message: $title);
			}
		}

		$question = self::kvkCard(page: 'Dashboard', title: 'Vragen van het KCC');
		$this->assertCount(expectedCount: 1, haystack: $question['content']['columns']);
		$this->assertSame(expected: 'telefoon', actual: $question['content']['columns'][0]['secondaryLabels']['channel']['phone']);
	}//end testTheKvkKccListsDrawStackedRows()

	/**
	 * The KCC Mail and Recente bestanden cards draw marked rows in a mark colour.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-kvk-kcc-mail-and-recente-bestanden-cards-draw-marked-rows
	 */
	public function testTheKvkKccMailAndFilesDrawMarkedRows(): void {
		foreach (['Mail', 'Recente bestanden'] as $title) {
			$card = self::kvkCard(page: 'Dashboard', title: $title);
			$this->assertSame(expected: 'marked', actual: $card['content']['itemLayout'], message: $title);
			$this->assertArrayHasKey(key: '--cn-nc-widget-item-mark-color', array: $card['styleConfig']['cssVars'], message: $title);
		}
	}//end testTheKvkKccMailAndFilesDrawMarkedRows()

	/**
	 * Mijn werk extends each case with its case type, reads "case type, company" and ends in an action badge.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-kvk-kcc-mijn-werk-rows-name-the-case-type-the-company-and-the-action
	 */
	public function testTheKvkKccMijnWerkRowsNameCaseTypeCompanyAndAction(): void {
		$content = self::kvkCard(page: 'Dashboard', title: 'Mijn werk')['content'];
		$this->assertSame(expected: ['caseType'], actual: $content['extend']);
		$this->assertSame(expected: '{caseType.title}, {initiatorDisplayName}', actual: $content['columns'][0]['template']);
		$badge = $content['columns'][1];
		$this->assertSame(expected: 'badge', actual: $badge['widget']);
		$this->assertSame(
			expected: ['Inschrijven', 'Uitschrijven', 'Wijzigen'],
			actual: array_column(array: $badge['valueWhen'], column_key: 'value')
		);
	}//end testTheKvkKccMijnWerkRowsNameCaseTypeCompanyAndAction()

	/**
	 * The KCC news card lists every seeded announcement as compact rows.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-kvk-kcc-page-lists-the-seeded-announcements-as-its-news
	 */
	public function testTheKvkKccNewsListsEverySeededAnnouncement(): void {
		$data = json_decode(json: (string)file_get_contents(self::SEEDS . 'kvk-boards.json'), associative: true);
		$news = self::kvkCard(page: 'Dashboard', title: 'Nieuws van KVK');
		$this->assertSame(expected: 'announcements', actual: $news['widgetId']);
		$this->assertSame(expected: 'compact', actual: $news['content']['display']);
		$this->assertSame(expected: count($data['announcements']), actual: $news['content']['limit']);
	}//end testTheKvkKccNewsListsEverySeededAnnouncement()

	/**
	 * The KCC row bars take the kvk negative and warning colours through placement variables only.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-kvk-dashboard-row-bars-follow-the-board
	 */
	public function testTheKvkKccRowBarsFollowTheBoard(): void {
		$work = self::kvkCard(page: 'Dashboard', title: 'Mijn werk')['styleConfig']['cssVars'];
		$this->assertStringContainsString(needle: '--kvk-basis-color-negative-bg-default', haystack: $work['--cn-row-mark-overdue']);
		$this->assertStringContainsString(needle: '--kvk-basis-color-warning-bg-default', haystack: $work['--cn-row-mark-soon']);
		$questions = self::kvkCard(page: 'Dashboard', title: 'Vragen van het KCC')['styleConfig']['cssVars'];
		$this->assertStringContainsString(needle: '--kvk-basis-color-warning-bg-default', haystack: $questions['--cn-row-mark-overdue']);
	}//end testTheKvkKccRowBarsFollowTheBoard()

	/**
	 * The KCC second-row cards open their body at the board's distance under the title.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-kvk-kcc-second-row-cards-open-their-body-at-the-boards-distance
	 */
	public function testTheKvkKccSecondRowCardsOpenAtTheBoardsDistance(): void {
		$gaps = [];
		foreach (['Nieuws van KVK', 'Mail', 'Recente bestanden'] as $title) {
			$gaps[] = self::kvkCard(page: 'Dashboard', title: $title)['styleConfig']['cssVars']['--cn-widget-header-gap'];
		}

		$this->assertSame(expected: ['9px', '11px', '11px'], actual: $gaps);
	}//end testTheKvkKccSecondRowCardsOpenAtTheBoardsDistance()

	/**
	 * A KCC case that waits on the company draws the muted bar.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-kvk-dashboard-marks-a-case-waiting-on-the-company-grey
	 */
	public function testTheKvkKccMarksACaseWaitingOnTheCompanyGrey(): void {
		$mark = self::kvkCard(page: 'Dashboard', title: 'Mijn werk')['content']['rowMark'];
		$this->assertSame(expected: ['field' => 'pauseWaitingOn', 'op' => 'notEmpty'], actual: $mark['mutedWhen']);
	}//end testTheKvkKccMarksACaseWaitingOnTheCompanyGrey()

	/**
	 * The team lead band wraps its figures under the text and is four rows high.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-team-leads-greeting-band-wraps-its-figures-under-the-text
	 */
	public function testTheKvkTeamLeadBandWrapsItsFigures(): void {
		$band = self::widgetsOf(seed: 'kvk-boards', name: 'Mijn team')[0];
		$this->assertSame(expected: 4, actual: $band['gridHeight']);
		$this->assertTrue(condition: $band['content']['figuresWrap']);
	}//end testTheKvkTeamLeadBandWrapsItsFigures()

	/**
	 * The registratie greeting sits 16px inside the band.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-kvk-registratie-greeting-sits-at-the-boards-inset
	 */
	public function testTheKvkRegistratieGreetingSitsAtTheBoardsInset(): void {
		$band = self::widgetsOf(seed: 'kvk-boards', name: 'Vandaag')[0];
		$this->assertSame(expected: 16, actual: $band['content']['inlineInset']);
	}//end testTheKvkRegistratieGreetingSitsAtTheBoardsInset()

	/**
	 * Recente bestanden shows at most three files and no "Show all" link.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-030-recente-bestanden-shows-the-boards-three-files
	 */
	public function testTheKvkRecentFilesShowThreeWithoutShowAll(): void {
		$content = self::kvkCard(page: 'Dashboard', title: 'Recente bestanden')['content'];
		$this->assertSame(expected: 3, actual: $content['limit']);
		$this->assertFalse(condition: $content['showAll']);
	}//end testTheKvkRecentFilesShowThreeWithoutShowAll()

	/**
	 * The registratie team strip holds the board's four spacing values.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-031-the-kvk-registratie-team-strip-starts-its-initials-after-the-presence-line
	 */
	public function testTheKvkRegistratieTeamStripHoldsTheBoardsSpacing(): void {
		$vars = self::kvkCard(page: 'Vandaag', title: 'Team registratie Utrecht')['styleConfig']['cssVars'];
		$this->assertSame(expected: '0', actual: $vars['--cn-widget-single-row-title-grow']);
		$this->assertSame(expected: '-6px', actual: $vars['--cn-widget-single-row-body-offset']);
		$this->assertSame(expected: '18px 22px', actual: $vars['--cn-widget-single-row-padding']);
		$this->assertSame(expected: '14px', actual: $vars['--cn-widget-head-note-font-size']);
	}//end testTheKvkRegistratieTeamStripHoldsTheBoardsSpacing()

	/**
	 * The registratie team strip words its presence line and prefixes its link with the team lead.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-038-the-kvk-registratie-team-strip-speaks-the-boards-words
	 */
	public function testTheKvkRegistratieTeamStripSpeaksTheBoardsWords(): void {
		$content = self::kvkCard(page: 'Vandaag', title: 'Team registratie Utrecht')['content'];
		$this->assertSame(expected: "{total} collega's, {present} aanwezig", actual: $content['presenceSummaryText']);
		$this->assertSame(expected: 'weekstart om 09:30 in kamer 3.08', actual: $content['headerLink']['label']);
		$this->assertSame(expected: "Ruud Hofstede is teamleider \u{00B7} ", actual: $content['headerLink']['lead']);
	}//end testTheKvkRegistratieTeamStripSpeaksTheBoardsWords()

	/**
	 * The team lead's Behandelaar column shows a plain name without a picture.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-033-the-team-leads-behandelaar-column-shows-a-plain-name
	 */
	public function testTheKvkTeamLeadBehandelaarShowsAPlainName(): void {
		$column = self::deadlinesColumn(key: 'assignee');
		$this->assertFalse(condition: $column['widgetProps']['picture']);
	}//end testTheKvkTeamLeadBehandelaarShowsAPlainName()

	/**
	 * The team lead's Team vandaag card marks presence with a coloured dot and no emoji.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-034-the-kvk-team-lead-team-card-marks-presence-with-a-coloured-dot
	 */
	public function testTheKvkTeamLeadTeamMarksPresenceWithADot(): void {
		$content = self::kvkCard(page: 'Mijn team', title: 'Team vandaag')['content'];
		$this->assertSame(expected: 'dot', actual: $content['statusMarker']);
		$this->assertFalse(condition: $content['statusIcons']);
		$this->assertSame(expected: ['Thuis' => 'info', 'away' => 'muted'], actual: $content['statusTones']);
	}//end testTheKvkTeamLeadTeamMarksPresenceWithADot()

	/**
	 * The team lead's Termijn column leads with a dot and writes an upcoming term as a long date.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-036-the-team-leads-termijn-column-reads-as-a-status-line
	 */
	public function testTheKvkTeamLeadTermijnReadsAsAStatusLine(): void {
		$props = self::deadlinesColumn(key: 'deadline')['widgetProps'];
		$this->assertSame(expected: 'dot', actual: $props['marker']);
		$this->assertSame(expected: '{longdate}', actual: $props['due']['upcomingLabel']['other']);
		$this->assertSame(expected: 'warning', actual: $props['variantWhen'][1]['variant']);
	}//end testTheKvkTeamLeadTermijnReadsAsAStatusLine()

	/**
	 * The team lead's Termijnen in gevaar list does not mark unread rows.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-037-the-kvk-team-leads-termijnen-in-gevaar-rows-read-as-on-the-board
	 */
	public function testTheKvkTeamLeadDeadlinesDoNotMarkUnreadRows(): void {
		$content = self::kvkCard(page: 'Mijn team', title: 'Termijnen in gevaar')['content'];
		$this->assertFalse(condition: $content['showUnreadRows']);
	}//end testTheKvkTeamLeadDeadlinesDoNotMarkUnreadRows()

	/**
	 * No zuiddrecht seed carries a widget accent property, so the set's cards look as before.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-team-lead-cards-carry-the-boards-per-card-line-corners-and-title-size
	 */
	public function testNoZuiddrechtSeedReadsTheWidgetAccentProperties(): void {
		$seeds = glob(self::SEEDS . 'zuiddrecht*.json');
		$this->assertNotEmpty(actual: $seeds);
		foreach ($seeds as $seed) {
			$this->assertStringNotContainsString(needle: '--cn-widget-accent-', haystack: (string)file_get_contents($seed), message: basename($seed));
		}
	}//end testNoZuiddrechtSeedReadsTheWidgetAccentProperties()

	/**
	 * The lead time chart refuses quietly with a Dutch muted line.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-027-the-team-leads-lead-time-chart-refuses-quietly
	 */
	public function testTheKvkTeamLeadLeadTimeChartRefusesQuietly(): void {
		$chart = self::kvkCard(page: 'Mijn team', title: 'Doorlooptijd per zaaktype');
		$this->assertSame(
			expected: 'Je hebt geen toegang tot deze cijfers.',
			actual: $chart['content']['endpointSource']['refusedLabel']
		);
	}//end testTheKvkTeamLeadLeadTimeChartRefusesQuietly()

	/**
	 * One column of the team lead's Termijnen in gevaar list.
	 *
	 * @param string $key The column key.
	 *
	 * @return array<string, mixed>
	 */
	private static function deadlinesColumn(string $key): array {
		$columns = self::kvkCard(page: 'Mijn team', title: 'Termijnen in gevaar')['content']['columns'];
		foreach ($columns as $column) {
			if ($column['key'] === $key) {
				return $column;
			}
		}

		self::fail(message: 'No column ' . $key);
	}//end deadlinesColumn()

	/**
	 * The team lead cards carry the board's top line, corners and title size.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-team-lead-cards-carry-the-boards-per-card-line-corners-and-title-size
	 */
	public function testTheKvkTeamLeadCardsCarryTheBoardsLineCornersAndTitleSize(): void {
		$deadlines = self::kvkCard(page: 'Mijn team', title: 'Termijnen in gevaar')['styleConfig']['cssVars'];
		$this->assertStringContainsString(needle: '--kvk-basis-color-negative-border-default', haystack: $deadlines['--cn-widget-accent-color']);
		foreach (['Team vandaag', 'Agenda'] as $title) {
			$vars = self::kvkCard(page: 'Mijn team', title: $title)['styleConfig']['cssVars'];
			$this->assertSame(expected: '1px', actual: $vars['--cn-widget-accent-width'], message: $title);
			$this->assertSame(expected: 'var(--color-border)', actual: $vars['--cn-widget-accent-color'], message: $title);
			$this->assertSame(expected: '8px', actual: $vars['--cn-widget-radius'], message: $title);
			$this->assertSame(expected: '18px', actual: $vars['--cn-widget-title-size'], message: $title);
		}

		$news = self::kvkCard(page: 'Mijn team', title: 'Nieuws van KVK')['styleConfig']['cssVars'];
		$this->assertSame(expected: '18px', actual: $news['--cn-widget-title-size']);

		$workload = self::kvkCard(page: 'Mijn team', title: 'Werkvoorraad per medewerker')['styleConfig']['cssVars'];
		foreach (['--cn-widget-accent-width', '--cn-widget-accent-color', '--cn-widget-radius', '--cn-widget-title-size'] as $property) {
			$this->assertArrayNotHasKey(key: $property, array: $workload, message: 'Werkvoorraad keeps the widget line, it sets no ' . $property);
		}
	}//end testTheKvkTeamLeadCardsCarryTheBoardsLineCornersAndTitleSize()

	/**
	 * The team lead cards open their body at the board's distance under the title.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-team-leads-cards-open-their-body-at-the-boards-distance-under-the-title
	 */
	public function testTheKvkTeamLeadCardsOpenAtTheBoardsDistance(): void {
		$expected = [
			'Werkvoorraad per medewerker' => '19px',
			'Doorlooptijd per zaaktype' => '19px',
			'Termijnen in gevaar' => '12px',
			'Team vandaag' => '9px',
		];
		foreach ($expected as $title => $gap) {
			$vars = self::kvkCard(page: 'Mijn team', title: $title)['styleConfig']['cssVars'];
			$this->assertSame(expected: $gap, actual: $vars['--cn-widget-header-gap'], message: $title);
		}
	}//end testTheKvkTeamLeadCardsOpenAtTheBoardsDistance()

	/**
	 * The team lead's news stands on the page ground as two stacked article cards.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-team-leads-news-stands-on-the-page-ground-as-article-cards
	 */
	public function testTheKvkTeamLeadNewsStandsOnTheGroundAsStackedCards(): void {
		$news = self::kvkCard(page: 'Mijn team', title: 'Nieuws van KVK');
		$this->assertSame(expected: 'announcements', actual: $news['widgetId']);
		$this->assertSame(expected: 'ground', actual: $news['styleConfig']['surface']);
		$this->assertSame(expected: 'cards', actual: $news['content']['display']);
		$this->assertSame(expected: 2, actual: $news['content']['limit']);
		$this->assertSame(expected: 1, actual: $news['content']['columns']);
		$this->assertSame(expected: 'Alle berichten', actual: $news['content']['headerLink']['label']);
	}//end testTheKvkTeamLeadNewsStandsOnTheGroundAsStackedCards()

	/**
	 * The registratie dashboard switches its conversation off.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-a-demo-seed-dashboard-can-switch-its-conversation-off
	 */
	public function testTheKvkRegistratieDashboardSwitchesItsConversationOff(): void {
		$data = json_decode(json: (string)file_get_contents(self::SEEDS . 'kvk-boards.json'), associative: true);
		$switches = array_column(array: $data['dashboards'], column_key: 'conversationEnabled', index_key: 'key');
		$this->assertFalse(condition: $switches['registratie']);
	}//end testTheKvkRegistratieDashboardSwitchesItsConversationOff()

	/**
	 * Each zuiddrecht role dashboard is the start dashboard of the user its board is drawn for.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-023-the-zuiddrecht-role-users-start-on-their-role-pages
	 */
	public function testTheZuiddrechtRoleUsersStartOnTheirRolePages(): void {
		$data = json_decode(json: (string)file_get_contents(self::SEEDS . 'zuiddrecht-boards.json'), associative: true);
		$starts = array_column(array: $data['dashboards'], column_key: 'defaultFor', index_key: 'key');
		$this->assertSame(expected: ['marieke'], actual: $starts['team-vergunningen']);
		$this->assertSame(expected: ['hanneke'], actual: $starts['management']);
		$this->assertSame(expected: ['communicatie'], actual: $starts['intranet']);
	}//end testTheZuiddrechtRoleUsersStartOnTheirRolePages()

	/**
	 * The zuiddrecht maintenance notice targets the communicatie group only.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-zuiddrecht-seeds-maintenance-notice-is-for-the-intranets-readers
	 */
	public function testTheZuiddrechtMaintenanceNoticeIsForCommunicatieOnly(): void {
		$data = json_decode(json: (string)file_get_contents(self::SEEDS . 'zuiddrecht-boards.json'), associative: true);
		$notices = array_values(
			array_filter(
				$data['announcements'],
				static fn (array $announcement): bool => $announcement['kind'] === 'notice'
			)
		);
		$this->assertCount(expectedCount: 1, haystack: $notices);
		$this->assertStringContainsString(needle: 'maintenance on Saturday', haystack: $notices[0]['title']);
		$this->assertSame(expected: ['communicatie'], actual: $notices[0]['targetGroups']);
	}//end testTheZuiddrechtMaintenanceNoticeIsForCommunicatieOnly()

	/**
	 * The frankendesk Today page opens on one full-width greeting band with two figures and nothing beside it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-024-the-la-frankendesk-today-page-opens-on-a-greeting-band-with-figures
	 */
	public function testTheFrankendeskTodayOpensOnAGreetingBandWithFigures(): void {
		$widgets = self::widgetsOf(seed: 'frankendesk-boards', name: 'Today');
		$band = $widgets[0];
		$this->assertSame(expected: 'title', actual: $band['widgetId']);
		$this->assertSame(expected: [0, 0, 48], actual: [$band['gridX'], $band['gridY'], $band['gridWidth']]);
		$this->assertSame(expected: 'greeting', actual: $band['content']['heading']);
		$this->assertTrue(condition: $band['content']['showDate']);
		$this->assertTrue(condition: $band['content']['figuresBelow']);
		$this->assertCount(expectedCount: 2, haystack: $band['content']['figures']);
		foreach (array_slice(array: $widgets, offset: 1) as $other) {
			$this->assertGreaterThanOrEqual(minimum: $band['gridHeight'], actual: $other['gridY'], message: (string)($other['widgetId'] ?? ''));
		}
	}//end testTheFrankendeskTodayOpensOnAGreetingBandWithFigures()

	/**
	 * Every figure caption of the two kvk bands has an English string in the English seed file.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-018-the-kvk-registratie-start-page-opens-with-a-greeting-band
	 */
	public function testEveryKvkFigureCaptionHasAnEnglishString(): void {
		$english = json_decode(json: (string)file_get_contents(self::SEEDS . 'kvk-boards.en.json'), associative: true)['strings'];
		$captions = [];
		foreach (['Vandaag', 'Mijn team'] as $name) {
			$band = self::widgetsOf(seed: 'kvk-boards', name: $name)[0]['content'];
			$captions = array_merge($captions, array_column(array: $band['figures'], column_key: 'caption'));
		}

		$this->assertCount(expectedCount: 9, haystack: $captions);
		foreach ($captions as $caption) {
			$this->assertArrayHasKey(key: $caption, array: $english);
			$this->assertNotSame(expected: $caption, actual: $english[$caption]);
			$this->assertNotSame(expected: '', actual: $english[$caption]);
		}
	}//end testEveryKvkFigureCaptionHasAnEnglishString()

	/**
	 * The team lead's "Termijnen in gevaar" list draws the case title as plain text.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/kvk-team-lead-case-title-plain/spec.md#requirement-the-team-leads-case-title-is-plain-bold-text
	 */
	public function testTheKvkTeamLeadCaseTitleIsPlain(): void {
		$card = self::teamLeadCard(title: 'Termijnen in gevaar');
		$this->assertSame(expected: 'plain', actual: $card['content']['rowTitle']);
	}//end testTheKvkTeamLeadCaseTitleIsPlain()

	/**
	 * The workload bar of a person with overdue cases is drawn in the kvk negative token.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/kvk-team-lead-overdue-bar/spec.md#requirement-the-kvk-team-leads-workload-bars-draw-overdue-in-kvk-red
	 */
	public function testTheKvkTeamLeadWorkloadBarFlagsOverdueInKvkRed(): void {
		$card = self::teamLeadCard(title: 'Werkvoorraad per medewerker');
		$this->assertStringStartsWith(
			prefix: 'var(--kvk-basis-color-negative-bg-default',
			string: $card['styleConfig']['cssVars']['--cn-chart-bar-flag-color']
		);
		$this->assertSame(expected: ['lt' => '@today'], actual: $card['content']['dataSource']['groupBy']['flag']['filter']['deadline']);
	}//end testTheKvkTeamLeadWorkloadBarFlagsOverdueInKvkRed()

	/**
	 * The KCC page switches its conversation off and opens on its greeting.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/kvk-kcc-board-flags/spec.md#requirement-the-kvk-kcc-page-draws-no-discussion-box
	 */
	public function testTheKvkKccPageHasNoDiscussionBoxAndOpensOnItsGreeting(): void {
		$data = json_decode(json: (string)file_get_contents(self::SEEDS . 'kvk-boards.json'), associative: true);
		$kcc  = array_values(array: array_filter(array: $data['dashboards'], callback: static fn (array $d): bool => $d['key'] === 'kcc'))[0];
		$this->assertFalse(condition: $kcc['conversationEnabled']);
		$this->assertSame(expected: 'title', actual: $kcc['widgets'][0]['widgetId']);
		$this->assertSame(expected: 0, actual: $kcc['widgets'][0]['gridY']);
	}//end testTheKvkKccPageHasNoDiscussionBoxAndOpensOnItsGreeting()

	/**
	 * The team lead band sets the summary at 1.2 and the figure numbers in the heading font at 1.2.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/kvk-team-lead-band-figures/spec.md
	 * @spec openspec/specs/kvk-team-lead-greeting-band/spec.md
	 */
	public function testTheKvkTeamLeadBandDrawsTheSummaryAndFigureNumbersAtTheBoardsLineHeight(): void {
		$vars = self::widgetsOf(seed: 'kvk-boards', name: 'Mijn team')[0]['styleConfig']['cssVars'];
		$this->assertSame(expected: '1.2', actual: $vars['--cn-title-summary-line-height']);
		$this->assertSame(expected: '1.2', actual: $vars['--cn-header-figure-value-line-height']);
		$this->assertStringStartsWith(prefix: 'var(--kvk-basis-heading-font-family', string: $vars['--cn-header-figure-value-font-family']);
		$figures = array_column(array: self::widgetsOf(seed: 'kvk-boards', name: 'Mijn team')[0]['content']['figures'], column_key: null, index_key: 'caption');
		$this->assertStringStartsWith(prefix: 'var(--kvk-basis-color-warning-color-default', string: $figures['termijnen deze week']['valueColor']);
	}//end testTheKvkTeamLeadBandDrawsTheSummaryAndFigureNumbersAtTheBoardsLineHeight()

	/**
	 * The team lead's workload list flags, per assignee, the open cases whose deadline lies before today, and explains it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/kvk-team-lead-overdue-flag/spec.md
	 */
	public function testTheKvkTeamLeadWorkloadListFlagsOverdueCasesPerAssignee(): void {
		$chart = self::widgetsOf(seed: 'kvk-boards', name: 'Mijn team')[1];
		$this->assertSame(expected: 'Werkvoorraad per medewerker', actual: $chart['customTitle']);
		$group = $chart['content']['dataSource']['groupBy'];
		$this->assertSame(expected: 'assignee', actual: $group['field']);
		$this->assertSame(expected: ['deadline' => ['lt' => '@today']], actual: $group['flag']['filter']);
		$this->assertSame(expected: '{n} over tijd', actual: $group['flag']['label']);
		$this->assertSame(
			expected: 'Balk: open zaken. Het eerste getal is het aantal over tijd; Petra en Lotte dragen de ambtshalve zaken en de deponeringen.',
			actual: $chart['content']['footnote']
		);
	}//end testTheKvkTeamLeadWorkloadListFlagsOverdueCasesPerAssignee()

	/**
	 * The team lead's deadline table gives Zaak 240px and Onderneming 320px.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/kvk-team-lead-termijnen-columns/spec.md
	 */
	public function testTheKvkTeamLeadDeadlineColumnsHaveTheBoardsWidths(): void {
		$this->assertSame(expected: '240px', actual: self::deadlinesColumn(key: 'title')['width']);
		$this->assertSame(expected: '320px', actual: self::deadlinesColumn(key: 'initiatorDisplayName')['width']);
		// The lead-time chart's grey note right of its title.
		$this->assertSame(
			expected: 'werkdagen, afgesloten in november',
			actual: self::teamLeadCard(title: 'Doorlooptijd per zaaktype')['content']['headerNote'] ?? null
		);
	}//end testTheKvkTeamLeadDeadlineColumnsHaveTheBoardsWidths()

	/**
	 * The team lead start page follows board LpTeamLead: the deadlines span the
	 * full width and the last row holds team, agenda and news at a third each.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-016-the-kvk-team-lead-start-page-follows-board-lpteamlead
	 */
	public function testTheKvkTeamLeadPageFollowsTheBoardsLayout(): void {
		$deadlines = self::kvkCard(page: 'Mijn team', title: 'Termijnen in gevaar');
		$this->assertSame(expected: 0, actual: $deadlines['gridX']);
		$this->assertSame(expected: 12, actual: $deadlines['gridWidth']);
		$this->assertContains(needle: 'Onderneming', haystack: array_column(array: $deadlines['content']['columns'], column_key: 'label'));
		$this->assertSame(expected: 'Open in Dossiq', actual: $deadlines['content']['headerLink']['label']);

		$lastRow = max(array_column(array: self::widgetsOf(seed: 'kvk-boards', name: 'Mijn team'), column_key: 'gridY'));
		foreach (['Team vandaag' => 0, 'Agenda' => 4, 'Nieuws van KVK' => 8] as $title => $gridX) {
			$card = self::kvkCard(page: 'Mijn team', title: $title);
			$this->assertSame(expected: $lastRow, actual: $card['gridY'], message: $title);
			$this->assertSame(expected: $gridX, actual: $card['gridX'], message: $title);
			$this->assertSame(expected: 4, actual: $card['gridWidth'], message: $title);
		}
	}//end testTheKvkTeamLeadPageFollowsTheBoardsLayout()

	/**
	 * The team lead page opens with the greeting band and the workload card
	 * offers redistribution in Dossiq in its header.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-the-team-leads-page-opens-with-the-greeting-band-of-its-board
	 */
	public function testTheKvkTeamLeadPageOpensOnTheGreetingBand(): void {
		$band = self::widgetsOf(seed: 'kvk-boards', name: 'Mijn team')[0];
		$this->assertSame(expected: 'title', actual: $band['widgetId']);
		$this->assertSame(expected: 'greeting', actual: $band['content']['heading']);
		$this->assertTrue(condition: $band['content']['greeting']);
		$this->assertStringStartsWith(prefix: 'Het team heeft ', string: $band['content']['summary']['text']);

		$workload = self::kvkCard(page: 'Mijn team', title: 'Werkvoorraad per medewerker')['content']['headerLink'];
		$this->assertSame(expected: 'Herverdelen in Dossiq', actual: $workload['label']);
		$this->assertSame(expected: 'header', actual: $workload['placement']);
	}//end testTheKvkTeamLeadPageOpensOnTheGreetingBand()

	/**
	 * One zuiddrecht-college dashboard by its key, and the seed's English strings.
	 *
	 * @param string $key The dashboard key.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, string>} The dashboard and the English strings.
	 */
	private static function collegeDashboard(string $key): array {
		$seed    = json_decode(json: (string)file_get_contents(self::SEEDS . 'zuiddrecht-college-boards.json'), associative: true);
		$english = json_decode(json: (string)file_get_contents(self::SEEDS . 'zuiddrecht-college-boards.en.json'), associative: true);
		foreach ($seed['dashboards'] as $dashboard) {
			if ($dashboard['key'] === $key) {
				return [$dashboard, $english['strings']];
			}
		}

		self::fail(message: 'No dashboard ' . $key . ' in zuiddrecht-college-boards');
	}//end collegeDashboard()

	/**
	 * The mentor's Mijn werk is a row of four live count tiles, each with its
	 * note in Dutch and English, under a title band without figures.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-041-the-schools-mijn-werk-is-a-row-of-live-count-tiles
	 */
	public function testTheCollegeMentorWorkIsARowOfFourCountTiles(): void {
		[$mentor, $english] = self::collegeDashboard(key: 'mentor');
		$this->assertSame(expected: ['vo-docent-01'], actual: $mentor['defaultFor']);
		$this->assertArrayNotHasKey(key: 'figures', array: $mentor['widgets'][0]['content']);

		$tiles = array_values(array_filter($mentor['widgets'], static fn (array $widget): bool => $widget['widgetId'] === 'stat'));
		$expected = [
			'Lessen'                => ['vandaag', 'today'],
			'Nakijken'              => ['te beoordelen', 'to mark'],
			'Mentorklas 3HV-B'      => ['met een signaal', 'with a signal'],
			'Mentorgesprekken'      => ['gepland', 'booked'],
		];
		$this->assertCount(expectedCount: 4, haystack: $tiles);
		foreach (array_keys($expected) as $index => $label) {
			$tile = $tiles[$index]['content'];
			$this->assertSame(expected: $label . ' · learniq', actual: $tile['label']);
			$this->assertSame(expected: $expected[$label][0], actual: $tile['caption'], message: $label);
			$this->assertSame(expected: $expected[$label][1], actual: $english[$tile['caption']], message: $label);
			$this->assertSame(expected: 10, actual: $tiles[$index]['gridY'], message: $label);
		}
	}//end testTheCollegeMentorWorkIsARowOfFourCountTiles()

	/**
	 * The teachers' Vandaag eerst marking row reads in English for an English reader.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-042-the-schools-vandaag-eerst-lists-one-row-per-topic
	 */
	public function testTheCollegeMarkingRowReadsInEnglish(): void {
		[$teachers, $english] = self::collegeDashboard(key: 'docent');
		$attention = array_values(array_filter($teachers['widgets'], static fn (array $widget): bool => $widget['widgetId'] === 'attention'))[0];
		$sources   = array_column(array: $attention['content']['sources'], column_key: null, index_key: 'id');
		$marking   = $sources['submissions-to-mark'];
		$this->assertSame(expected: 'Mark work', actual: $english[$marking['title']]);
		$this->assertSame(expected: '{value} handed-in pieces wait to be marked', actual: $english[$marking['reason']]);
	}//end testTheCollegeMarkingRowReadsInEnglish()

	/**
	 * The mentor's attention list holds one plain row per topic, and its marking row names the topic and the count.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-042-the-schools-vandaag-eerst-lists-one-row-per-topic
	 */
	public function testTheCollegeMentorAttentionListHasOneRowPerTopic(): void {
		[$mentor] = self::collegeDashboard(key: 'mentor');
		$attention = array_values(
			array: array_filter(
				array: $mentor['widgets'],
				callback: static fn (array $widget): bool => $widget['widgetId'] === 'attention'
			)
		)[0];
		$this->assertSame(expected: 'list', actual: $attention['content']['layout']);
		$this->assertTrue(condition: $attention['content']['plainRows']);
		$this->assertFalse(condition: $attention['content']['itemCards']);

		$sources = array_column(array: $attention['content']['sources'], column_key: null, index_key: 'id');
		$this->assertCount(expectedCount: count($attention['content']['sources']), haystack: $sources);
		$this->assertSame(expected: 'Nakijken', actual: $sources['submissions-to-mark']['title']);
		$this->assertSame(expected: '{value} ingeleverde stukken wachten op nakijken', actual: $sources['submissions-to-mark']['reason']);
		$this->assertSame(expected: 'submission', actual: $sources['submissions-to-mark']['source']['schema']);
	}//end testTheCollegeMentorAttentionListHasOneRowPerTopic()

	/**
	 * The teachers' Mijn werk is a row of three count tiles: lessons, marking and absence today.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-041-the-schools-mijn-werk-is-a-row-of-live-count-tiles
	 */
	public function testTheCollegeTeachersWorkIsARowOfThreeCountTiles(): void {
		[$teachers] = self::collegeDashboard(key: 'docent');
		$tiles      = array_values(array_filter($teachers['widgets'], static fn (array $widget): bool => $widget['widgetId'] === 'stat'));
		$this->assertSame(
			expected: ['Lessen · learniq', 'Nakijken · learniq', 'Afwezig · learniq'],
			actual: array_map(static fn (array $tile): string => $tile['content']['label'], $tiles)
		);
		$this->assertSame(expected: 'vandaag', actual: $tiles[2]['content']['caption']);
		$this->assertSame(expected: [10, 10, 10], actual: array_column(array: $tiles, column_key: 'gridY'));
	}//end testTheCollegeTeachersWorkIsARowOfThreeCountTiles()

	/**
	 * The intranet's Woo item is one announcements card over the seeded Woo announcement, framed as an announcement.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/announcements/spec.md#requirement-the-zuiddrecht-intranet-shows-the-woo-announcement-as-one-card-req-ann-015
	 */
	public function testTheIntranetShowsTheWooAnnouncementAsOneFramedCard(): void {
		$widgets = self::widgetsOf(seed: 'zuiddrecht-boards', name: 'Zuiddrecht intranet');
		$cards   = array_values(array_filter($widgets, static fn (array $widget): bool => ($widget['widgetId'] ?? null) === 'announcements' && ($widget['content']['display'] ?? null) === 'single'));
		$this->assertCount(expectedCount: 1, haystack: $cards);

		$card = $cards[0];
		$this->assertSame(expected: 'single', actual: $card['content']['display']);
		$this->assertSame(expected: 'announcement', actual: $card['content']['frame']);
		$this->assertSame(expected: 8, actual: $card['gridWidth']);
		$this->assertSame(expected: 0, actual: $card['gridX']);
		$this->assertEmpty($card['showTitle']);
		$this->assertArrayNotHasKey(key: 'requiresAcknowledgement', array: $card['content']);

		$data      = json_decode(json: (string)file_get_contents(self::SEEDS . 'zuiddrecht-boards.json'), associative: true);
		$announced = array_column(array: $data['announcements'], column_key: null, index_key: 'uuid');
		$this->assertArrayHasKey(key: $card['content']['announcement'], array: $announced);
		$this->assertStringContainsString(needle: 'Woo', haystack: $announced[$card['content']['announcement']]['title']);
		$this->assertSame(expected: 1, actual: $announced[$card['content']['announcement']]['requiresConfirmation']);
	}//end testTheIntranetShowsTheWooAnnouncementAsOneFramedCard()

	/**
	 * A ticket taken by phone reads "telefoon", when it came in and the handover note on the second line of a plain
	 * row, and the KCC question list draws no due column.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#scenario-a-kcc-question-taken-by-phone-this-morning
	 */
	public function testTheKvkKccQuestionRowReadsChannelTimeAndHandoverNote(): void {
		$content = self::kvkCard(page: 'Dashboard', title: 'Vragen van het KCC')['content'];

		$this->assertSame(expected: 'plain', actual: $content['rowTitle']);
		$this->assertCount(expectedCount: 1, haystack: $content['columns']);
		$this->assertSame(expected: 'title', actual: $content['columns'][0]['key']);
		$this->assertSame(expected: '{channel} · {occurredAt|soon} · {handoverNote}', actual: $content['columns'][0]['secondary']);
		$this->assertSame(expected: 'telefoon', actual: $content['columns'][0]['secondaryLabels']['channel']['phone']);
		$this->assertNotContains(needle: 'slaDeadline', haystack: array_column(array: $content['columns'], column_key: 'key'));
	}//end testTheKvkKccQuestionRowReadsChannelTimeAndHandoverNote()

	/**
	 * A case without a deadline reads its identifier alone: the seeded row template ends in the deadline behind its
	 * separator, so the table drops both together when the field is empty.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#scenario-a-case-without-a-deadline
	 */
	public function testTheKvkMyWorkRowTemplateDropsAnEmptyDeadlineWithItsSeparator(): void {
		$content = self::kvkCard(page: 'Dashboard', title: 'Mijn werk')['content'];

		$this->assertSame(expected: '{identifier} · termijn {deadline|longdate}', actual: $content['columns'][0]['secondary']);
		$this->assertSame(expected: 'deadline', actual: $content['sort']['field']);
	}//end testTheKvkMyWorkRowTemplateDropsAnEmptyDeadlineWithItsSeparator()

	/**
	 * The Start page draws the "Today first" heading on a 27px line, 9px above the rule of the first row, with no
	 * padding on the list under it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/demo-seed/spec.md#scenario-pieter-opens-start-start-pages-today-first-rows-follow-the-title-as
	 */
	public function testTheStartTodayFirstRowsFollowTheTitleAsTheBoardDoes(): void {
		$data = json_decode(json: (string)file_get_contents(self::SEEDS . 'zuiddrecht-boards.json'), associative: true);
		$css  = '';
		foreach ($data['dashboards'] as $dashboard) {
			if ($dashboard['name'] === 'Start') {
				$css = (string)$dashboard['customCss'];
			}
		}

		$this->assertStringContainsString(
			needle: '.attention-widget__heading:not(#lp-start-card) { font-size: 18px !important; line-height: 27px !important; }',
			haystack: $css
		);
		$this->assertStringContainsString(
			needle: '.attention-widget__head:not(#lp-start-card) { margin-bottom: 0 !important; padding-bottom: 9px !important;',
			haystack: $css
		);
		$this->assertStringContainsString(
			needle: '.attention-widget__head:not(#lp-start-card) + .attention-widget__list { padding-top: 0 !important; }',
			haystack: $css
		);
	}//end testTheStartTodayFirstRowsFollowTheTitleAsTheBoardDoes()
}//end class
