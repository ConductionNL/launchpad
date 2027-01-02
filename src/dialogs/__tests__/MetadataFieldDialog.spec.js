/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The detail field dialog edits a copy of the row until Save (REQ-ADM-037):
 * key and type are shown and stay as created (REQ-MDFL-002), only the label,
 * the options of a select type and Required change, and Save sends exactly
 * those as the update endpoint's patch.
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { h } from 'vue'
import MetadataFieldDialog, { splitOptions } from '../MetadataFieldDialog.vue'

vi.mock('@nextcloud/l10n', () => ({ t: (_app, text) => text }))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnDialog: {
		name: 'CnDialog',
		props: [
			'name',
			'kicker',
			'primaryLabel',
			'primaryDisabled',
			'loading',
			'error',
		],
		emits: ['primary', 'close', 'closing'],
		render() {
			return h('section', {}, this.$slots.default?.())
		},
	},
	NcTextField: {
		name: 'NcTextField',
		props: ['modelValue', 'label'],
		emits: ['update:modelValue'],
		render() {
			return h('input', { 'aria-label': this.label, value: this.modelValue })
		},
	},
	NcCheckboxRadioSwitch: {
		name: 'NcCheckboxRadioSwitch',
		props: ['modelValue', 'type'],
		emits: ['update:modelValue'],
		render() {
			return h('label', { class: 'required-switch' }, this.$slots.default?.())
		},
	},
}))

const textField = { key: 'team', label: 'Team', type: 'text', required: 0 }
const selectField = {
	key: 'region',
	label: 'Region',
	type: 'select',
	options: ['North', 'South'],
	required: 1,
}

function open(field, props = {}) {
	return mount(MetadataFieldDialog, {
		props: { field, typeName: 'Selection', ...props },
	})
}
const dialog = (wrapper) => wrapper.findComponent({ name: 'CnDialog' })
function input(wrapper, label) {
	return wrapper
		.findAllComponents({ name: 'NcTextField' })
		.find((field) => field.props('label') === label)
}

describe('splitOptions', () => {
	it('REQ-ADM-037: trims each option and drops blanks', () => {
		expect(splitOptions(' North ,South,, ,East ')).toEqual([
			'North',
			'South',
			'East',
		])
		expect(splitOptions('')).toEqual([])
		expect(splitOptions(null)).toEqual([])
	})
})

describe('MetadataFieldDialog', () => {
	it('REQ-MDFL-002: shows the key and the type as they were created', () => {
		const wrapper = open(textField, { typeName: 'Text' })

		expect(dialog(wrapper).props('name')).toBe('Edit detail field')
		expect(wrapper.find('code').text()).toBe('team')
		expect(wrapper.find('dl').text()).toContain('Text')
		expect(input(wrapper, 'Label').props('modelValue')).toBe('Team')
	})

	it('REQ-ADM-037: offers options only for a select or multi-select type', () => {
		expect(
			input(open(textField), 'Options, separated by commas'),
		).toBeUndefined()
		expect(
			input(open(selectField), 'Options, separated by commas').props(
				'modelValue',
			),
		).toBe('North, South')
		expect(
			input(
				open({ ...selectField, type: 'multi-select' }),
				'Options, separated by commas',
			),
		).toBeDefined()
	})

	it('REQ-ADM-037: holds Save while the label is blank or the tab is saving', async () => {
		const wrapper = open(textField)
		expect(dialog(wrapper).props('primaryDisabled')).toBe(false)

		await input(wrapper, 'Label').vm.$emit('update:modelValue', '   ')
		expect(dialog(wrapper).props('primaryDisabled')).toBe(true)

		const saving = open(textField, { saving: true, error: 'Nope' })
		expect(dialog(saving).props('primaryDisabled')).toBe(true)
		expect(dialog(saving).props('loading')).toBe(true)
		expect(dialog(saving).props('error')).toBe('Nope')
	})

	it('REQ-ADM-037: Save sends the trimmed label and Required as 0 or 1, without options for a text field', async () => {
		const wrapper = open(textField)

		await input(wrapper, 'Label').vm.$emit('update:modelValue', '  Team name ')
		await wrapper
			.findComponent({ name: 'NcCheckboxRadioSwitch' })
			.vm.$emit('update:modelValue', true)
		await dialog(wrapper).vm.$emit('primary')

		expect(wrapper.emitted('save')).toEqual([
			[{ label: 'Team name', required: 1 }],
		])
	})

	it('REQ-ADM-037: Save sends Required as 0 for a field that is not required and for one switched off', async () => {
		const wrapper = open(textField)
		const required = () =>
			wrapper.findComponent({ name: 'NcCheckboxRadioSwitch' })

		await dialog(wrapper).vm.$emit('primary')
		expect(wrapper.emitted('save')[0]).toEqual([{ label: 'Team', required: 0 }])

		const mandatory = open(selectField)
		await mandatory
			.findComponent({ name: 'NcCheckboxRadioSwitch' })
			.vm.$emit('update:modelValue', false)
		await dialog(mandatory).vm.$emit('primary')
		expect(mandatory.emitted('save')[0][0].required).toBe(0)
		expect(required().props('modelValue')).toBe(false)
	})

	it('REQ-ADM-037: Save sends the options of a select as a list', async () => {
		const wrapper = open(selectField)

		await input(wrapper, 'Options, separated by commas').vm.$emit(
			'update:modelValue',
			'North, East ,',
		)
		await dialog(wrapper).vm.$emit('primary')

		expect(wrapper.emitted('save')).toEqual([
			[{ label: 'Region', required: 1, options: ['North', 'East'] }],
		])
		expect(selectField.options).toEqual(['North', 'South'])
	})

	it('REQ-ADM-037: closing, from the close button or the shell, sends no save', async () => {
		const wrapper = open(textField)

		await dialog(wrapper).vm.$emit('close')
		await dialog(wrapper).vm.$emit('closing')

		expect(wrapper.emitted('close')).toHaveLength(2)
		expect(wrapper.emitted('save')).toBeUndefined()
	})
})
