<?php

/**
 * FirstPaintShellTest
 *
 * The first-paint shell's view model (first-paint-skeleton D1, D2, D3, D5):
 * the two header modes, one frame per widget the grid draws (hidden and
 * refused widgets have none), titles as the card shows them, the placeholder
 * kind from the declaration, the fallback table or the default, the phone
 * rule, and the positions per column count.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\FirstPaintContentRules;
use OCA\LaunchPad\Service\FirstPaintShell;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for FirstPaintShell.
 */
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintBanner::class)]
#[CoversClass(\OCA\LaunchPad\Service\FirstPaintShell::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintLayout::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintProse::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintAnnouncement::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintFill::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintGridEngine::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintNotices::class)]
#[UsesClass(\OCA\LaunchPad\Service\UnavailableNcWidgets::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintPhoneNotice::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintRowShare::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintContentRules::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintHeader::class)]
class FirstPaintShellTest extends TestCase {

	/**
	 * The catalogue the page carries.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function catalogue(): array {
		return [
			['id' => 'files', 'title' => 'Files'],
			['id' => 'nc-talk', 'title' => 'Talk mentions', 'placeholder' => ['shape' => 'lines']],
			['id' => 'map', 'title' => 'Map', 'mobileReady' => false],
		];
	}//end catalogue()

	/**
	 * A placement.
	 *
	 * @param int                  $id       The id.
	 * @param string               $widgetId The type.
	 * @param array<string, mixed> $extra    More fields.
	 *
	 * @return array<string, mixed>
	 */
	private static function placement(int $id, string $widgetId, array $extra=[]): array {
		$base = ['id' => $id, 'widgetId' => $widgetId, 'gridX' => 0, 'gridY' => ($id * 2), 'gridWidth' => 6, 'gridHeight' => 2];

		return $extra + $base + ['isVisible' => 1, 'showTitle' => 1];
	}//end placement()

	/**
	 * A dashboard without a greeting row: its name and description head the page.
	 *
	 * @return void
	 */
	public function testThePageHeader(): void {
		$model = (new FirstPaintShell())->build(
			page: [
				'dashboard'  => ['name' => 'Intranet Zuiddrecht', 'description' => 'Groepsdashboard van Communicatie', 'gridColumns' => 12],
				'placements' => [self::placement(id: 1, widgetId: 'files')],
			],
			catalogue: self::catalogue()
		);

		$this->assertSame(
			expected: [
				'mode'        => 'page',
				'name'        => 'Intranet Zuiddrecht',
				'description' => 'Groepsdashboard van Communicatie',
				'groundId'    => '',
				'title'       => '',
				'content'     => [],
				'height'      => 2,
			],
			actual: $model['header']
		);
		$this->assertSame(expected: [12, 8, 4], actual: $model['columns']);
	}//end testThePageHeader()

	/**
	 * The title widget is the page's title as text in its frame; the header
	 * row then holds the actions only (REQ-FPS-001, REQ-TTL-007). On a phone
	 * it comes first, also when it stood right of the counters (REQ-TTL-006).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/dashboard-title-widget/specs/first-paint-shell/spec.md
	 */
	public function testTheTitleWidget(): void {
		$model = (new FirstPaintShell())->build(
			page: [
				'dashboard'  => ['name' => 'Mijn werkplek', 'description' => 'Werkplek', 'gridColumns' => 12],
				'placements' => [
					self::placement(id: 1, widgetId: 'files', extra: ['gridX' => 0, 'gridY' => 0, 'gridWidth' => 6]),
					self::placement(id: 9, widgetId: 'title', extra: ['gridX' => 6, 'gridY' => 0, 'gridWidth' => 6, 'showTitle' => 0, 'content' => ['subline' => 'description', 'showWeek' => false]]),
				],
			],
			catalogue: self::catalogue()
		);

		$this->assertSame(expected: 'title', actual: $model['header']['mode']);
		$this->assertSame(expected: '9', actual: $model['header']['groundId']);
		$this->assertSame(expected: 'Mijn werkplek', actual: $model['header']['title']);
		$this->assertSame(
			expected: ['subline' => 'description', 'greeting' => true, 'showDate' => true, 'showWeek' => false],
			actual: $model['header']['content']
		);
		$this->assertSame(expected: 'heading', actual: $model['frames'][1]['kind']);
		$this->assertSame(expected: ['x' => 0, 'y' => 0, 'w' => 4, 'h' => 2], actual: $model['frames'][1]['positions'][4]);
		$this->assertSame(expected: 2, actual: $model['frames'][0]['positions'][4]['y']);
	}//end testTheTitleWidget()

