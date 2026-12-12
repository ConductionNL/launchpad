/**
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * useGridManager — combined GridStack configuration + Vue 2 composable.
 *
 * Three responsibilities live in this single module:
 *
 * 1. Grid configuration constants and helpers (REQ-GRID-007 responsive
 *    breakpoints, REQ-GRID-012 cell geometry, REQ-GRID-013 GridStack v12 pin):
 *    - `CELL_HEIGHT`, `GRID_MARGIN`, `DEFAULT_COLUMNS`, `BREAKPOINTS`,
 *      `COLUMN_LAYOUT`, `CELL_HEIGHT_CSS_VAR`
 *    - `getColumnOpts()` — returns the `columnOpts` bag for `GridStack.init`
 *    - `syncCellHeightCssVar()` — mirrors `CELL_HEIGHT` into a CSS variable
 *
 * 2. Add-widget placement helper (REQ-GRID-014 single placement authority):
 *    - `placeNewWidget(spec, placements, options?)` — the first free spot for
 *      the new widget, rows from the top left, else a fresh row below all
 *      existing widgets; never moves existing widgets. Single legal caller of `grid.addWidget(...)` in the codebase
 *      (enforced by grep test).
 *    - `DEFAULT_W`, `DEFAULT_H` constants.
 *
 * 3. Right-click context-menu state for widget placements
 *    (REQ-WDG-015..017, widget-context-menu):
 *    - `useGridManager({canEdit, onEdit, onRemove, ...})` factory
 *    - Tracks `contextMenuOpen`, `contextMenuPosition`, `selectedWidget`
 *    - `onWidgetRightClick`, `closeContextMenu`, `triggerEdit`,
 *      `triggerRemove`, `attach`, `detach`
 *
 * Why combined: all three halves were authored independently (responsive
 * grid breakpoints + widget collision placement + widget context menu) but
 * converged on a single composable file as the natural home for grid-coupled
 * logic.
 *
 * Naming note
 * -----------
 * GridStack v12 calls the responsive options bag `columnOpts` (not
 * `columnOptions` or `responsive`). The exported `getColumnOpts()` factory
 * returns an object that can be spread directly into `GridStack.init`.
 *
 * Placement-helper rule (REQ-GRID-014)
 * ------------------------------------
 * `placeNewWidget(spec, placements, options?)` is the SINGLE authority for
 * "where does the next widget go?". All add-widget code paths (toolbar
 * dropdown, keyboard shortcut, drag-from-picker, AddWidgetModal submit)
 * MUST funnel through it. Inline calls to `grid.addWidget(...)` outside
 * this file are forbidden and enforced by a grep test.
 */

import { reactive } from 'vue'

// ---------------------------------------------------------------------------
// Grid configuration constants (REQ-GRID-007/012/013)
// ---------------------------------------------------------------------------

/**
 * Cell height in pixels. Single source of truth for both the JS init call
 * and the `--launchpad-cell-height` CSS custom property.
 *
 * @type {number}
 */
export const CELL_HEIGHT = 68

/**
 * Inter-cell margin in pixels. Applied uniformly to all four sides by
 * GridStack when passed as a number.
 *
 * @type {number}
 */
export const GRID_MARGIN = 8

/**
 * Default column count for a dashboard that does not override `gridColumns`.
 *
 * @type {number}
 */
export const DEFAULT_COLUMNS = 12

/**
 * Responsive breakpoint table — four entries, monotonically descending.
 *   1400 px : full HD desktops (12 columns)
 *   1100 px : standard laptops with the Nextcloud sidebar visible (8)
 *    768 px : iPad portrait threshold (4)
 *    480 px : standard mobile breakpoint (1, single-column stack)
 *
 * @type {Array<{ w: number, c: number }>}
 */
export const BREAKPOINTS = Object.freeze([
	{ w: 1400, c: 12 },
	{ w: 1100, c: 8 },
	{ w: 768, c: 4 },
	{ w: 480, c: 1 },
])

/**
 * GridStack reflow algorithm name.
 *
 * @type {'moveScale'}
 */
export const COLUMN_LAYOUT = 'moveScale'

