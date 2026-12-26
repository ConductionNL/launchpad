/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A people card offers Refresh in its Actions menu, which makes the widget
 * drop its cache and fetch again (REQ-PPL-012); other cards offer none.
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import WidgetWrapper from '../WidgetWrapper.vue'

vi.mock('@conduction/nextcloud-vue', async (importOriginal) => ({
	...(await importOriginal()),
	NcActions: { name: 'NcActions', template: '<div><slot /></div>' },
	NcActionButton: {
		name: 'NcActionButton',
		template: '<button><slot /></button>',
	},
	CnWidgetWrapper: {
		name: 'CnWidgetWrapper',
		props: ['showRefresh'],
		emits: ['refresh'],
		template: '<div><slot /></div>',
	},
	CnActionsMenu: {
		name: 'CnActionsMenu',
		props: ['actionsMenuLabel', 'showRefresh', 'iconOnly'],
		emits: ['refresh'],
		template:
			'<div class="actions" :aria-label="actionsMenuLabel"><slot name="action-items" /></div>',
	},
}))

const refresh = vi.fn()
const stubs = {
	AcknowledgementPrompt: true,
	LazyMount: { template: '<div><slot /></div>' },
	WidgetErrorBoundary: { template: '<div><slot /></div>' },
	WidgetRenderer: {
		name: 'WidgetRenderer',
		methods: { refresh },
		template: '<div />',
	},
}

function mountWidget(widgetId) {
	return mount(WidgetWrapper, {
		props: { placement: { id: 7, widgetId, content: {} } },
		global: { stubs, mocks: { t: (_a, s) => s } },
	})
}

describe('WidgetWrapper Refresh in the Actions menu', () => {
	it('offers Refresh on a people card only', () => {
		expect(
			mountWidget('people')
				.findComponent({ name: 'CnWidgetWrapper' })
				.props('showRefresh'),
		).toBe(true)
		expect(
			mountWidget('text')
				.findComponent({ name: 'CnWidgetWrapper' })
				.props('showRefresh'),
		).toBe(false)
	})

	it('refreshes the widget itself and skips the menu broadcast', async () => {
		refresh.mockClear()
		const wrapper = mountWidget('people')
		const preventDefault = vi.fn()
		wrapper
			.findComponent({ name: 'CnWidgetWrapper' })
			.vm.$emit('refresh', { widgetId: '', title: '' }, { preventDefault })
		await wrapper.vm.$nextTick()
		expect(preventDefault).toHaveBeenCalled()
		expect(refresh).toHaveBeenCalledTimes(1)
	})
})
