/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * MetadataFieldsSettings (REQ-MDUI-001, REQ-ADM-037, board
 * LpAdminDetailFields): an administrator adds a select field with options,
 * a select field without options shows the service's message
 * (MetadataAdminController::badRequest shape), the key follows the label
 * until it is typed, Edit opens the dialog shell and stores only what may
 * change, and Remove asks first.
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import MetadataFieldsSettings from '../MetadataFieldsSettings.vue'
import { api } from '../../../services/api.js'

vi.mock('@nextcloud/l10n', () => ({
	t: (_app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (_, key) => vars[key] ?? `{${key}}`),
}))
vi.mock('../../../services/api.js', () => ({
	api: {
		getMetadataFields: vi.fn(),
		createMetadataField: vi.fn(),
		updateMetadataField: vi.fn(),
		deleteMetadataField: vi.fn(),
	},
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnSettingsSection: {
		name: 'CnSettingsSection',
		props: ['name'],
		template: '<section :data-name="name"><slot /></section>',
	},
	CnDialog: {
		name: 'CnDialog',
		props: ['name', 'kicker', 'primaryLabel', 'primaryDisabled', 'error'],
		emits: ['primary', 'close', 'closing'],
		template:
			'<div class="dialog-stub"><slot /><button class="dialog-save" :disabled="primaryDisabled" @click="$emit(\'primary\')">{{ primaryLabel }}</button><button class="dialog-cancel" @click="$emit(\'close\')" /></div>',
	},
	CnConfirmDialog: {
		name: 'CnConfirmDialog',
		props: ['dialogTitle', 'message', 'confirmLabel'],
		emits: ['confirm', 'close'],
		template:
			'<div class="confirm-stub"><p>{{ message }}</p><button class="confirm-yes" @click="$emit(\'confirm\')" /><button class="confirm-no" @click="$emit(\'close\')" /></div>',
	},
	NcCheckboxRadioSwitch: {
		name: 'NcCheckboxRadioSwitch',
		props: ['modelValue'],
		emits: ['update:modelValue'],
		template:
			'<label><input type="checkbox" :checked="modelValue" @change="$emit(\'update:modelValue\', $event.target.checked)"><slot /></label>',
	},
	NcButton: {
		name: 'NcButton',
		emits: ['click'],
		template: '<button @click="$emit(\'click\')"><slot /></button>',
	},
	NcTextField: {
		name: 'NcTextField',
		props: ['modelValue', 'label'],
		emits: ['update:modelValue'],
		template:
			'<input :aria-label="label" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)">',
	},
	NcSelect: {
		name: 'NcSelect',
		props: ['modelValue', 'options', 'inputLabel'],
		emits: ['update:modelValue'],
		template:
			'<select @change="$emit(\'update:modelValue\', options[$event.target.selectedIndex])"><option v-for="o in options" :key="o.id">{{ o.name }}</option></select>',
	},
}))

beforeEach(() => vi.clearAllMocks())

async function fillSelectField(wrapper, options) {
	await wrapper.find('input[aria-label="Label"]').setValue('Department')
	await wrapper.find('input[aria-label="Key"]').setValue('department')
	const select = wrapper.find('select')
	select.element.selectedIndex = 3
	await select.trigger('change')
	await wrapper
		.find('input[aria-label="Options, separated by commas"]')
		.setValue(options)
	await wrapper.find('[data-testid="metadata-field-add"]').trigger('click')
	await flushPromises()
}