/**
 * CSS custom-property name used to mirror `CELL_HEIGHT` into the cascade.
 *
 * @type {string}
 */
export const CELL_HEIGHT_CSS_VAR = '--launchpad-cell-height'

/**
 * Build the `columnOpts` object passed to `GridStack.init`. Returned as a
 * fresh shallow copy so callers can mutate without affecting the frozen
 * `BREAKPOINTS` constant.
 *
 * @return {{ breakpoints: Array<{ w: number, c: number }>, layout: string, breakpointForWindow: boolean }}
 */
/** @spec openspec/specs/grid-layout/spec.md */
export function getColumnOpts() {
	return {
		breakpoints: BREAKPOINTS.map((b) => ({ ...b })),
		layout: COLUMN_LAYOUT,
		breakpointForWindow: true,
	}
}

/**
 * Mirror the JS `CELL_HEIGHT` value into the CSS `--launchpad-cell-height`
 * custom property on the document root. No-op when `document` is unavailable.
 *
 * @return {void}
 */
/** @spec openspec/specs/grid-layout/spec.md */
export function syncCellHeightCssVar() {
	if (typeof document === 'undefined' || !document.documentElement) {
		return
	}
	document.documentElement.style.setProperty(
		CELL_HEIGHT_CSS_VAR,
		`${CELL_HEIGHT}px`,
	)
}

// ---------------------------------------------------------------------------
// Widget placement helper (REQ-GRID-006 + REQ-GRID-014)
// ---------------------------------------------------------------------------

/**
 * Default widget width in grid columns when the caller omits `spec.w`.
 *
 * @type {number}
 */
export const DEFAULT_W = 4

/**
 * Default widget height in grid rows when the caller omits `spec.h`.
 *
 * @type {number}
 */
export const DEFAULT_H = 4

/**
 * Compute the placement coordinates for a new widget being added to the
 * dashboard.
 *
 * Behaviour (REQ-GRID-006, #3489): the first free spot for the widget's size,
 * scanning rows from the top and each row from the left, the same rule as the
 * kit's Add widget (REQ-WDG-051/052). When no hole between the existing
 * widgets fits, the widget goes in a fresh row under the lowest one
 * (`x = 0`, `y =` the lowest occupied bottom edge). Existing widgets are never
 * moved (there is no push-down), and an empty dashboard places the first
 * widget at `(0, 0)`.
 *
 * @param {object} spec target widget spec — `w`/`h` default to {@link DEFAULT_W}/{@link DEFAULT_H}
 * @param {Array<object>} placements current placements in LaunchPad field-name form
 *   (`gridX`, `gridY`, `gridWidth`, `gridHeight`, `id`)
 * @param {{gridColumns?: number}} [options] the grid's column count (default {@link DEFAULT_COLUMNS})
 * @return {{ x: number, y: number, w: number, h: number, pushed: Array<{id: (number|string), gridY: number}> }}
 *   `pushed` is always empty — existing widgets are never moved.
 * @spec openspec/specs/grid-layout/spec.md
 */
export function placeNewWidget(spec, placements, options = {}) {
	const w = positiveCells(spec?.w, DEFAULT_W)
	const h = positiveCells(spec?.h, DEFAULT_H)
	const columns = positiveCells(options?.gridColumns, DEFAULT_COLUMNS)
	const bottom = lowestBottomEdge(placements)
	const rects = occupiedCells(placements, columns)
	for (let y = 0; y < bottom; y++) {
		for (let x = 0; x + w <= columns; x++) {
			if (!rects.some((rect) => overlaps(rect, { x, y, w, h }))) {
				return { x, y, w, h, pushed: [] }
			}
		}
	}
	return { x: 0, y: bottom, w, h, pushed: [] }
}

/**
 * A fresh row under the lowest widget (`x = 0`), for a copy that goes below
 * the other widgets (Duplicate, REQ-WDG-050). Nothing moves.
 *
 * @param {object} spec target widget spec — `w`/`h` default to {@link DEFAULT_W}/{@link DEFAULT_H}
 * @param {Array<object>} placements current placements in LaunchPad field-name form
 * @return {{ x: number, y: number, w: number, h: number, pushed: Array }} the spot; `pushed` is empty.
 * @spec openspec/specs/grid-layout/spec.md
 */
