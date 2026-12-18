/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A tile's name is a text per language (widget-texts-per-language REQ-WTL-008):
 * the form edits a language map through the shared field, the preview shows
 * the reader's text, and Save hands the map on unchanged.
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import TileEditor from '../TileEditor.vue'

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

const chat = {
	id: 7,
	mode: 'link',
	title: { en: 'Chat', nl: 'Chatten' },
	linkType: 'url',
	linkValue: 'https://chat.example',
}

function mountEditor(tile) {
	return mount(TileEditor, { propsData: { open: true, tile }, stubs })
}

describe('TileEditor name per language', () => {
	it('hands the language map to the shared field, never as text', () => {
		const wrapper = mountEditor(chat)
		const name = wrapper.findComponent({ name: 'CnTranslatableTextField' })
		expect(name.exists()).toBe(true)
		expect(name.props('modelValue')).toEqual({ en: 'Chat', nl: 'Chatten' })
		expect(
			wrapper.find('input.cn-translatable-text-field-stub').element.value,
		).not.toBe('[object Object]')
	})

	it("shows the reader's text in the preview", () => {
		const wrapper = mountEditor(chat)
		expect(wrapper.find('.tile-preview__title').text()).toBe('Chat')
	})

	it('saves the edited map as the field emits it', async () => {
		const wrapper = mountEditor(chat)
		await wrapper
			.findComponent({ name: 'CnTranslatableTextField' })
			.vm.$emit('update:modelValue', { en: 'Chat', nl: 'Praten' })
		wrapper.vm.saveTile()
		expect(wrapper.emitted('save')[0][0].title).toEqual({
			en: 'Chat',
			nl: 'Praten',
		})
	})
})
