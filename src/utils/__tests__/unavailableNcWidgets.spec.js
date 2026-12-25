/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * #3439 (REQ-WDG-074): a Nextcloud widget whose app is missing is left out
 * outside edit mode, and its row closes up.
 */

import { describe, expect, it } from 'vitest'
import {
	withoutClosingUp,
	withoutUnavailableNcWidgets,
} from '../unavailableNcWidgets.js'

function place(id, widgetId, gridX, gridWidth, extra = {}) {
	return {
		id,
		widgetId,
		gridX,
		gridY: 7,
		gridWidth,
		gridHeight: 7,
		content: {},
		...extra,
	}
}
const heading = {
	id: 1,
	widgetId: 'title',
	gridX: 0,
	gridY: 6,
	gridWidth: 12,
	gridHeight: 1,
	content: {},
}
const mail = place(2, 'nc-widget', 0, 4, { content: { widgetId: 'mail-unread' } })
const calendar = place(3, 'calendar', 4, 4)
const recent = place(4, 'recent-work', 8, 4)
const startPage = [heading, mail, calendar, recent]

describe('withoutUnavailableNcWidgets', () => {
	it('leaves out a Nextcloud widget missing from the catalogue, and its row neighbours fill the width', () => {
		const shown = withoutUnavailableNcWidgets(startPage, [
			{ id: 'recommendations' },
		])
		expect(shown.map((p) => p.id)).toEqual([1, 3, 4])
		expect(shown.map((p) => [p.gridX, p.gridWidth])).toEqual([
			[0, 12],
			[0, 6],
			[6, 6],
		])
	})

	it('keeps a Nextcloud widget that is in the catalogue', () => {
		expect(withoutUnavailableNcWidgets(startPage, [{ id: 'mail-unread' }])).toBe(
			startPage,
		)
	})

	it('leaves nothing out while the catalogue is unknown (empty)', () => {
		expect(withoutUnavailableNcWidgets(startPage, [])).toBe(startPage)
	})

	it('widens only a row whose widgets sit side by side without a gap', () => {
		const gap = [
			place(2, 'nc-widget', 0, 4, { content: { widgetId: 'mail-unread' } }),
			place(3, 'calendar', 6, 4),
		]
		const shown = withoutUnavailableNcWidgets(gap, [{ id: 'recommendations' }])
		expect(shown.map((p) => [p.id, p.gridX, p.gridWidth])).toEqual([[3, 6, 4]])
	})

	it('shares an odd width out without a gap or overflow', () => {
		const row = [
			place(2, 'nc-widget', 0, 3, { content: { widgetId: 'gone' } }),
			place(3, 'a', 3, 3),
			place(4, 'b', 6, 3),
			place(5, 'c', 9, 3),
		]
		const shown = withoutUnavailableNcWidgets(row, [{ id: 'other' }])
		expect(shown.map((p) => [p.gridX, p.gridWidth])).toEqual([
			[0, 4],
			[4, 4],
			[8, 4],
		])
	})

	it('reads a missing or string grid value the way the first paint does (gridY 0, gridHeight 1, an integer)', () => {
		const row = [
			{
				id: 2,
				widgetId: 'nc-widget',
				gridX: 0,
				gridWidth: 6,
				content: { widgetId: 'gone' },
			},
			{
				id: 3,
				widgetId: 'calendar',
				gridX: '6',
				gridY: 0,
				gridWidth: '6',
				gridHeight: 1,
				content: {},
			},
		]
		const shown = withoutUnavailableNcWidgets(row, [{ id: 'other' }])
		expect(shown.map((p) => [p.id, p.gridX, p.gridWidth])).toEqual([[3, 0, 12]])
	})

	it('does not change the placements it was given', () => {
		withoutUnavailableNcWidgets(startPage, [{ id: 'recommendations' }])
		expect(calendar.gridX).toBe(4)
		expect(calendar.gridWidth).toBe(4)
	})
})

describe('withoutClosingUp', () => {
	it('leaves out the given placements and widens the rest of their row', () => {
		const a = place(2, 'stat', 0, 4)
		const b = place(3, 'stat', 4, 4)
		const c = place(4, 'stat', 8, 4)
		const shown = withoutClosingUp([heading, a, b, c], new Set([b]))
		expect(shown.map((p) => [p.id, p.gridX, p.gridWidth])).toEqual([
			[1, 0, 12],
			[2, 0, 6],
			[4, 6, 6],
		])
	})

	it('returns the placements themselves when none is left out', () => {
		const list = [heading]
		expect(withoutClosingUp(list, new Set())).toBe(list)
	})

	it('leaves the card above a hidden card its own rows (Vandaag: weather over the hours card)', () => {
		// cloud Vandaag, 21 Dec: banner 0,2 10x4; weather 10,2 2x2; hours 10,4 2x2
		// (hidden: humaniq not installed). The weather card keeps 2 rows.
		const banner = {
			id: 'b',
			widgetId: 'today-first',
			gridX: 0,
			gridY: 2,
			gridWidth: 10,
			gridHeight: 4,
		}
		const weather = {
			id: 'w',
			widgetId: 'weather',
			gridX: 10,
			gridY: 2,
			gridWidth: 2,
			gridHeight: 2,
		}
		const hours = {
			id: 'h',
			widgetId: 'stat',
			gridX: 10,
			gridY: 4,
			gridWidth: 2,
			gridHeight: 2,
		}
		const shown = withoutClosingUp([banner, weather, hours], new Set([hours]))
		expect(shown).toEqual([banner, weather])
		expect(shown[1]).toBe(weather)
		expect(shown[0]).toBe(banner)
	})
})
