/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The workspace's wiring of the shared CnWidgetDropOutline
 * (adopt-shared-widget-gallery REQ-WDG-073): a drop places the dragged card
 * at the outlined cells through the picker, a cancel adds nothing and brings
 * the picker's window back. Run against the real Views methods on a stand-in
 * host, and the template is checked for the shared component.
 *
 * @spec openspec/changes/adopt-shared-widget-gallery/specs/widgets/spec.md
 */

import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { beforeAll, describe, expect, it, vi } from 'vitest'

vi.mock('../../utils/logger.js', () => ({
	logger: { debug: vi.fn(), info: vi.fn(), warn: vi.fn(), error: vi.fn() },
}))

let Views

beforeAll(async () => {
	Views = (await import('../Views.vue')).default
})

/**
 * A stand-in host with a picker ref.
 *
 * @param {object|null} widgetDrag The drag in progress.
 * @return {object}
 */
function host(widgetDrag) {
	return {
		widgetDrag,
		pickerTray: true,
		$refs: { widgetPicker: { placeAt: vi.fn(), endDrag: vi.fn() } },
	}
}

describe('Views and the shared drop outline', () => {
	it('mounts CnWidgetDropOutline, not launchpad\'s own outline, with the grid\'s row height and margin', () => {
		const source = readFileSync(join(__dirname, '../Views.vue'), 'utf8')
		expect(source).toContain('<CnWidgetDropOutline')
		expect(source).toContain('components/CnWidgetDropOutline/CnWidgetDropOutline.vue.js')
		expect(source).not.toMatch(/<DropOutline\b/)
		expect(source).not.toContain('Workspace/DropOutline.vue')
		const tag = source.slice(source.indexOf('<CnWidgetDropOutline'), source.indexOf('@cancel="onDropOutlineCancel"'))
		expect(tag).toContain(':rowHeight="68"')
		expect(tag).toContain(':inset="16"')
		expect(tag).toContain('@drop="onDropOutlineDrop"')
	})

	it('places the dragged card at the dropped spot and brings the window back', () => {
		const card = { key: 'clock' }
		const h = host({ card, title: 'Clock', size: { w: 4, h: 3 } })
		const spot = { x: 6, y: 2, w: 4, h: 3, makeRoom: true }
		Views.methods.onDropOutlineDrop.call(h, spot)
		expect(h.$refs.widgetPicker.placeAt).toHaveBeenCalledWith(card, spot, true)
		expect(h.widgetDrag).toBeNull()
		expect(h.pickerTray).toBe(false)
	})

	it('places nothing when a drop arrives without a dragged card', () => {
		const h = host(null)
		Views.methods.onDropOutlineDrop.call(h, { x: 0, y: 0, w: 1, h: 1, makeRoom: false })
		expect(h.$refs.widgetPicker.placeAt).not.toHaveBeenCalled()
	})

	it('cancels a drag: nothing is added and the picker ends its drag', () => {
		const h = host({ card: { key: 'clock' } })
		Views.methods.onDropOutlineCancel.call(h)
		expect(h.widgetDrag).toBeNull()
		expect(h.pickerTray).toBe(false)
		expect(h.$refs.widgetPicker.endDrag).toHaveBeenCalledTimes(1)
		expect(h.$refs.widgetPicker.placeAt).not.toHaveBeenCalled()
	})

	it('does not end a drag that never started (Open window from the tray)', () => {
		const h = host(null)
		Views.methods.onDropOutlineCancel.call(h)
		expect(h.$refs.widgetPicker.endDrag).not.toHaveBeenCalled()
	})
})
