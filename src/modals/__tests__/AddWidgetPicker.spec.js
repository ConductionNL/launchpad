/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Add widget on the shared CnWidgetPicker (adopt-shared-widget-gallery): the
 * adapter fires launchpad's events for every picker event, and the assistant
 * line, the tile form and "Can't find your app?" enter through the slots.
 *
 * @spec openspec/specs/widgets/spec.md
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import AddWidgetPicker from '../AddWidgetPicker.vue'
import { api } from '../../services/api.js'
import { resetAssistantAvailability } from '../../services/widgetAssistant.js'

// The suite stubs the library; this spec runs against the real shared picker.
vi.mock('@conduction/nextcloud-vue', async () => ({
	...(await vi.importActual(
		'../../../tests/vitest/stubs/conduction-nextcloud-vue.js',
	)),
	CnWidgetPicker: (
		await import('@conduction/nextcloud-vue/src/dialogs/CnWidgetPicker.vue')
	).default,
}))

vi.mock('../../services/api.js', () => ({
	api: {
		widgetAssistant: vi.fn(),
		proposeWidget: vi.fn(),
	},
}))

const stubs = {
	CnDialog: {
		name: 'CnDialog',
		props: ['name', 'kicker'],
		emits: ['closing'],
		template:
			'<div class="nc-modal"><p data-testid="kicker">{{ kicker }}</p><h2>{{ name }}</h2><slot /><div class="footer"><slot name="actions" /></div></div>',
	},
	CnWidgetMiniature: {
		name: 'CnWidgetMiniature',
		props: ['card'],
		template:
			'<div class="mini" :data-type="card.type"><slot name="miniature" /></div>',
	},
	TileEditor: {
		name: 'TileEditor',
		props: ['preselectedApp'],
		emits: ['save', 'close'],
		template: '<div data-testid="tile-editor" />',
	},
	NcTextField: {
		props: ['modelValue', 'label'],
		emits: ['update:modelValue'],
		template:
			'<input class="nc-text" :aria-label="label" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" />',
	},
	NcButton: {
		props: ['disabled'],
		emits: ['click'],
		template:
			'<button type="button" class="nc-button" :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
	},
}

/**
 * Mount Add widget with a text type, the tile type, an embedded page the
 * role may not add and the Calendar widget.
 *
 * @param {object} props Extra props.
 * @return {Promise<object>} The wrapper.
 */
async function mountPicker(props = {}) {
	const wrapper = mount(AddWidgetPicker, {
		props: {
			open: true,
			dashboardName: 'My workspace',
			widgets: [{ id: 'calendar', title: 'Calendar', itemApiVersions: [1] }],
			customTypes: [
				{ type: 'text', title: 'Text' },
				{ type: 'tile', title: 'App or link tile' },
				{ type: 'iframe', title: 'Embedded page' },
			],
			catalogueApps: [{ uuid: 'z1', name: 'Case system' }],
			allowedWidgets: ['text', 'tile', 'calendar'],
			placements: [{ gridX: 0, gridY: 0, gridWidth: 12, gridHeight: 2 }],
			...props,
		},
		global: { stubs, mocks: { t: (_app, text) => text } },
	})
	await flushPromises()
	return wrapper
}

const card = (wrapper, testid) => wrapper.find(`[data-testid="${testid}"]`)
const addButton = (wrapper) => wrapper.find('[data-testid="cn-widget-picker-add"]')

beforeEach(() => {
	resetAssistantAvailability()
	api.widgetAssistant.mockReset().mockResolvedValue({ data: { available: false } })
	api.proposeWidget.mockReset()
})

