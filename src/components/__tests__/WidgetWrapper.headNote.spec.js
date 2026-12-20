/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A widget's header note ("9 of 11 present") shows right of the title
 * (REQ-WDG-056).
 *
 * @spec openspec/changes/archive/2026-12-04-widget-header-note/specs/widgets/spec.md#requirement-req-wdg-056-a-widgets-header-note-shows-right-of-the-title
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import WidgetWrapper from '../WidgetWrapper.vue'

vi.mock('@conduction/nextcloud-vue', async (importOriginal) => ({
	...(await importOriginal()),
	CnWidgetWrapper: {
		name: 'CnWidgetWrapper',
		props: ['singleRow'],
		template:
			'<div :data-single-row="singleRow ? 1 : 0"><div class="meta"><slot name="title-meta" /></div><div class="actions"><slot name="actions" /></div><slot /></div>',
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
		props: { placement: { id: 7, widgetId: 'people', isCompulsory: 0 } },
		global: {
			stubs: { WidgetRenderer: RendererStub, AcknowledgementPrompt: true },
			mocks: { t: (_a, s) => s },
		},
	})
}

describe('WidgetWrapper header note', () => {
	it('shows the note a widget reports in the header actions', async () => {
		const wrapper = mountWidget()
		expect(wrapper.find('[data-testid="widget-head-note"]').exists()).toBe(false)
		wrapper
			.findComponent(RendererStub)
			.vm.$emit('header', { note: '9 of 11 present' })
		await wrapper.vm.$nextTick()
		expect(
			wrapper.find('.actions [data-testid="widget-head-note"]').text(),
		).toBe('9 of 11 present')
	})

	it('clears the note on an empty or malformed payload', async () => {
		const wrapper = mountWidget()
		const renderer = wrapper.findComponent(RendererStub)
		renderer.vm.$emit('header', { note: 'x' })
		await wrapper.vm.$nextTick()
		renderer.vm.$emit('header', null)
		await wrapper.vm.$nextTick()
		expect(wrapper.find('[data-testid="widget-head-note"]').exists()).toBe(false)
	})
})

describe('WidgetWrapper configured header note (REQ-WDG-057)', () => {
	function mountWith(content) {
		return mount(WidgetWrapper, {
			props: {
				placement: {
					id: 8,
					widgetId: 'attention',
					isCompulsory: 0,
					content,
				},
			},
			global: {
				stubs: { WidgetRenderer: RendererStub, AcknowledgementPrompt: true },
				mocks: { t: (_a, s) => s },
			},
		})
	}

	it('shows the placement note when the widget reports none', () => {
		const wrapper = mountWith({ headerNote: 'uit Dossiq en je agenda' })
		expect(
			wrapper.find('.actions [data-testid="widget-head-note"]').text(),
		).toBe('uit Dossiq en je agenda')
	})

	it('lets a reported note take its place', async () => {
		const wrapper = mountWith({ headerNote: 'uit Dossiq en je agenda' })
		wrapper.findComponent(RendererStub).vm.$emit('header', { note: '3 open' })
		await wrapper.vm.$nextTick()
		expect(wrapper.find('[data-testid="widget-head-note"]').text()).toBe(
			'3 open',
		)
	})

	it('shows no note without one', () => {
		expect(mountWith({}).find('[data-testid="widget-head-note"]').exists()).toBe(
			false,
		)
	})
})

describe('WidgetWrapper single-row card (REQ-WDG-058)', () => {
	function mountWith(content) {
		return mount(WidgetWrapper, {
			props: {
				placement: { id: 9, widgetId: 'people', isCompulsory: 0, content },
			},
			global: {
				stubs: { WidgetRenderer: RendererStub, AcknowledgementPrompt: true },
				mocks: { t: (_a, s) => s },
			},
		})
	}

	it('passes singleRow on and puts the note after the title, not among the actions', async () => {
		const wrapper = mountWith({ singleRow: true })
		wrapper
			.findComponent(RendererStub)
			.vm.$emit('header', { note: "11 collega's, 9 aanwezig" })
		await wrapper.vm.$nextTick()
		expect(wrapper.find('[data-single-row="1"]').exists()).toBe(true)
		expect(wrapper.find('.meta [data-testid="widget-head-note"]').text()).toBe(
			"11 collega's, 9 aanwezig",
		)
		expect(
			wrapper.find('.actions [data-testid="widget-head-note"]').exists(),
		).toBe(false)
	})

	it('keeps the stacked card and the note among the actions by default', async () => {
		const wrapper = mountWith({})
		wrapper
			.findComponent(RendererStub)
			.vm.$emit('header', { note: '9 of 11 present' })
		await wrapper.vm.$nextTick()
		expect(wrapper.find('[data-single-row="0"]').exists()).toBe(true)
		expect(
			wrapper.find('.actions [data-testid="widget-head-note"]').exists(),
		).toBe(true)
	})
})

describe('WidgetWrapper reported foot link (REQ-WDG-060)', () => {
	function mountWith(content) {
		return mount(WidgetWrapper, {
			props: {
				placement: {
					id: 10,
					widgetId: 'work-packages',
					isCompulsory: 0,
					content,
				},
			},
			global: {
				stubs: { WidgetRenderer: RendererStub, AcknowledgementPrompt: true },
				mocks: { t: (_a, s) => s },
			},
		})
	}

	it('makes the link a widget reports the card foot link', async () => {
		const wrapper = mountWith({})
		expect(wrapper.vm.headerLink).toBeNull()
		wrapper.findComponent(RendererStub).vm.$emit('header', {
			note: '4 open',
			link: {
				label: 'Everything in OpenProject',
				href: 'https://op/work_packages',
			},
		})
		await wrapper.vm.$nextTick()
		expect(wrapper.vm.headerLink).toEqual({
			label: 'Everything in OpenProject',
			href: 'https://op/work_packages',
			placement: 'footer',
		})
	})

	it('keeps the placement link over a reported one, and clears a reported one on a payload without it', async () => {
		const wrapper = mountWith({
			headerLink: { label: 'Open', href: '/apps/x/' },
		})
		const renderer = wrapper.findComponent(RendererStub)
		renderer.vm.$emit('header', {
			link: { label: 'Other', href: 'https://op/' },
		})
		await wrapper.vm.$nextTick()
		expect(wrapper.vm.headerLink.href).toBe('/apps/x/')

		const bare = mountWith({})
		bare.findComponent(RendererStub).vm.$emit('header', {
			link: { label: 'Other', href: 'https://op/' },
		})
		await bare.vm.$nextTick()
		bare.findComponent(RendererStub).vm.$emit('header', { note: '1 open' })
		await bare.vm.$nextTick()
		expect(bare.vm.headerLink).toBeNull()
	})
})
