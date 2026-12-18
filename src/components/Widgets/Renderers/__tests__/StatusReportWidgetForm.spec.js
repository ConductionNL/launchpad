/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * StatusReportWidgetForm: the body of work a status report is about
 * (REQ-DWMS-004), in the protocol the add-widget modal speaks. Register and
 * schema are picked, the status and due date properties chosen from the
 * schema's fields (#3736).
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const fetchFieldNames = vi.fn()
const fetchDateFields = vi.fn()

vi.mock('@nextcloud/l10n', () => ({ translate: (_app, text) => text }))
vi.mock('@nextcloud/vue', () => ({
	NcTextField: {
		name: 'NcTextField',
		props: ['modelValue', 'label', 'type', 'helperText'],
		emits: ['update:modelValue'],
		template:
			'<input class="field-stub" :data-label="label" :value="modelValue">',
	},
	NcSelect: {
		name: 'NcSelect',
		props: ['modelValue', 'options', 'inputLabel', 'clearable'],
		emits: ['update:modelValue'],
		template: '<select class="select-stub" :data-label="inputLabel" />',
	},
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnRegisterSchemaSelect: {
		name: 'CnRegisterSchemaSelect',
		props: ['register', 'schema'],
		emits: ['update:register', 'update:schema'],
		template: '<div class="source-stub" />',
	},
}))
vi.mock('../../../../utils/periodDateFields.js', () => ({
	fetchFieldNames: (...args) => fetchFieldNames(...args),
	fetchDateFields: (...args) => fetchDateFields(...args),
}))

import StatusReportWidgetForm from '../StatusReportWidgetForm.vue'

describe('StatusReportWidgetForm', () => {
	beforeEach(() => {
		fetchFieldNames.mockReset().mockResolvedValue([])
		fetchDateFields.mockReset().mockResolvedValue([])
	})

	it('opens on the widget being edited, closed values joined with commas', () => {
		const wrapper = mount(StatusReportWidgetForm, {
			props: {
				editingWidget: {
					content: {
						register: 'dossiq',
						schema: 'case',
						closedValues: ['done', 'closed'],
					},
				},
			},
		})

		const source = wrapper.findComponent({ name: 'CnRegisterSchemaSelect' })
		expect(source.props('register')).toBe('dossiq')
		expect(source.props('schema')).toBe('case')
		expect(
			wrapper.find('[data-testid="status-report-form-closedValues"]').element
				.value,
		).toBe('done, closed')
		expect(wrapper.vm.validate()).toEqual([])
	})

	it('refuses to save without a register and a schema', () => {
		const wrapper = mount(StatusReportWidgetForm)

		expect(wrapper.vm.validate()).toEqual([
			'A status report needs the register and the schema of the body of work.',
		])
	})

	it('emits the whole body of work on every change, closed values as a list', async () => {
		const wrapper = mount(StatusReportWidgetForm, {
			props: { editingWidget: { content: { register: 'dossiq' } } },
		})
		const fields = wrapper.findAllComponents({ name: 'NcTextField' })
		const byLabel = (label) =>
			fields.find((field) => field.props('label') === label)

		await wrapper
			.findComponent({ name: 'CnRegisterSchemaSelect' })
			.vm.$emit('update:schema', 'case')
		await byLabel('Values that mean closed').vm.$emit(
			'update:modelValue',
			'done, ,closed',
		)

		expect(wrapper.emitted('update:content').at(-1)[0]).toEqual({
			title: '',
			register: 'dossiq',
			schema: 'case',
			deadline: '',
			statusProperty: '',
			closedValues: ['done', 'closed'],
			dueProperty: '',
		})
		expect(wrapper.vm.validate()).toEqual([])
	})

	it('offers the schema fields for the status property and its date fields for the due date', async () => {
		fetchFieldNames.mockResolvedValue(['deadline', 'status', 'title'])
		fetchDateFields.mockResolvedValue(['deadline'])
		const wrapper = mount(StatusReportWidgetForm, {
			props: {
				editingWidget: { content: { register: 'dossiq', schema: 'case' } },
			},
		})
		await flushPromises()

		expect(fetchFieldNames).toHaveBeenCalledWith('dossiq', 'case')
		const selects = wrapper.findAllComponents({ name: 'NcSelect' })
		const byLabel = (label) =>
			selects.find((select) => select.props('inputLabel') === label)
		expect(byLabel('Status property').props('options')).toEqual([
			'deadline',
			'status',
			'title',
		])
		expect(byLabel('Due date property').props('options')).toEqual(['deadline'])

		await byLabel('Status property').vm.$emit('update:modelValue', 'status')
		await byLabel('Due date property').vm.$emit('update:modelValue', null)
		expect(wrapper.emitted('update:content').at(-1)[0]).toMatchObject({
			statusProperty: 'status',
			dueProperty: '',
		})
	})

	it('keeps a typed property when the schema has no records to read fields from', async () => {
		const wrapper = mount(StatusReportWidgetForm, {
			props: {
				editingWidget: {
					content: { register: 'r', schema: 's', statusProperty: 'state' },
				},
			},
		})
		await flushPromises()

		expect(wrapper.findAllComponents({ name: 'NcSelect' })).toHaveLength(0)
		expect(
			wrapper.find('[data-testid="status-report-form-statusProperty"]').element
				.value,
		).toBe('state')
	})

	it('reads the fields again when another schema is chosen', async () => {
		const wrapper = mount(StatusReportWidgetForm, {
			props: {
				editingWidget: { content: { register: 'dossiq', schema: 'case' } },
			},
		})
		await flushPromises()
		await wrapper
			.findComponent({ name: 'CnRegisterSchemaSelect' })
			.vm.$emit('update:schema', 'task')
		await flushPromises()

		expect(fetchFieldNames).toHaveBeenLastCalledWith('dossiq', 'task')
	})
})
