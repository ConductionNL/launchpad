/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest unit tests for `TileEditor.vue` driven through its rendered form:
 * every field writes back into the form, the health-ping fields appear with
 * the switch, and the modal and action buttons emit what the parent acts on.
 *
 * The Nextcloud form controls are replaced by minimal stand-ins that render
 * their slot and emit the same events, so the template's own bindings run.
 */

import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import TileEditor from '../TileEditor.vue'
import { validateHealthPingConfig } from '../../services/healthPingClient.js'

vi.mock('../../services/healthPingClient.js', () => ({
	validateHealthPingConfig: vi.fn(),
}))

const stubs = {
	CnDialog: {
		name: 'CnDialog',
		props: ['open', 'name', 'kicker', 'size'],
		emits: ['closing', 'update:open'],
		template:
			'<div class="nc-modal-stub"><slot /><div class="footer"><slot name="actions" /></div></div>',
	},
	NcTextField: {
		name: 'NcTextField',
		props: ['modelValue', 'label'],
		emits: ['update:modelValue', 'blur'],
		template:
			'<input class="text-field" :data-label="label" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" @blur="$emit(\'blur\')" />',
	},
	NcColorPicker: {
		name: 'NcColorPicker',
		props: ['modelValue'],
		emits: ['update:modelValue'],
		template: '<div class="color-picker"><slot /></div>',
	},
	NcCheckboxRadioSwitch: {
		name: 'NcCheckboxRadioSwitch',
		props: ['modelValue'],
		emits: ['update:modelValue'],
		template: '<label class="switch"><slot /></label>',
	},
	NcButton: {
		name: 'NcButton',
		emits: ['click'],
		template:
			'<button class="button" @click="$emit(\'click\')"><slot /></button>',
	},
	CnIconBrowser: {
		name: 'CnIconBrowser',
		template: '<div class="icon-browser" />',
	},
}

function mountEditor(tile = null) {
	return mount(TileEditor, { propsData: { open: true, tile }, stubs })
}

function field(wrapper, label) {
	// The name is a text per language (REQ-WTL-008): the shared field's stub.
	if (label === 'Name') {
		return wrapper.find(
			'input.cn-translatable-text-field-stub[aria-label="Name"]',
		)
	}
	return wrapper.find(`input.text-field[data-label="${label}"]`)
}

function button(wrapper, text) {
	return wrapper.findAll('button.button').find((b) => b.text() === text)
}

describe('TileEditor form bindings', () => {
	it('titles the editor by whether a tile is being edited', () => {
		expect(mountEditor().findComponent({ name: 'CnDialog' }).props('name')).toBe(
			'Set up widget: App or link tile',
		)
		expect(
			mountEditor({ id: 1, title: 'Files' })
				.findComponent({ name: 'CnDialog' })
				.props('name'),
		).toBe('Set up widget: App or link tile')
	})

	it('writes the title and URL fields back and shows the title in the preview', async () => {
		const wrapper = mountEditor()

		await field(wrapper, 'Name').setValue('Bestanden')
		await field(wrapper, 'Web address').setValue('/apps/files')

		expect(wrapper.vm.form.title).toBe('Bestanden')
		expect(wrapper.vm.form.linkValue).toBe('/apps/files')
		expect(wrapper.find('.tile-preview__title').text()).toBe('Bestanden')
	})

	it('writes the own colour and the text colour back into the form and the preview', async () => {
		const wrapper = mountEditor()
		await wrapper.find('[data-test="tile-editor-swatch-own"]').trigger('change')
		await wrapper
			.find('[data-testid="tile-editor-tile-picker"]')
			.setValue('#123456')
		await wrapper
			.find('[data-testid="tile-editor-text-black"]')
			.trigger('change')
		await flushPromises()

		expect(wrapper.vm.form.backgroundColor).toBe('#123456')
		expect(wrapper.vm.form.textColour).toBe('black')
		const style = wrapper.find('.tile-preview').attributes('style')
		expect(style).toContain('background: rgb(18, 52, 86)')
		expect(style).toContain('color: rgb(0, 0, 0)')
	})
})