export function appendNewWidget(spec, placements) {
	return {
		x: 0,
		y: lowestBottomEdge(placements),
		w: positiveCells(spec?.w, DEFAULT_W),
		h: positiveCells(spec?.h, DEFAULT_H),
		pushed: [],
	}
}

/**
 * The cells the placements take; a missing `gridX`/`gridY` reads as 0, a
 * missing `gridHeight` as 1 and a missing `gridWidth` as the whole row.
 *
 * @param {Array<object>} placements current placements (non-arrays read as none).
 * @param {number} columns the grid's column count.
 * @return {Array<{x: number, y: number, w: number, h: number}>} the rectangles.
 */
function occupiedCells(placements, columns) {
	const safePlacements = Array.isArray(placements) ? placements : []
	return safePlacements.map((p) => ({
		x: Number.isFinite(p?.gridX) ? p.gridX : 0,
		y: Number.isFinite(p?.gridY) ? p.gridY : 0,
		w: Number.isFinite(p?.gridWidth) ? p.gridWidth : columns,
		h: Number.isFinite(p?.gridHeight) ? p.gridHeight : 1,
	}))
}

/**
 * Whether two cell rectangles share a cell.
 *
 * @param {{x: number, y: number, w: number, h: number}} a one rectangle.
 * @param {{x: number, y: number, w: number, h: number}} b the other.
 * @return {boolean} true when they overlap.
 */
function overlaps(a, b) {
	return a.x < b.x + b.w && b.x < a.x + a.w && a.y < b.y + b.h && b.y < a.y + a.h
}

/**
 * A finite, positive cell count, or the fallback.
 *
 * @param {unknown} value the requested cell count.
 * @param {number} fallback the default cell count.
 * @return {number} the cell count to use.
 */
function positiveCells(value, fallback) {
	return Number.isFinite(value) && value > 0 ? value : fallback
}

/**
 * The lowest occupied bottom edge (`gridY + gridHeight`) of the placements;
 * a missing `gridY` reads as 0 and a missing `gridHeight` as 1.
 *
 * @param {Array<object>} placements current placements (non-arrays read as none).
 * @return {number} the bottom edge, 0 for an empty dashboard.
 */
function lowestBottomEdge(placements) {
	const safePlacements = Array.isArray(placements) ? placements : []
	let bottomY = 0
	for (const p of safePlacements) {
		const y = Number.isFinite(p.gridY) ? p.gridY : 0
		const ph = Number.isFinite(p.gridHeight) ? p.gridHeight : 1
		bottomY = Math.max(bottomY, y + ph)
	}
	return bottomY
}

/**
 * Minimum widget width/height in grid cells. Mirrors the `gs-min-w` /
 * `gs-min-h` floor set on every grid item in `DashboardGrid.vue`.
 *
 * @type {number}
 */
export const MIN_CELLS = 2

/**
 * Widget types that may be one row tall, below {@link MIN_CELLS}. A divider
 * is a single line between sections (REQ-DIV-006), a section heading one
 * heading over them (REQ-WDG-031), the active filters one row of chips
 * (REQ-CWF-007).
 *
 * @type {ReadonlyArray<string>}
 */
export const ONE_ROW_TYPES = Object.freeze(['divider', 'section-heading', 'active-filters'])

/**
 * New-widget sizes for types whose spec or content needs one other than the
 * default. Quicklinks is a compact row of icons, 4 by 2 (REQ-QLNK-011). An app
 * tile is one cell of two columns by two rows, the tile square inside it
 * (REQ-APPTILE-002). A banner is one line, so it is wide and two rows tall
 * (#3747); a label is one line too, so it keeps the default width and is two
 * rows tall (#3747). Chart and Graph need six rows and Pie chart five for their axis
 * and legend, Activity report six for its Show activity button (#3734).
 * Map and Embedded page start with a 400 px frame and Week strip wraps its
 * five days onto two or three rows, so each needs eight rows: at a 68 px
 * row a 4 by 4 card leaves 190 px for content (158 px at 1024, where the
 * header is taller), and each extra row adds 68 px (#3734).
 * `w: null` means every column of the dashboard.
 *
 * @type {Readonly<Record<string, {w: (number|null), h: number}>>}
 */
