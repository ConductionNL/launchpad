/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The drop outline (REQ-WDG-051) and its keyboard mode (REQ-WDG-052).
 *
 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
 */

import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import DropOutline, { outlineLine } from '../DropOutline.vue'

vi.mock('@nextcloud/l10n', () => ({
	t: (_app, text, vars = {}) => text.replace(/\{(\w+)\}/g, (_m, k) => String(vars[k] ?? `{${k}}`)),
}))

const WERKPLEK = [
	{ id: 1, gridX: 0, gridY: 0, gridWidth: 12, gridHeight: 2 },
	{ id: 2, gridX: 0, gridY: 2, gridWidth: 6, gridHeight: 4 },
]

/** A grid 1200 px wide at (28, 163): 100 px columns, 60 px rows. */
function gridElement() {
	return { getBoundingClientRect: () => ({ left: 28, top: 163, width: 1200, right: 1228, bottom: 163 + 360, height: 360 }) }
}

function mountOutline(props = {}) {
	return mount(DropOutline, {
		props: { active: true, title: 'Calendar', size: { w: 4, h: 3 }, columns: 12, placements: WERKPLEK, gridElement, ...props },
		attachTo: document.body,
	})
}

/**
 * A drag event at a point.
 *
 * @param {number} clientX x.
 * @param {number} clientY y.
 * @return {object}
 */
const at = (clientX, clientY) => ({ clientX, clientY, dataTransfer: { dropEffect: '' } })

afterEach(() => {
	document.body.innerHTML = ''
})

describe('outlineLine', () => {
	it('reads the board\'s line, free or taken', () => {
		expect(outlineLine({ x: 6, y: 2, w: 4, h: 3 }, false)).toBe('Column 7, row 3 · 4 wide, 3 high · nothing shifts')
		expect(outlineLine({ x: 0, y: 2, w: 4, h: 3 }, true)).toBe('Column 1, row 3 · 4 wide, 3 high · widgets below move down')
	})
})

describe('DropOutline', () => {
	it('outlines Calendar at column 7, row 3 and drops it there, nothing shifting', async () => {
		const wrapper = mountOutline()
		const layer = wrapper.find('[data-testid="drop-outline-layer"]')
		await layer.trigger('dragover', at(28 + 650, 163 + 130))
		expect(wrapper.find('[data-testid="drop-outline"]').text()).toContain('Calendar goes here')
		expect(wrapper.find('[data-testid="drop-outline-line"]').text()).toBe('Column 7, row 3 · 4 wide, 3 high · nothing shifts')
		await layer.trigger('drop', at(28 + 650, 163 + 130))
		expect(wrapper.emitted('drop')[0][0]).toEqual({ x: 6, y: 2, w: 4, h: 3, makeRoom: false })
		wrapper.unmount()
	})

	it('says the widgets below move down over taken cells, and makes room on drop', async () => {
		const wrapper = mountOutline()
		const layer = wrapper.find('[data-testid="drop-outline-layer"]')
		await layer.trigger('drop', at(28 + 50, 163 + 130))
		expect(wrapper.emitted('drop')[0][0]).toEqual({ x: 0, y: 2, w: 4, h: 3, makeRoom: true })
		wrapper.unmount()
	})

	it('adds nothing for a drop outside the grid or on Escape', async () => {
		const wrapper = mountOutline()
		await wrapper.find('[data-testid="drop-outline-layer"]').trigger('drop', at(5, 5))
		expect(wrapper.emitted('cancel')).toHaveLength(1)
		window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
		expect(wrapper.emitted('cancel')).toHaveLength(2)
		expect(wrapper.emitted('drop')).toBeUndefined()
		wrapper.unmount()
	})

	it('moves the keyboard outline with the arrows and places it with Enter', async () => {
		const wrapper = mountOutline({ active: false, keyboard: true, start: { x: 6, y: 2 } })
		await wrapper.setProps({ active: true })
		window.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight' }))
		window.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight' }))
		await wrapper.vm.$nextTick()
		expect(wrapper.text()).toContain('Arrow keys choose, Enter places, Esc goes back to the card.')
		window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter' }))
		expect(wrapper.emitted('drop')[0][0]).toEqual({ x: 8, y: 2, w: 4, h: 3, makeRoom: false })
		wrapper.unmount()
	})
})
