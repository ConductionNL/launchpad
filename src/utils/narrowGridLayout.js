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
 * The lowest heading above a cell at (x, y) whose span covers its column.
 *
 * @param {Array<object>} headings The heading nodes.
 * @param {number} x The cell's column.
 * @param {number} y The cell's row.
 * @return {object|undefined} The heading.
 */
function headingAbove(headings, x, y) {
	return headings
		.filter((h) => (h.y ?? 0) < y && coversColumn(h, x))
		.sort((a, b) => (b.y ?? 0) - (a.y ?? 0))[0]
}

/**
 * Whether a node's span covers column `x`.
 *
 * @param {object} node The node.
 * @param {number} x The column.
 * @return {boolean}
 */
function coversColumn(node, x) {
	const left = node.x ?? 0
	return x >= left && x < left + (node.w ?? 1)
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
	const keyOf = (node) => {
		if (isTitleNode(node)) {
			return [-1, -1, -1, -1]
		}
		const y = node.y ?? 0
		const x = node.x ?? 0
		const owner = isCell(node, fromColumns)
			? headingAbove(headings, x, y)
			: undefined
		return owner ? [owner.y ?? 0, owner.x ?? 0, y, x] : [y, x, -1, -1]
	}
	const compare = (a, b) => {
		const at = a.findIndex((value, i) => value !== b[i])
		return at === -1 ? 0 : a[at] - b[at]
	}
	return nodes
		.map((node) => ({ node, key: keyOf(node) }))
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
	let x = 0
	let y = 0
	let rowHeight = 0
	const newRow = () => {
		if (x > 0) {
			y += rowHeight
		}
		x = 0
		rowHeight = 0
	}
	for (const node of nodes) {
		if (isCell(node, fromColumns)) {
			if (x + 1 > column) {
				newRow()
			}
			node.x = x
			node.y = y
			node.w = 1
			x += 1
			rowHeight = Math.max(rowHeight, node.h ?? 1)
			continue
		}
		newRow()
		node.x = 0
		node.y = y
		node.w = column
		y += node.h ?? 1
	}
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
	const y = node.y ?? 0
	const x = node.x ?? 0
	return headings
		.filter(
			(h) => (h.y ?? 0) < y && x >= (h.x ?? 0) && x < (h.x ?? 0) + (h.w ?? 1),
		)
		.sort((a, b) => (b.y ?? 0) - (a.y ?? 0))[0]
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
	let rest = budget - widths.reduce((sum, w) => sum + w, 0)
	if (rest < 0) {
		return null
	}
	const groups = new Map()
	row.forEach((cell, i) => {
		const key = `${cell.w}/${cell.min ?? 1}`
		groups.set(key, [...(groups.get(key) || []), i])
	})
	const byFraction = (indexes) =>
		[...indexes].sort(
			(a, b) => ((row[b].w * ratio) % 1) - ((row[a].w * ratio) % 1),
		)
	const single = byFraction(
		[...groups.values()].filter((group) => group.length === 1).flat(),
	)
	for (let i = 0; rest > 0 && single.length > 0; i = (i + 1) % single.length) {
		widths[single[i]] += 1
		rest -= 1
	}
	const shared = [...groups.values()]
		.filter((group) => group.length > 1)
		.sort((a, b) => ((row[b[0]].w * ratio) % 1) - ((row[a[0]].w * ratio) % 1))
	for (const group of shared) {
		if (group.length <= rest) {
			group.forEach((i) => {
				widths[i] += 1
			})
			rest -= group.length
		}
	}
	if (rest !== 0) {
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
	const from = nodes.map((node) => ({
		x: node.x ?? 0,
		y: node.y ?? 0,
		w: node.w ?? 1,
		h: node.h ?? 1,
		min: node.minW ?? 1,
	}))
	const headings = nodes
		.map((node, i) => ({ node, ...from[i] }))
		.filter((entry) => isHeading(entry, rowSplit) && !isCell(entry, fromColumns))
	const skyline = new Array(column).fill(0)
	const bottom = (x, w) => Math.max(...skyline.slice(x, x + w))
	const occupy = (node) => {
		for (let c = node.x; c < node.x + node.w; c++) {
			skyline[c] = Math.max(skyline[c], node.y + node.h)
		}
	}
	const owners = nodes.map((node, i) =>
		isCell(from[i], fromColumns) ? ownerHeading(from[i], headings) : undefined,
	)
	const shares = sharedRows(from, owners.map(Boolean), column, fromColumns)
	const flows = new Map()
	const placed = []
	const floorOf = (was) => {
		let floor = was.y
		for (const { node, was: other } of placed) {
			const above = other.y + other.h <= was.y
			const overlaps = other.x < was.x + was.w && was.x < other.x + other.w
			if (above && overlaps) {
				floor = Math.max(floor, node.y + node.h)
			}
		}
		return floor
	}

	nodes.forEach((node, i) => {
		const was = from[i]
		const owner = owners[i]
		if (owner) {
			const span = {
				x: owner.node.x,
				w: owner.node.w,
				top: owner.node.y + owner.node.h,
			}
			let flow = flows.get(owner.node)
			if (!flow) {
				flow = { x: span.x, y: span.top, rowHeight: 0, row: was.y }
				flows.set(owner.node, flow)
			}
			if (
				flow.x > span.x
				&& (was.y !== flow.row || flow.x + 1 > span.x + span.w)
			) {
				flow.y += flow.rowHeight
				flow.x = span.x
				flow.rowHeight = 0
			}
			flow.row = was.y
			node.x = Math.min(flow.x, column - 1)
			node.w = 1
			node.y = Math.max(flow.y, skyline[node.x])
			flow.x += 1
			flow.rowHeight = Math.max(flow.rowHeight, node.y + node.h - flow.y)
			occupy(node)
			placed.push({ node, was })
			return
		}

		const share = shares.get(i)
		const left = share
			? share.x
			: Math.min(Math.round(was.x * ratio), column - 1)
		const right = share
			? share.x + share.w
			: Math.min(Math.round((was.x + was.w) * ratio), column)
		const w = Math.min(Math.max(right - left, node.minW ?? 1, 1), column)
		const want = Math.min(left, column - w)
		const floor = floorOf(was)
		let best = null
		for (let x = 0; x + w <= column; x++) {
			const y = Math.max(floor, bottom(x, w))
			const distance = Math.abs(x - want)
			if (!best || y < best.y || (y === best.y && distance < best.distance)) {
				best = { x, y, distance }
			}
		}
		node.x = best.x
		node.y = best.y
		node.w = w
		occupy(node)
		placed.push({ node, was })
	})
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
	if (column <= NARROW_COLUMNS && oldColumn > column) {
		const ordered = readingOrder(nodes, oldColumn, rowSplit)
		flowNarrow(ordered, column, oldColumn)
		newNodes.push(...ordered)
		nodes.length = 0
		return
	}
	if (oldColumn > column) {
		const ordered = readingOrder(nodes, oldColumn, rowSplit)
		flowScaled(ordered, column, oldColumn, rowSplit)
		newNodes.push(...ordered)
		nodes.length = 0
		return
	}
	const ratio = column / oldColumn
	for (const node of nodes) {
		node.x = Math.min(Math.round((node.x ?? 0) * ratio), column - 1)
		node.w = Math.min(Math.round((node.w ?? 1) * ratio) || 1, column)
		newNodes.push(node)
	}
	nodes.length = 0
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
	const breakpoints = []
	for (const point of DASHBOARD_BREAKPOINTS) {
		const c = Math.min(point.c, max)
		if (breakpoints.length === 0 || c < breakpoints.at(-1).c) {
			breakpoints.push({ ...point, c })
		}
	}
	return {
		...getDashboardColumnOpts(
			breakpoints,
			rowSplit === 1
				? dashboardColumnLayout
				: (column, oldColumn, newNodes, nodes) =>
						dashboardColumnLayout(
							column,
							oldColumn,
							newNodes,
							nodes,
							rowSplit,
						),
		),
		columnMax: max,
	}
}
