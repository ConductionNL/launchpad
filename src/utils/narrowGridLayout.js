/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { getDashboardColumnOpts } from '@conduction/nextcloud-vue'
import { TITLE_WIDGET_ID } from './titleWidget.js'

/** Grids this narrow or narrower lay the widgets out in reading order. */
export const NARROW_COLUMNS = 4

/**
 * How many GridStack rows CnDashboardGrid draws one layout row as on a
 * packing grid (`float: false`) with a size-to-content cell, in view mode
 * (its ROW_SPLIT). The column layout then sees every `y` and `h` that many
 * times larger.
 */
export const PACKED_ROW_SPLIT = 80

/**
 * The breakpoints of the dashboard grid: nextcloud-vue's default table
 * (1400, 1100, 768) without its one-column phone step, so a phone keeps four
 * columns and app tiles sit four to a row (board LpMobile) instead of one tile
 * per screen-wide row.
 *
 * @type {ReadonlyArray<{w: number, c: number}>}
 */
export const DASHBOARD_BREAKPOINTS = Object.freeze([
	{ w: 1400, c: 12 },
	{ w: 1100, c: 8 },
	{ w: 768, c: NARROW_COLUMNS },
])

/**
 * Whether a node is one cell wide in the layout it comes from: an app tile.
 *
 * @param {{w?: number}} node The GridStack node.
 * @param {number} fromColumns The column count of that layout.
 * @return {boolean}
 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
 */
function isCell(node, fromColumns) {
	return (node.w ?? 1) * 12 <= fromColumns
}

/**
 * Whether a node is a one-row heading (the section heading widget).
 *
 * @param {{h?: number}} node The GridStack node.
 * @param {number} [rowSplit] GridStack rows per layout row.
 * @return {boolean}
 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
 */
function isHeading(node, rowSplit = 1) {
	return (node.h ?? rowSplit) === rowSplit
}

/**
 * Whether a node holds the dashboard's title widget.
 *
 * @param {{el?: Element, widgetId?: string}} node The GridStack node.
 * @return {boolean}
 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-on-a-narrow-screen-the-title-comes-first-req-ttl-006
 */
function isTitleNode(node) {
	return (
		node.widgetId === TITLE_WIDGET_ID
		|| Boolean(node.el?.querySelector?.(`[data-widget-id="${TITLE_WIDGET_ID}"]`))
	)
}

/**
 * A node's row and column, 0 where it has none.
 *
 * @param {{x?: number, y?: number}} node The node.
 * @return {Array<number>} `[y, x]`.
 */
function yx(node) {
	return [node.y ?? 0, node.x ?? 0]
}

/**
 * A node's reading-order key: the title first, a tile under its heading's
 * place, every other node by its own row and column.
 *
 * @param {object} node The node.
 * @param {{headings: Array<object>, fromColumns: number}} layout The headings of the wider layout, and its column count.
 * @return {Array<number>} The key, compared element by element.
 */
function readingKey(node, layout) {
	if (isTitleNode(node)) {
		return [-1, -1, -1, -1]
	}
	const owner = isCell(node, layout.fromColumns)
		? ownerHeading(node, layout.headings)
		: undefined
	return owner ? [...yx(owner), ...yx(node)] : [...yx(node), -1, -1]
}

/**
 * Reading order on a narrow grid. The title widget comes first wherever it
 * stands on the wide grid (REQ-TTL-006); every other widget is read top to
 * bottom, left to right, except that a tile belongs to the nearest heading
 * above it whose columns it falls in, so two tile groups side by side ("My
 * apps" and "Collaborate") each stay under their own heading.
 *
 * @param {Array<{x?: number, y?: number, w?: number, h?: number}>} nodes The nodes in the wider layout.
 * @param {number} fromColumns The column count of that layout.
 * @param {number} [rowSplit] GridStack rows per layout row.
 * @return {Array<object>} The nodes in reading order.
 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
 */