const TYPE_DEFAULT_SIZES = Object.freeze({
	quicklinks: Object.freeze({ w: 4, h: 2 }),
	'app-tile': Object.freeze({ w: 2, h: 2 }),
	banner: Object.freeze({ w: null, h: 2 }),
	label: Object.freeze({ w: 4, h: 2 }),
	chart: Object.freeze({ w: 4, h: 6 }),
	graph: Object.freeze({ w: 4, h: 6 }),
	'pie-chart': Object.freeze({ w: 4, h: 5 }),
	'activity-report': Object.freeze({ w: 4, h: 6 }),
	map: Object.freeze({ w: 4, h: 8 }),
	iframe: Object.freeze({ w: 4, h: 8 }),
	'week-strip': Object.freeze({ w: 4, h: 8 }),
})

/**
 * New-widget heights for {@link ONE_ROW_TYPES} that start taller than the one
 * row they may shrink to. Active filters starts with its title shown, and the
 * title alone is taller than one row, so it starts two rows tall (#3743).
 *
 * @type {Readonly<Record<string, number>>}
 */
const ONE_ROW_TYPE_HEIGHTS = Object.freeze({
	'active-filters': 2,
})

/**
 * The size a new widget of a type gets when the caller names none: a type in
 * {@link ONE_ROW_TYPES} spans every column and is one row tall (REQ-DIV-006),
 * or the height {@link ONE_ROW_TYPE_HEIGHTS} names; a type in
 * {@link TYPE_DEFAULT_SIZES} gets its own size; anything else is
 * {@link DEFAULT_W} by {@link DEFAULT_H}.
 *
 * @param {string} type The widget type.
 * @param {number} [columns] The dashboard's column count.
 * @return {{w: number, h: number}} The size.
 * @spec openspec/specs/divider-widget/spec.md
 * @spec openspec/specs/quicklinks-widget/spec.md
 */
export function defaultSizeFor(type, columns = DEFAULT_COLUMNS) {
	if (ONE_ROW_TYPES.includes(type)) {
		return { w: columns, h: ONE_ROW_TYPE_HEIGHTS[type] ?? 1 }
	}
	const own = Object.hasOwn(TYPE_DEFAULT_SIZES, type) ? TYPE_DEFAULT_SIZES[type] : null
	if (own) {
		return { w: own.w === null ? columns : Math.min(own.w, columns), h: own.h }
	}
	return { w: DEFAULT_W, h: DEFAULT_H }
}

/**
 * Whether two grid rectangles overlap.
 *
 * Half-open intervals: a rect spans columns `[x, x + w)` and rows `[y, y + h)`,
 * so cells that merely touch edge-to-edge (e.g. one ending at y=3 and the next
 * starting at y=3) do NOT collide — which is what makes the push-down in
 * {@link nudgePlacement} settle instead of cascading forever.
 *
 * @param {{x: number, y: number, w: number, h: number}} a First rectangle.
 * @param {{x: number, y: number, w: number, h: number}} b Second rectangle.
 * @return {boolean} true when the two rectangles share at least one cell.
 */
function rectsOverlap(a, b) {
	return a.x < b.x + b.w && b.x < a.x + a.w && a.y < b.y + b.h && b.y < a.y + a.h
}

/**
 * The grid rectangle of a neighbouring placement, with a missing or
 * non-finite position read as 0 and a missing size as 1.
 *
 * @param {{gridX?: number, gridY?: number, gridWidth?: number, gridHeight?: number}} other A placement in LaunchPad field-name form.
 * @return {{x: number, y: number, w: number, h: number}} Its rectangle.
 */
function neighbourRect(other) {
	return {
		x: Number.isFinite(other.gridX) ? other.gridX : 0,
		y: Number.isFinite(other.gridY) ? other.gridY : 0,
		w: Number.isFinite(other.gridWidth) ? other.gridWidth : 1,
		h: Number.isFinite(other.gridHeight) ? other.gridHeight : 1,
	}
}

