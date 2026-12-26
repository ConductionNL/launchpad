/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest unit tests for `ProfileFieldsTab.vue` as board LpAdminProfileFields
 * draws it (REQ-PEX-001, REQ-ADM-037): the fields as a table, the add form
 * that stores at once, Edit in the dialog shell, Remove after a question, the
 * single department and start-date markers, the ten-field cap, and load and
 * save failures.
 *
 * @spec openspec/changes/archive/2026-11-29-admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
 */

import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import ProfileFieldsTab, { placeField } from '../ProfileFieldsTab.vue'

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn(), put: vi.fn() } }))
vi.mock('@nextcloud/router', async (importOriginal) => ({
	...(await importOriginal()),
	generateUrl: (path) => path,
}))
vi.mock('@nextcloud/l10n', () => ({
	t: (_app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (_, key) => vars[key] ?? `{${key}}`),
}))

const URL = '/apps/launchpad/api/profile-fields/definitions'

const FieldInput = {
	props: ['modelValue', 'label'],
	emits: ['update:modelValue'],
	template:
		'<input :data-label="label" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)">',
}
const SelectStub = {
	props: ['modelValue', 'options', 'inputLabel'],
	emits: ['update:modelValue'],
	template:
		'<select :data-label="inputLabel" :value="modelValue && modelValue.id" @change="$emit(\'update:modelValue\', options.find((o) => o.id === $event.target.value))"><option v-for="o in options" :key="o.id" :value="o.id">{{ o.label }}</option></select>',
}
const CheckStub = {
	props: ['modelValue'],
	emits: ['update:modelValue'],
	template:
		'<label><input type="checkbox" :checked="modelValue" @change="$emit(\'update:modelValue\', $event.target.checked)"><slot /></label>',
}
const DialogStub = {
	name: 'CnDialog',
	props: ['name', 'kicker', 'primaryLabel', 'primaryDisabled', 'error'],
	emits: ['primary', 'close', 'closing'],
	template:
		'<div class="dialog-stub" :data-name="name"><slot /><button class="dialog-save" :disabled="primaryDisabled" @click="$emit(\'primary\')">{{ primaryLabel }}</button><button class="dialog-cancel" @click="$emit(\'close\')">Cancel</button></div>',
}
const ConfirmStub = {
	name: 'CnConfirmDialog',
	props: ['dialogTitle', 'message', 'confirmLabel'],
	emits: ['confirm', 'close'],
	template:
		'<div class="confirm-stub"><p>{{ message }}</p><button class="confirm-yes" @click="$emit(\'confirm\')">{{ confirmLabel }}</button><button class="confirm-no" @click="$emit(\'close\')">No</button></div>',
}

const stubs = {
	CnSettingsSection: {
		props: ['name', 'description'],
		template: '<section :data-name="name"><slot /></section>',
	},
	CnDialog: DialogStub,
	CnConfirmDialog: ConfirmStub,
	NcButton: {
		props: ['disabled'],
		emits: ['click'],
		template:
			'<button :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
	},
	NcTextField: FieldInput,
	NcSelect: SelectStub,
	NcCheckboxRadioSwitch: CheckStub,
}

function field(overrides = {}) {
	return {
		key: 'office',
		label: 'Office',
		type: 'text',
		source: 'self',
		ldapAttribute: '',
		searchable: true,
		shownInWidget: true,
		visibility: 'everyone',
		department: false,
		startDate: false,
		...overrides,
	}
}

async function mountTab(fields = []) {
	axios.get.mockResolvedValue({ data: { fields } })
	const wrapper = mount(ProfileFieldsTab, { global: { stubs } })
	await flushPromises()
	return wrapper
}

const sent = () => axios.put.mock.calls.at(-1)[1].fields
const addForm = (wrapper) => wrapper.findAll('[data-testid="profile-field-form"]')[0]
const button = (wrapper, testid) => wrapper.find(`[data-testid="${testid}"]`)

beforeEach(() => {
	axios.get.mockReset()
	axios.put.mockReset()
	axios.put.mockImplementation((_url, body) =>
		Promise.resolve({ data: { fields: body.fields } }),
	)
})

