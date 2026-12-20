/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * In edit mode a compulsory widget carries a lock that says it cannot be
 * removed; in view mode, and on an ordinary widget, there is none
 * (permissions REQ-PERM-004 "Compulsory widget visual indicator").
 *
 * @spec openspec/specs/permissions/spec.md
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import WidgetWrapper from '../WidgetWrapper.vue'

vi.mock('@conduction/nextcloud-vue', async (importOriginal) => ({
	...(await importOriginal()),
	CnWidgetWrapper: { name: 'CnWidgetWrapper', template: '<div><slot /></div>' },
	NcActions: { name: 'NcActions', template: '<div><slot /></div>' },
	NcActionButton: {
		name: 'NcActionButton',
		template: '<button><slot /></button>',
	},
	CnActionsMenu: {
		name: 'CnActionsMenu',
		props: ['actionsMenuLabel', 'showRefresh', 'iconOnly'],
		emits: ['refresh'],
		template:
			'<div class="actions" :aria-label="actionsMenuLabel"><slot name="action-items" /></div>',
	},
}))

const stubs = {
	WidgetRenderer: true,
	AcknowledgementPrompt: true,
	WidgetEditMenu: true,
	LockOutline: true,
}

/**
 * Mount a widget.
 *
 * @param {object} props The props.
 * @return {object} The wrapper.
 */
function mountWidget(props) {
	return mount(WidgetWrapper, {
		props: {
			placement: { id: 7, widgetId: 'header', isCompulsory: 1 },
			...props,
		},
		global: { stubs, mocks: { t: (_a, s) => s } },
	})
}

const lock = (wrapper) => wrapper.find('[data-testid="widget-compulsory-indicator"]')

describe('WidgetWrapper compulsory indicator', () => {
	it('shows a named lock on a compulsory widget in edit mode', () => {
		const indicator = lock(mountWidget({ editMode: true }))
		expect(indicator.exists()).toBe(true)
		expect(indicator.attributes('role')).toBe('img')
		expect(indicator.attributes('aria-label')).toBe(
			'Required: this widget cannot be removed',
		)
		expect(indicator.attributes('title')).toBe(
			'Required: this widget cannot be removed',
		)
	})

	it('shows nothing in view mode', () => {
		expect(lock(mountWidget({ editMode: false })).exists()).toBe(false)
	})

	it('shows nothing on a widget that is not compulsory, also when the flag comes as text', () => {
		expect(
			lock(
				mountWidget({
					editMode: true,
					placement: { id: 8, widgetId: 'text', isCompulsory: 0 },
				}),
			).exists(),
		).toBe(false)
		expect(
			lock(
				mountWidget({
					editMode: true,
					placement: { id: 9, widgetId: 'text', isCompulsory: '1' },
				}),
			).exists(),
		).toBe(true)
	})
})

describe('WidgetWrapper title widget (REQ-TTL-003)', () => {
	it('says Fixed beside a menu with Configure and the note only', () => {
		const wrapper = mountWidget({
			editMode: true,
			placement: { id: 10, widgetId: 'title', isCompulsory: 1 },
			embedHref: '/embed/10',
		})
		expect(wrapper.find('[data-testid="widget-fixed-pill"]').text()).toContain(
			'Fixed',
		)
		expect(lock(wrapper).exists()).toBe(false)
		const menu = wrapper.findComponent({ name: 'WidgetEditMenu' })
		expect(menu.props('editLabel')).toBe('Configure')
		expect(menu.props('removeLocked')).toBe(true)
		expect(menu.props('hideDuplicate')).toBe(true)
		expect(menu.props('showWhoSees')).toBe(false)
		// Moving is done on the grid (drag, arrow keys, the right-click menu), not from this menu.
		expect(menu.props('showMove')).toBe(false)
		expect(menu.props('embedHref')).toBe('')
		expect(menu.props('note')).toBe(
			'The title belongs to the dashboard. You can move and resize it, not remove or duplicate it.',
		)
	})

	it('offers no Hide for me on the title, also when its placement is not flagged compulsory', () => {
		const wrapper = mountWidget({
			canHideForMe: true,
			placement: { id: 12, widgetId: 'title', isCompulsory: 0 },
		})
		expect(wrapper.find('.launchpad-widget__cog--reader').exists()).toBe(false)
		expect(
			mountWidget({
				canHideForMe: true,
				placement: { id: 13, widgetId: 'text', isCompulsory: 0 },
			})
				.find('.launchpad-widget__cog--reader')
				.exists(),
		).toBe(true)
	})

	it('keeps the full menu on any other widget', () => {
		const menu = mountWidget({
			editMode: true,
			placement: { id: 11, widgetId: 'text', isCompulsory: 0 },
		}).findComponent({ name: 'WidgetEditMenu' })
		expect(menu.props('hideDuplicate')).toBe(false)
		expect(menu.props('note')).toBe('')
	})
})
