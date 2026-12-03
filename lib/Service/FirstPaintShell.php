<?php

/**
 * FirstPaintShell
 *
 * The view model of the first-paint shell (first-paint-skeleton D1, D2, D3,
 * D5): the page header the mounted page will draw, and one frame per widget
 * the grid will draw, at its position for each column count, with its title
 * and the kind of placeholder its content has. It is built from the values
 * the page already reads (the opened dashboard, its placements after the role
 * and visibility filter, the personal layer's hidden ids and the widget
 * catalogue), so the shell and the mounted page name the same widgets in the
 * same places; it reads nothing itself.
 *
 * @category Service
 * @package  OCA\LaunchPad\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-the-page-header-as-text-req-fps-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

/**
 * Builds the first-paint shell's view model.
 *
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
 */
class FirstPaintShell {

	/**
	 * The height of the title's row of figures on the page (board look, one-line captions): nextcloud-vue's KPI
	 * tile is as tall loading as loaded, so the shell reserves it and the greeting heading is centred where the
	 * mounted one is (measured on kvk/LpStart, nextcloud-vue 2.312).
	 */
	public const GREETING_FIGURE_ROW_PX = 74.8;

	/**
	 * A note line under a figure's caption adds its font size times this (measured on kvk/LpTeamLead: 12 px
	 * notes, a 91.8 px row).
	 */
	public const GREETING_FIGURE_NOTE_LINE = 17 / 12;

	/**
	 * The note's font size when the placement sets none.
	 */
	public const GREETING_FIGURE_NOTE_PX = 12.0;

	/**
	 * The placeholder kinds a frame can have.
	 */
	public const KINDS = ['rows', 'lines', 'block', 'tiles', 'counter', 'heading'];

	/**
	 * The widget types that are one launcher tile (a `tile-<id>` is `tile`).
	 */
	public const TILE_TYPES = ['tile', 'app-tile'];

	/**
	 * The catalogue entries of the current build, by widget type.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $entries = [];

	/**
	 * The fallback kinds, read once per request.
	 *
	 * @var array{default: string, kinds: array<string, string>}|null
	 */
	private ?array $fallback = null;

	/**
	 * The placeholder declarations of nextcloud-vue's widget registry, read once per request.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $registry = null;

	/**
	 * Constructor.
	 *
	 * @param FirstPaintLayout $layout Where the grid puts each frame per column count.
	 * @param FirstPaintFill   $fill   The row tracks of a dashboard that fills the height.
	 */
	public function __construct(
		private readonly FirstPaintLayout $layout=new FirstPaintLayout(),
		private readonly FirstPaintFill $fill=new FirstPaintFill(),
	) {
	}//end __construct()

	/**
	 * The view model.
	 *
	 * @param array<string, mixed>       $page      The opened page: `dashboard` (name, description, gridColumns),
	 *                                              `placements` as the page's layout carries them, and `hidden`,
	 *                                              the placement ids the personal layer hides for this reader.
	 * @param list<array<string, mixed>> $catalogue The widget catalogue the page carries (id, title, placeholder, mobileReady).
	 *
	 * @return array{header: array<string, mixed>, columns: list<int>, frames: list<array<string, mixed>>, fill: bool, tracks: list<string>}
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
	 */
	public function build(array $page, array $catalogue): array {
		$dashboard     = (array) ($page['dashboard'] ?? []);
		$placements    = (array) ($page['placements'] ?? []);
		$columns       = (int) ($dashboard['gridColumns'] ?? 12);
		$this->entries = [];
		foreach ($catalogue as $entry) {
			$this->entries[(string) ($entry['id'] ?? '')] = $entry;
		}

		$hiddenIds = array_map('strval', (array) ($page['hidden'] ?? []));
		$shown     = array_values(
			array_filter(
				$placements,
				static fn (array $placement): bool => (int) ($placement['isVisible'] ?? 1) !== 0
					&& in_array((string) ($placement['id'] ?? ''), $hiddenIds, true) === false
			)
		);
		// An empty content blob is on the wire as `{}` (WidgetPlacement::wireObject):
		// read every content as an array, so a key lookup never meets an object.
		$shown = array_map(
			static fn (array $placement): array => ['content' => (array) ($placement['content'] ?? [])] + $placement,
			$shown
		);

		$header  = self::header(dashboard: $dashboard, placements: $shown);
		$firstId = '';
		if ($header['mode'] === 'title') {
			$firstId = $header['groundId'];
		}

		$positions = $this->layout->layout(
			nodes: array_map(
				static fn (array $placement): array => [
					'id' => (string) ($placement['id'] ?? ''),
					'x'  => (int) ($placement['gridX'] ?? 0),
					'y'  => (int) ($placement['gridY'] ?? 0),
					'w'  => (int) ($placement['gridWidth'] ?? 1),
					'h'  => (int) ($placement['gridHeight'] ?? 1),
				],
				$shown
			),
			columns: $columns,
			firstId: $firstId
		);

		$frames = [];
		foreach ($shown as $placement) {
			$frames[] = $this->frame(placement: $placement, positions: $positions);
		}

		$fill   = $this->fill->fills(placements: $shown);
		$tracks = [];
		if ($fill === true) {
			$tracks = $this->fill->tracks(frames: $frames);
		}

		return [
			'header'  => $header,
			'columns' => array_keys($positions),
			'frames'  => $frames,
			'fill'    => $fill,
			'tracks'  => $tracks,
		];
	}//end build()