/**
 * The grid rectangle of the placement being nudged, with a missing or
 * non-finite position read as 0 and a missing size as {@link MIN_CELLS}.
 *
 * @param {{gridX?: number, gridY?: number, gridWidth?: number, gridHeight?: number}} [placement] A placement in LaunchPad field-name form.
 * @return {{x: number, y: number, w: number, h: number}} Its rectangle.
 */
function placementRect(placement) {
	return {
		x: Number.isFinite(placement?.gridX) ? placement.gridX : 0,
		y: Number.isFinite(placement?.gridY) ? placement.gridY : 0,
		w: Number.isFinite(placement?.gridWidth) ? placement.gridWidth : MIN_CELLS,
		h: Number.isFinite(placement?.gridHeight) ? placement.gridHeight : MIN_CELLS,
	}
}

/**
 * One keyboard step per action: each takes the current rectangle and the
 * column count and returns the moved or resized rectangle.
 */
const NUDGES = {
	'move-up': (rect) => ({ ...rect, y: Math.max(0, rect.y - 1) }),
	'move-down': (rect) => ({ ...rect, y: rect.y + 1 }),
	'move-left': (rect) => ({ ...rect, x: Math.max(0, rect.x - 1) }),
	'move-right': (rect, columns) => ({
		...rect,
		x: Math.min(Math.max(0, columns - rect.w), rect.x + 1),
	}),
	'grow-width': (rect, columns) => ({
		...rect,
		w: Math.min(columns - rect.x, rect.w + 1),
	}),
	'shrink-width': (rect) => ({ ...rect, w: Math.max(MIN_CELLS, rect.w - 1) }),
	'grow-height': (rect) => ({ ...rect, h: rect.h + 1 }),
	'shrink-height': (rect, columns, minHeight = MIN_CELLS) => ({ ...rect, h: Math.max(minHeight, rect.h - 1) }),
}

/**
 * Shift a rectangle left so it ends inside the grid's columns.
 *
 * @param {{x: number, y: number, w: number, h: number}} rect The rectangle.
 * @param {number} columns The column count.
 * @return {{x: number, y: number, w: number, h: number}} The rectangle, inside the columns.
 */
function keepInColumns(rect, columns) {
	if (rect.x + rect.w > columns) {
		return { ...rect, x: Math.max(0, columns - rect.w) }
	}
	return rect
}

/**
 * The neighbours a nudged rectangle overlaps, each pushed to the row below it.
 * The moved placement itself and empty entries are skipped.
 *
 * @param {{rect: {x: number, y: number, w: number, h: number}, id?: (number|string)}} moved The nudged rectangle and the id of its placement.
 * @param {Array<object>} allPlacements Every placement on the dashboard.
 * @return {Array<{id: (number|string), gridY: number}>} The pushed neighbours.
 */
function pushedNeighbours(moved, allPlacements) {
	const others = Array.isArray(allPlacements) ? allPlacements : []
	return others
		.filter(
			(other) =>
				other !== null && other !== undefined && other.id !== moved.id,
		)
		.filter((other) => rectsOverlap(moved.rect, neighbourRect(other)))
		.map((other) => ({ id: other.id, gridY: moved.rect.y + moved.rect.h }))
}

/**
 * Compute the candidate rectangle for a keyboard-driven move or resize of
 * an existing placement, reusing the same collision model as
 * {@link placeNewWidget} so keyboard moves get the same push-down
 * behaviour as pointer drags (WCAG 2.1 SC 2.1.1 keyboard-equivalent path).
 *
 * Pure function — no DOM, no GridStack instance — so it is unit-testable
 * and shared between the keyboard move panel and any future caller.
 *
 * Supported actions:
 *   - `move-up` / `move-down` / `move-left` / `move-right` — shift by one
 *     cell, clamped to the grid bounds (x ∈ [0, columns − w], y ≥ 0).
 *   - `grow-width` / `shrink-width` / `grow-height` / `shrink-height` —
 *     resize by one cell, clamped to {@link MIN_CELLS} and the column
 *     count.
 *
 * @param {{gridX: number, gridY: number, gridWidth: number, gridHeight: number, id?: (number|string), widgetId?: string}} placement
 *   the placement being moved/resized (LaunchPad field-name form); a type in
 *   {@link ONE_ROW_TYPES} may shrink to one row
 * @param {string} action one of the supported action strings above
 * @param {Array<object>} allPlacements every placement on the dashboard
 *   (used to compute push-down side effects), in LaunchPad field-name form
 * @param {object} [options] optional knobs
 * @param {number} [options.gridColumns] column count, defaults to {@link DEFAULT_COLUMNS}
 * @return {{ gridX: number, gridY: number, gridWidth: number, gridHeight: number, pushed: Array<{id: (number|string), gridY: number}> }}
 *   the clamped candidate rect plus any existing placements that must be
 *   pushed down to `gridY = newRect.gridY + newRect.gridHeight` to avoid
 *   overlap. `pushed` is empty when the move/resize is a no-op or clear.
 * @spec openspec/specs/grid-layout/spec.md
 */