export function readingOrder(nodes, fromColumns, rowSplit = 1) {
	const headings = nodes.filter(
		(node) => isHeading(node, rowSplit) && !isCell(node, fromColumns),
	)
	const compare = (a, b) => {
		const at = a.findIndex((value, i) => value !== b[i])
		return at === -1 ? 0 : a[at] - b[at]
	}
	return nodes
		.map((node) => ({ node, key: readingKey(node, { headings, fromColumns }) }))
		.sort((a, b) => compare(a.key, b.key))
		.map((entry) => entry.node)
}

/**
 * Place nodes on a narrow grid in reading order: tiles flow one cell each,
 * as many to a row as fit, and every other widget takes a full row.
 *
 * @param {Array<object>} nodes The nodes, already in reading order.
 * @param {number} column The narrow column count.
 * @param {number} fromColumns The column count the nodes come from.
 * @return {void}
 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
 */
export function flowNarrow(nodes, column, fromColumns) {
	const flow = { x: 0, y: 0, rowHeight: 0, column }
	for (const node of nodes) {
		if (isCell(node, fromColumns)) {
			placeNarrowCell(node, flow)
		} else {
			placeNarrowRow(node, flow)
		}
	}
}

/**
 * Start a new row of the narrow flow, below the row so far when it holds a tile.
 *
 * @param {{x: number, y: number, rowHeight: number}} flow The flow.
 * @return {void}
 */
function newNarrowRow(flow) {
	if (flow.x > 0) {
		flow.y += flow.rowHeight
	}
	flow.x = 0
	flow.rowHeight = 0
}

/**
 * Place a tile one cell wide on the narrow flow, wrapping when the row is full.
 *
 * @param {object} node The tile.
 * @param {{x: number, y: number, rowHeight: number, column: number}} flow The flow, on a grid of `column` columns.
 * @return {void}
 */
function placeNarrowCell(node, flow) {
	if (flow.x + 1 > flow.column) {
		newNarrowRow(flow)
	}
	node.x = flow.x
	node.y = flow.y
	node.w = 1
	flow.x += 1
	flow.rowHeight = Math.max(flow.rowHeight, node.h ?? 1)
}

/**
 * Place a widget on a full row of its own on the narrow flow.
 *
 * @param {object} node The widget.
 * @param {{x: number, y: number, rowHeight: number, column: number}} flow The flow, on a grid of `column` columns.
 * @return {void}
 */
function placeNarrowRow(node, flow) {
	newNarrowRow(flow)
	node.x = 0
	node.y = flow.y
	node.w = flow.column
	flow.y += node.h ?? 1
}

/**
 * The heading a tile belongs to: the nearest full heading above it whose
 * columns it falls in (the same rule as {@link readingOrder}).
 *
 * @param {object} node The tile.
 * @param {Array<object>} headings The headings, with their wide-layout geometry.
 * @return {object|undefined}
 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
 */
function ownerHeading(node, headings) {
	return headings
		.filter((h) => headingCovers(h, node))
		.sort((a, b) => (b.y ?? 0) - (a.y ?? 0))[0]
}

/**
 * Whether a heading stands above a place and its columns hold it.
 *
 * @param {object} heading The heading.
 * @param {{x?: number, y?: number}} node The place.
 * @return {boolean}
 */
function headingCovers(heading, node) {
	const [y, x] = yx(node)
	const [hy, hx] = yx(heading)
	return hy < y && x >= hx && x < hx + (heading.w ?? 1)
}

/**
 * Widths for a row of widgets standing side by side on a medium grid, so
 * that widgets of one width stay one width (#3436 recheck: the start page's
 * top row, a 4-wide greeting and four 2-wide tiles, rounded to 3, 1, 1, 2, 1
 * and pushed the last tile onto a row of its own).
 *
 * Every widget gets its scaled width rounded down, at least its own minimum
 * (`min`); the columns left go first to widgets whose width and minimum no
 * other widget in the row shares, then one more
 * column to each widget of a shared width while the whole set fits. Null when
 * the row cannot keep equal widths equal and still fill its columns: the
 * caller then scales each edge as before.
 *
 * @param {Array<{x: number, w: number, min?: number}>} row The row, left to right, without gaps.
 * @param {number} column The new column count.
 * @param {number} fromColumns The column count the row comes from.
 * @return {Array<{x: number, w: number}>|null}
 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
 */
