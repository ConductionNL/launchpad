/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The discard prompt over a form dialog: Discard closes the form, Keep
 * editing and the close button return to it.
 *
 * @spec openspec/changes/archive/2026-11-29-admin-sections-one-pattern/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import DiscardChangesDialog from '../DiscardChangesDialog.vue'

const stubs = {
	CnDialog: {
		name: 'CnDialog',
		props: ['name'],
		emits: ['closing'],
		template: '<div><slot /><slot name="actions" /></div>',
	},
	NcButton: {
		emits: ['click'],
		template: '<button @click="$emit(\'click\')"><slot /></button>',
	},
}

describe('DiscardChangesDialog', () => {
	it('asks "Discard changes?" and answers discard or keep', async () => {
		const wrapper = mount(DiscardChangesDialog, { global: { stubs } })
		expect(wrapper.findComponent({ name: 'CnDialog' }).props('name')).toBe(
			'Discard changes?',
		)
		await wrapper
			.find('[data-testid="discard-changes-discard"]')
			.trigger('click')
		await wrapper.find('[data-testid="discard-changes-keep"]').trigger('click')
		wrapper.findComponent({ name: 'CnDialog' }).vm.$emit('closing')
		expect(wrapper.emitted('discard')).toHaveLength(1)
		expect(wrapper.emitted('keep')).toHaveLength(2)
	})

	it('outlines Discard in the danger colour beside the primary Keep editing (REQ-DG-026)', () => {
		const wrapper = mount(DiscardChangesDialog, { global: { stubs } })
		expect(
			wrapper.find('[data-testid="discard-changes-discard"]').classes(),
		).toContain('cn-dialog__danger-outline')
	})
})