	/**
	 * A header placement on the ground is the greeting row (LpToday).
	 *
	 * @return void
	 */
	public function testTheGreetingHeader(): void {
		$model = (new FirstPaintShell())->build(
			page: [
				'dashboard'  => ['name' => 'Vandaag', 'gridColumns' => 12],
				'placements' => [self::placement(id: 7, widgetId: 'header', extra: ['content' => ['ground' => true, 'greeting' => true]])],
			],
			catalogue: []
		);

		$this->assertSame(expected: 'greeting', actual: $model['header']['mode']);
		$this->assertSame(expected: '7', actual: $model['header']['groundId']);
		$this->assertSame(expected: 'heading', actual: $model['frames'][0]['kind']);
		// Without a title of its own the greeting row is titled by the dashboard.
		$this->assertSame(expected: 'Vandaag', actual: $model['header']['title']);
		$this->assertSame(expected: ['ground' => true, 'greeting' => true], actual: $model['header']['content']);
	}//end testTheGreetingHeader()

	/**
	 * A section heading prints its own words: the title and the line under it
	 * come from its content, since its card title is switched off (LpToday).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/tasks.md#task-2
	 */
	public function testASectionHeadingPrintsItsContent(): void {
		$model = (new FirstPaintShell())->build(
			page: [
				'dashboard'  => ['name' => 'Vandaag', 'gridColumns' => 12],
				'placements' => [
					self::placement(
						id: 1,
						widgetId: 'section-heading',
						extra: ['showTitle' => 0, 'content' => ['title' => 'Kennis en nieuws', 'description' => 'De wiki en het nieuws']]
					),
					self::placement(id: 2, widgetId: 'header', extra: ['showTitle' => 0, 'content' => ['title' => 'Vandaag', 'ground' => true]]),
					self::placement(id: 3, widgetId: 'files', extra: ['showTitle' => 0, 'content' => ['title' => 'Not a heading']]),
				],
			],
			catalogue: self::catalogue()
		);

		$this->assertSame(expected: ['Kennis en nieuws', 'Vandaag', ''], actual: array_column($model['frames'], 'title'));
		$this->assertSame(expected: ['De wiki en het nieuws', '', ''], actual: array_column($model['frames'], 'text'));
		$this->assertSame(expected: 'Vandaag', actual: $model['header']['title']);
	}//end testASectionHeadingPrintsItsContent()

	/**
	 * A markdown text widget of simple prose carries its HTML into its frame,
	 * its lines joined as markdown joins them; one with other markdown, HTML
	 * mode or another type carries none.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
	 */
	public function testASimpleProseTextWidgetPrintsItsHtml(): void {
		$prose = "Vanaf 1 november registreert u elk verzoek.\nHet team toetst daarna.\n\nLees de werkinstructie.";
		$model = (new FirstPaintShell())->build(
			page: [
				'dashboard'  => ['name' => 'Vandaag', 'gridColumns' => 12],
				'placements' => [
					self::placement(id: 1, widgetId: 'text', extra: ['content' => ['text' => $prose, 'contentMode' => 'markdown']]),
					self::placement(id: 2, widgetId: 'text', extra: ['content' => ['text' => "**Kop**\n\n| a | b |", 'contentMode' => 'markdown']]),
					self::placement(id: 3, widgetId: 'text', extra: ['content' => ['text' => 'Plain words', 'contentMode' => 'html']]),
					self::placement(id: 4, widgetId: 'files', extra: ['content' => ['text' => 'Plain words', 'contentMode' => 'markdown']]),
				],
			],
			catalogue: self::catalogue()
		);

		$this->assertSame(
			expected: ['<p>Vanaf 1 november registreert u elk verzoek. Het team toetst daarna.</p><p>Lees de werkinstructie.</p>', '', '', ''],
			actual: array_column($model['frames'], 'prose')
		);
	}//end testASimpleProseTextWidgetPrintsItsHtml()

