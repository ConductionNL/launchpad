/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The picker's side of dragging a card onto the grid (REQ-WDG-051) and of
 * Add at… (REQ-WDG-052): a placeable card is draggable and tells the host
 * what it drags; Enter opens the menu with the spots in the labels; a choice
 * hands the host the spot and then places the card; after a drop the window
 * stays open; the tray shows the dragged card's slot.
 *
 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-add-at-places-a-widget-without-a-mouse-req-wdg-052
 */

import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import WidgetPickerModal from '../WidgetPickerModal.vue'

// The real kit window (hydra shared-page-editor-kit 2.1): launchpad's picker is
// its configuration, so these specs run against the kit's cards and slots.
vi.mock('@conduction/nextcloud-vue', async (importOriginal) => ({
	...(await importOriginal()),
	// The tile form (TileEditor) imports the shell; each spec stubs CnDialog by name.
	CnDialog: { name: 'CnDialog', render: () => null },
	CnWidgetPickerModal: (await import('@conduction/nextcloud-vue/src/dialogs/CnWidgetPickerModal.vue')).default,
}))

vi.mock('../../services/api.js', () => ({ api: { widgetAssistant: vi.fn().mockResolvedValue({ data: { available: false } }) } }))

const stubs = {
	CnDialog: { name: 'CnDialog', props: ['name', 'kicker', 'size', 'width'], emits: ['closing', 'update:open'], template: '<div class="nc-modal" :data-name="name"><p v-if="kicker" data-testid="cn-dialog-eyebrow">{{ kicker }}</p><h2 data-testid="cn-dialog-title">{{ name }}</h2><slot /><div class="footer"><slot name="actions" /></div></div>' },
	NcTextField: { props: ['modelValue', 'label'], template: '<input class="nc-text" />' },
	NcEmptyContent: { props: ['description'], template: '<div class="nc-empty">{{ description }}</div>' },
	NcButton: { props: ['disabled'], emits: ['click'], template: '<button type="button" class="nc-button" :disabled="disabled" @click="$emit(\'click\')"><slot /></button>' },
	Teleport: { template: '<div class="teleport"><slot /></div>' },
}

const PLACEMENTS = [
	{ id: 1, gridX: 0, gridY: 0, gridWidth: 12, gridHeight: 2, customTitle: 'Welkom' },
	{ id: 2, gridX: 0, gridY: 2, gridWidth: 6, gridHeight: 4, customTitle: 'Mijn zaken' },
]

async function mountPicker(props = {}) {
	const wrapper = mount(WidgetPickerModal, {
		props: {
			open: true,
			widgets: [{ id: 'notes', title: 'Notes', itemApiVersions: [] }],
			customTypes: [{ type: 'text', title: 'Text' }],
			placements: PLACEMENTS,
			columns: 12,
			...props,
		},
		global: { stubs, mocks: { t: (_app, text, vars = {}) => text.replace(/\{(\w+)\}/g, (_m, k) => String(vars[k] ?? `{${k}}`)) } },
	})
	await flushPromises()
	return wrapper
}