export function shareRow(row, column, fromColumns) {
	const ratio = column / fromColumns
	const left = Math.min(Math.round(row[0].x * ratio), column - 1)
	const end = row.at(-1).x + row.at(-1).w
	const budget = Math.min(Math.round(end * ratio), column) - left
	const widths = row.map((cell) =>
		Math.max(Math.floor(cell.w * ratio), cell.min ?? 1, 1),
	)
	const rest = budget - widths.reduce((sum, w) => sum + w, 0)
	if (rest < 0 || handOutRest(row, widths, ratio, rest) !== 0) {
		return null
	}
	let x = left
	return widths.map((w) => {
		const cell = { x, w }
		x += w
		return cell
	})
}

/**
 * Hands the columns left over to the cells with the largest cut-off
 * fractions: one at a time to a cell no other cell matches, a whole group at
 * a time to cells of one size.
 *
 * @param {Array<{w: number, min?: number}>} row The row.
 * @param {number[]} widths The widths so far; extended in place.
 * @param {number} ratio The new column count over the old.
 * @param {number} rest The columns left over.
 * @return {number} The columns still left over.
 */
function handOutRest(row, widths, ratio, rest) {
	const fraction = (i) => (row[i].w * ratio) % 1
	const groups = new Map()
	row.forEach((cell, i) => {
		const key = `${cell.w}/${cell.min ?? 1}`
		groups.set(key, [...(groups.get(key) || []), i])
	})
	const single = [...groups.values()]
		.filter((group) => group.length === 1)
		.flat()
		.sort((a, b) => fraction(b) - fraction(a))
	let left = rest
	for (let i = 0; left > 0 && single.length > 0; i = (i + 1) % single.length) {
		widths[single[i]] += 1
		left -= 1
	}
	const shared = [...groups.values()]
		.filter((group) => group.length > 1)
		.sort((a, b) => fraction(b[0]) - fraction(a[0]))
	for (const group of shared) {
		if (group.length <= left) {
			group.forEach((i) => {
				widths[i] += 1
			})
			left -= group.length
		}
	}
	return left
}

/**
 * The shared widths of every row of side-by-side widgets (see {@link shareRow}),
 * by node index. A row is the widgets that stood at one height, touching each
 * other with no gap; app tiles that flow under a heading are left out.
 *
 * @param {Array<{x: number, y: number, w: number, min: number}>} from The wide-layout geometry and minimum width, in reading order.
 * @param {Array<boolean>} owned Whether each node flows under a heading.
 * @param {number} column The new column count.
 * @param {number} fromColumns The column count the nodes come from.
 * @return {Map<number, {x: number, w: number}>}
 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
 */
function sharedRows(from, owned, column, fromColumns) {
	const rows = new Map()
	from.forEach((was, i) => {
		if (!owned[i]) {
			rows.set(was.y, [...(rows.get(was.y) || []), i])
		}
	})
	const shares = new Map()
	for (const indexes of rows.values()) {
		const sorted = [...indexes].sort((a, b) => from[a].x - from[b].x)
		const touching = sorted.every(
			(i, k) =>
				k === 0
				|| from[sorted[k - 1]].x + from[sorted[k - 1]].w === from[i].x,
		)
		if (sorted.length < 2 || !touching) {
			continue
		}
		const shared = shareRow(
			sorted.map((i) => from[i]),
			column,
			fromColumns,
		)
		shared?.forEach((cell, k) => shares.set(sorted[k], cell))
	}
	return shares
}

