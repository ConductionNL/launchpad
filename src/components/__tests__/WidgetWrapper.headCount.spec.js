/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The total a widget reports in its `header` event (`count`, a list with
 * `content.headerCount: true`) shows right after the card title (REQ-WDG-059).
 *
 * @spec openspec/specs/widgets/spec.md#requirement-req-wdg-059-a-widget-s-reported-total-shows-after-the-title
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import WidgetWrapper from '../WidgetWrapper.vue'

vi.mock('@conduction/nextcloud-vue', async (importOriginal) => ({
	...(await importOriginal()),
	CnWidgetWrapper: {
		name: 'CnWidgetWrapper',
		template:
			'<div><div class="title-meta"><slot name="title-meta" /></div><div class="actions"><slot name="actions" /></div><slot /></div>',
	},
	CnWidgetEditCog: { name: 'CnWidgetEditCog', template: '<div />' },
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

const RendererStub = {
	name: 'WidgetRenderer',
	emits: ['status', 'header', 'editRequest'],
	template: '<div />',
}

function mountWidget() {
	return mount(WidgetWrapper, {
		props: {
			placement: {
				id: 9,
				widgetId: 'object-list',
				isCompulsory: 0,
				content: { headerCount: true },
			},
		},
		global: {
			stubs: { WidgetRenderer: RendererStub, AcknowledgementPrompt: true },
			mocks: { t: (_a, s) => s },
		},
	})
}

describe('WidgetWrapper header count (REQ-WDG-059)', () => {
	it('draws no count until the widget reports one', () => {
		expect(
			mountWidget().find('[data-testid="widget-head-count"]').exists(),
		).toBe(false)
	})

	it('shows the reported total after the title', async () => {
		const wrapper = mountWidget()
		wrapper
			.findComponent(RendererStub)
			.vm.$emit('header', { count: 6, subtitle: '', note: '' })
		await wrapper.vm.$nextTick()
		expect(
			wrapper.find('.title-meta [data-testid="widget-head-count"]').text(),
		).toBe('6')
	})

	it('shows a total of 0', async () => {
		const wrapper = mountWidget()
		wrapper
			.findComponent(RendererStub)
			.vm.$emit('header', { count: 0, subtitle: '', note: '' })
		await wrapper.vm.$nextTick()
		expect(wrapper.find('[data-testid="widget-head-count"]').text()).toBe('0')
	})

	it('clears the total on a payload without one, keeping the note', async () => {
		const wrapper = mountWidget()
		const renderer = wrapper.findComponent(RendererStub)
		renderer.vm.$emit('header', { count: 6 })
		await wrapper.vm.$nextTick()
		renderer.vm.$emit('header', { note: '3 open' })
		await wrapper.vm.$nextTick()
		expect(wrapper.find('[data-testid="widget-head-count"]').exists()).toBe(
			false,
		)
		expect(wrapper.find('[data-testid="widget-head-note"]').text()).toBe(
			'3 open',
		)
	})

	it('ignores a count that is not a number', async () => {
		const wrapper = mountWidget()
		wrapper.findComponent(RendererStub).vm.$emit('header', { count: '6' })
		await wrapper.vm.$nextTick()
		expect(wrapper.find('[data-testid="widget-head-count"]').exists()).toBe(
			false,
		)
	})
})

describe('WidgetWrapper attention mark (Ruben, 20 Dec 2026)', () => {
	it('marks the card only while the widget reports a row needing action', async () => {
		const wrapper = mountWidget()
		const renderer = wrapper.findComponent(RendererStub)
		expect(wrapper.classes()).not.toContain('launchpad-widget--needs-action')
		renderer.vm.$emit('header', { attention: true })
		await wrapper.vm.$nextTick()
		expect(wrapper.classes()).toContain('launchpad-widget--needs-action')
		renderer.vm.$emit('header', { attention: false })
		await wrapper.vm.$nextTick()
		expect(wrapper.classes()).not.toContain('launchpad-widget--needs-action')
	})
})
