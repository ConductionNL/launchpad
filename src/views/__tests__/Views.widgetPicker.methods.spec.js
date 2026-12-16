/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the workspace hands the widget picker (widget-picker-board-sync): the
 * role's allow-list for the grey cards, and an app tile from the picker
 * placed as one cell. Run against the real Views methods and computed
 * properties on a stand-in host.
 *
 * @spec openspec/specs/widgets/spec.md
 */

import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest'

const state = { allowedWidgets: null }

vi.mock('../../utils/logger.js', () => ({
	logger: { debug: vi.fn(), info: vi.fn(), warn: vi.fn(), error: vi.fn() },
}))
vi.mock('../../utils/loadInitialState.js', async (importOriginal) => ({
	...(await importOriginal()),
	loadInitialState: () => ({ allowedWidgets: state.allowedWidgets }),
}))

let Views

beforeAll(async () => {
	Views = (await import('../Views.vue')).default
})

afterEach(() => {
	state.allowedWidgets = null
})

describe('Views and the widget picker', () => {
	it("hands the picker the role's allow-list, or null for no limit", () => {
		expect(Views.computed.pickerAllowedWidgets.call({})).toBeNull()
		state.allowedWidgets = ['clock', 'tile']
		expect(Views.computed.pickerAllowedWidgets.call({})).toEqual([
			'clock',
			'tile',
		])
		state.allowedWidgets = 'garbage'
		expect(Views.computed.pickerAllowedWidgets.call({})).toBeNull()
	})

	it('places a catalogue app from the picker as a one-cell tile', async () => {
		const host = {
			addTileToDashboard: vi.fn().mockResolvedValue({ id: 9 }),
			pendingSpot: null,
			takeSpot: Views.methods.takeSpot,
		}
		const app = {
			uuid: 'z1',
			name: 'Case system',
			icon: '/z.svg',
			iconType: 'url',
			linkType: 'url',
			linkValue: 'https://zaken.example',
		}
		await Views.methods.addCatalogueApp.call(host, app)
		expect(host.addTileToDashboard).toHaveBeenCalledWith(
			{
				title: 'Case system',
				icon: '/z.svg',
				iconType: 'url',
				linkType: 'url',
				linkValue: 'https://zaken.example',
			},
			{ w: 1, h: 1 },
		)
	})

	it('places a catalogue app at the spot a drop or Add at… set, once (REQ-WDG-051)', async () => {
		const host = {
			addTileToDashboard: vi.fn().mockResolvedValue({ id: 9 }),
			pendingSpot: { x: 6, y: 2, w: 1, h: 1, makeRoom: false },
			takeSpot: Views.methods.takeSpot,
		}
		await Views.methods.addCatalogueApp.call(host, {
			uuid: 'z1',
			name: 'Case system',
		})
		expect(host.addTileToDashboard.mock.calls[0][1]).toEqual({
			x: 6,
			y: 2,
			w: 1,
			h: 1,
			makeRoom: false,
		})
		expect(host.pendingSpot).toBeNull()
	})

	it("lets a set-up form's own size win over the dropped spot's, keeping the corner", () => {
		const host = { pendingSpot: { x: 6, y: 2, w: 4, h: 3, makeRoom: true } }
		expect(Views.methods.takeSpot.call(host, { w: 12, h: 2 })).toEqual({
			x: 6,
			y: 2,
			w: 12,
			h: 2,
			makeRoom: true,
		})
		expect(Views.methods.takeSpot.call(host, { w: 12, h: 2 })).toEqual({
			w: 12,
			h: 2,
		})
		expect(Views.methods.takeSpot.call(host)).toBeNull()
	})

	it('lands a widget set up after a drop where it was dropped, and Cancel in the form adds nothing', async () => {
		const host = {
			pendingSpot: { x: 6, y: 2, w: 4, h: 3, makeRoom: false },
			takeSpot: Views.methods.takeSpot,
			activeDashboard: { gridColumns: 12 },
			addWidgetToDashboard: vi.fn(async () => ({ id: 11, styleConfig: {} })),
			updateWidgetPlacement: vi.fn(),
			chromePatch: () => ({}),
			closeCustomWidgetModal: vi.fn(),
		}
		await Views.methods.saveCustomWidget.call(host, {
			type: 'text',
			content: { text: 'Hi' },
		})
		expect(host.addWidgetToDashboard).toHaveBeenCalledWith(
			{ type: 'text', content: { text: 'Hi' } },
			{ x: 6, y: 2, w: 4, h: 3, makeRoom: false },
		)

		const cancelled = {
			pendingSpot: { x: 6, y: 2, w: 4, h: 3 },
			isCustomWidgetModalOpen: true,
			widgetDialogOpener: null,
		}
		Views.methods.closeCustomWidgetModal.call(cancelled)
		expect(cancelled.pendingSpot).toBeNull()
		expect(cancelled.isCustomWidgetModalOpen).toBe(false)
	})
})
