/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The emblem beside the title (`content.emblem`, board LpToday): the house
 * style's emblem for `true`, an image for an address, nothing when the house
 * style has no emblem or the title is one row high.
 *
 * @spec openspec/changes/archive/2026-12-05-demo-seed-brand-tiles/specs/demo-data-showcases/spec.md
 */

import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { computed } from 'vue'
import TitleWidget from '../TitleWidget.vue'
import { titleContent } from '../../../../utils/titleWidget.js'

vi.mock('../../../../services/tileCount.js', () => ({ resolveTileCount: vi.fn() }))

const NOW = new Date(2026, 10, 24, 9, 10)

function mountTitle(content, gridHeight = 2) {
	return mount(TitleWidget, {
		props: { content, placement: { widgetId: 'title', gridHeight }, now: NOW },
		global: {
			provide: {
				dashboardTitleContext: computed(() => ({
					dashboard: { name: 'Vandaag' },
					source: 'user',
					isDefault: false,
					permissionLevel: 'full',
				})),
			},
		},
	})
}

function themeEmblem(value) {
	const original = window.getComputedStyle
	vi.spyOn(window, 'getComputedStyle').mockImplementation((el) => {
		const style = original(el)
		return {
			...style,
			getPropertyValue: (name) =>
				name === '--nldesign-emblem-url'
					? value
					: style.getPropertyValue(name),
		}
	})
}

describe('TitleWidget emblem', () => {
	afterEach(() => vi.restoreAllMocks())

	it('draws the house style emblem before the title for emblem: true', async () => {
		themeEmblem('url("/apps/thematiq/img/logos/zuiddrecht-emblem.svg")')
		const wrapper = mountTitle({ emblem: true })
		await wrapper.vm.$nextTick()
		const emblem = wrapper.find('[data-testid="title-widget-emblem"]')
		expect(emblem.exists()).toBe(true)
		expect(emblem.attributes('src')).toBe(
			'/apps/thematiq/img/logos/zuiddrecht-emblem.svg',
		)
		expect(emblem.attributes('alt')).toBe('')
		expect(wrapper.element.firstElementChild).toBe(emblem.element)
	})

	it('draws no empty emblem when the house style defines none', async () => {
		themeEmblem('')
		const wrapper = mountTitle({ emblem: true })
		await wrapper.vm.$nextTick()
		expect(wrapper.find('[data-testid="title-widget-emblem"]').exists()).toBe(
			false,
		)
	})

	it('draws an image for an address, and nothing without the key or at one row', () => {
		const image = mountTitle({ emblem: '/apps/launchpad/img/emblem.svg' }).find(
			'img[data-testid="title-widget-emblem"]',
		)
		expect(image.attributes('src')).toBe('/apps/launchpad/img/emblem.svg')
		expect(image.attributes('alt')).toBe('')
		expect(
			mountTitle({}).find('[data-testid="title-widget-emblem"]').exists(),
		).toBe(false)
		expect(
			mountTitle({ emblem: '/apps/launchpad/img/emblem.svg' }, 1)
				.find('[data-testid="title-widget-emblem"]')
				.exists(),
		).toBe(false)
	})

	it('keeps the emblem through an edit of the title content', () => {
		expect(titleContent({ emblem: true }).emblem).toBe(true)
		expect(titleContent({ emblem: '/x.svg' }).emblem).toBe('/x.svg')
		expect('emblem' in titleContent({ emblem: '' })).toBe(false)
		expect('emblem' in titleContent({})).toBe(false)
	})
})
