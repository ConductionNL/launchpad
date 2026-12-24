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
	 * The title content keys the shell needs to draw a greeting heading (content.heading 'greeting') as the mounted
	 * TitleWidget does; the template reads them through FirstPaintTitleHeading.
	 */
	public const GREETING_HEADING_KEYS = [
		'heading', 'dateLineContext', 'dateLineWeek', 'showControls', 'figuresBelow', 'figures', 'figureNoteSize', 'inlineInset', 'blockOffset',
	];

	/**
	 * The placeholder kinds a frame can have.
	 */
	public const KINDS = ['rows', 'dated', 'marked', 'timed', 'lines', 'block', 'tiles', 'counter', 'heading'];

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
	 * The page's API reads of the current build (WorkspaceApiReads), for frames drawn from data.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $reads = [];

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
	 *                                              the placement ids the personal layer hides for this reader, and `reads`,
	 *                                              the API reads the page carries (path, params, data).
	 * @param list<array<string, mixed>> $catalogue The widget catalogue the page carries (id, title, placeholder, mobileReady).
	 *
	 * @return array{header: array<string, mixed>, columns: list<int>, frames: list<array<string, mixed>>, fill: bool, tracks: list<string>}
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) UnavailableNcWidgets is a stateless filter of pure functions over the placements.
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
	 * @spec openspec/changes/first-paint-announcement-card/tasks.md#task-1.2
	 */
	public function build(array $page, array $catalogue): array {
		$dashboard     = (array) ($page['dashboard'] ?? []);
		$placements    = (array) ($page['placements'] ?? []);
		$columns       = (int) ($dashboard['gridColumns'] ?? 12);
		$this->entries = [];
		$this->reads   = array_values(array_filter((array) ($page['reads'] ?? []), 'is_array'));
		foreach ($catalogue as $entry) {
			$this->entries[(string) ($entry['id'] ?? '')] = $entry;
		}

		$shown = self::visiblePlacements(placements: $placements, hidden: (array) ($page['hidden'] ?? []));
		// REQ-WDG-074: a Nextcloud widget whose app is missing is left out, and its row closes up.
		$shown = UnavailableNcWidgets::without(placements: $shown, catalogue: $catalogue);

		$header  = self::header(dashboard: $dashboard, placements: $shown);
		$firstId = '';
		if ($header['mode'] === 'title') {
			$firstId = $header['groundId'];
		}

		$positions = $this->layout->layout(
			nodes: self::layoutNodes(placements: $shown),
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
	 * The placements a reader sees: visible, not hidden by the personal layer, content read as an array.
	 *
	 * @param list<array<string, mixed>> $placements The placements as the page's layout carries them.
	 * @param array<int, mixed>          $hidden     The placement ids the personal layer hides.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function visiblePlacements(array $placements, array $hidden): array {
		$hiddenIds = array_map('strval', $hidden);
		$shown     = array_values(
			array_filter(
				$placements,
				static fn (array $placement): bool => (int) ($placement['isVisible'] ?? 1) !== 0
					&& in_array((string) ($placement['id'] ?? ''), $hiddenIds, true) === false
			)
		);
		// An empty content blob is on the wire as `{}` (WidgetPlacement::wireObject):
		// read every content as an array, so a key lookup never meets an object.
		return array_map(
			static fn (array $placement): array => ['content' => (array) ($placement['content'] ?? [])] + $placement,
			$shown
		);
	}//end visiblePlacements()

	/**
	 * The layout engine's nodes for the shown placements.
	 *
	 * @param list<array<string, mixed>> $placements The shown placements.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function layoutNodes(array $placements): array {
		return array_map(
			static fn (array $placement): array => [
				'id' => (string) ($placement['id'] ?? ''),
				'x'  => (int) ($placement['gridX'] ?? 0),
				'y'  => (int) ($placement['gridY'] ?? 0),
				'w'  => (int) ($placement['gridWidth'] ?? 1),
				'h'  => (int) ($placement['gridHeight'] ?? 1),
				'minW' => self::minWidth(placement: $placement),
			],
			$placements
		);
	}//end layoutNodes()

	/**
	 * The placeholder kind of a placement, in the order of REQ-FPS-009: the
	 * manifest declaration the placement carries, the shape its content asks
	 * for (first-paint-kinds.json `byContent`: a list in the layout it loads
	 * into, skeletons-follow-the-loaded-layout), the declaration of its type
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
		$byContent = self::contentShape(rules: (array) ($this->fallback()['byContent'][$widgetId] ?? []), content: (array) ($placement['content'] ?? []));
		foreach ([$placement['placeholder'] ?? null, $byContent, $registry[$widgetId] ?? null, $entry['placeholder'] ?? null] as $declared) {
			$shape = self::shapeOf(declared: $declared);
			if ($shape !== null) {
				return $shape;
			}
		}

		$fallback = $this->fallback();

		return $fallback['kinds'][$widgetId] ?? $fallback['default'];
	}//end kindOf()

	/**
	 * The shape the first matching content rule names: a rule matches when its
	 * `field` equals `equals`, is one of `in`, or (`present`) is set and not
	 * empty; a rule without `field` always matches. Null when none matches.
	 *
	 * @param array<int|string, mixed> $rules   The type's rules, in order.
	 * @param array<string, mixed>     $content The placement's content.
	 *
	 * @return string|null The rule's shape, or null.
	 *
	 * @spec openspec/changes/archive/2026-12-04-skeletons-follow-the-loaded-layout/tasks.md#task-1
	 */
	public static function contentShape(array $rules, array $content): ?string {
		foreach ($rules as $rule) {
			if (is_array($rule) === false || is_string($rule['shape'] ?? null) === false) {
				continue;
			}

			if (self::contentRuleMatches(rule: $rule, content: $content) === false) {
				continue;
			}

			return $rule['shape'];
		}//end foreach

		return null;
	}//end contentShape()

	/**
	 * Whether one content rule matches: without `field` it always does; with
	 * one, the field's value equals `equals`, is one of `in`, or (neither
	 * given) is set and not empty.
	 *
	 * @param array<string, mixed> $rule    The rule.
	 * @param array<string, mixed> $content The placement's content.
	 *
	 * @return bool True when the rule applies.
	 *
	 * @spec openspec/changes/archive/2026-12-04-skeletons-follow-the-loaded-layout/tasks.md#task-1
	 */
	private static function contentRuleMatches(array $rule, array $content): bool {
		if (isset($rule['field']) === false) {
			return true;
		}

		$value = $content[(string) $rule['field']] ?? null;
		return match (true) {
			array_key_exists('equals', $rule) => $value === $rule['equals'],
			isset($rule['in']) === true       => in_array($value, (array) $rule['in'], true),
			default                           => $value !== null && $value !== '' && $value !== [] && $value !== false,
		};
	}//end contentRuleMatches()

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
	 *
	 * @spec openspec/changes/first-paint-announcement-card/tasks.md#task-1.2
	 */
	private function frame(array $placement, array $positions): array {
		$widgetId = (string) ($placement['widgetId'] ?? '');
		$content  = (array) ($placement['content'] ?? []);
		$kind     = $this->kindOf(widgetId: $widgetId, entry: ($this->entries[$widgetId] ?? []), placement: $placement);

		return [
			'id'       => (string) ($placement['id'] ?? ''),
			'widgetId' => $widgetId,
			...$this->words(placement: $placement, kind: $kind),
			'kind'     => $kind,
			'prose'    => (new FirstPaintProse())->html(widgetId: $widgetId, content: $content),
			// An announcement frame's first card (REQ-FPS-012) and a welcome banner's content, as text.
			...$this->textCards(widgetId: $widgetId, content: $content),
			...$this->chrome(placement: $placement, positions: $positions),
		];
	}//end frame()

	/**
	 * A frame's title and text.
	 *
	 * @param array<string, mixed> $placement The placement.
	 * @param string               $kind      The frame kind.
	 *
	 * @return array{title: string, text: string}
	 *
	 * @spec openspec/changes/first-paint-announcement-card/tasks.md#task-1.2
	 */
	private function words(array $placement, string $kind): array {
		$widgetId = (string) ($placement['widgetId'] ?? '');
		$content  = (array) ($placement['content'] ?? []);
		$title    = self::titleOf(placement: $placement, entry: ($this->entries[$widgetId] ?? []));
		$text     = '';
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

		return ['title' => $title, 'text' => $text];
	}//end words()

	/**
	 * A frame's place and chrome: positions per column count, phone notice,
	 * tile look, own cell and row fit.
	 *
	 * @param array<string, mixed>                                             $placement The placement.
	 * @param array<int, array<string, array{x: int, y: int, w: int, h: int}>> $positions Positions per column count.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/first-paint-announcement-card/tasks.md#task-1.2
	 */
	private function chrome(array $placement, array $positions): array {
		$widgetId = (string) ($placement['widgetId'] ?? '');
		$entry    = ($this->entries[$widgetId] ?? []);

		return [
			'positions'   => self::positionsOf(id: (string) ($placement['id'] ?? ''), positions: $positions),
			'phoneHidden' => ($entry['mobileReady'] ?? true) === false,
			// The name the phone's hidden-widgets notice gives it (FirstPaintPhoneNotice).
			'phoneTitle'  => (new FirstPaintPhoneNotice())->title(placement: $placement, entry: $entry),
			// A launcher tile is its own frame: no card border or padding, as WidgetWrapper's chromeless frame.
			'tile'        => in_array(self::typeOf(widgetId: $widgetId), self::TILE_TYPES, true),
			// The filled grid places each card at the placement's own cell.
			'cell'        => self::cellOf(placement: $placement),
			'fitRows'     => (((array) ($placement['content'] ?? []))['fitRows'] ?? false) === true,
		];
	}//end chrome()

	/**
	 * One placement's position per column count.
	 *
	 * @param string                                                           $id        The placement id.
	 * @param array<int, array<string, array{x: int, y: int, w: int, h: int}>> $positions Positions per column count.
	 *
	 * @return array<int, array{x: int, y: int, w: int, h: int}>
	 *
	 * @spec openspec/changes/first-paint-announcement-card/tasks.md#task-1.2
	 */
	private static function positionsOf(string $id, array $positions): array {
		$byColumns = [];
		foreach ($positions as $count => $byId) {
			$byColumns[$count] = $byId[$id];
		}

		return $byColumns;
	}//end positionsOf()

	/**
	 * The placement's own grid cell.
	 *
	 * @param array<string, mixed> $placement The placement.
	 *
	 * @return array{x: int, y: int, w: int, h: int}
	 *
	 * @spec openspec/changes/first-paint-announcement-card/tasks.md#task-1.2
	 */
	private static function cellOf(array $placement): array {
		return [
			'x' => (int) ($placement['gridX'] ?? 0),
			'y' => (int) ($placement['gridY'] ?? 0),
			'w' => (int) ($placement['gridWidth'] ?? 1),
			'h' => (int) ($placement['gridHeight'] ?? 1),
		];
	}//end cellOf()

	/**
	 * The text cards a frame carries: the first announcement of an announcement
	 * frame (REQ-FPS-012) and a welcome banner's content, each null when the
	 * placement is not one.
	 *
	 * @param string               $widgetId The placement's widget type.
	 * @param array<string, mixed> $content  The placement's content.
	 *
	 * @return array{announcement: array{category: string, title: string, body: string}|null, banner: array<string, mixed>|null}
	 *
	 * @spec openspec/specs/first-paint-shell/spec.md#requirement-the-server-renders-the-page-header-as-text-req-fps-001
	 */
	private function textCards(string $widgetId, array $content): array {
		$banner = null;
		if ((new FirstPaintBanner())->applies(widgetId: $widgetId, content: $content) === true) {
			$banner = $content;
		}

		return [
			'announcement' => (new FirstPaintAnnouncement())->card(widgetId: $widgetId, content: $content, reads: $this->reads),
			'banner'       => $banner,
		];
	}//end textCards()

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
			] + array_intersect_key($content, array_flip(self::GREETING_HEADING_KEYS)),
			'height'   => (int) ($placement['gridHeight'] ?? TitlePlacementService::HEIGHT),
		] + $header;
	}//end titleHeader()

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
			$byContent = (array) ($read['byContent'] ?? []);
			unset($byContent['_comment']);
			$this->fallback = [
				'default'    => (string) ($read['default'] ?? 'rows'),
				'kinds'      => (array) ($read['kinds'] ?? []),
				'ownHeading' => $own,
				'byContent'  => $byContent,
			];
		}

		return $this->fallback;
	}//end fallback()

	/**
	 * The fewest columns a placement may take on the grid, as the page gives
	 * it (withTypeMinHeight in src/views/Views.vue, CnDashboardGrid's
	 * minWidth): an app tile one, the title widget three, every other widget
	 * the grid's two. The medium-grid layout keeps it (#3436).
	 *
	 * @param array<string, mixed> $placement The placement.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
	 */
	private static function minWidth(array $placement): int {
		$widgetId = (string) ($placement['widgetId'] ?? '');
		if ($widgetId === 'tile' || $widgetId === 'app-tile' || str_starts_with($widgetId, 'tile-') === true || empty($placement['tileType']) === false) {
			return 1;
		}

		if ($widgetId === 'title') {
			return 3;
		}

		return 2;
	}//end minWidth()
}//end class
