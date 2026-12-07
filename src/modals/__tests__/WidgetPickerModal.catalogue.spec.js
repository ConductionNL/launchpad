/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * launcher-app-catalogue: the add flow lists the catalogue entries the
 * server returned for the user, narrows them with the search box, asks the
 * host to place one as a tile, and offers "Can't find your app?" to ask IT
 * for a missing one.
 *
 * @spec openspec/changes/archive/2026-11-19-launcher-app-catalogue/specs/app-catalogue/spec.md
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
import { tileFromCatalogueApp } from '../../utils/discoveredTile.js'

const stubs = {
	CnDialog: { name: 'CnDialog', props: ['name', 'kicker', 'size', 'width'], emits: ['closing', 'update:open'], template: '<div class="nc-modal" :data-name="name"><p v-if="kicker" data-testid="cn-dialog-eyebrow">{{ kicker }}</p><h2 data-testid="cn-dialog-title">{{ name }}</h2><slot /><div class="footer"><slot name="actions" /></div></div>' },
	NcTextField: {
		props: ['modelValue', 'label'],
		emits: ['update:modelValue'],
		template: '<input class="nc-text" :aria-label="label" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" />',
	},
	NcButton: {
		props: ['disabled', 'type', 'variant'],
		emits: ['click'],
		template: '<button class="nc-button" :type="type || \'button\'" :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
	},
	NcEmptyContent: { template: '<div class="nc-empty"><slot name="icon" /></div>' },
}

const ZAAK = { uuid: 'z1', name: 'Zaaksysteem', description: 'Cases and permits', icon: 'icon-folder', iconType: 'class', linkType: 'url', linkValue: 'https://zaken.example.nl' }
const AGENDA = { uuid: 'a1', name: 'Agenda', description: 'Your calendar', icon: '/apps/calendar/img/calendar.svg', iconType: 'url', linkType: 'app', linkValue: 'calendar' }

/**
 * Mount the picker.
 *
 * @param {object} props Extra props.
 * @return {object} The wrapper.
 */
function mountPicker(props = {}) {
	return mount(WidgetPickerModal, {
		props: { open: true, widgets: [], catalogueApps: [ZAAK, AGENDA], ...props },
		global: { stubs, mocks: { t: (_app, text) => text } },
	})
}

const rows = (wrapper) => wrapper.findAll('[data-testid^="widget-picker-catalogue-"]')

describe('From the app catalogue', () => {
	// app-link-tile-widget REQ-WDG-042 removed: the catalogue is listed in the
	// App or link tile form, not as picker cards.
	it('lists no catalogue entry as a picker card', () => {
		expect(rows(mountPicker())).toHaveLength(0)
	})

	it('is left out when the catalogue has nothing for the user', () => {
		expect(mountPicker({ catalogueApps: [] }).find('[data-testid="widget-picker-catalogue"]').exists()).toBe(false)
	})

	it('turns an entry into an ordinary tile', () => {
		expect(tileFromCatalogueApp(ZAAK)).toEqual({ title: 'Zaaksysteem', icon: 'icon-folder', iconType: 'class', linkType: 'url', linkValue: 'https://zaken.example.nl' })
		expect(tileFromCatalogueApp(AGENDA)).toEqual({ title: 'Agenda', icon: '/apps/calendar/img/calendar.svg', iconType: 'url', linkType: 'app', linkValue: 'calendar' })
		expect(tileFromCatalogueApp({ name: 'X', linkType: 'odd', linkValue: 'https://x.nl' })).toEqual({ title: 'X', icon: '', iconType: 'class', linkType: 'url', linkValue: 'https://x.nl' })
	})
})

describe("Can't find your app?", () => {
	const openForm = async (wrapper) => {
		await wrapper.find('[data-testid="widget-picker-request"] .nc-button').trigger('click')
	}

	it('is offered only when the host can send a request', () => {
		expect(mountPicker().find('[data-testid="widget-picker-request"]').exists()).toBe(false)
		expect(mountPicker({ requestAppFn: vi.fn() }).find('[data-testid="widget-picker-request"]').text()).toContain("Can't find your app?")
	})

	it('sends the name and purpose and says the request was sent', async () => {
		const requestAppFn = vi.fn().mockResolvedValue({})
		const wrapper = mountPicker({ requestAppFn })
		await wrapper.find('.nc-text').setValue('kaart')
		await openForm(wrapper)
		const fields = wrapper.findAll('form .nc-text')
		expect(fields[0].element.value).toBe('kaart')
		await fields[0].setValue('Kaartviewer')
		await fields[1].setValue(' Ik moet percelen bekijken bij vergunningen ')
		await wrapper.find('form').trigger('submit')
		await flushPromises()

		expect(requestAppFn).toHaveBeenCalledWith({ appName: 'Kaartviewer', purpose: 'Ik moet percelen bekijken bij vergunningen' })
		expect(wrapper.find('.widget-picker__request-message').text()).toBe('Your request was sent to IT')
		expect(wrapper.find('.widget-picker__request-message').classes()).not.toContain('widget-picker__request-message--error')
	})

	it('names the open-request limit when the server refuses', async () => {
		const requestAppFn = vi.fn().mockRejectedValue({ response: { status: 429, data: { code: 'request_limit' } } })
		const wrapper = mountPicker({ requestAppFn })
		await openForm(wrapper)
		await wrapper.findAll('form .nc-text')[0].setValue('Kaartviewer')
		await wrapper.find('form').trigger('submit')
		await flushPromises()

		expect(wrapper.find('.widget-picker__request-message').text()).toBe('You have 10 open requests. Wait for an answer first.')
		expect(wrapper.find('.widget-picker__request-message').classes()).toContain('widget-picker__request-message--error')
	})

	it('says when a request could not be sent, and sends nothing without a name', async () => {
		const requestAppFn = vi.fn().mockRejectedValue(new Error('offline'))
		const wrapper = mountPicker({ requestAppFn })
		await openForm(wrapper)
		await wrapper.find('form').trigger('submit')
		expect(requestAppFn).not.toHaveBeenCalled()

		await wrapper.findAll('form .nc-text')[0].setValue('Kaartviewer')
		await wrapper.find('form').trigger('submit')
		await flushPromises()
		expect(wrapper.find('.widget-picker__request-message').text()).toBe('Your request could not be sent. Try again later.')
	})

	it('closes and forgets the form when the picker closes', async () => {
		const wrapper = mountPicker({ requestAppFn: vi.fn() })
		await openForm(wrapper)
		await wrapper.findAll('form .nc-text')[0].setValue('Kaartviewer')
		await wrapper.setProps({ open: false })
		await wrapper.setProps({ open: true })
		expect(wrapper.find('form').exists()).toBe(false)
		expect(wrapper.vm.requestAppName).toBe('')
	})
})