/**
 * Place nodes on a medium grid (fewer columns, more than the narrow count)
 * without moving any widget out of its section (#3436).
 *
 * Each widget keeps its share of the width by scaling its left and right
 * edges, so neighbours stay side by side without overlapping; a row of
 * widgets side by side shares its columns so equal widths stay equal
 * ({@link shareRow}). Nothing moves
 * above where it stood or above a widget that stood over it, and nothing
 * lands on a widget placed before it in reading order: a widget that would
 * collide takes the highest free spot,
 * nearest its own column, so it wraps inside its section and the next
 * section heading comes after it. App tiles flow one cell each inside the
 * columns of their own heading, keeping their rows.
 *
 * @param {Array<object>} nodes The nodes, in reading order.
 * @param {number} column The new column count.
 * @param {number} fromColumns The column count the nodes come from.
 * @param {number} [rowSplit] GridStack rows per layout row.
 * @return {void}
 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
 */
export function flowScaled(nodes, column, fromColumns, rowSplit = 1) {
	const ratio = column / fromColumns
	const from = nodes.map(geometryOf)
	const headings = nodes
		.map((node, i) => ({ node, ...from[i] }))
		.filter((entry) => isHeading(entry, rowSplit) && !isCell(entry, fromColumns))
	const owners = nodes.map((node, i) =>
		isCell(from[i], fromColumns) ? ownerHeading(from[i], headings) : undefined,
	)
	const shares = sharedRows(from, owners.map(Boolean), column, fromColumns)
	const board = {
		column,
		ratio,
		skyline: new Array(column).fill(0),
		placed: [],
		flows: new Map(),
	}
	nodes.forEach((node, i) => {
		if (owners[i]) {
			placeInSection(board, { node, was: from[i], owner: owners[i] })
		} else {
			placeScaled(board, { node, was: from[i], share: shares.get(i) })
		}
	})
}

/**
 * A node's wide-layout geometry and minimum width, defaults filled in.
 *
 * @param {object} node The node.
 * @return {{x: number, y: number, w: number, h: number, min: number}}
 */
function geometryOf(node) {
	const [y, x] = yx(node)
	return { x, y, w: node.w ?? 1, h: node.h ?? 1, min: node.minW ?? 1 }
}

/**
 * Mark a placed node on the board: its columns' skyline rises to its bottom.
 *
 * @param {{skyline: Array<number>, placed: Array<object>}} board The board.
 * @param {{node: object, was: object}} placed The placed node and its wide-layout geometry.
 * @return {void}
 */
function occupy(board, placed) {
	const { node } = placed
	for (let c = node.x; c < node.x + node.w; c++) {
		board.skyline[c] = Math.max(board.skyline[c], node.y + node.h)
	}
	board.placed.push(placed)
}

/**
 * The lowest skyline over a span of columns.
 *
 * @param {{skyline: Array<number>}} board The board.
 * @param {{x: number, w: number}} span The first column and the width.
 * @return {number}
 */
function bottomOf(board, span) {
	return Math.max(...board.skyline.slice(span.x, span.x + span.w))
}

/**
 * Whether one wide-layout box stood wholly above another and shared a column.
 *
 * @param {object} other The box placed before.
 * @param {object} was The box being placed.
 * @return {boolean}
 */
function stoodAbove(other, was) {
	return (
		other.y + other.h <= was.y
		&& other.x < was.x + was.w
		&& was.x < other.x + other.w
	)
}

/**
 * How high a widget may go: not above where it stood, nor above a widget
 * that stood over it.
 *
 * @param {{placed: Array<object>}} board The board.
 * @param {object} was The widget's wide-layout geometry.
 * @return {number}
 */
function floorOf(board, was) {
	let floor = was.y
	for (const { node, was: other } of board.placed) {
		if (stoodAbove(other, was)) {
			floor = Math.max(floor, node.y + node.h)
		}
	}
	return floor
}

/**
 * The flow of tiles under a heading, started below the heading on first use.
 *
 * @param {Map<object, object>} flows The flows by heading node.
 * @param {{was: object, owner: object}} tile The tile's wide-layout geometry and its heading entry.
 * @return {{x: number, y: number, rowHeight: number, row: number}}
 */
