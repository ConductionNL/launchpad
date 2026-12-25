/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A dashboard whose placement asks for it (`content.fillHeight`) fills the
 * height below the top bar (LpToday): the page hands the grid
 * `fillHeight`, and outside edit mode marks the placements whose rows size
 * to their content (`content.fitRows`).
 */

import { beforeAll, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showSuccess: vi.fn() }))
vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn() } }))
// The unit suite runs against a stub of nextcloud-vue (vitest.config.js), so
// the divider's registered minimum is supplied here.
vi.mock('../../constants/widgetRegistry.js', async (importOriginal) => {
	const actual = await importOriginal()
	return {
		...actual,
		getWidgetTypeEntry: (type) =>
			type === 'divider' ? { minHeight: 1 } : actual.getWidgetTypeEntry(type),
	}
})

let Views

beforeAll(async () => {
	Views = (await import('../Views.vue')).default
})

/**
 * A host with the page's own computed properties.
 *
 * @param {object[]} placements The shown placements.
 * @param {boolean} isEditMode Whether the page is in edit mode.
 * @return {object}
 */
function makeHost(placements, isEditMode = false) {
	const host = { shownPlacements: placements, isEditMode }
	Object.defineProperty(host, 'fillsHeight', {
		get: () => Views.computed.fillsHeight.call(host),
	})
	Object.defineProperty(host, 'gridLayout', {
		get: () => Views.computed.gridLayout.call(host),
	})
	Object.defineProperty(host, 'packsCardsUp', {
		get: () => Views.computed.packsCardsUp.call(host),
	})
	return host
}

const header = {
	id: 1,
	widgetId: 'header',
	content: { fillHeight: true, fitRows: true },
}
const counter = { id: 2, widgetId: 'stat', content: { fitRows: true } }
const tiles = { id: 3, widgetId: 'app-tiles', content: {} }

describe('Views: a dashboard that fills the height', () => {
	it('fills when a placement asks for it, and marks the rows that fit their content', () => {
		const host = makeHost([header, counter, tiles])
		expect(host.fillsHeight).toBe(true)
		expect(host.gridLayout.map((p) => p.fitRows === true)).toEqual([
			true,
			true,
			false,
		])
		expect(host.gridLayout[2]).toBe(tiles)
	})

	it('hands the placements over unchanged while editing', () => {
		const host = makeHost([header, counter, tiles], true)
		expect(host.gridLayout).toEqual(host.shownPlacements)
		host.gridLayout.forEach((p, i) => expect(p).toBe(host.shownPlacements[i]))
		expect(host.gridLayout[0].fitRows).toBeUndefined()
	})

	it('gives a divider the one-row minimum its type registers, and other widgets none', () => {
		const divider = { id: 4, widgetId: 'divider', gridHeight: 1, content: {} }
		const host = makeHost([divider, tiles], true)
		expect(host.gridLayout[0].minHeight).toBe(1)
		expect(host.gridLayout[1]).toBe(tiles)
	})

	it('does not fill a dashboard that does not ask', () => {
		const host = makeHost([counter, tiles])
		expect(host.fillsHeight).toBe(false)
		expect(host.gridLayout).toEqual(host.shownPlacements)
		host.gridLayout.forEach((p, i) => expect(p).toBe(host.shownPlacements[i]))
	})

	it('marks a card that keeps its own height, outside edit mode only', () => {
		const own = {
			id: 5,
			widgetId: 'object-list',
			content: { sizeToContent: true },
		}
		const host = makeHost([own, tiles])
		expect(host.gridLayout[0].sizeToContent).toBe(true)
		expect(host.gridLayout[1]).toBe(tiles)
		const editing = makeHost([own, tiles], true)
		expect(editing.gridLayout[0]).toBe(own)
		expect(editing.gridLayout[0].sizeToContent).toBeUndefined()
	})

	it('marks a card that clears the rows above it, outside edit mode only', () => {
		const below = {
			id: 6,
			widgetId: 'announcements',
			gridY: 8,
			content: { sizeToContent: true, clear: true },
		}
		const host = makeHost([below, tiles])
		expect(host.gridLayout[0].clear).toBe(true)
		expect(host.gridLayout[0].sizeToContent).toBe(true)
		expect(host.gridLayout[1]).toBe(tiles)
		const editing = makeHost([below, tiles], true)
		expect(editing.gridLayout[0]).toBe(below)
		expect(editing.gridLayout[0].clear).toBeUndefined()
	})

	it('lets every card share its row on a dashboard that fills the screen, even one stored with sizeToContent', () => {
		// Vandaag on cloud (beta.15): Mijn taken was seeded with sizeToContent
		// before launchpad#4561 and ended at 183 px beside the full-height
		// calendar and mail cards in its row.
		const tasks = {
			id: 7,
			widgetId: 'object-list',
			customTitle: 'Mijn taken',
			content: { sizeToContent: true },
		}
		const calendar = { id: 8, widgetId: 'calendar', content: {} }
		const host = makeHost([header, counter, tasks, calendar])
		expect(host.fillsHeight).toBe(true)
		expect(host.gridLayout[2].sizeToContent).toBeUndefined()
		expect(host.gridLayout[3]).toBe(calendar)
		expect(host.packsCardsUp).toBe(false)
	})

	it('still sizes such a card to its content, and packs up, on a dashboard that scrolls', () => {
		const tasks = {
			id: 7,
			widgetId: 'object-list',
			content: { sizeToContent: true },
		}
		const host = makeHost([tasks, tiles])
		expect(host.gridLayout[0].sizeToContent).toBe(true)
		expect(host.packsCardsUp).toBe(true)
	})
})