describe('MetadataFieldsSettings', () => {
	it('REQ-MDUI-001: adds a Department select with two options', async () => {
		api.getMetadataFields.mockResolvedValueOnce({
			data: { fields: [], count: 0 },
		})
		api.getMetadataFields.mockResolvedValue({
			data: {
				fields: [
					{
						id: 1,
						key: 'department',
						label: 'Department',
						type: 'select',
						options: ['HR', 'Finance'],
					},
				],
				count: 1,
			},
		})
		api.createMetadataField.mockResolvedValue({ data: {} })
		const wrapper = mount(MetadataFieldsSettings)
		await flushPromises()
		await fillSelectField(wrapper, 'HR, Finance')
		expect(api.createMetadataField).toHaveBeenCalledWith({
			key: 'department',
			label: 'Department',
			type: 'select',
			required: 0,
			options: ['HR', 'Finance'],
		})
		expect(wrapper.findAll('[data-testid="metadata-field-row"]')).toHaveLength(1)
	})

	it('REQ-MDUI-001: a select without options shows the service message', async () => {
		api.getMetadataFields.mockResolvedValue({ data: { fields: [], count: 0 } })
		api.createMetadataField.mockRejectedValue(
			Object.assign(new Error('x'), {
				response: {
					status: 400,
					data: {
						error: 'invalid_metadata_field',
						message: 'Select fields require at least one option',
					},
				},
			}),
		)
		const wrapper = mount(MetadataFieldsSettings)
		await flushPromises()
		await fillSelectField(wrapper, '')
		expect(wrapper.find('[data-testid="metadata-field-error"]').text()).toBe(
			'Select fields require at least one option',
		)
	})

	it('fills the key from the label until the key is typed, and sends Required', async () => {
		api.getMetadataFields.mockResolvedValue({ data: { fields: [] } })
		api.createMetadataField.mockResolvedValue({ data: {} })
		const wrapper = mount(MetadataFieldsSettings)
		await flushPromises()

		await wrapper.find('input[aria-label="Label"]').setValue('Laatste controle')
		expect(wrapper.find('input[aria-label="Key"]').element.value).toBe(
			'laatste_controle',
		)
		await wrapper.find('input[aria-label="Key"]').setValue('checked_on')
		await wrapper.find('input[aria-label="Label"]').setValue('Last check')
		expect(wrapper.find('input[aria-label="Key"]').element.value).toBe(
			'checked_on',
		)
		await wrapper
			.find('[data-testid="metadata-field-required"] input')
			.setValue(true)
		await wrapper.find('[data-testid="metadata-field-add"]').trigger('click')
		await flushPromises()

		expect(api.createMetadataField).toHaveBeenCalledWith({
			key: 'checked_on',
			label: 'Last check',
			type: 'text',
			required: 1,
		})
		expect(wrapper.find('input[aria-label="Label"]').element.value).toBe('')
	})

	it('Edit opens the row in the dialog shell and stores label, options and Required only', async () => {
		const field = {
			id: 7,
			key: 'department',
			label: 'Department',
			type: 'select',
			options: ['HR'],
			required: 0,
		}
		api.getMetadataFields.mockResolvedValue({ data: { fields: [field] } })
		api.updateMetadataField.mockResolvedValue({ data: {} })
		const wrapper = mount(MetadataFieldsSettings)
		await flushPromises()
		expect(wrapper.find('[data-testid="metadata-field-row"]').text()).toContain(
			'No',
		)

		await wrapper.find('[data-testid="metadata-field-edit"]').trigger('click')
		const dialog = wrapper.findComponent({ name: 'CnDialog' })
		expect(dialog.props('name')).toBe('Edit detail field')
		expect(dialog.props('kicker')).toBe('Detail fields')
		expect(dialog.text()).toContain('department')
		await dialog.find('input[aria-label="Label"]').setValue('Team')
		await dialog
			.find('input[aria-label="Options, separated by commas"]')
			.setValue('HR, Finance, ')
		await dialog.find('input[type="checkbox"]').setValue(true)
		await dialog.find('.dialog-save').trigger('click')
		await flushPromises()

		expect(api.updateMetadataField).toHaveBeenCalledWith(7, {
			label: 'Team',
			required: 1,
			options: ['HR', 'Finance'],
		})
		expect(wrapper.findComponent({ name: 'CnDialog' }).exists()).toBe(false)
	})

	it('keeps the dialog open with the message when the update is refused; Cancel stores nothing', async () => {
		const field = {
			id: 3,
			key: 'owner',
			label: 'Owner',
			type: 'text',
			options: [],
			required: 1,
		}
		api.getMetadataFields.mockResolvedValue({ data: { fields: [field] } })
		api.updateMetadataField.mockRejectedValue({
			response: { data: { message: 'Label too long' } },
		})
		const wrapper = mount(MetadataFieldsSettings)
		await flushPromises()

		await wrapper.find('[data-testid="metadata-field-edit"]').trigger('click')
		const dialog = wrapper.findComponent({ name: 'CnDialog' })
		expect(
			dialog.find('input[aria-label="Options, separated by commas"]').exists(),
		).toBe(false)
		await dialog.find('.dialog-save').trigger('click')
		await flushPromises()
		expect(api.updateMetadataField).toHaveBeenCalledWith(3, {
			label: 'Owner',
			required: 1,
		})
		expect(wrapper.findComponent({ name: 'CnDialog' }).props('error')).toBe(
			'Label too long',
		)

		api.updateMetadataField.mockClear()
		await wrapper.find('.dialog-cancel').trigger('click')
		expect(wrapper.findComponent({ name: 'CnDialog' }).exists()).toBe(false)
		expect(api.updateMetadataField).not.toHaveBeenCalled()
	})

	it('asks before removing; No keeps the field, Remove deletes it', async () => {
		const field = {
			id: 9,
			key: 'owner',
			label: 'Owner',
			type: 'text',
			options: [],
			required: 0,
		}
		api.getMetadataFields.mockResolvedValue({ data: { fields: [field] } })
		api.deleteMetadataField.mockResolvedValue({})
		const wrapper = mount(MetadataFieldsSettings)
		await flushPromises()

		await wrapper.find('[data-testid="metadata-field-delete"]').trigger('click')
		expect(wrapper.find('.confirm-stub').text()).toContain(
			'Remove the detail field "Owner"?',
		)
		await wrapper.find('.confirm-no').trigger('click')
		expect(api.deleteMetadataField).not.toHaveBeenCalled()

		await wrapper.find('[data-testid="metadata-field-delete"]').trigger('click')
		await wrapper.find('.confirm-yes').trigger('click')
		await flushPromises()
		expect(api.deleteMetadataField).toHaveBeenCalledWith(9)
	})

	it('says so when a field cannot be deleted or the list cannot be loaded', async () => {
		api.getMetadataFields.mockResolvedValueOnce({
			data: { fields: [{ id: 1, key: 'a', label: 'A', type: 'text' }] },
		})
		api.deleteMetadataField.mockRejectedValue(new Error('409'))
		const wrapper = mount(MetadataFieldsSettings)
		await flushPromises()
		await wrapper.find('[data-testid="metadata-field-delete"]').trigger('click')
		await wrapper.find('.confirm-yes').trigger('click')
		await flushPromises()
		expect(wrapper.find('[data-testid="metadata-field-error"]').text()).toBe(
			'The field could not be deleted.',
		)

		api.getMetadataFields.mockRejectedValueOnce(new Error('down'))
		const other = mount(MetadataFieldsSettings)
		await flushPromises()
		expect(other.find('[data-testid="metadata-field-error"]').text()).toBe(
			'The detail fields could not be loaded.',
		)
	})
})