	/**
	 * The placeholder kind of a placement, in the order of REQ-FPS-009: the
	 * manifest declaration the placement carries, the declaration of its type
	 * in nextcloud-vue's widget registry (widget-placeholders.json), the
	 * Nextcloud widget's `placeholder` in the catalogue, the fallback table,
	 * and otherwise its default. An invalid declaration at any step is skipped.
	 * A launcher tile (`tile-<id>`, made by the tile endpoint) is the `tile`
	 * type, as the grid renders it.
	 *
	 * @param string               $widgetId  The widget type.
	 * @param array<string, mixed> $entry     Its catalogue entry, if any.
	 * @param array<string, mixed> $placement The placement, if any.
	 *
	 * @return string One of KINDS.
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
	 * @spec openspec/changes/archive/2026-11-28-widget-declared-placeholders/tasks.md#task-3
	 */
	public function kindOf(string $widgetId, array $entry=[], array $placement=[]): string {
		$widgetId = self::typeOf(widgetId: $widgetId);
		$registry = $this->registry();
		foreach ([$placement['placeholder'] ?? null, $registry[$widgetId] ?? null, $entry['placeholder'] ?? null] as $declared) {
			$shape = self::shapeOf(declared: $declared);
			if ($shape !== null) {
				return $shape;
			}
		}

		$fallback = $this->fallback();

		return $fallback['kinds'][$widgetId] ?? $fallback['default'];
	}//end kindOf()

	/**
	 * The widget type a placement's widget id stands for: `tile` for a
	 * launcher tile (`tile-<id>`), the id itself otherwise.
	 *
	 * @param string $widgetId The placement's widget id.
	 *
	 * @return string The widget type.
	 *
	 * @spec openspec/changes/archive/2026-11-28-widget-declared-placeholders/tasks.md#task-4
	 */
	private static function typeOf(string $widgetId): string {
		if (str_starts_with($widgetId, 'tile-') === true) {
			return 'tile';
		}

		return $widgetId;
	}//end typeOf()

	/**
	 * The shape of a declaration: a shape name or `['shape' => <name>, 'count' => n]`.
	 *
	 * @param mixed $declared The declaration.
	 *
	 * @return string|null One of KINDS, or null when the declaration is not a valid one.
	 *
	 * @spec openspec/changes/archive/2026-11-28-widget-declared-placeholders/tasks.md#task-3
	 */
	private static function shapeOf(mixed $declared): ?string {
		if (is_array($declared) === true) {
			$declared = $declared['shape'] ?? null;
		}

		if (is_string($declared) === true && in_array($declared, self::KINDS, true) === true) {
			return $declared;
		}

		return null;
	}//end shapeOf()

	/**
	 * The registry's declarations: the committed copy of nextcloud-vue's
	 * widget-placeholders.json, by widget type.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-28-widget-declared-placeholders/tasks.md#task-2
	 */
	private function registry(): array {
		if ($this->registry === null) {
			$this->registry = [];
			$file           = __DIR__.'/widget-placeholders.json';
			if (is_file($file) === true) {
				$read = json_decode((string) file_get_contents($file), true);
				if (is_array($read) === true) {
					$this->registry = $read;
				}
			}
		}

		return $this->registry;
	}//end registry()