describe('TileEditor health-ping fields', () => {
	it('shows the health fields only once the switch is on, and writes them back', async () => {
		const wrapper = mountEditor()
		expect(field(wrapper, 'Health check URL').exists()).toBe(false)

		// The health switch, not one of the "Opens in" radios before it.
		wrapper
			.find('.tile-editor__health-ping')
			.findComponent({ name: 'NcCheckboxRadioSwitch' })
			.vm.$emit('update:modelValue', true)
		await flushPromises()

		await field(wrapper, 'Health check URL').setValue(
			'https://status.example.org',
		)
		await field(wrapper, 'Expected HTTP status').setValue('204')
		await field(wrapper, 'Check interval (seconds)').setValue('30')

		expect(wrapper.vm.form.healthPingEnabled).toBe(true)
		expect(wrapper.vm.form.healthUrl).toBe('https://status.example.org')
		expect(wrapper.vm.form.expectedStatus).toBe('204')
		expect(wrapper.vm.form.pingInterval).toBe('30')
	})

	it('checks the URL on blur, shows a refusal, and clears it while typing', async () => {
		validateHealthPingConfig.mockResolvedValue({
			valid: false,
			errors: ['host_not_allowed'],
		})
		const wrapper = mountEditor({
			id: 1,
			title: 'T',
			healthPingEnabled: true,
			healthUrl: 'https://blocked.example',
		})

		await field(wrapper, 'Health check URL').trigger('blur')
		await flushPromises()
		expect(wrapper.find('.tile-editor__warning').text()).toBe(
			'blocked.example is not on the list of allowed websites for fetching. An administrator changes this under Security.',
		)

		await field(wrapper, 'Health check URL').setValue('https://other.example')
		expect(wrapper.find('.tile-editor__warning').exists()).toBe(false)
	})
})

describe('TileEditor actions', () => {
	it('offers Delete only for an existing tile and emits delete', async () => {
		expect(button(mountEditor(), 'Delete tile')).toBeUndefined()

		const wrapper = mountEditor({ id: 1, title: 'T' })
		await button(wrapper, 'Delete tile').trigger('click')

		expect(wrapper.emitted('delete')).toHaveLength(1)
	})

	it('emits close from Cancel and save with the normalised form from Save', async () => {
		const wrapper = mountEditor()
		await field(wrapper, 'Name').setValue('Mail')
		await field(wrapper, 'Web address').setValue('https://mail.example.com')

		await button(wrapper, 'Cancel').trigger('click')
		await button(wrapper, 'Save').trigger('click')

		expect(wrapper.emitted('close')).toHaveLength(1)
		expect(wrapper.emitted('save')[0][0]).toMatchObject({
			title: 'Mail',
			expectedStatus: 200,
			pingInterval: 60,
		})
	})

	it('forwards the modal closing as close, and ignores it opening', async () => {
		const wrapper = mountEditor()
		const modal = wrapper.findComponent({ name: 'CnDialog' })

		modal.vm.$emit('update:open', true)
		expect(wrapper.emitted('close')).toBeUndefined()

		modal.vm.$emit('update:open', false)
		modal.vm.$emit('closing')
		expect(wrapper.emitted('close')).toHaveLength(2)
		expect(modal.props('name')).toBe('Set up widget: App or link tile')
	})
})

describe('TileEditor theme colours (REQ-ICT-004)', () => {
	// @spec openspec/changes/archive/2026-11-25-icon-only-app-tiles/specs/tiles/spec.md#requirement-the-tile-colour-is-one-of-eight-theme-colours-req-ict-004
	it('offers eight named swatches and stores the chosen token', async () => {
		const wrapper = mountEditor()
		const swatches = wrapper.findAll('[data-test^="tile-editor-swatch--sc-"]')
		expect(swatches).toHaveLength(8)
		expect(swatches.map((s) => s.attributes('aria-label'))).toEqual([
			'Primary',
			'Primary, dark',
			'Accent',
			'Accent, dark',
			'Ink',
			'Text grey',
			'Muted grey',
			'Field grey',
		])
		expect(
			wrapper.find('[data-test="tile-editor-swatches"]').attributes('role'),
		).toBe('radiogroup')

		await wrapper
			.find('[data-test="tile-editor-swatch--sc-primary"]')
			.trigger('change')
		expect(wrapper.vm.form.colourToken).toBe('--sc-primary')
		expect(wrapper.find('.tile-preview').attributes('style')).toContain(
			'var(--sc-primary',
		)
		// The own colour's picker and field make way for the token.
		expect(
			wrapper.find('[data-testid="tile-editor-tile-picker"]').exists(),
		).toBe(false)

		await wrapper.find('[data-test="tile-editor-swatch-own"]').trigger('change')
		expect(wrapper.vm.form.colourToken).toBe('')
		// The picker sits on the radio's row, beside its hex field.
		const own = wrapper.find('[data-testid="tile-editor-tile-own"]')
		expect(own.find('[data-test="tile-editor-swatch-own"]').exists()).toBe(true)
		expect(own.find('[data-testid="tile-editor-tile-picker"]').exists()).toBe(
			true,
		)
		expect(
			own.find('input.text-field[data-label="Own tile colour"]').exists(),
		).toBe(true)
	})

	it('seeds a stored token and ignores one that is not a token', async () => {
		const wrapper = mountEditor()
		await wrapper.setProps({
			tile: { id: 4, title: 'Z', colourToken: '--sc-accent' },
		})
		expect(wrapper.vm.form.colourToken).toBe('--sc-accent')
		expect(
			wrapper.find('[data-test="tile-editor-swatch--sc-accent"]').element
				.checked,
		).toBe(true)
		await wrapper.setProps({ tile: { id: 5, title: 'Y', colourToken: 'red' } })
		expect(wrapper.vm.form.colourToken).toBe('')
	})
})
