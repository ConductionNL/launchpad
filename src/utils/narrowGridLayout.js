/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { getDashboardColumnOpts } from '@conduction/nextcloud-vue'
import { TITLE_WIDGET_ID } from './titleWidget.js'

/** Grids this narrow or narrower lay the widgets out in reading order. */
export const NARROW_COLUMNS = 4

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
 * @return {boolean}
 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
 */
function isHeading(node) {
	return (node.h ?? 1) === 1
}

/**
 * Whether a node holds the dashboard's title widget.
 *
 * @param {{el?: Element, widgetId?: string}} node The GridStack node.
 * @return {boolean}
 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-on-a-narrow-screen-the-title-comes-first-req-ttl-006
 */
function isTitleNode(node) {
	return node.widgetId === TITLE_WIDGET_ID
		|| Boolean(node.el?.querySelector?.(`[data-widget-id="${TITLE_WIDGET_ID}"]`))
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
 * @return {Array<object>} The nodes in reading order.
 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
 */
export function readingOrder(nodes, fromColumns) {
	const headings = nodes.filter((node) => isHeading(node) && !isCell(node, fromColumns))
	const keyOf = (node) => {
		if (isTitleNode(node)) {
			return [-1, -1, -1, -1]
		}
		const y = node.y ?? 0
		const x = node.x ?? 0
		if (isCell(node, fromColumns)) {
			const owner = headings
				.filter((h) => (h.y ?? 0) < y && x >= (h.x ?? 0) && x < (h.x ?? 0) + (h.w ?? 1))
				.sort((a, b) => (b.y ?? 0) - (a.y ?? 0))[0]
			if (owner) {
				return [owner.y ?? 0, owner.x ?? 0, y, x]
			}
		}
		return [y, x, -1, -1]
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
		.filter((h) => (h.y ?? 0) < y && x >= (h.x ?? 0) && x < (h.x ?? 0) + (h.w ?? 1))
		.sort((a, b) => (b.y ?? 0) - (a.y ?? 0))[0]
}

/**
 * The rows of two or more widgets (not app tiles) that sit side by side
 * without a gap, each as indexes into `from`, left to right.
 *
 * @param {Array<{x: number, y: number, w: number, cell: boolean}>} from The nodes in the wider layout.
 * @return {number[][]}
 */
function sideBySideRows(from) {
	const rows = new Map()
	from.forEach((was, i) => {
		if (!was.cell) {
			rows.set(was.y, [...(rows.get(was.y) ?? []), i])
		}
	})
	return [...rows.values()]
		.map((row) => row.sort((a, b) => from[a].x - from[b].x))
		.filter((row) => row.length > 1 && row.every((i, k) => k === 0 || from[i].x === from[row[k - 1]].x + from[row[k - 1]].w))
}

/**
 * Raise every width to its minimum, then take the `short` columns that costs,
 * one at a time, from the widget furthest over its exact share (the leftmost
 * on a tie) that is still above its own minimum.
 *
 * @param {number[]} scaled The scaled widths, left to right.
 * @param {number[]} mins Each widget's minimum width.
 * @param {number[]} exact Each widget's exact scaled width.
 * @param {number} short The columns to take back.
 * @return {number[]}
 */
function giveBack(scaled, mins, exact, short) {
	const widths = scaled.map((w, k) => Math.max(w, mins[k]))
	for (; short > 0; short--) {
		let give = -1
		widths.forEach((w, k) => {
			if (w > mins[k] && (give < 0 || w - exact[k] > widths[give] - exact[give])) {
				give = k
			}
		})
		widths[give] -= 1
	}
	return widths
}

/**
 * One side-by-side row's scaled column and width per widget, when a widget's
 * minimum is more than its scaled width and the minimums fit; else none.
 *
 * @param {Array<{x: number, w: number, minW: number}>} from The nodes in the wider layout.
 * @param {number[]} row The row, as sideBySideRows() gives it.
 * @param {number} column The new column count.
 * @param {number} ratio The new column count over the old.
 * @return {Array<[number, {x: number, w: number}]>} Pairs of index into `from` and its fit.
 */
function fitRow(from, row, column, ratio) {
	const left = Math.round(from[row[0]].x * ratio)
	const edges = row.map((i) => Math.min(Math.round((from[i].x + from[i].w) * ratio), column))
	const widths = edges.map((edge, k) => edge - (k === 0 ? left : edges[k - 1]))
	const mins = row.map((i) => Math.max(from[i].minW, 1))
	const short = widths.reduce((sum, w, k) => sum + Math.max(mins[k] - w, 0), 0)
	if (short === 0 || mins.reduce((a, b) => a + b, 0) > edges.at(-1) - left) {
		return []
	}
	const fitted = giveBack(widths, mins, row.map((i) => from[i].w * ratio), short)
	let x = left
	return row.map((i, k) => {
		const fit = { x, w: fitted[k] }
		x += fitted[k]
		return [i, fit]
	})
}

/**
 * The scaled column and width of the widgets of each row that sit side by
 * side, when a widget's minimum width is more than its scaled width: the
 * missing columns come from the neighbours that scaling gave the most over
 * their exact share, so the row still fits on one line (#3436). Rows that
 * need no such change, or whose minimums do not fit, are left out.
 * Mirrors rowWidths() in lib/Service/FirstPaintLayout.php.
 *
 * @param {Array<{x: number, y: number, w: number, h: number, minW: number, cell: boolean}>} from The nodes in the wider layout.
 * @param {number} column The new column count.
 * @param {number} ratio The new column count over the old.
 * @return {Map<number, {x: number, w: number}>} By index into `from`.
 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
 */
function rowWidths(from, column, ratio) {
	return new Map(sideBySideRows(from).flatMap((row) => fitRow(from, row, column, ratio)))
}

/**
 * A widget's scaled left and right edge: its row's fit when it has one, else
 * its own edges scaled.
 *
 * @param {{x: number, w: number}} was The widget, in the wider layout.
 * @param {{x: number, w: number}|undefined} fit Its row's fit, from rowWidths().
 * @param {number} ratio The new column count over the old.
 * @param {number} column The new column count.
 * @return {{left: number, right: number}}
 */
function scaledSpan(was, fit, ratio, column) {
	if (fit) {
		return { left: fit.x, right: fit.x + fit.w }
	}
	return { left: Math.min(Math.round(was.x * ratio), column - 1), right: Math.min(Math.round((was.x + was.w) * ratio), column) }
}

/**
 * Place nodes on a medium grid (fewer columns, more than the narrow count)
 * without moving any widget out of its section (#3436).
 *
 * Each widget keeps its share of the width by scaling its left and right
 * edges, so neighbours stay side by side without overlapping. Nothing moves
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
 * @return {void}
 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
 */
export function flowScaled(nodes, column, fromColumns) {
	const ratio = column / fromColumns
	const from = nodes.map((node) => ({ x: node.x ?? 0, y: node.y ?? 0, w: node.w ?? 1, h: node.h ?? 1, minW: node.minW ?? 1 }))
	from.forEach((was) => {
		was.cell = isCell(was, fromColumns)
	})
	const rowFit = rowWidths(from, column, ratio)
	const headings = nodes
		.map((node, i) => ({ node, ...from[i] }))
		.filter((entry) => isHeading(entry) && !isCell(entry, fromColumns))
	const skyline = new Array(column).fill(0)
	const bottom = (x, w) => Math.max(...skyline.slice(x, x + w))
	const occupy = (node) => {
		for (let c = node.x; c < node.x + node.w; c++) {
			skyline[c] = Math.max(skyline[c], node.y + node.h)
		}
	}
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

	const flowCell = (node, was, owner) => {
		const span = { x: owner.node.x, w: owner.node.w, top: owner.node.y + owner.node.h }
		const flow = flows.get(owner.node) ?? { x: span.x, y: span.top, rowHeight: 0, row: was.y }
		flows.set(owner.node, flow)
		if (flow.x > span.x && (was.y !== flow.row || flow.x + 1 > span.x + span.w)) {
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
	}
	const placeScaled = (node, was, fit) => {
		const { left, right } = scaledSpan(was, fit, ratio, column)
		const w = Math.min(Math.max(right - left, was.minW, 1), column)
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
	}

	nodes.forEach((node, i) => {
		const was = from[i]
		const owner = was.cell ? ownerHeading(was, headings) : undefined
		if (owner) {
			flowCell(node, was, owner)
		} else {
			placeScaled(node, was, rowFit.get(i))
		}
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
 * @return {void}
 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
 */
export function dashboardColumnLayout(column, oldColumn, newNodes, nodes) {
	if (column <= NARROW_COLUMNS && oldColumn > column) {
		const ordered = readingOrder(nodes, oldColumn)
		flowNarrow(ordered, column, oldColumn)
		newNodes.push(...ordered)
		nodes.length = 0
		return
	}
	if (oldColumn > column) {
		const ordered = readingOrder(nodes, oldColumn)
		flowScaled(ordered, column, oldColumn)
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
 * @return {object}
 * @spec openspec/specs/grid-layout/spec.md#req-grid-007
 * @spec openspec/specs/dashboards/spec.md#req-dash-038
 */
export function dashboardGridColumnOpts(columns = 12) {
	const max = Number.isFinite(columns) && columns > 0 ? columns : 12
	const breakpoints = []
	for (const point of DASHBOARD_BREAKPOINTS) {
		const c = Math.min(point.c, max)
		if (breakpoints.length === 0 || c < breakpoints.at(-1).c) {
			breakpoints.push({ ...point, c })
		}
	}
	return {
		...getDashboardColumnOpts(breakpoints, dashboardColumnLayout),
		columnMax: max,
	}
}
