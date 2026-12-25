/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * AssignedCasesWidgetForm: register and schema are picked, not typed (#3789).
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', () => ({ t: (_app, text) => text }))
vi.mock('@nextcloud/vue', () => ({
	NcTextField: {
		name: 'NcTextField',
		props: ['modelValue', 'label'],
		emits: ['update:modelValue'],
		template: '<input :value="modelValue">',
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

import AssignedCasesWidgetForm from '../AssignedCasesWidgetForm.vue'

describe('AssignedCasesWidgetForm', () => {
	it('starts on dossiq cases in the register and schema picker', () => {
		const source = mount(AssignedCasesWidgetForm).findComponent({
			name: 'CnRegisterSchemaSelect',
		})

		expect(source.props('register')).toBe('dossiq')
		expect(source.props('schema')).toBe('case')
	})

	it('emits the picked register and schema and keeps the keys it does not edit', async () => {
		const wrapper = mount(AssignedCasesWidgetForm, {
			props: {
				editingWidget: {
					content: {
						register: 'dossiq',
						schema: 'case',
						limit: 6,
						showCounts: true,
					},
				},
			},
		})
		const source = wrapper.findComponent({ name: 'CnRegisterSchemaSelect' })

		await source.vm.$emit('update:register', 'zaken')
		await source.vm.$emit('update:schema', '')
		expect(wrapper.vm.validate()).toEqual(['Name the register and the schema'])

		await source.vm.$emit('update:schema', 'zaak')
		expect(wrapper.emitted('update:content').at(-1)[0]).toEqual({
			register: 'zaken',
			schema: 'zaak',
			limit: 6,
			showCounts: true,
		})
		expect(wrapper.vm.validate()).toEqual([])
	})
})