export function nudgePlacement(placement, action, allPlacements, options = {}) {
	const columns = options.gridColumns || DEFAULT_COLUMNS
	const minHeight = ONE_ROW_TYPES.includes(placement?.widgetId) ? 1 : MIN_CELLS
	const nudge = Object.hasOwn(NUDGES, action) ? NUDGES[action] : (rect) => rect
	const rect = keepInColumns(nudge(placementRect(placement), columns, minHeight), columns)

	return {
		gridX: rect.x,
		gridY: rect.y,
		gridWidth: rect.w,
		gridHeight: rect.h,
		pushed: pushedNeighbours({ rect, id: placement?.id }, allPlacements),
	}
}

// ---------------------------------------------------------------------------
// Right-click context-menu state (REQ-WDG-015..017)
// ---------------------------------------------------------------------------

/**
 * Default popover dimensions used when clamping. `min-width: 150px`
 * (REQ-WDG-017) is only a lower bound — the actual rendered box is wider
 * once "Visibility rules…" is laid out at the default NC theme font
 * (measured ~156.5px), and taller now that the popover has grown to 5 menu
 * items (Edit, Move, Visibility rules…, Remove, Cancel —
 * WidgetContextMenu.vue; measured ~232.5px). These constants MUST be kept
 * at or above the real rendered size — and re-measured whenever
 * WidgetContextMenu.vue's item count or label text changes — or the clamp
 * math reports success while the real popover still renders past the
 * viewport edge (REQ-WDG-017). A small margin over the measured values
 * absorbs theme/font differences.
 */
const DEFAULT_MENU_WIDTH = 170
const DEFAULT_MENU_HEIGHT = 245

/**
 * Create a grid-manager state container for the right-click context menu.
 *
 * @param {object} options factory options
 * @param {{value: boolean}} options.canEdit reactive boolean controlling
 *   whether right-click opens the popover.
 * @param {(widget: object) => void} [options.onEdit] called on Edit click.
 * @param {(widget: object) => void} [options.onRemove] called on Remove click.
 * @param {(widget: object) => void} [options.onMove] called on Move click —
 *   opens the keyboard move/resize panel (WCAG 2.1 SC 2.1.1).
 * @param {(widget: object) => void} [options.onVisibilityRules] called on
 *   "Visibility rules…" click.
 * @param {number} [options.menuWidth] override for clamp width (px)
 * @param {number} [options.menuHeight] override for clamp height (px)
 * @param {{innerWidth: number, innerHeight: number}} [options.viewport] override
 *   for the viewport (defaults to `window`); injectable for tests.
 * @return {{
 *   state: {contextMenuOpen: boolean, contextMenuPosition: {x: number, y: number}, selectedWidget: (object|null)},
 *   onWidgetRightClick: (event: MouseEvent, widget: object) => void,
 *   closeContextMenu: () => void,
 *   triggerEdit: () => void,
 *   triggerRemove: () => void,
 *   triggerMove: () => void,
 *   triggerVisibilityRules: () => void,
 *   attach: () => void,
 *   detach: () => void,
 * }}
 * @spec openspec/specs/grid-layout/spec.md
 */