describe('ProfileFieldsTab table', () => {
	it('shows each field as a row with what fills it, who sees it and how the widget uses it', async () => {
		const wrapper = await mountTab([
			field({ label: 'Expertise', key: 'expertise', type: 'tags' }),
			field({
				label: 'Cost centre',
				key: 'cost_centre',
				source: 'ldap',
				ldapAttribute: 'departmentNumber',
				visibility: 'groups',
				searchable: false,
				shownInWidget: false,
				department: true,
			}),
		])
		expect(axios.get).toHaveBeenCalledWith(URL)
		const rows = wrapper.findAll('[data-testid="profile-field-row"]')
		expect(rows).toHaveLength(2)
		expect(rows[0].text()).toContain('Expertise')
		expect(rows[0].text()).toContain('Tags')
		expect(rows[0].text()).toContain('Searchable · On the card')
		expect(rows[1].text()).toContain('LDAP attribute departmentNumber')
		expect(rows[1].text()).toContain('Same group')
		expect(rows[1].text()).toContain('Department in read confirmations')
	})

	it('says there are none, and treats a load without a list as none', async () => {
		axios.get.mockResolvedValue({ data: {} })
		const wrapper = mount(ProfileFieldsTab, { global: { stubs } })
		await flushPromises()
		expect(wrapper.find('[data-testid="profile-fields-empty"]').exists()).toBe(
			true,
		)
	})

	it('says so when the definitions cannot be loaded and still offers the add form', async () => {
		axios.get.mockRejectedValue(new Error('down'))
		const wrapper = mount(ProfileFieldsTab, { global: { stubs } })
		await flushPromises()
		expect(wrapper.find('[role="alert"]').text()).toBe(
			'The profile fields could not be loaded.',
		)
		expect(addForm(wrapper).exists()).toBe(true)
	})
})

describe('ProfileFieldsTab add form', () => {
	it('fills the key from the label, keeps Add disabled until complete, then stores the list at once', async () => {
		const wrapper = await mountTab([field()])
		expect(
			button(wrapper, 'profile-field-add').attributes('disabled'),
		).toBeDefined()

		await addForm(wrapper)
			.find('input[data-label="Label"]')
			.setValue('Werkdagen Één')
		expect(addForm(wrapper).find('input[data-label="Key"]').element.value).toBe(
			'werkdagen_een',
		)
		await button(wrapper, 'profile-field-add').trigger('click')
		await flushPromises()

		expect(axios.put).toHaveBeenCalledWith(URL, {
			fields: [
				field(),
				field({ label: 'Werkdagen Één', key: 'werkdagen_een' }),
			],
		})
		expect(
			addForm(wrapper).find('input[data-label="Label"]').element.value,
		).toBe('')
		expect(wrapper.findAll('[data-testid="profile-field-row"]')).toHaveLength(2)
	})

	it('stops filling the key once it is typed, and needs an attribute for an LDAP field', async () => {
		const wrapper = await mountTab()
		const form = addForm(wrapper)
		await form.find('input[data-label="Key"]').setValue('room')
		await form.find('input[data-label="Label"]').setValue('Office room')
		expect(form.find('input[data-label="Key"]').element.value).toBe('room')

		await form.find('select[data-label="Filled by"]').setValue('ldap')
		expect(
			button(wrapper, 'profile-field-add').attributes('disabled'),
		).toBeDefined()
		await addForm(wrapper)
			.find('input[data-label="LDAP attribute"]')
			.setValue('roomNumber')
		await addForm(wrapper)
			.find('select[data-label="Visible to"]')
			.setValue('groups')
		await addForm(wrapper).find('select[data-label="Type"]').setValue('tags')
		await button(wrapper, 'profile-field-add').trigger('click')
		await flushPromises()

		expect(sent()).toEqual([
			field({
				label: 'Office room',
				key: 'room',
				source: 'ldap',
				ldapAttribute: 'roomNumber',
				visibility: 'groups',
				type: 'tags',
			}),
		])
	})

	it('offers the start-date mark only on a date field and drops it when the type changes', async () => {
		const wrapper = await mountTab()
		expect(
			addForm(wrapper)
				.find('[data-testid="profile-field-start-date"]')
				.exists(),
		).toBe(false)
		await addForm(wrapper).find('select[data-label="Type"]').setValue('date')
		await addForm(wrapper)
			.find('[data-testid="profile-field-start-date"] input')
			.setValue(true)
		expect(wrapper.vm.newField.startDate).toBe(true)
		await addForm(wrapper).find('select[data-label="Type"]').setValue('text')
		expect(wrapper.vm.newField.startDate).toBe(false)
	})

	it('hides the add form at ten fields and adds nothing past ten when called directly', async () => {
		const ten = Array.from({ length: 10 }, (_, i) =>
			field({ key: `f${i}`, label: `F${i}` }),
		)
		const wrapper = await mountTab(ten)
		expect(addForm(wrapper)).toBeUndefined()
		expect(wrapper.find('[data-testid="profile-fields-full"]').exists()).toBe(
			true,
		)
		wrapper.vm.newField = field({ key: 'eleven', label: 'Eleven' })
		await wrapper.vm.add()
		expect(axios.put).not.toHaveBeenCalled()
	})

	it("shows the server's error, or a generic one, and keeps the typed field", async () => {
		const wrapper = await mountTab()
		axios.put.mockRejectedValueOnce({
			response: { data: { error: 'Key already used' } },
		})
		await addForm(wrapper).find('input[data-label="Label"]').setValue('Office')
		await button(wrapper, 'profile-field-add').trigger('click')
		await flushPromises()
		expect(wrapper.find('[role="alert"]').text()).toBe('Key already used')
		expect(wrapper.vm.newField.label).toBe('Office')

		axios.put.mockRejectedValueOnce(new Error('x'))
		await button(wrapper, 'profile-field-add').trigger('click')
		await flushPromises()
		expect(wrapper.find('[role="alert"]').text()).toBe(
			'The profile fields could not be saved.',
		)
	})
})