describe('AddWidgetPicker (REQ-WDG-071)', () => {
	it("is the shared picker with the dashboard as kicker and launchpad's sections", async () => {
		const wrapper = await mountPicker()
		expect(wrapper.findComponent({ name: 'CnWidgetPicker' }).exists()).toBe(true)
		expect(wrapper.find('[data-testid="kicker"]').text()).toBe('My workspace')
		expect(
			wrapper
				.find('[data-testid="cn-widget-picker-section-launchpad"]')
				.text(),
		).toContain('Widgets from Launchpad')
		expect(
			wrapper.find('[data-testid="cn-widget-picker-section-apps"]').text(),
		).toContain('Calendar')
		expect(
			wrapper
				.findAll('.mini .mini')
				.map((mini) => mini.attributes('data-type')),
		).toContain('text')
	})

	it('a click selects and Add widget places a Launchpad type at the first free spot', async () => {
		const wrapper = await mountPicker()
		await card(wrapper, 'widget-picker-type-text').trigger('click')
		expect(wrapper.emitted('addCustom')).toBeUndefined()
		await addButton(wrapper).trigger('click')
		expect(wrapper.emitted('spot')[0][0]).toEqual(
			expect.objectContaining({ x: 0, y: 2 }),
		)
		expect(wrapper.emitted('addCustom')[0]).toEqual(['text'])
		expect(wrapper.emitted('close')).toBeUndefined()
	})

	it('a double click on a Nextcloud widget adds it and closes the window', async () => {
		const wrapper = await mountPicker()
		await card(wrapper, 'widget-picker-widget-calendar').trigger('dblclick')
		expect(wrapper.emitted('add')[0]).toEqual(['calendar'])
		expect(wrapper.emitted('close')).toHaveLength(1)
	})

	it('a card the role may not add says why and is not placed', async () => {
		const wrapper = await mountPicker()
		const refused = card(wrapper, 'widget-picker-type-iframe')
		expect(refused.text()).toContain('Not allowed for your role')
		await refused.trigger('dblclick')
		expect(wrapper.emitted('addCustom')).toBeUndefined()
	})

	it('a drag shows the outline through dragCard, and the drop places with the window kept', async () => {
		const wrapper = await mountPicker()
		await card(wrapper, 'widget-picker-type-text').trigger('dragstart', {
			dataTransfer: { setData: vi.fn() },
		})
		const [drag] = wrapper.emitted('dragCard')[0]
		expect(drag.title).toBe('Text')
		wrapper.vm.placeAt(
			drag.card,
			{ x: 3, y: 4, w: 4, h: 2, makeRoom: false },
			true,
		)
		await flushPromises()
		expect(wrapper.emitted('spot')[0][0]).toEqual(
			expect.objectContaining({ x: 3, y: 4 }),
		)
		expect(wrapper.emitted('addCustom')[0]).toEqual(['text'])
		expect(wrapper.emitted('dragEnd')).toHaveLength(1)
		expect(wrapper.emitted('close')).toBeUndefined()
	})

	it('Add at… > Choose column and row is chooseSpot, and ending it drops the outline', async () => {
		const wrapper = await mountPicker()
		await card(wrapper, 'widget-picker-type-text').trigger('keydown', {
			key: 'Enter',
		})
		await wrapper
			.find('[data-testid="cn-widget-picker-add-at-choose"]')
			.trigger('click')
		expect(wrapper.emitted('chooseSpot')[0][0]).toEqual(
			expect.objectContaining({ title: 'Text', start: expect.any(Object) }),
		)
		wrapper.vm.endDrag()
		await flushPromises()
		expect(wrapper.emitted('dragEnd')).toHaveLength(1)
		expect(wrapper.emitted('trayOpen')).toHaveLength(1)
	})
})

describe("launchpad's parts in the picker's slots (REQ-WDG-072)", () => {
	it('the App or link tile opens the tile form inside the window, with a way back', async () => {
		const wrapper = await mountPicker()
		await card(wrapper, 'widget-picker-type-tile').trigger('click')
		expect(wrapper.emitted('tileForm')).toHaveLength(1)
		expect(
			wrapper.find('[data-testid="widget-picker-tile-form"]').exists(),
		).toBe(true)
		await wrapper
			.find('[data-testid="widget-picker-tile-back"]')
			.trigger('click')
		expect(
			wrapper.find('[data-testid="widget-picker-tile-form"]').exists(),
		).toBe(false)
		expect(card(wrapper, 'widget-picker-type-text').exists()).toBe(true)
	})

	it('the assistant line proposes a catalogue app, and placing it opens the tile form with it ticked', async () => {
		api.widgetAssistant.mockResolvedValue({ data: { available: true } })
		api.proposeWidget.mockResolvedValue({
			data: {
				proposal: { key: 'catalogue:z1', reason: 'You handle cases there.' },
			},
		})
		const wrapper = await mountPicker()
		expect(
			wrapper.find('[data-testid="widget-picker-assistant"]').exists(),
		).toBe(true)
		await wrapper
			.find('[data-testid="widget-picker-assistant-need"]')
			.setValue('where I handle my cases')
		await wrapper
			.find('[data-testid="widget-picker-assistant"]')
			.trigger('submit')
		await flushPromises()
		const proposal = wrapper.find(
			'[data-testid="widget-picker-assistant-proposal"]',
		)
		expect(proposal.text()).toContain('Case system')
		await wrapper
			.find('[data-testid="widget-picker-assistant-place"]')
			.trigger('click')
		await flushPromises()
		expect(
			wrapper.findComponent({ name: 'TileEditor' }).props('preselectedApp'),
		).toEqual(expect.objectContaining({ uuid: 'z1' }))
	})

	it('"Can\'t find your app?" sits below the sections and starts from the search', async () => {
		const requestAppFn = vi.fn().mockResolvedValue({})
		const wrapper = await mountPicker({ requestAppFn })
		await wrapper
			.find('[data-testid="cn-widget-picker-search"]')
			.setValue('Deck')
		const request = wrapper.find('[data-testid="widget-picker-request"]')
		expect(request.exists()).toBe(true)
		await request.find('button').trigger('click')
		expect(wrapper.find('.add-widget-picker__request input').element.value).toBe(
			'Deck',
		)
	})
})
