/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest unit test for `WidgetRenderer.vue` (REQ-WDG widgets of other
 * Nextcloud apps): a placed Mail or Deck widget asks its app for the items it
 * holds for the viewer and lists them with title, subtitle and a link into
 * the app; with no items it shows the app's own empty message. The library's
 * NcDashboardWidget is stood in by a component that draws its items and its
 * empty slot the way the library does.
 */

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import WidgetRenderer from '../WidgetRenderer.vue'
import { useWidgetStore } from '../../stores/widgets.js'

vi.mock('@conduction/nextcloud-vue', () => ({
	NcDashboardWidget: {
		name: 'NcDashboardWidget',
		props: ['items', 'showMoreUrl', 'loading', 'roundIcons'],
		template: `<div class="dashboard-widget">
			<ul v-if="items.length">
				<li v-for="item in items" :key="item.id" class="item">
					<a :href="item.targetUrl"><b class="main">{{ item.mainText }}</b><span class="sub">{{ item.subText }}</span></a>
				</li>
			</ul>
			<slot v-else-if="!loading" name="empty-content" />
		</div>`,
	},
	NcEmptyContent: {
		name: 'NcEmptyContent',
		props: ['description'],
		template: '<div class="empty">{{ description }}</div>',
	},
	NcLoadingIcon: { name: 'NcLoadingIcon', template: '<span />' },
}))
vi.mock('../../constants/widgetRegistry.js', () => ({
	getWidgetTypeEntry: () => null,
}))
vi.mock('../../services/widgetDataAdapters.js', () => ({
	buildRendererExtraProps: () => ({}),
	buildWidgetDataProvide: () => ({}),
}))
vi.mock('../../services/widgetBridge.js', () => ({
	widgetBridge: { hasWidgetCallback: () => false, mountWidget: vi.fn() },
}))
vi.mock('../TileWidget.vue', () => ({
	default: { name: 'TileWidget', template: '<div />' },
}))
vi.mock('../Widgets/CalculatedFields/CalculatedValues.vue', () => ({
	default: { name: 'CalculatedValues', template: '<div />' },
}))
vi.mock('../../utils/logger.js', () => ({
	logger: { debug: vi.fn(), error: vi.fn(), warn: vi.fn(), info: vi.fn() },
}))

beforeEach(() => {
	setActivePinia(createPinia())
	globalThis.t = (_app, key) => key
})

/**
 * Mount a placed widget of another app whose item API answers `answer`.
 *
 * @param {object} widget The widget as the Nextcloud dashboard API lists it.
 * @param {object} answer The app's answer: items and its empty message.
 * @return {Promise<object>} The wrapper, settled.
 */
async function placed(widget, answer) {
	const store = useWidgetStore()
	const asked = vi
		.spyOn(store, 'loadWidgetItems')
		.mockImplementation(async (ids) => {
			for (const id of ids) {
				store.widgetItems = { ...store.widgetItems, [id]: answer }
			}
		})
	const wrapper = mount(WidgetRenderer, {
		props: {
			widget,
			placement: { id: 7, widgetId: widget.id, content: {} },
		},
		global: { mocks: { t: (_app, key) => key } },
	})
	await flushPromises()
	expect(asked).toHaveBeenCalledWith([widget.id])
	return wrapper
}

describe('WidgetRenderer: a widget another Nextcloud app registers', () => {
	// Scenario widgets::a-mailbox-preview
	it('lists the latest messages with sender and subject, each opening in Mail', async () => {
		const wrapper = await placed(
			{ id: 'mail', title: 'Important mail', itemApiVersions: [1, 2] },
			{
				items: [
					{
						id: 'm1',
						title: 'Ella de Vries',
						subtitle: 'Agenda teamoverleg',
						link: '/apps/mail/box/1/thread/41',
						iconUrl: '',
					},
					{
						id: 'm2',
						title: 'Noor Bakker',
						subtitle: 'Vergunning Kerkstraat',
						link: '/apps/mail/box/1/thread/42',
						iconUrl: '',
					},
				],
				emptyContentMessage: 'No message found yet',
			},
		)

		const rows = wrapper.findAll('.item')
		expect(rows).toHaveLength(2)
		expect(rows[0].find('.main').text()).toBe('Ella de Vries')
		expect(rows[0].find('.sub').text()).toBe('Agenda teamoverleg')
		expect(rows[0].find('a').attributes('href')).toBe(
			'/apps/mail/box/1/thread/41',
		)
		expect(rows[1].find('a').attributes('href')).toBe(
			'/apps/mail/box/1/thread/42',
		)
		expect(wrapper.find('.empty').exists()).toBe(false)
	})

	// Scenario widgets::open-tasks-from-a-planning-app
	it('lists the Deck cards assigned to the reader with their due dates, each opening in Deck', async () => {
		const wrapper = await placed(
			{ id: 'deck', title: 'Upcoming cards', itemApiVersions: [1] },
			{
				items: [
					{
						id: 'c9',
						title: 'Begroting nalopen',
						subtitle: 'Due tomorrow',
						link: '/apps/deck/card/9',
						iconUrl: '',
					},
				],
			},
		)

		const row = wrapper.find('.item')
		expect(row.find('.main').text()).toBe('Begroting nalopen')
		expect(row.find('.sub').text()).toBe('Due tomorrow')
		expect(row.find('a').attributes('href')).toBe('/apps/deck/card/9')
	})

	// Scenario widgets::nothing-to-show
	it('shows the empty message the app supplies when it returns no items', async () => {
		const wrapper = await placed(
			{ id: 'mail', title: 'Important mail', itemApiVersions: [2] },
			{ items: [], emptyContentMessage: 'No message found yet' },
		)

		expect(wrapper.findAll('.item')).toHaveLength(0)
		expect(wrapper.find('.empty').text()).toBe('No message found yet')
	})
})