	/**
	 * An announcement-frame placement carries the first announcement of the
	 * page's carried reads into its frame; another placement carries none.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/first-paint-announcement-card/tasks.md#task-1.4
	 */
	public function testAnAnnouncementFrameCarriesItsFirstCard(): void {
		$item  = ['uuid' => 'w', 'kind' => 'news', 'category' => 'Announcement', 'title' => 'Woo', 'body' => 'From 1 November.'];
		$reads = [['path' => '/api/announcements', 'params' => [], 'data' => ['announcements' => [$item]]]];
		$frame = ['category' => 'Announcement', 'showFilter' => false, 'frame' => 'announcement'];
		$model = (new FirstPaintShell())->build(
			page: [
				'dashboard'  => ['name' => 'Today', 'gridColumns' => 12],
				'placements' => [
					self::placement(id: 1, widgetId: 'announcements', extra: ['content' => $frame]),
					self::placement(id: 2, widgetId: 'announcements', extra: ['content' => ['category' => '']]),
				],
				'reads'      => $reads,
			],
			catalogue: self::catalogue()
		);

		$this->assertSame(
			expected: [['category' => 'Announcement', 'title' => 'Woo', 'body' => 'From 1 November.'], null],
			actual: array_column($model['frames'], 'announcement')
		);
	}//end testAnAnnouncementFrameCarriesItsFirstCard()

	/**
	 * A start page with app tiles, the announcement and a counter that waits on
	 * another app: the announcement frame carries its card from the page's own
	 * reads, the tiles frame is a tiles frame, and the counter frame keeps its
	 * counter placeholder with no card.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/first-paint-shell/spec.md#requirement-each-widget-fills-its-own-frame-when-its-data-arrives-req-fps-004
	 */
	public function testWhatNextcloudDeliversComesFirst(): void {
		$item  = ['uuid' => 'w', 'kind' => 'news', 'category' => 'Announcement', 'title' => 'Woo', 'body' => 'From 1 November.'];
		$reads = [['path' => '/api/announcements', 'params' => [], 'data' => ['announcements' => [$item]]]];
		$frame = ['category' => 'Announcement', 'showFilter' => false, 'frame' => 'announcement'];
		$model = (new FirstPaintShell())->build(
			page: [
				'dashboard'  => ['name' => 'Vandaag', 'gridColumns' => 12],
				'placements' => [
					self::placement(id: 1, widgetId: 'app-tiles'),
					self::placement(id: 2, widgetId: 'announcements', extra: ['content' => $frame]),
					self::placement(id: 3, widgetId: 'livetile', extra: ['content' => ['source' => 'dossiq']]),
				],
				'reads'      => $reads,
			],
			catalogue: self::catalogue()
		);

		$this->assertSame(expected: ['tiles', 'rows', 'counter'], actual: array_column($model['frames'], 'kind'));
		$this->assertSame(
			expected: [null, ['category' => 'Announcement', 'title' => 'Woo', 'body' => 'From 1 November.'], null],
			actual: array_column($model['frames'], 'announcement')
		);
	}//end testWhatNextcloudDeliversComesFirst()

	/**
	 * A widget that draws its own heading from its content with the card
	 * title off (attention: `title`, stat: `label`) has that heading as its
	 * frame title, as board LpLoading draws it; another type does not, and a
	 * card title that is on wins.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
	 */
	public function testAWidgetsOwnHeadingIsItsFrameTitle(): void {
		$model = (new FirstPaintShell())->build(
			page: [
				'dashboard'  => ['name' => 'Vandaag', 'gridColumns' => 12],
				'placements' => [
					self::placement(id: 1, widgetId: 'attention', extra: ['showTitle' => 0, 'content' => ['title' => 'Vandaag eerst']]),
					self::placement(id: 2, widgetId: 'stat', extra: ['showTitle' => 0, 'content' => ['label' => 'dossiq · Zaken']]),
					self::placement(id: 3, widgetId: 'files', extra: ['showTitle' => 0, 'content' => ['title' => 'Not a heading', 'label' => 'No']]),
					self::placement(id: 4, widgetId: 'attention', extra: ['showTitle' => 1, 'customTitle' => 'Card', 'content' => ['title' => 'Own']]),
				],
			],
			catalogue: self::catalogue()
		);

		$this->assertSame(expected: ['Vandaag eerst', 'dossiq · Zaken', '', 'Card'], actual: array_column($model['frames'], 'title'));
	}//end testAWidgetsOwnHeadingIsItsFrameTitle()

