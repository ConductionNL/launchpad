/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A placement's own content.menuActions sit in the reader menu after the
 * widget's relayed actions and before Refresh (widget-menu-actions).
 *
 * @spec openspec/changes/widget-menu-actions/specs/widgets/spec.md#requirement-a-placement-adds-its-own-actions-to-its-reader-menu
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import WidgetWrapper from '../WidgetWrapper.vue'

vi.mock('@conduction/nextcloud-vue', async (importOriginal) => ({
	...(await importOriginal()),
	CnWidgetWrapper: { name: 'CnWidgetWrapper', template: '<div><slot /></div>' },
	CnWidgetEditCog: {
		name: 'CnWidgetEditCog',
		template: '<div class="edit-cog" />',
	},
	NcActions: {
		name: 'NcActions',
		props: ['forceMenu'],
		template: '<div class="actions"><slot /></div>',
	},
	NcActionButton: {
		name: 'NcActionButton',
		emits: ['click'],
		template: '<button @click="$emit(\'click\')"><slot /></button>',
	},
	CnActionsMenu: {
		name: 'CnActionsMenu',
		props: ['actionsMenuLabel', 'showRefresh', 'iconOnly'],
		emits: ['refresh'],
		template:
			'<div class="actions" :aria-label="actionsMenuLabel"><slot name="primary-items" /><slot name="action-items" /></div>',
	},
}))

const stubs = { WidgetRenderer: true, AcknowledgementPrompt: true, EyeOff: true }
function mountWidget(props) {
	return mount(WidgetWrapper, {
		props: { canHideForMe: true, ...props },
		global: {
			stubs,
			mocks: {
				t: (_a, s, vars) =>
					s.replace(/\{(\w+)\}/g, (match, key) => vars?.[key] ?? match),
			},
		},
	})
}

describe('WidgetWrapper placement menu actions', () => {
	const placement = (menuActions) => ({ id: 5, widgetId: 'text', isCompulsory: 0, content: { menuActions } })

	it('lists the placement actions after the relayed ones and before Refresh and Hide for me', async () => {
		const wrapper = mountWidget({ placement: placement([{ label: 'Uren boeken', href: '/settings/user' }]) })
		await wrapper.setData({ widgetMenuActions: [{ key: 'relayed', label: 'Relayed', icon: '', run: () => {} }] })
		const ids = wrapper.findAll('[data-testid]').map((node) => node.attributes('data-testid'))
		const at = (id) => ids.indexOf(id)
		expect(at('widget-reader-menu-action-relayed')).toBeGreaterThan(-1)
		expect(at('widget-reader-placement-action-menu-0')).toBeGreaterThan(at('widget-reader-menu-action-relayed'))
		expect(at('widget-reader-action-refresh')).toBeGreaterThan(at('widget-reader-placement-action-menu-0'))
		expect(at('widget-hide-for-me')).toBeGreaterThan(at('widget-reader-action-refresh'))
		expect(wrapper.find('[data-testid="widget-reader-placement-action-menu-0"]').text()).toBe('Uren boeken')
	})

	it('emits an event action as menuAction and as window events naming the placement', async () => {
		const heard = vi.fn()
		const own = vi.fn()
		window.addEventListener('launchpad:widget-menu-action', heard)
		window.addEventListener('cn-calendar-widget:today', own)
		const wrapper = mountWidget({ placement: placement([{ label: 'Vandaag', event: 'cn-calendar-widget:today' }]) })
		await wrapper.find('[data-testid="widget-reader-placement-action-menu-0"]').trigger('click')
		window.removeEventListener('launchpad:widget-menu-action', heard)
		window.removeEventListener('cn-calendar-widget:today', own)
		expect(wrapper.emitted('menuAction')[0][0]).toEqual({ placementId: 5, event: 'cn-calendar-widget:today', payload: null })
		expect(heard.mock.calls[0][0].detail.event).toBe('cn-calendar-widget:today')
		expect(own.mock.calls[0][0].detail.placementId).toBe(5)
	})

	it('draws no placement action for a placement without menu actions', () => {
		const wrapper = mountWidget({ placement: { id: 5, widgetId: 'text', isCompulsory: 0 } })
		expect(wrapper.find('[data-testid^="widget-reader-placement-action-"]').exists()).toBe(false)
	})
})
