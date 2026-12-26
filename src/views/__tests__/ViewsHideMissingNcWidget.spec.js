/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * #3439 (REQ-WDG-074): outside edit mode the page leaves out a Nextcloud
 * widget the reader's catalogue does not list, and its row closes up; in edit
 * mode it stays so it can be removed. Asked through the page's own computed.
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showSuccess: vi.fn() }))

let Views

/**
 * @param {boolean} isEditMode Whether the page is in edit mode.
 * @return {object} host with the real Views methods and computed.
 */
function makeHost(isEditMode) {
	const host = {
		widgetPlacements: [
			{
				id: 2,
				widgetId: 'nc-widget',
				gridX: 0,
				gridY: 7,
				gridWidth: 4,
				gridHeight: 7,
				content: { widgetId: 'mail-unread' },
			},
			{
				id: 3,
				widgetId: 'calendar',
				gridX: 4,
				gridY: 7,
				gridWidth: 4,
				gridHeight: 7,
				content: {},
			},
			{
				id: 4,
				widgetId: 'recent-work',
				gridX: 8,
				gridY: 7,
				gridWidth: 4,
				gridHeight: 7,
				content: {},
			},
		],
		availableWidgets: [{ id: 'recommendations' }],
		isEditMode,
		unavailableSources: {},
		answeredSources: {},
	}
	for (const [name, fn] of Object.entries(Views.methods)) {
		host[name] = fn.bind(host)
	}
	return host
}

beforeEach(async () => {
	Views = (await import('../Views.vue')).default
})

describe('Views leaves out a Nextcloud widget whose app is missing (#3439)', () => {
	it('outside edit mode: no Unread mail, Calendar and Recent work take 6 columns each', () => {
		const shown = Views.computed.shownPlacements.call(makeHost(false))
		expect(shown.map((p) => [p.id, p.gridX, p.gridWidth])).toEqual([
			[3, 0, 6],
			[4, 6, 6],
		])
	})

	it('in edit mode: Unread mail stays where it was', () => {
		const shown = Views.computed.shownPlacements.call(makeHost(true))
		expect(shown.map((p) => [p.id, p.gridX, p.gridWidth])).toEqual([
			[2, 0, 4],
			[3, 4, 4],
			[4, 8, 4],
		])
	})
})
