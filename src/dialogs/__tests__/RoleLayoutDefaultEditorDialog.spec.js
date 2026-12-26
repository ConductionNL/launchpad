/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The role layout-default editor dialog mounted: its title for an existing
 * and a new row, what it emits for each edited field, and its Save and
 * Cancel buttons. The other small dialogs are in smallDialogs.spec.js.
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import RoleLayoutDefaultEditorDialog from '../RoleLayoutDefaultEditorDialog.vue'

/**
 * Translate as the identity, filling {placeholders}.
 *
 * @param {string} app The app id.
 * @param {string} text The text.
 * @param {object} vars The placeholders.
 * @return {string} The text.
 */
function tr(app, text, vars = {}) {
	return text.replace(/\{(\w+)\}/g, (m, k) => (k in vars ? String(vars[k]) : m))
}

const stubs = vi.hoisted(() => {
	const dialog = {
		name: 'NcDialog',
		props: { open: { type: Boolean, default: true }, name: String },
		template:
			'<div v-if="open" class="dialog" :data-name="name"><slot /><slot name="actions" /></div>',
	}
	const button = {
		name: 'NcButton',
		props: ['disabled', 'variant'],
		emits: ['click'],
		template:
			'<button :disabled="disabled" :data-variant="variant" @click="$emit(\'click\')"><slot /></button>',
	}
	const textField = {
		name: 'NcTextField',
		props: ['modelValue', 'label'],
		emits: ['update:modelValue', 'keyup'],
		template:
			'<input class="field" :aria-label="label" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" @keyup.enter="$emit(\'keyup\', $event)">',
	}
	const checkbox = {
		name: 'NcCheckboxRadioSwitch',
		props: ['modelValue'],
		emits: ['update:modelValue'],
		template:
			'<input type="checkbox" class="check" :checked="modelValue" @change="$emit(\'update:modelValue\', $event.target.checked)">',
	}
	const select = {
		name: 'NcSelect',
		props: ['modelValue', 'inputLabel', 'options', 'loading'],
		emits: ['update:modelValue'],
		template: '<div class="select" :data-label="inputLabel" />',
	}
	return { dialog, button, textField, checkbox, select }
})

vi.mock('@nextcloud/l10n', () => ({
	t: (app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (m, k) => (k in vars ? String(vars[k]) : m)),
	translate: (app, text) => text,
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnDialog: { ...stubs.dialog, name: 'CnDialog' },
	NcDialog: stubs.dialog,
	NcButton: stubs.button,
	NcTextField: stubs.textField,
	NcCheckboxRadioSwitch: stubs.checkbox,
	NcSelect: stubs.select,
}))
vi.mock('../../services/api.js', () => ({
	api: { getVisibilityGroups: async () => ({ data: { groups: [] } }) },
}))
vi.mock('../../utils/widgetCatalogueNames.js', () => ({
	loadWidgetCatalogueNames: async () => [],
}))

/**
 * Mount a dialog with a global t().
 *
 * @param {object} component The dialog.
 * @param {object} props Its props.
 * @return {object} The wrapper.
 */
function mounted(component, props) {
	return mount(component, { props, global: { mocks: { t: tr } } })
}

/**
 * The button with this text.
 *
 * @param {object} wrapper The wrapper.
 * @param {string} text The button text.
 * @return {object} The DOM wrapper.
 */
function button(wrapper, text) {
	return wrapper.findAll('button').find((b) => b.text() === text)
}

describe('RoleLayoutDefaultEditorDialog', () => {
	const row = {
		id: 7,
		name: 'Managers',
		groupId: 'managers',
		widgetId: 'analytics',
		gridX: 0,
		gridY: 1,
		gridWidth: 4,
		gridHeight: 3,
		sortOrder: 2,
		isCompulsory: false,
		description: '',
	}

	/**
	 * The field with this aria-label.
	 *
	 * @param {object} wrapper The wrapper.
	 * @param {string} label The label.
	 * @return {object} The input.
	 */
	const field = (wrapper, label) => wrapper.get(`input[aria-label="${label}"]`)

	it('titles an existing row Edit and a new one Add', () => {
		expect(
			mounted(RoleLayoutDefaultEditorDialog, { open: true, row })
				.get('.dialog')
				.attributes('data-name'),
		).toBe('Edit starting layout')
		expect(
			mounted(RoleLayoutDefaultEditorDialog, {
				open: true,
				row: { ...row, id: null },
			})
				.get('.dialog')
				.attributes('data-name'),
		).toBe('Add starting layout')
	})

	it('emits the whole row with each edited field, numbers as numbers', async () => {
		const wrapper = mounted(RoleLayoutDefaultEditorDialog, { open: true, row })

		await field(wrapper, 'Name').setValue('Leads')
		const [group, widget] = wrapper.findAllComponents({ name: 'NcSelect' })
		group.vm.$emit('update:modelValue', { id: 'leads', label: 'leads' })
		widget.vm.$emit('update:modelValue', { id: 'calendar', label: 'calendar' })
		await field(wrapper, 'Grid X').setValue('2')
		await field(wrapper, 'Grid Y').setValue('5')
		await field(wrapper, 'Width (columns)').setValue('6')
		await field(wrapper, 'Height (rows)').setValue('2')
		await field(wrapper, 'Sort order').setValue('9')
		await field(wrapper, 'Description (optional)').setValue('For leads')
		await wrapper.get('input.check').setValue(true)

		expect(wrapper.emitted('update:row')).toEqual([
			[{ ...row, name: 'Leads' }],
			[{ ...row, groupId: 'leads' }],
			[{ ...row, widgetId: 'calendar' }],
			[{ ...row, gridX: 2 }],
			[{ ...row, gridY: 5 }],
			[{ ...row, gridWidth: 6 }],
			[{ ...row, gridHeight: 2 }],
			[{ ...row, sortOrder: 9 }],
			[{ ...row, description: 'For leads' }],
			[{ ...row, isCompulsory: true }],
		])
	})

	it('saves or cancels, and disables both while saving', async () => {
		const idle = mounted(RoleLayoutDefaultEditorDialog, { open: true, row })
		await button(idle, 'Save').trigger('click')
		await button(idle, 'Cancel').trigger('click')
		expect(idle.emitted('save')).toHaveLength(1)
		expect(idle.emitted('update:open')).toEqual([[false]])

		const busy = mounted(RoleLayoutDefaultEditorDialog, {
			open: true,
			row,
			saving: true,
		})
		expect(button(busy, 'Saving…').attributes('disabled')).toBeDefined()
		expect(button(busy, 'Cancel').attributes('disabled')).toBeDefined()
	})
})