	/**
	 * One frame.
	 *
	 * @param array<string, mixed>                                             $placement The placement.
	 * @param array<int, array<string, array{x: int, y: int, w: int, h: int}>> $positions Positions per column count.
	 *
	 * @return array<string, mixed>
	 */
	private function frame(array $placement, array $positions): array {
		$id        = (string) ($placement['id'] ?? '');
		$widgetId  = (string) ($placement['widgetId'] ?? '');
		$entry     = $this->entries[$widgetId] ?? [];
		$byColumns = [];
		foreach ($positions as $count => $byId) {
			$byColumns[$count] = $byId[$id];
		}

		$kind    = $this->kindOf(widgetId: $widgetId, entry: $entry, placement: $placement);
		$title   = self::titleOf(placement: $placement, entry: $entry);
		$content = (array) ($placement['content'] ?? []);
		$text    = '';
		if ($title === '' && (int) ($placement['showTitle'] ?? 1) === 0) {
			// A renderer that draws its own heading from its content (LpLoading).
			$field = (string) ($this->fallback()['ownHeading'][self::typeOf(widgetId: $widgetId)] ?? '');
			$title = trim((string) ($content[$field] ?? ''));
		}

		if ($kind === 'heading' && $title === '') {
			// A section heading's words are its content, not its card title.
			$title = trim((string) ($content['title'] ?? $content['text'] ?? ''));
			$text  = trim((string) ($content['description'] ?? ''));
		}

		return [
			'id'          => $id,
			'widgetId'    => $widgetId,
			'title'       => $title,
			'text'        => $text,
			'kind'        => $kind,
			'prose'       => (new FirstPaintProse())->html(widgetId: $widgetId, content: $content),
			'positions'   => $byColumns,
			'phoneHidden' => ($entry['mobileReady'] ?? true) === false,
			// A launcher tile is its own frame: no card border or padding, as WidgetWrapper's chromeless frame.
			'tile'        => in_array(self::typeOf(widgetId: $widgetId), self::TILE_TYPES, true),
			// The filled grid places each card at the placement's own cell.
			'cell'        => [
				'x' => (int) ($placement['gridX'] ?? 0),
				'y' => (int) ($placement['gridY'] ?? 0),
				'w' => (int) ($placement['gridWidth'] ?? 1),
				'h' => (int) ($placement['gridHeight'] ?? 1),
			],
			'fitRows'     => ($content['fitRows'] ?? false) === true,
		];
	}//end frame()

	/**
	 * The page header: the title widget when the dashboard has one
	 * (REQ-TTL-007; the header row then holds the actions only), else the
	 * greeting row when a header placement sets `content.ground` (LpToday),
	 * else the dashboard's name and line.
	 *
	 * @param array<string, mixed>       $dashboard  The dashboard.
	 * @param list<array<string, mixed>> $placements The shown placements.
	 *
	 * @return array{mode: string, name: string, description: string, groundId: string, title: string, content: array<string, mixed>, height: int}
	 */
	private static function header(array $dashboard, array $placements): array {
		$header = [
			'mode'        => 'page',
			'name'        => (string) ($dashboard['name'] ?? ''),
			'description' => (string) ($dashboard['description'] ?? ''),
			'groundId'    => '',
			'title'       => '',
			'content'     => [],
			'height'      => TitlePlacementService::HEIGHT,
		];
		foreach ($placements as $placement) {
			if (($placement['widgetId'] ?? '') === TitlePlacementService::WIDGET_ID) {
				return self::titleHeader(header: $header, placement: $placement);
			}
		}

		foreach ($placements as $placement) {
			if (($placement['widgetId'] ?? '') === 'header' && ($placement['content']['ground'] ?? false) === true) {
				$header['mode']     = 'greeting';
				$header['groundId'] = (string) ($placement['id'] ?? '');
				$header['content']  = (array) $placement['content'];
				$header['title']    = trim((string) ($placement['content']['title'] ?? ''));
				if ($header['title'] === '') {
					$header['title'] = $header['name'];
				}

				break;
			}
		}

		return $header;
	}//end header()

	/**
	 * The page header of a dashboard with its title widget: mode `title`, the
	 * widget's frame id, the dashboard's name, the subline's content and the
	 * widget's height (one row shows the title only).
	 *
	 * @param array<string, mixed> $header    The page header so far.
	 * @param array<string, mixed> $placement The title placement.
	 *
	 * @return array{mode: string, name: string, description: string, groundId: string, title: string, content: array<string, mixed>, height: int}
	 */
	private static function titleHeader(array $header, array $placement): array {
		$content = (array) $placement['content'];

		return [
			'mode'     => 'title',
			'groundId' => (string) ($placement['id'] ?? ''),
			'title'    => $header['name'],
			'content'  => [
				'subline'  => (string) ($content['subline'] ?? TitlePlacementService::SUBLINE_GREETING),
				'greeting' => ($content['greeting'] ?? true) !== false,
				'showDate' => ($content['showDate'] ?? true) !== false,
				'showWeek' => ($content['showWeek'] ?? true) !== false,
			] + self::greetingHeading(content: $content),
			'height'   => (int) ($placement['gridHeight'] ?? TitlePlacementService::HEIGHT),
		] + $header;
	}//end titleHeader()

