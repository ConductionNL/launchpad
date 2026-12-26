/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest unit tests for `AdminCardSave.vue`, the Save row of an admin card.
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import AdminCardSave from '../AdminCardSave.vue'

vi.mock('@nextcloud/l10n', () => ({ t: (_app, text) => text }))
vi.mock('@conduction/nextcloud-vue', () => ({
	NcButton: {
		name: 'NcButton',
		props: ['disabled'],
		emits: ['click'],
		template:
			'<button :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
	},
}))

describe('AdminCardSave', () => {
	it('emits save on click and carries its test id', async () => {
		const wrapper = mount(AdminCardSave, { props: { testid: 'x-save' } })
		const button = wrapper.find('[data-testid="x-save"]')
		expect(button.text()).toBe('Save')
		await button.trigger('click')
		expect(wrapper.emitted('save')).toHaveLength(1)
	})

	it('is disabled while the card loads or saves', () => {
		const wrapper = mount(AdminCardSave, { props: { disabled: true } })
		expect(wrapper.find('button').attributes('disabled')).toBeDefined()
	})
})
