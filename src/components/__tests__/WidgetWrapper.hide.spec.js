/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * In view mode a widget on a shared dashboard offers "Hide for me", except
 * a compulsory one (dashboards-personal-hide-ui REQ-PERSUI-001).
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
		props: { placement: { id: 5, widgetId: 'text', isCompulsory: 0 }, ...props },
		global: {
			stubs,
			mocks: {
				t: (_a, s, vars) =>
					s.replace(/\{(\w+)\}/g, (match, key) => vars?.[key] ?? match),
			},
		},
	})
}

describe('WidgetWrapper hide for me', () => {
	it('offers Hide for me in view mode and emits it', async () => {
		const wrapper = mountWidget({ canHideForMe: true })
		const button = wrapper.find('[data-testid="widget-hide-for-me"]')
		expect(button.exists()).toBe(true)
		await button.trigger('click')
		expect(wrapper.emitted('hideForMe')[0][0].id).toBe(5)
	})

	it('draws the reader menu as an icon-only trigger', () => {
		const actions = mountWidget({ canHideForMe: true }).findComponent({
			name: 'CnActionsMenu',
		})
		expect(actions.props('iconOnly')).toBe(true)
	})

	it('gives every reader the menu, also where Hide for me is not offered (Ruben, 20 Dec 2026)', () => {
		const wrapper = mountWidget({ canHideForMe: false })
		expect(wrapper.find('.launchpad-widget__cog--reader').exists()).toBe(true)
		expect(wrapper.find('[data-testid="widget-hide-for-me"]').exists()).toBe(
			false,
		)
	})

	it('marks the view-mode menu as the reader menu', () => {
		const menu = mountWidget({ canHideForMe: true }).find(
			'.launchpad-widget__cog',
		)
		expect(menu.classes()).toContain('launchpad-widget__cog--reader')
		const editing = mountWidget({ editMode: true }).find(
			'.launchpad-widget__cog',
		)
		expect(editing.classes()).not.toContain('launchpad-widget__cog--reader')
	})

	it("names the reader menu after its widget (board conduction/WidgetChrome: 'Acties voor {title}')", () => {
		const menu = mountWidget({
			canHideForMe: true,
			placement: {
				id: 5,
				widgetId: 'text',
				isCompulsory: 0,
				customTitle: 'Mijn taken',
			},
		}).find('.launchpad-widget__cog--reader .actions')
		expect(menu.attributes('aria-label')).toBe('Actions for Mijn taken')
	})

	it('offers nothing for a compulsory widget, in edit mode, or when not allowed', () => {
		expect(
			mountWidget({
				canHideForMe: true,
				placement: { id: 5, widgetId: 'text', isCompulsory: 1 },
			})
				.find('[data-testid="widget-hide-for-me"]')
				.exists(),
		).toBe(false)
		expect(
			mountWidget({ canHideForMe: true, editMode: true })
				.find('[data-testid="widget-hide-for-me"]')
				.exists(),
		).toBe(false)
		expect(
			mountWidget({ canHideForMe: false })
				.find('[data-testid="widget-hide-for-me"]')
				.exists(),
		).toBe(false)
	})
})