	/**
	 * What the shell needs to draw a greeting heading (content.heading 'greeting') where the mounted TitleWidget
	 * draws it: the date line's extra parts, the inline inset and block offset, whether the page's controls show,
	 * and the row of figures under the text (figuresBelow) whose height centres the block: the count of figures
	 * and whether any carries a note line. Nothing for a title by name.
	 *
	 * @param array<string, mixed> $content The title placement's content.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/first-paint-shell/spec.md#requirement-the-server-renders-the-page-header-as-text-req-fps-001
	 */
	private static function greetingHeading(array $content): array {
		if (($content['heading'] ?? '') !== 'greeting') {
			return [];
		}

		$figures = array_values(array_filter((array) ($content['figures'] ?? []), 'is_array'));
		$notes   = array_filter($figures, static fn (array $figure): bool => trim((string) ($figure['note'] ?? '')) !== '');

		$below     = ($content['figuresBelow'] ?? false) === true && $figures !== [];
		$figureRow = 0.0;
		if ($below === true) {
			$figureRow = self::GREETING_FIGURE_ROW_PX;
			if ($notes !== []) {
				$noteSize   = self::clampedNumber(value: $content['figureNoteSize'] ?? null, min: 8, max: 24) ?? self::GREETING_FIGURE_NOTE_PX;
				$figureRow += round($noteSize * self::GREETING_FIGURE_NOTE_LINE, 1);
			}
		}

		return [
			'heading'         => 'greeting',
			'dateLineContext' => trim((string) ($content['dateLineContext'] ?? '')),
			'dateLineWeek'    => ($content['dateLineWeek'] ?? false) === true,
			'showControls'    => ($content['showControls'] ?? true) !== false,
			'figuresBelow'    => $below,
			'figureRowPx'     => $figureRow,
			'padding'         => self::greetingPadding(content: $content),
		];
	}//end greetingHeading()

	/**
	 * The title root's padding on the page, as custom properties for the shell's frame: the inline inset less the
	 * 8 px the page's widget card already gives (`max(0, inset - 8)`, launchpad's page rule for the title), and the
	 * block offset as TitleWidget writes it (twice the offset at the other end).
	 *
	 * @param array<string, mixed> $content The title placement's content.
	 *
	 * @return string The declarations, '' for none.
	 *
	 * @spec openspec/specs/first-paint-shell/spec.md#requirement-the-page-takes-over-without-a-layout-shift-req-fps-003
	 */
	private static function greetingPadding(array $content): string {
		$style = '';
		$inset = self::clampedNumber(value: $content['inlineInset'] ?? null, min: 0, max: 64);
		if ($inset !== null && $inset > 8) {
			$style .= '--gi:'.($inset - 8).'px;';
		}

		$offset = self::clampedNumber(value: $content['blockOffset'] ?? null, min: -32, max: 32);
		if ($offset !== null && $offset !== 0.0) {
			$property = '--gs:';
			if ($offset < 0) {
				$property = '--ge:';
			}

			$style .= $property.(abs($offset) * 2).'px;';
		}

		return $style;
	}//end greetingPadding()

	/**
	 * A number from the placement's content when it lies in range, else null (TitleWidget ignores it then too).
	 *
	 * @param mixed     $value The content value.
	 * @param int|float $min   The smallest accepted value.
	 * @param int|float $max   The largest accepted value.
	 *
	 * @return float|null
	 *
	 * @spec openspec/specs/first-paint-shell/spec.md#requirement-the-server-renders-the-page-header-as-text-req-fps-001
	 */
	private static function clampedNumber(mixed $value, int|float $min, int|float $max): ?float {
		if (is_int($value) === false && is_float($value) === false && (is_string($value) === false || is_numeric($value) === false)) {
			return null;
		}

		$number = (float) $value;
		if ($number < $min || $number > $max) {
			return null;
		}

		return $number;
	}//end clampedNumber()

	/**
	 * The frame's title as the mounted card shows it: none when the title
	 * is switched off, else the custom title, else the catalogue's.
	 *
	 * @param array<string, mixed> $placement The placement.
	 * @param array<string, mixed> $entry     Its catalogue entry.
	 *
	 * @return string
	 */
	private static function titleOf(array $placement, array $entry): string {
		if ((int) ($placement['showTitle'] ?? 1) === 0) {
			return '';
		}

		$custom = trim((string) ($placement['customTitle'] ?? ''));
		if ($custom !== '') {
			return $custom;
		}

		return (string) ($entry['title'] ?? '');
	}//end titleOf()

	/**
	 * The fallback table.
	 *
	 * @return array{default: string, kinds: array<string, string>}
	 */
	private function fallback(): array {
		if ($this->fallback === null) {
			$read = json_decode((string) file_get_contents(__DIR__.'/first-paint-kinds.json'), true);
			$own = (array) ($read['ownHeading'] ?? []);
			unset($own['_comment']);
			$this->fallback = [
				'default'    => (string) ($read['default'] ?? 'rows'),
				'kinds'      => (array) ($read['kinds'] ?? []),
				'ownHeading' => $own,
			];
		}

		return $this->fallback;
	}//end fallback()
}//end class