describe('ProfileFieldsTab edit and remove', () => {
	it('opens the row in the dialog shell with its values, and Save stores the changed row', async () => {
		const wrapper = await mountTab([
			field(),
			field({ key: 'room', label: 'Room' }),
		])
		await wrapper
			.findAll('[data-testid="profile-field-edit"]')[1]
			.trigger('click')
		const dialog = wrapper.findComponent(DialogStub)
		expect(dialog.props('name')).toBe('Edit profile field')
		expect(dialog.props('kicker')).toBe('Profile fields')
		expect(dialog.find('input[data-label="Label"]').element.value).toBe('Room')

		await dialog.find('input[data-label="Label"]').setValue('Meeting room')
		expect(dialog.find('input[data-label="Key"]').element.value).toBe('room')
		await dialog.find('.dialog-save').trigger('click')
		await flushPromises()

		expect(sent()).toEqual([
			field(),
			field({ key: 'room', label: 'Meeting room' }),
		])
		expect(wrapper.findComponent(DialogStub).exists()).toBe(false)
	})

	it('Cancel leaves the row as it was and stores nothing', async () => {
		const wrapper = await mountTab([field()])
		await button(wrapper, 'profile-field-edit').trigger('click')
		await wrapper
			.findComponent(DialogStub)
			.find('input[data-label="Label"]')
			.setValue('Changed')
		await wrapper
			.findComponent(DialogStub)
			.find('.dialog-cancel')
			.trigger('click')
		expect(axios.put).not.toHaveBeenCalled()
		expect(wrapper.find('[data-testid="profile-field-row"]').text()).toContain(
			'Office',
		)
	})

	it('keeps the dialog open with the message when the save fails', async () => {
		const wrapper = await mountTab([field()])
		axios.put.mockRejectedValueOnce({ response: { data: { error: 'Refused' } } })
		await button(wrapper, 'profile-field-edit').trigger('click')
		await wrapper.findComponent(DialogStub).find('.dialog-save').trigger('click')
		await flushPromises()
		expect(wrapper.findComponent(DialogStub).props('error')).toBe('Refused')
	})

	it('marking a field as the department or start date unmarks the others', async () => {
		const wrapper = await mountTab([
			field({ key: 'a', label: 'A', department: true }),
			field({ key: 'b', label: 'B', type: 'date', startDate: true }),
			field({ key: 'c', label: 'C', type: 'date' }),
		])
		await wrapper
			.findAll('[data-testid="profile-field-edit"]')[2]
			.trigger('click')
		const dialog = wrapper.findComponent(DialogStub)
		await dialog
			.find('[data-testid="profile-field-department"] input')
			.setValue(true)
		await dialog
			.find('[data-testid="profile-field-start-date"] input')
			.setValue(true)
		await dialog.find('.dialog-save').trigger('click')
		await flushPromises()

		expect(sent().map((f) => [f.key, f.department, f.startDate])).toEqual([
			['a', false, false],
			['b', false, false],
			['c', true, true],
		])
	})

	it('asks before removing, removes the asked-for row, and No keeps it', async () => {
		const wrapper = await mountTab([
			field(),
			field({ key: 'room', label: 'Room' }),
		])
		await wrapper
			.findAll('[data-testid="profile-field-remove"]')[1]
			.trigger('click')
		expect(wrapper.find('.confirm-stub').text()).toContain(
			'Remove the profile field "Room"?',
		)
		await wrapper.find('.confirm-no').trigger('click')
		expect(axios.put).not.toHaveBeenCalled()

		await wrapper
			.findAll('[data-testid="profile-field-remove"]')[1]
			.trigger('click')
		await wrapper.find('.confirm-yes').trigger('click')
		await flushPromises()
		expect(sent()).toEqual([field()])
		expect(wrapper.find('.confirm-stub').exists()).toBe(false)
	})

	it('empties the list when a save answers without fields', async () => {
		const wrapper = await mountTab([field()])
		axios.put.mockResolvedValueOnce({ data: {} })
		await button(wrapper, 'profile-field-remove').trigger('click')
		await wrapper.find('.confirm-yes').trigger('click')
		await flushPromises()
		expect(wrapper.findAll('[data-testid="profile-field-row"]')).toHaveLength(0)
	})
})

describe('placeField', () => {
	it('appends at the end and replaces in place', () => {
		const list = [field({ key: 'a' }), field({ key: 'b' })]
		expect(placeField(list, 2, field({ key: 'c' })).map((f) => f.key)).toEqual([
			'a',
			'b',
			'c',
		])
		expect(placeField(list, 0, field({ key: 'z' })).map((f) => f.key)).toEqual([
			'z',
			'b',
		])
	})
})
