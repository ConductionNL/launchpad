/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-WDG-061: the reader menu follows the board order: the widget's own
 * actions, Refresh, Hide for me, then the help items.
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import WidgetWrapper from '../WidgetWrapper.vue'

vi.mock('@conduction/nextcloud-vue', async (importOriginal) => ({
	...(await importOriginal()),
	CnWidgetWrapper: { name: 'CnWidgetWrapper', template: '<div><slot /></div>' },
	NcActionButton: {
		name: 'NcActionButton',
		emits: ['click'],
		template: '<button @click="$emit(\'click\')"><slot /></button>',
	},
	NcActionSeparator: { name: 'NcActionSeparator', template: '<hr />' },
	CnActionsMenu: {
		name: 'CnActionsMenu',
		props: ['actionsMenuLabel', 'showRefresh', 'showRequestFeature', 'iconOnly'],
		template:
			'<div class="menu"><slot name="primary-items" /><span class="help" /><slot name="action-items" /></div>',
	},
}))

const stubs = {
	WidgetRenderer: {
		name: 'WidgetRenderer',
		template: '<div />',
		methods: { refresh: vi.fn() },
	},
	AcknowledgementPrompt: true,
	LazyMount: { template: '<div><slot /></div>' },
	WidgetErrorBoundary: { template: '<div><slot /></div>' },
}

function mountWidget(props) {
	return mount(WidgetWrapper, {
		props: {
			placement: { id: 7, widgetId: 'object-list', isCompulsory: 0 },
			...props,
		},
		global: {
			stubs,
			mocks: {
				t: (_a, s, vars) =>
					s.replace(/\{(\w+)\}/g, (match, key) => vars?.[key] ?? match),
			},
		},
	})
}

describe('WidgetWrapper reader menu order', () => {
	it('lists widget actions, Refresh, Hide for me, a separator, then the help items', async () => {
		const run = vi.fn()
		const wrapper = mountWidget({ canHideForMe: true })
		wrapper
			.findComponent({ name: 'WidgetMenuActionsRelay' })
			.vm.$emit('change', [{ key: 'add', label: 'Nieuwe taak', run }])
		await wrapper.vm.$nextTick()

		const menu = wrapper.find('.menu')
		const order = menu
			.findAll('button, hr, .help')
			.map(
				(el) =>
					el.attributes('data-testid')
					|| el.element.tagName.toLowerCase()
						+ (el.classes('help') ? '.help' : ''),
			)
		expect(order).toEqual([
			'widget-reader-menu-action-add',
			'widget-reader-action-refresh',
			'widget-hide-for-me',
			'hr',
			'span.help',
		])

		await menu
			.find('[data-testid="widget-reader-menu-action-add"]')
			.trigger('click')
		expect(run).toHaveBeenCalled()
	})

	it('offers Refresh and Request a feature on a card that is not the people widget', () => {
		const wrapper = mountWidget({
			placement: { id: 8, widgetId: 'weather', isCompulsory: 0 },
		})
		expect(
			wrapper.find('[data-testid="widget-reader-action-refresh"]').exists(),
		).toBe(true)
		expect(
			wrapper
				.findComponent({ name: 'CnActionsMenu' })
				.props('showRequestFeature'),
		).not.toBe(false)
	})
})