export function useGridManager(options = {}) {
	const {
		canEdit,
		onEdit,
		onRemove,
		onMove,
		onVisibilityRules,
		menuWidth = DEFAULT_MENU_WIDTH,
		menuHeight = DEFAULT_MENU_HEIGHT,
		viewport,
	} = options

	const state = reactive({
		contextMenuOpen: false,
		contextMenuPosition: { x: 0, y: 0 },
		selectedWidget: null,
	})

	/**
	 *
	 */
	function getViewport() {
		const v = viewport || (typeof window !== 'undefined' ? window : null)
		if (!v) {
			return { width: Infinity, height: Infinity }
		}
		return { width: v.innerWidth, height: v.innerHeight }
	}

	/**
	 * Keep the context menu fully on screen by pulling it back inside the
	 * viewport when opening it at the cursor would overflow the right or
	 * bottom edge.
	 *
	 * @param {number} x the cursor's viewport X coordinate.
	 * @param {number} y the cursor's viewport Y coordinate.
	 * @return {{x: number, y: number}} the clamped menu origin.
	 */
	function clampToViewport(x, y) {
		const { width, height } = getViewport()
		let clampedX = x
		let clampedY = y
		if (clampedX + menuWidth > width) {
			clampedX = Math.max(0, width - menuWidth)
		}
		if (clampedY + menuHeight > height) {
			clampedY = Math.max(0, height - menuHeight)
		}
		return { x: clampedX, y: clampedY }
	}

	/**
	 * Open the widget context menu at the cursor, suppressing the browser's
	 * own menu. A no-op when the user cannot edit this dashboard.
	 *
	 * @param {MouseEvent} event the contextmenu event.
	 * @param {object} widget the placement that was right-clicked.
	 * @return {void}
	 */
	function onWidgetRightClick(event, widget) {
		if (!canEdit || !canEdit.value) {
			return
		}
		event.preventDefault()
		const { x, y } = clampToViewport(event.clientX, event.clientY)
		state.contextMenuPosition = { x, y }
		state.selectedWidget = widget
		state.contextMenuOpen = true
	}

	/**
	 *
	 */
	function closeContextMenu() {
		state.contextMenuOpen = false
		state.selectedWidget = null
	}

	/**
	 *
	 */
	function triggerEdit() {
		const widget = state.selectedWidget
		closeContextMenu()
		if (typeof onEdit === 'function' && widget) {
			onEdit(widget)
		}
	}

	/**
	 *
	 */
	function triggerRemove() {
		const widget = state.selectedWidget
		closeContextMenu()
		if (typeof onRemove === 'function' && widget) {
			onRemove(widget)
		}
	}

	/**
	 *
	 */
	function triggerMove() {
		const widget = state.selectedWidget
		closeContextMenu()
		if (typeof onMove === 'function' && widget) {
			onMove(widget)
		}
	}

	/**
	 *
	 */
	function triggerVisibilityRules() {
		const widget = state.selectedWidget
		closeContextMenu()
		if (typeof onVisibilityRules === 'function' && widget) {
			onVisibilityRules(widget)
		}
	}

	/**
	 * Close the context menu on any click outside it (the standard popover
	 * dismissal), while leaving clicks inside the menu to its own handlers.
	 *
	 * @param {MouseEvent} event the document click event.
	 * @return {void}
	 */
	function handleDocumentClick(event) {
		if (!state.contextMenuOpen) {
			return
		}
		const target = event.target
		if (
			target
			&& typeof target.closest === 'function'
			&& target.closest('.widget-context-menu')
		) {
			return
		}
		closeContextMenu()
	}

	let attached = false

	/**
	 *
	 */
	function attach() {
		if (attached || typeof document === 'undefined') {
			return
		}
		document.addEventListener('click', handleDocumentClick)
		attached = true
	}

	/**
	 *
	 */
	function detach() {
		if (!attached || typeof document === 'undefined') {
			return
		}
		document.removeEventListener('click', handleDocumentClick)
		attached = false
		closeContextMenu()
	}

	return {
		state,
		onWidgetRightClick,
		closeContextMenu,
		triggerEdit,
		triggerRemove,
		triggerMove,
		triggerVisibilityRules,
		attach,
		detach,
	}
}
