/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The export option fields draw a column of form fields from data: each kind
 * (switch, select, secret, textarea, text and number) shows its value, and a
 * change is emitted as update(key, value) so the parent owns the values. A
 * stored secret reads as saved and is kept when left as it is
 * (REQ-SCH-010).
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { h } from 'vue'
import ExportOptionFields from '../ExportOptionFields.vue'

vi.mock('@nextcloud/l10n', () => ({ t: (_app, text) => text }))

function stub(name, props) {
	return {
		name,
		props,
		emits: ['update:modelValue'],
		render() {
			return h('div', { class: name }, this.$slots.default?.())
		},
	}
}
vi.mock('@conduction/nextcloud-vue', () => ({
	NcCheckboxRadioSwitch: stub('NcCheckboxRadioSwitch', ['modelValue', 'type']),
	NcPasswordField: stub('NcPasswordField', ['modelValue', 'label', 'helperText']),
	NcSelect: stub('NcSelect', ['modelValue', 'inputLabel', 'options']),
	NcTextArea: stub('NcTextArea', ['modelValue', 'label', 'helperText']),
	NcTextField: stub('NcTextField', ['modelValue', 'label', 'type', 'helperText']),
}))

const fields = [
	{ key: 'header', label: 'Header row', kind: 'switch' },
	{
		key: 'format',
		label: 'Format',
		kind: 'select',
		options: [
			{ id: 'csv', label: 'CSV' },
			{ id: 'xlsx', label: 'Excel' },
		],
	},
	{ key: 'token', label: 'Token', kind: 'secret', help: 'A bearer token' },
	{ key: 'note', label: 'Note', kind: 'textarea', help: 'Shown to recipients' },
	{ key: 'name', label: 'Name', kind: 'text' },
	{ key: 'rows', label: 'Rows', kind: 'text', type: 'number' },
]

function open(values = {}) {
	return mount(ExportOptionFields, { props: { fields, values } })
}
function one(wrapper, name, label) {
	return wrapper
		.findAllComponents({ name })
		.find((component) => component.props('label') === label)
}

describe('ExportOptionFields', () => {
	it('REQ-SCH-010: draws one control per field, by kind, in order', () => {
		const wrapper = open()

		expect(
			wrapper.findAll('[class^="Nc"]').map((el) => el.classes()[0]),
		).toEqual([
			'NcCheckboxRadioSwitch',
			'NcSelect',
			'NcPasswordField',
			'NcTextArea',
			'NcTextField',
			'NcTextField',
		])
	})

	it('REQ-SCH-010: shows each stored value, and nothing for a missing one', () => {
		const wrapper = open({
			header: true,
			format: 'xlsx',
			note: 'Hello',
			name: null,
			rows: 25,
		})

		expect(
			wrapper
				.findComponent({ name: 'NcCheckboxRadioSwitch' })
				.props('modelValue'),
		).toBe(true)
		expect(
			wrapper.findComponent({ name: 'NcSelect' }).props('modelValue'),
		).toEqual({
			id: 'xlsx',
			label: 'Excel',
		})
		expect(one(wrapper, 'NcTextArea', 'Note').props('modelValue')).toBe('Hello')
		expect(one(wrapper, 'NcTextField', 'Name').props('modelValue')).toBe('')
		expect(one(wrapper, 'NcTextField', 'Rows').props('modelValue')).toBe('25')
		expect(one(wrapper, 'NcPasswordField', 'Token').props('modelValue')).toBe('')
	})

	it('REQ-SCH-010: a switch is on only for true, and a select with no match shows nothing', () => {
		const wrapper = open({ header: 'yes', format: 'pdf' })

		expect(
			wrapper
				.findComponent({ name: 'NcCheckboxRadioSwitch' })
				.props('modelValue'),
		).toBe(false)
		expect(
			wrapper.findComponent({ name: 'NcSelect' }).props('modelValue'),
		).toBeNull()
	})

	it('REQ-SCH-010: a saved secret reads as saved, any other helper is the field help', () => {
		const saved = open({ token: '********' })
		const fresh = open({ token: 'abc' })

		expect(one(saved, 'NcPasswordField', 'Token').props('helperText')).toBe(
			'Saved. Leave it as it is to keep it, or type a new one.',
		)
		expect(one(fresh, 'NcPasswordField', 'Token').props('helperText')).toBe(
			'A bearer token',
		)
		expect(one(fresh, 'NcTextArea', 'Note').props('helperText')).toBe(
			'Shown to recipients',
		)
	})

	it('REQ-SCH-010: emits update(key, value) for every kind of change', async () => {
		const wrapper = open()

		await wrapper
			.findComponent({ name: 'NcCheckboxRadioSwitch' })
			.vm.$emit('update:modelValue', true)
		await wrapper
			.findComponent({ name: 'NcSelect' })
			.vm.$emit('update:modelValue', { id: 'csv', label: 'CSV' })
		await one(wrapper, 'NcPasswordField', 'Token').vm.$emit(
			'update:modelValue',
			'new',
		)
		await one(wrapper, 'NcTextArea', 'Note').vm.$emit('update:modelValue', 'Hi')
		await one(wrapper, 'NcTextField', 'Name').vm.$emit(
			'update:modelValue',
			'Report',
		)

		expect(wrapper.emitted('update')).toEqual([
			['header', true],
			['format', 'csv'],
			['token', 'new'],
			['note', 'Hi'],
			['name', 'Report'],
		])
	})

	it('REQ-SCH-010: a number field gives a number, or null when it is not one', async () => {
		const wrapper = open()
		const rows = one(wrapper, 'NcTextField', 'Rows')

		await rows.vm.$emit('update:modelValue', '40')
		await rows.vm.$emit('update:modelValue', '')
		await rows.vm.$emit('update:modelValue', 'many')

		expect(wrapper.emitted('update')).toEqual([
			['rows', 40],
			['rows', null],
			['rows', null],
		])
	})
})
