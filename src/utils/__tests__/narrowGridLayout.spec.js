/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { describe, expect, it, vi } from 'vitest'
import {
	DASHBOARD_BREAKPOINTS,
	dashboardColumnLayout,
	dashboardGridColumnOpts,
	readingOrder,
	shareRow,
} from '../narrowGridLayout.js'

vi.mock('@conduction/nextcloud-vue', () => ({
	getDashboardColumnOpts: (breakpoints, layout) => ({
		breakpoints: breakpoints.map((point) => ({ ...point })),
		layout,
		breakpointForWindow: true,
	}),
}))

/**
 * The top of board LpWorkspace on a 12-column grid: two tile groups side by
 * side under their headings, a clock on the right and a search bar below.
 *
 * @return {Array<object>}
 */
function workplace() {
	const tile = (id, x, y) => ({ id, x, y, w: 1, h: 2 })
	return [
		{ id: 'clock', x: 8, y: 0, w: 4, h: 3 },
		{ id: 'my-apps', x: 0, y: 0, w: 4, h: 1 },
		{ id: 'collaborate', x: 4, y: 0, w: 4, h: 1 },
		tile('case', 0, 1),
		tile('mail', 1, 1),
		tile('topdesk', 2, 1),
		tile('council', 3, 1),
		tile('talk', 4, 1),
		tile('calendar', 5, 1),
		tile('land', 0, 3),
		tile('claims', 1, 3),
		tile('people', 4, 3),
		{ id: 'search', x: 0, y: 5, w: 8, h: 2 },
	]
}

/**
 * The start page seed (StartPageWidgetSeeds.php) on a 12-column grid: "At
 * work today" over three cards, "News and colleagues" over two.
 *
 * @return {Array<object>}
 */
function startPage() {
	return [
		{ id: 'work-heading', x: 0, y: 6, w: 12, h: 1 },
		{ id: 'mail', x: 0, y: 7, w: 4, h: 7 },
		{ id: 'calendar', x: 4, y: 7, w: 4, h: 7 },
		{ id: 'recent', x: 8, y: 7, w: 4, h: 7 },
		{ id: 'news-heading', x: 0, y: 14, w: 12, h: 1 },
		{ id: 'news', x: 0, y: 15, w: 6, h: 5 },
		{ id: 'people', x: 6, y: 15, w: 6, h: 5 },
	]
}

/**
 * Fail when two placed nodes share a cell.
 *
 * @param {Array<object>} placed The placed nodes.
 * @return {void}
 */
function expectNoOverlap(placed) {
	for (const a of placed) {
		for (const b of placed) {
			if (a === b) {
				continue
			}
			const apart =
				a.x + a.w <= b.x
				|| b.x + b.w <= a.x
				|| a.y + a.h <= b.y
				|| b.y + b.h <= a.y
			expect(apart, `${a.id} overlaps ${b.id}`).toBe(true)
		}
	}
}