function sectionFlow(flows, tile) {
	const heading = tile.owner.node
	if (!flows.has(heading)) {
		flows.set(heading, {
			x: heading.x,
			y: heading.y + heading.h,
			rowHeight: 0,
			row: tile.was.y,
		})
	}
	return flows.get(heading)
}

/**
 * Whether a tile starts a new row in its section: it stood on another row,
 * or the heading's columns are full.
 *
 * @param {object} flow The section's flow.
 * @param {{was: object, owner: object}} tile The tile's wide-layout geometry and its heading entry.
 * @return {boolean}
 */
function startsSectionRow(flow, tile) {
	const { x, w } = tile.owner.node
	return flow.x > x && (tile.was.y !== flow.row || flow.x + 1 > x + w)
}

/**
 * Move a section's flow to the start of its next row when the tile needs one.
 *
 * @param {object} flow The section's flow.
 * @param {{was: object, owner: object}} tile The tile's wide-layout geometry and its heading entry.
 * @return {void}
 */
function wrapSectionRow(flow, tile) {
	if (startsSectionRow(flow, tile)) {
		flow.y += flow.rowHeight
		flow.x = tile.owner.node.x
		flow.rowHeight = 0
	}
	flow.row = tile.was.y
}

/**
 * Place an app tile one cell wide inside the columns of its own heading.
 *
 * @param {object} board The board.
 * @param {{node: object, was: object, owner: object}} tile The tile, its wide-layout geometry and its heading entry.
 * @return {void}
 */
function placeInSection(board, tile) {
	const { node } = tile
	const flow = sectionFlow(board.flows, tile)
	wrapSectionRow(flow, tile)
	node.x = Math.min(flow.x, board.column - 1)
	node.w = 1
	node.y = Math.max(flow.y, board.skyline[node.x])
	flow.x += 1
	flow.rowHeight = Math.max(flow.rowHeight, node.y + node.h - flow.y)
	occupy(board, { node, was: tile.was })
}

/**
 * A widget's left and right edge on the new grid: its row's shared columns,
 * else its own edges scaled.
 *
 * @param {{ratio: number, column: number}} board The board: new columns per old column, and the new column count.
 * @param {{was: object, share: {x: number, w: number}|undefined}} widget The widget's wide-layout geometry and shared columns.
 * @return {{left: number, right: number}}
 */
function scaledEdges(board, widget) {
	const { was, share } = widget
	if (share) {
		return { left: share.x, right: share.x + share.w }
	}
	return {
		left: Math.min(Math.round(was.x * board.ratio), board.column - 1),
		right: Math.min(Math.round((was.x + was.w) * board.ratio), board.column),
	}
}

/**
 * Whether a free spot beats the best so far: higher, or as high and nearer.
 *
 * @param {{y: number, distance: number}|null} best The best so far.
 * @param {{y: number, distance: number}} spot The spot's row and its distance to the wanted column.
 * @return {boolean}
 */
function isBetterSpot(best, spot) {
	return (
		!best
		|| spot.y < best.y
		|| (spot.y === best.y && spot.distance < best.distance)
	)
}

/**
 * The highest free spot for a width, nearest the wanted column.
 *
 * @param {object} board The board.
 * @param {{w: number, x: number, floor: number}} want The width, the wanted column and the highest row allowed.
 * @return {{x: number, y: number, distance: number}}
 */
function bestSpot(board, want) {
	let best = null
	for (let x = 0; x + want.w <= board.column; x++) {
		const spot = {
			x,
			y: Math.max(want.floor, bottomOf(board, { x, w: want.w })),
			distance: Math.abs(x - want.x),
		}
		if (isBetterSpot(best, spot)) {
			best = spot
		}
	}
	return best
}

/**
 * Place a widget at its scaled width in the highest free spot nearest its column.
 *
 * @param {object} board The board.
 * @param {{node: object, was: object, share: {x: number, w: number}|undefined}} widget The widget, its wide-layout geometry and its row's shared columns.
 * @return {void}
 */
