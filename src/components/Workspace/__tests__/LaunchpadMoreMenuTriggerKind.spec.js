/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The More menu's button can read "Customize widgets" with a pencil
 * (`triggerKind: 'customize'`); the default stays "More" with dots.
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', () => ({
	t: (_app, text) => text,
	n: (_app, one, many, count) => (count === 1 ? one : many),
}))
vi.mock('@nextcloud/vue', () => ({
	NcPopover: {
		name: 'NcPopover',
		props: ['shown', 'setReturnFocus', 'noCloseOnClickOutside'],
		emits: ['update:shown', 'afterShow'],
		template:
			'<div><slot name="trigger" :attrs="{}" /><div v-if="shown" class="popup"><slot /></div></div>',
	},
	NcButton: {
		name: 'NcButton',
		template:
			'<button type="button" v-bind="$attrs"><slot name="icon" /><slot /></button>',
	},
}))
vi.mock('@nextcloud/router', () => ({
	generateFilePath: (app, dir, file) => `/apps/${app}/${dir}/${file}`,
}))

import LaunchpadMoreMenu from '../LaunchpadMoreMenu.vue'

describe('LaunchpadMoreMenu trigger kind', () => {
	it('reads More with dots by default', () => {
		const wrapper = mount(LaunchpadMoreMenu, {
			props: { actions: [{ id: 'edit', label: 'Edit' }] },
		})
		const trigger = wrapper.get('[data-testid="launchpad-more-menu-trigger"]')
		expect(trigger.text()).toBe('More')
		expect(trigger.attributes('data-trigger-kind')).toBe('more')
		expect(trigger.classes()).not.toContain('lp-more-menu__trigger--customize')
		expect(wrapper.findComponent({ name: 'PencilIcon' }).exists()).toBe(false)
	})

	it('reads Customize widgets with a pencil when asked, and opens the same menu', async () => {
		const wrapper = mount(LaunchpadMoreMenu, {
			props: {
				triggerKind: 'customize',
				actions: [{ id: 'edit', label: 'Edit' }],
			},
		})
		const trigger = wrapper.get('[data-testid="launchpad-more-menu-trigger"]')
		expect(trigger.text()).toBe('Customize widgets')
		expect(trigger.attributes('data-trigger-kind')).toBe('customize')
		expect(trigger.classes()).toContain('lp-more-menu__trigger--customize')
		expect(wrapper.findComponent({ name: 'PencilIcon' }).exists()).toBe(true)
		wrapper.vm.open = true
		await wrapper.vm.$nextTick()
		expect(
			wrapper
				.get('[data-testid="launchpad-more-menu-panel"]')
				.attributes('aria-label'),
		).toBe('Customize widgets')
	})

	it('treats an unknown kind as More', () => {
		const wrapper = mount(LaunchpadMoreMenu, { props: { triggerKind: 'other' } })
		expect(
			wrapper.get('[data-testid="launchpad-more-menu-trigger"]').text(),
		).toBe('More')
	})
})