describe('narrowGridLayout', () => {
	it('keeps four columns on a phone', () => {
		expect(DASHBOARD_BREAKPOINTS.map((point) => point.c)).toEqual([12, 8, 4])
		const opts = dashboardGridColumnOpts()
		expect(opts.breakpoints.at(-1)).toEqual({ w: 768, c: 4 })
		expect(opts.layout).toBe(dashboardColumnLayout)
		expect(opts.columnMax).toBe(12)
	})

	it('keeps a 6 or 8 column dashboard at its own count on a wide screen (REQ-DASH-038)', () => {
		const eight = dashboardGridColumnOpts(8)
		expect(eight.columnMax).toBe(8)
		expect(eight.breakpoints).toEqual([
			{ w: 1400, c: 8 },
			{ w: 768, c: 4 },
		])
		const six = dashboardGridColumnOpts(6)
		expect(six.columnMax).toBe(6)
		expect(six.breakpoints).toEqual([
			{ w: 1400, c: 6 },
			{ w: 768, c: 4 },
		])
	})

	it('falls back to 12 columns for a missing or invalid count', () => {
		for (const columns of [undefined, 0, -3, Number.NaN]) {
			const opts = dashboardGridColumnOpts(columns)
			expect(opts.columnMax).toBe(12)
			expect(opts.breakpoints.map((point) => point.c)).toEqual([12, 8, 4])
		}
	})

	it('reads each tile group under its own heading', () => {
		expect(readingOrder(workplace(), 12).map((node) => node.id)).toEqual([
			'my-apps',
			'case',
			'mail',
			'topdesk',
			'council',
			'land',
			'claims',
			'collaborate',
			'talk',
			'calendar',
			'people',
			'clock',
			'search',
		])
	})

	it('reads each tile group under its own heading on a grid that splits every row into 80', () => {
		const split = workplace().map((node) => ({
			...node,
			y: node.y * 80,
			h: node.h * 80,
		}))
		expect(readingOrder(split, 12, 80).map((node) => node.id)).toEqual([
			'my-apps',
			'case',
			'mail',
			'topdesk',
			'council',
			'land',
			'claims',
			'collaborate',
			'talk',
			'calendar',
			'people',
			'clock',
			'search',
		])
	})

	it('lays a split-row grid out on a phone as the same grid in whole rows', () => {
		const whole = []
		dashboardColumnLayout(4, 12, whole, workplace())
		const split = []
		dashboardGridColumnOpts(12, 80).layout(
			4,
			12,
			split,
			workplace().map((node) => ({ ...node, y: node.y * 80, h: node.h * 80 })),
		)
		expect(
			split.map((node) => [node.id, node.x, node.y / 80, node.w, node.h / 80]),
		).toEqual(whole.map((node) => [node.id, node.x, node.y, node.w, node.h]))
	})

	it('flows the tiles four to a row and gives every other widget a full row', () => {
		const placed = []
		const nodes = workplace()
		dashboardColumnLayout(4, 12, placed, nodes)
		const at = Object.fromEntries(
			placed.map((node) => [node.id, [node.x, node.y, node.w]]),
		)

		expect(nodes).toEqual([])
		expect(at['my-apps']).toEqual([0, 0, 4])
		expect(at.case).toEqual([0, 1, 1])
		expect(at.council).toEqual([3, 1, 1])
		expect(at.land).toEqual([0, 3, 1])
		expect(at.claims).toEqual([1, 3, 1])
		expect(at.collaborate).toEqual([0, 5, 4])
		expect(at.talk).toEqual([0, 6, 1])
		expect(at.clock).toEqual([0, 8, 4])
		expect(at.search).toEqual([0, 11, 4])
	})

	it('scales a widget to the same share of a narrower grid', () => {
		const placed = []
		dashboardColumnLayout(8, 12, placed, [{ id: 'a', x: 6, y: 2, w: 6, h: 2 }])
		expect(placed).toEqual([{ id: 'a', x: 4, y: 2, w: 4, h: 2 }])
	})

	it('moves and scales on a wider grid', () => {
		const placed = []
		dashboardColumnLayout(12, 8, placed, [{ id: 'a', x: 4, y: 2, w: 4, h: 2 }])
		expect(placed).toEqual([{ id: 'a', x: 6, y: 2, w: 6, h: 2 }])
	})

	it('keeps every start page widget under its own heading on 8 columns (#3436)', () => {
		const placed = []
		dashboardColumnLayout(8, 12, placed, startPage())
		const at = Object.fromEntries(
			placed.map((node) => [node.id, [node.x, node.y, node.w]]),
		)
		expect(at['work-heading']).toEqual([0, 6, 8])
		expect(at.mail).toEqual([0, 7, 3])
		expect(at.calendar).toEqual([3, 7, 2])
		expect(at.recent).toEqual([5, 7, 3])
		expect(at['news-heading']).toEqual([0, 14, 8])
		expect(at.news).toEqual([0, 15, 4])
		expect(at.people).toEqual([4, 15, 4])
		expectNoOverlap(placed)
	})

	it('wraps a row that no longer fits inside its section, before the next heading (#3436)', () => {
		const placed = []
		const nodes = startPage().map((node) =>
			['mail', 'calendar', 'recent'].includes(node.id)
				? { ...node, minW: 3 }
				: node,
		)
		dashboardColumnLayout(8, 12, placed, nodes)
		const byId = Object.fromEntries(placed.map((node) => [node.id, node]))
		const work = ['mail', 'calendar', 'recent'].map((id) => byId[id])
		for (const node of work) {
			expect(node.y).toBeGreaterThan(byId['work-heading'].y)
			expect(node.y + node.h).toBeLessThanOrEqual(byId['news-heading'].y)
		}
		expect(byId.recent.y).toBeGreaterThan(byId.mail.y)
		expect(byId.news.y).toBeGreaterThan(byId['news-heading'].y)
		expect(byId.people.y).toBeGreaterThan(byId['news-heading'].y)
		expectNoOverlap(placed)
	})

	it('keeps each tile group under its own heading on 8 columns', () => {
		const placed = []
		dashboardColumnLayout(8, 12, placed, workplace())
		const byId = Object.fromEntries(placed.map((node) => [node.id, node]))
		const inside = (tile, heading) =>
			tile.x >= byId[heading].x
			&& tile.x < byId[heading].x + byId[heading].w
			&& tile.y > byId[heading].y
		for (const id of ['case', 'mail', 'topdesk', 'council', 'land', 'claims']) {
			expect(inside(byId[id], 'my-apps')).toBe(true)
		}
		for (const id of ['talk', 'calendar', 'people']) {
			expect(inside(byId[id], 'collaborate')).toBe(true)
		}
		expectNoOverlap(placed)
	})
})

// #3436 recheck: the start page's top row at eight columns
describe('shareRow', () => {
	it('keeps widgets of one width one width and fills the row', () => {
		const row = [
			{ x: 0, w: 4, min: 2 },
			{ x: 4, w: 2, min: 1 },
			{ x: 6, w: 2, min: 1 },
			{ x: 8, w: 2, min: 1 },
			{ x: 10, w: 2, min: 2 },
		]
		expect(shareRow(row, 8, 12)).toEqual([
			{ x: 0, w: 3 },
			{ x: 3, w: 1 },
			{ x: 4, w: 1 },
			{ x: 5, w: 1 },
			{ x: 6, w: 2 },
		])
	})

	it('gives the columns left to the one widget of its width', () => {
		const row = [
			{ x: 0, w: 4 },
			{ x: 4, w: 2 },
			{ x: 6, w: 2 },
			{ x: 8, w: 2 },
			{ x: 10, w: 2 },
		]
		expect(shareRow(row, 8, 12).map((cell) => cell.w)).toEqual([4, 1, 1, 1, 1])
	})

	it('answers null when equal widths cannot stay equal and fill the row', () => {
		expect(
			shareRow(
				[
					{ x: 0, w: 4 },
					{ x: 4, w: 4 },
					{ x: 8, w: 4 },
				],
				8,
				12,
			),
		).toBeNull()
	})

	it('answers null when the minimums do not fit', () => {
		expect(
			shareRow(
				[
					{ x: 0, w: 4, min: 4 },
					{ x: 4, w: 4, min: 4 },
					{ x: 8, w: 4, min: 4 },
				],
				8,
				12,
			),
		).toBeNull()
	})
})
