/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest unit tests for `RolePermissionEditorModal.vue`: the title, the
 * field updates it emits without mutating the row, the locked group id when
 * editing, and when Save is enabled.
 */

import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

vi.mock('../../services/api.js', () => ({
	api: {
		getVisibilityGroups: vi.fn(async () => ({
			data: {
				groups: [
					{ id: 'editors', displayName: 'Editors' },
					{ id: 'writers', displayName: 'Writers' },
				],
			},
		})),
	},
}))
vi.mock('../../utils/widgetCatalogueNames.js', () => ({
	loadWidgetCatalogueNames: vi.fn(async () => [
		{ id: 'a', name: 'Agenda' },
		{ id: 'c', name: 'Calendar' },
	]),
}))

const { default: RolePermissionEditorModal } =
	await import('../RolePermissionEditorModal.vue')

const TextFieldStub = {
	props: ['modelValue', 'label', 'disabled'],
	emits: ['update:modelValue'],
	template:
		'<input class="field" :data-label="label" :disabled="disabled" :value="modelValue" />',
}

const ButtonStub = {
	props: ['disabled'],
	emits: ['click'],
	template:
		'<button class="btn" :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
}

const SelectStub = {
	name: 'NcSelect',
	props: [
		'modelValue',
		'inputLabel',
		'options',
		'loading',
		'multiple',
		'disabled',
	],
	emits: ['update:modelValue'],
	template: '<div class="select" :data-label="inputLabel" />',
}

const stubs = {
	NcSelect: SelectStub,
	CnDialog: {
		name: 'CnDialog',
		props: ['name', 'size'],
		emits: ['closing', 'update:open'],
		template:
			'<div class="cn-dialog-stub"><slot /><div class="footer"><slot name="actions" /></div></div>',
	},
	NcTextField: TextFieldStub,
	NcButton: ButtonStub,
}

function mountModal(props = {}) {
	return mount(RolePermissionEditorModal, {
		propsData: {
			row: { name: 'Editors', groupId: 'editors', description: '' },
			...props,
		},
		stubs,
	})
}

function field(wrapper, label) {
	return wrapper
		.findAllComponents(TextFieldStub)
		.find((f) => f.props('label') === label)
}
function select(wrapper, label) {
	return wrapper
		.findAllComponents(SelectStub)
		.find((f) => f.props('inputLabel') === label)
}
function button(wrapper, label) {
	return wrapper.findAll('button.btn').find((b) => b.text() === label)
}

describe('RolePermissionEditorModal', () => {
	it('titles a new row "Add" and an existing one "Edit", in the dialog shell (REVIEW-LAUNCHPAD 37)', () => {
		const shell = (wrapper) => wrapper.findComponent({ name: 'CnDialog' })
		expect(shell(mountModal()).props('name')).toBe('Add role permission')
		expect(
			shell(mountModal({ row: { id: 3, name: 'a', groupId: 'g' } })).props(
				'name',
			),
		).toBe('Edit role permission')
		expect(mountModal().find('h3').exists()).toBe(false)
	})

	it('puts Cancel then Save in the footer, Cancel marked as the cancel button', () => {
		const wrapper = mountModal()
		const footer = wrapper.find('.footer').findAll('button.btn')
		expect(footer.map((b) => b.text())).toEqual(['Cancel', 'Save'])
		expect(footer[0].attributes()).toHaveProperty('data-cn-dialog-cancel')
	})

	it('closes when the shell closes or reports itself closed', () => {
		const wrapper = mountModal()
		const shell = wrapper.findComponent({ name: 'CnDialog' })
		shell.vm.$emit('closing')
		shell.vm.$emit('update:open', true)
		shell.vm.$emit('update:open', false)
		expect(wrapper.emitted('close')).toHaveLength(2)
	})

	it('emits a copy of the row with the edited field, leaving the prop untouched', () => {
		const row = { name: 'Editors', groupId: 'editors', description: '' }
		const wrapper = mountModal({ row })

		field(wrapper, 'Name').vm.$emit('update:modelValue', 'Writers')
		select(wrapper, 'Group').vm.$emit('update:modelValue', {
			id: 'writers',
			label: 'Writers',
		})
		field(wrapper, 'Description (optional)').vm.$emit(
			'update:modelValue',
			'Can write',
		)

		expect(wrapper.emitted('update:row')).toEqual([
			[{ name: 'Writers', groupId: 'editors', description: '' }],
			[{ name: 'Editors', groupId: 'writers', description: '' }],
			[{ name: 'Editors', groupId: 'editors', description: 'Can write' }],
		])
		expect(row).toEqual({ name: 'Editors', groupId: 'editors', description: '' })
	})

	it('offers the widgets by name and forwards the choice as comma-separated ids (#3467)', async () => {
		const wrapper = mountModal({
			allowedWidgetsCsv: 'a, gone',
			deniedWidgetsCsv: 'c',
		})
		await flushPromises()

		expect(select(wrapper, 'Allowed widgets').props('options')).toEqual([
			{ id: 'a', label: 'Agenda' },
			{ id: 'c', label: 'Calendar' },
			{ id: 'gone', label: 'gone' },
		])
		expect(
			select(wrapper, 'Allowed widgets')
				.props('modelValue')
				.map((o) => o.id),
		).toEqual(['a', 'gone'])
		expect(
			select(wrapper, 'Denied widgets')
				.props('modelValue')
				.map((o) => o.id),
		).toEqual(['c'])

		select(wrapper, 'Allowed widgets').vm.$emit('update:modelValue', [
			{ id: 'a' },
			{ id: 'c' },
		])
		select(wrapper, 'Denied widgets').vm.$emit('update:modelValue', [])

		expect(wrapper.emitted('update:allowedWidgetsCsv')).toEqual([['a,c']])
		expect(wrapper.emitted('update:deniedWidgetsCsv')).toEqual([['']])
		expect(wrapper.emitted('update:row')).toBeUndefined()
	})

	it('offers the groups that exist, by name', async () => {
		const wrapper = mountModal()
		await flushPromises()
		expect(select(wrapper, 'Group').props('options')).toEqual([
			{ id: 'editors', label: 'Editors' },
			{ id: 'writers', label: 'Writers' },
		])
		expect(select(wrapper, 'Group').props('modelValue')).toEqual({
			id: 'editors',
			label: 'Editors',
		})
	})

	it('locks the group only when editing an existing row', () => {
		expect(select(mountModal(), 'Group').props('disabled')).toBe(false)
		expect(
			select(
				mountModal({ row: { id: 1, name: 'a', groupId: 'g' } }),
				'Group',
			).props('disabled'),
		).toBe(true)
	})

	it.each([
		['a complete row', { name: 'n', groupId: 'g' }, false, false],
		['a missing name', { name: '', groupId: 'g' }, false, true],
		['a missing group', { name: 'n', groupId: '' }, false, true],
		['a save in progress', { name: 'n', groupId: 'g' }, true, true],
	])('Save with %s is disabled: %s', (_case, row, saving, disabled) => {
		const save = button(mountModal({ row, saving }), 'Save')
		expect(save.attributes('disabled') !== undefined).toBe(disabled)
	})

	it('emits save and close from its buttons', async () => {
		const wrapper = mountModal()
		await button(wrapper, 'Save').trigger('click')
		await button(wrapper, 'Cancel').trigger('click')
		expect(wrapper.emitted('save')).toHaveLength(1)
		expect(wrapper.emitted('close')).toHaveLength(1)
	})
})