function placeScaled(board, widget) {
	const { node, was } = widget
	const { left, right } = scaledEdges(board, widget)
	const w = Math.min(Math.max(right - left, node.minW ?? 1, 1), board.column)
	const best = bestSpot(board, {
		w,
		x: Math.min(left, board.column - w),
		floor: floorOf(board, was),
	})
	node.x = best.x
	node.y = best.y
	node.w = w
	occupy(board, { node, was })
}

/**
 * GridStack column-change layout: reading-order flow on a narrow grid, a
 * section-keeping scale when the grid narrows to a medium width (#3436), and
 * the library's move-and-scale when it widens.
 *
 * @param {number} column The new column count.
 * @param {number} oldColumn The previous column count.
 * @param {Array<object>} newNodes Where placed nodes go.
 * @param {Array<object>} nodes The nodes to place.
 * @param {number} [rowSplit] GridStack rows per layout row.
 * @return {void}
 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
 */
export function dashboardColumnLayout(
	column,
	oldColumn,
	newNodes,
	nodes,
	rowSplit = 1,
) {
	if (oldColumn > column) {
		const ordered = readingOrder(nodes, oldColumn, rowSplit)
		if (column <= NARROW_COLUMNS) {
			flowNarrow(ordered, column, oldColumn)
		} else {
			flowScaled(ordered, column, oldColumn, rowSplit)
		}
		newNodes.push(...ordered)
	} else {
		widenNodes(nodes, { ratio: column / oldColumn, column })
		newNodes.push(...nodes)
	}
	nodes.length = 0
}

/**
 * Move and scale nodes onto a wider grid.
 *
 * @param {Array<object>} nodes The nodes.
 * @param {{ratio: number, column: number}} grid New columns per old column, and the new column count.
 * @return {void}
 */
function widenNodes(nodes, grid) {
	const { ratio, column } = grid
	for (const node of nodes) {
		node.x = Math.min(Math.round((node.x ?? 0) * ratio), column - 1)
		node.w = Math.min(Math.round((node.w ?? 1) * ratio) || 1, column)
	}
}

/**
 * The `columnOpts` of the dashboard grid, for a dashboard of `columns`
 * columns.
 *
 * Above the widest breakpoint GridStack widens to `columnMax`, and each
 * breakpoint sets its own count, so both are capped at the dashboard's own
 * column count: a dashboard set to 6 or 8 columns stays at 6 or 8 on a wide
 * screen instead of being widened to the table's 12, and a narrower screen
 * only ever takes columns away. A step that would not narrow the grid any
 * further is left out.
 *
 * @param {number} [columns] The dashboard's column count (default 12).
 * @param {number} [rowSplit] GridStack rows per layout row: 1, or
 *   PACKED_ROW_SPLIT on a packing grid with a size-to-content cell.
 * @return {object}
 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
 * @spec openspec/specs/dashboards/spec.md#req-dash-038
 */
export function dashboardGridColumnOpts(columns = 12, rowSplit = 1) {
	const max = Number.isFinite(columns) && columns > 0 ? columns : 12
	return {
		...getDashboardColumnOpts(cappedBreakpoints(max), layoutFor(rowSplit)),
		columnMax: max,
	}
}

/**
 * The dashboard breakpoints capped at a column count, each step narrowing.
 *
 * @param {number} max The dashboard's column count.
 * @return {Array<{w: number, c: number}>}
 */
function cappedBreakpoints(max) {
	const breakpoints = []
	for (const point of DASHBOARD_BREAKPOINTS) {
		const c = Math.min(point.c, max)
		if (breakpoints.length === 0 || c < breakpoints.at(-1).c) {
			breakpoints.push({ ...point, c })
		}
	}
	return breakpoints
}

/**
 * The column-change layout for a row split.
 *
 * @param {number} rowSplit GridStack rows per layout row.
 * @return {(column: number, oldColumn: number, newNodes: Array<object>, nodes: Array<object>) => void}
 */
function layoutFor(rowSplit) {
	return rowSplit === 1
		? dashboardColumnLayout
		: (column, oldColumn, newNodes, nodes) =>
				dashboardColumnLayout(column, oldColumn, newNodes, nodes, rowSplit)
}