	/**
	 * Hidden by the personal layer or refused by the role filter: no frame.
	 * Titles as the card shows them; kinds from the declaration, the table
	 * or the default; the phone rule; positions per column count.
	 *
	 * @return void
	 */
	public function testFrames(): void {
		$model = (new FirstPaintShell())->build(
			page: [
				'dashboard'  => ['name' => 'Werk', 'gridColumns' => 8],
				'hidden'     => [9],
				'placements' => [
				self::placement(id: 1, widgetId: 'files'),
				self::placement(id: 2, widgetId: 'files', extra: ['customTitle' => ' Mijn bestanden ']),
				self::placement(id: 3, widgetId: 'files', extra: ['showTitle' => 0]),
				self::placement(id: 4, widgetId: 'nc-talk'),
				self::placement(id: 5, widgetId: 'unknown-type'),
				self::placement(id: 6, widgetId: 'map'),
				self::placement(id: 8, widgetId: 'chart', extra: ['isVisible' => 0]),
				self::placement(id: 9, widgetId: 'chart'),
				],
			],
			catalogue: self::catalogue()
		);

		$this->assertSame(expected: ['1', '2', '3', '4', '5', '6'], actual: array_column($model['frames'], 'id'));
		$this->assertSame(expected: ['Files', 'Mijn bestanden', '', 'Talk mentions', '', 'Map'], actual: array_column($model['frames'], 'title'));
		$this->assertSame(expected: ['rows', 'rows', 'rows', 'lines', 'rows', 'block'], actual: array_column($model['frames'], 'kind'));
		$this->assertSame(expected: [false, false, false, false, false, true], actual: array_column($model['frames'], 'phoneHidden'));
		$this->assertSame(expected: [8, 4], actual: $model['columns']);
		$this->assertSame(expected: ['x' => 0, 'y' => 2, 'w' => 6, 'h' => 2], actual: $model['frames'][1]['positions'][8]);
		$this->assertSame(expected: ['x' => 0, 'y' => 2, 'w' => 4, 'h' => 2], actual: $model['frames'][1]['positions'][4]);
	}//end testFrames()

	/**
	 * The kind of a type: a valid declaration wins, an invalid one falls back.
	 *
	 * @return void
	 */
	public function testKindOf(): void {
		$shell = new FirstPaintShell();

		$this->assertSame(expected: 'counter', actual: $shell->kindOf(widgetId: 'nc-revenue', entry: ['placeholder' => 'counter']));
		$this->assertSame(expected: 'rows', actual: $shell->kindOf(widgetId: 'nc-revenue', entry: ['placeholder' => ['shape' => 'spiral']]));
		$this->assertSame(expected: 'rows', actual: $shell->kindOf(widgetId: 'files', entry: ['placeholder' => 'counter']));
		$this->assertSame(expected: 'counter', actual: $shell->kindOf(widgetId: 'files', entry: [], placement: ['placeholder' => 'counter']));
		$this->assertSame(expected: 'tiles', actual: $shell->kindOf(widgetId: 'app-tiles'));
		$this->assertSame(expected: 'heading', actual: $shell->kindOf(widgetId: 'section-heading'));
		$this->assertSame(expected: 'rows', actual: $shell->kindOf(widgetId: 'never-heard-of'));
	}//end testKindOf()

	/**
	 * Every kind in the fallback table is a kind the shell can draw.
	 *
	 * @return void
	 */
	public function testTheFallbackTableHoldsOnlyKnownKinds(): void {
		$table = json_decode((string) file_get_contents(__DIR__.'/../../../lib/Service/first-paint-kinds.json'), true);

		$this->assertContains(needle: $table['default'], haystack: FirstPaintShell::KINDS);
		$this->assertSame(expected: ['_comment', 'attention', 'stat'], actual: array_keys($table['ownHeading']));
		foreach ($table['kinds'] as $type => $kind) {
			$this->assertContains(needle: $kind, haystack: FirstPaintShell::KINDS, message: $type);
		}
	}//end testTheFallbackTableHoldsOnlyKnownKinds()

	/**
	 * A rule that is not a map or names no shape is skipped; the first
	 * matching rule with a shape decides, and none matching is null.
	 *
	 * @return void
	 */
	public function testContentShapeSkipsRulesWithoutAShape(): void {
		$rules = [
			'not a rule',
			['field' => 'mode'],
			['shape' => 7],
			['field' => 'mode', 'equals' => 'grid', 'shape' => 'tiles'],
			['shape' => 'rows'],
		];

		$this->assertSame(expected: 'tiles', actual: (new FirstPaintContentRules())->shapeFor(rules: $rules, content: ['mode' => 'grid']));
		$this->assertSame(expected: 'rows', actual: (new FirstPaintContentRules())->shapeFor(rules: $rules, content: ['mode' => 'list']));
		$this->assertNull((new FirstPaintContentRules())->shapeFor(rules: ['x', ['shape' => null]], content: []));
	}//end testContentShapeSkipsRulesWithoutAShape()
}//end class