describe('WidgetPickerModal drag and Add at…', () => {
	it('lets a placeable card be dragged and tells the host its size', async () => {
		const wrapper = await mountPicker()
		const card = wrapper.find('[data-testid="widget-picker-widget-notes"]')
		expect(card.attributes('draggable')).toBe('true')
		await card.trigger('dragstart', { dataTransfer: { setData: vi.fn(), effectAllowed: '' } })
		const [drag] = wrapper.emitted('dragCard')[0]
		expect(drag.title).toBe('Notes')
		expect(drag.size.w).toBeGreaterThan(0)
		await card.trigger('dragend')
		expect(wrapper.emitted('dragEnd')).toHaveLength(1)
	})

	it('opens Add at… on Enter with the spots in the labels, and places the card at a choice', async () => {
		const wrapper = await mountPicker()
		await wrapper.find('[data-testid="widget-picker-widget-notes"]').trigger('keydown', { key: 'Enter' })
		const menu = wrapper.find('[data-testid="widget-picker-add-at"]')
		expect(menu.attributes('role')).toBe('menu')
		expect(menu.attributes('aria-label')).toBe('Add Notes at')
		const items = menu.findAll('[role="menuitem"]').map((item) => item.text())
		expect(items[0]).toMatch(/^First free spot: column \d+, row \d+$/)
		expect(items[1]).toBe('Top, the dashboard shifts down')
		expect(items[2]).toBe('Bottom, after Mijn zaken')
		expect(items[3]).toBe('Choose column and row…')

		await wrapper.find('[data-testid="widget-picker-add-at-bottom"]').trigger('click')
		expect(wrapper.emitted('spot')[0][0]).toMatchObject({ x: 0, y: 6, makeRoom: false })
		expect(wrapper.emitted('add')[0]).toEqual(['notes'])
		expect(wrapper.emitted('close')).toHaveLength(1)
	})

	it('hands Choose column and row to the host without placing', async () => {
		const wrapper = await mountPicker()
		await wrapper.find('[data-testid="widget-picker-widget-notes"]').trigger('keydown', { key: 'Enter' })
		await wrapper.find('[data-testid="widget-picker-add-at-choose"]').trigger('click')
		expect(wrapper.emitted('chooseSpot')[0][0]).toMatchObject({ title: 'Notes' })
		expect(wrapper.emitted('add')).toBeUndefined()
	})

	it('keeps the window open after a drop and shows the dragged card\'s slot in the tray', async () => {
		const wrapper = await mountPicker()
		const card = wrapper.find('[data-testid="widget-picker-widget-notes"]')
		await card.trigger('dragstart', { dataTransfer: { setData: vi.fn() } })
		await wrapper.setProps({ tray: true })
		expect(wrapper.find('[data-testid="widget-picker-tray"]').exists()).toBe(true)
		// Board LpDragWidget: the visible title is Add widget, the tray is named for what it is,
		// and the dragged card's slot says the widget is on the dashboard.
		const tray = wrapper.find('[data-testid="widget-picker-tray"]')
		expect(tray.attributes('aria-label')).toBe('Add widget, collapsed while dragging')
		expect(tray.find('.widget-picker-tray__title').text()).toBe('Add widget')
		const slot = wrapper.find('[data-testid="widget-picker-tray-slot"]')
		expect(slot.text()).toBe('Notes is on the dashboard')
		expect(slot.attributes('aria-label')).toBe('Notes, being dragged')
		expect(wrapper.find('[data-testid="widget-picker-tray-close"]').attributes('aria-label')).toBe('Close')

		const notes = wrapper.vm.cards.find((c) => c.key === wrapper.vm.dragKey)
		wrapper.vm.placeAt(notes, { x: 6, y: 2, w: 4, h: 3, makeRoom: false }, true)
		expect(wrapper.emitted('spot')[0][0]).toEqual({ x: 6, y: 2, w: 4, h: 3, makeRoom: false })
		expect(wrapper.emitted('add')[0]).toEqual(['notes'])
		expect(wrapper.emitted('close')).toBeUndefined()
	})

	it('ticks the first free spot in Add at… and shows the keyboard hint under the choices', async () => {
		const wrapper = await mountPicker()
		await wrapper.find('[data-testid="widget-picker-widget-notes"]').trigger('keydown', { key: 'Enter' })
		const items = wrapper.findAll('[role="menuitem"]')
		expect(items[0].attributes('aria-current')).toBe('true')
		expect(items[0].classes()).toContain('widget-picker__add-at-item--current')
		expect(items.slice(1).every((item) => item.attributes('aria-current') === undefined)).toBe(true)
		expect(wrapper.find('[data-testid="widget-picker-add-at-choose"]').attributes('aria-haspopup')).toBe('dialog')
		expect(wrapper.find('.widget-picker__add-at-hint').text()).toBe('Arrow keys choose, Enter places, Esc goes back to the card.')
	})
})
