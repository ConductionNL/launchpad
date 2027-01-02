/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The profile field dialog edits a copy of the row until Save (REQ-ADM-037):
 * Save is held until the field has a label, a valid key and, from LDAP, an
 * attribute (REQ-PEX-001); Save sends the draft, and closing sends nothing.
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { h } from 'vue'
import ProfileFieldDialog, { isCompleteField } from '../ProfileFieldDialog.vue'

vi.mock('@nextcloud/l10n', () => ({ t: (_app, text) => text }))
vi.mock('../../components/admin/ProfileFieldForm.vue', () => ({
	default: {
		name: 'ProfileFieldForm',
		props: ['modelValue'],
		emits: ['update:modelValue'],
		render: () => h('div', { class: 'profile-field-form' }),
	},
}))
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
}))

const complete = { label: 'Department', key: 'department', source: 'manual' }

function open(props = {}) {
	return mount(ProfileFieldDialog, { props: { field: complete, ...props } })
}
const dialog = (wrapper) => wrapper.findComponent({ name: 'CnDialog' })

describe('isCompleteField', () => {
	it.each([
		[complete, true],
		[{ ...complete, label: '   ' }, false],
		[{ ...complete, label: undefined }, false],
		[{ ...complete, key: 'Department' }, false],
		[{ ...complete, key: '1department' }, false],
		[{ ...complete, key: 'a'.repeat(33) }, false],
		[{ ...complete, key: 'a'.repeat(32) }, true],
		[{ ...complete, source: 'ldap' }, false],
		[{ ...complete, source: 'ldap', ldapAttribute: ' ' }, false],
		[{ ...complete, source: 'ldap', ldapAttribute: 'department' }, true],
		[null, false],
	])('REQ-PEX-001: %j is complete: %s', (field, expected) => {
		expect(isCompleteField(field)).toBe(expected)
	})
})

describe('ProfileFieldDialog', () => {
	it('REQ-ADM-037: opens as Edit profile field with a Save button and the form', () => {
		const wrapper = open()

		expect(dialog(wrapper).props('name')).toBe('Edit profile field')
		expect(dialog(wrapper).props('kicker')).toBe('Profile fields')
		expect(dialog(wrapper).props('primaryLabel')).toBe('Save')
		expect(wrapper.find('.profile-field-form').exists()).toBe(true)
		expect(dialog(wrapper).props('primaryDisabled')).toBe(false)
	})

	it('REQ-PEX-001: holds Save while the field is incomplete', () => {
		const wrapper = open({ field: { label: '', key: 'department' } })

		expect(dialog(wrapper).props('primaryDisabled')).toBe(true)
	})

	it('REQ-ADM-037: holds Save and shows the spinner while saving', () => {
		const wrapper = open({ saving: true, error: 'Nope' })

		expect(dialog(wrapper).props('primaryDisabled')).toBe(true)
		expect(dialog(wrapper).props('loading')).toBe(true)
		expect(dialog(wrapper).props('error')).toBe('Nope')
	})

	it('REQ-ADM-037: Save sends the edited copy and leaves the row as it was', async () => {
		const wrapper = open()

		await wrapper
			.findComponent({ name: 'ProfileFieldForm' })
			.vm.$emit('update:modelValue', { ...complete, label: 'Team' })
		await dialog(wrapper).vm.$emit('primary')

		expect(wrapper.emitted('save')).toEqual([[{ ...complete, label: 'Team' }]])
		expect(complete.label).toBe('Department')
	})

	it('REQ-ADM-037: closing, from the close button or the shell, sends no save', async () => {
		const wrapper = open()

		await dialog(wrapper).vm.$emit('close')
		await dialog(wrapper).vm.$emit('closing')

		expect(wrapper.emitted('close')).toHaveLength(2)
		expect(wrapper.emitted('save')).toBeUndefined()
	})
})
