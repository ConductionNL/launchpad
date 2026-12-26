/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-LIVETILE-021: a live tile can draw its caption inside the card, as
 * LpDemoKcc draws "Wachttijd ● live", 4 min and its source line.
 *
 * @spec openspec/specs/live-data-tile-widget/spec.md
 */

import { mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import LiveTileWidget from '../LiveTileWidget.vue'
import LiveTileWidgetForm from '../LiveTileWidgetForm.vue'
import { fetchLiveTileValue } from '../../../../services/liveTileClient.js'

vi.mock('../../../../services/liveTileClient.js', () => ({
	fetchLiveTileValue: vi.fn(),
	fetchConnectorAvailability: vi.fn(() => Promise.resolve(true)),
	validateLiveTileSource: vi.fn(() =>
		Promise.resolve({ valid: true, errors: [] }),
	),
}))

async function flushPromises() {
	await new Promise((resolve) => setTimeout(resolve, 0))
	await new Promise((resolve) => setTimeout(resolve, 0))
}

beforeEach(() => {
	globalThis.t = (_app, key, vars) =>
		vars ? key.replace(/\{(\w+)\}/g, (_, n) => vars[n]) : key
	fetchLiveTileValue.mockReset()
})

const KCC = {
	label: 'Wachttijd',
	sourceMode: 'url',
	url: 'https://kcc-api.zuiddrecht.nl/wachttijd',
	valueExpr: 'minutes',
	refresh: 60,
	format: { prefix: '', suffix: ' min', thousands: false },
	caption: true,
}

async function render(reading, content) {
	fetchLiveTileValue.mockResolvedValue({
		value: 4,
		formatted: '4 min',
		badge: null,
		fetchedAt: '2026-11-30T08:00:00Z',
		stale: false,
		...reading,
	})
	const wrapper = mount(LiveTileWidget, {
		props: { content, placement: { id: 7 } },
	})
	await flushPromises()
	return wrapper
}

describe('LiveTileWidget — REQ-LIVETILE-021 caption look', () => {
	it('draws the title with a live mark, the number with its unit and the source line', async () => {
		const wrapper = await render({}, KCC)
		expect(wrapper.find('.live-tile-widget__caption-label').text()).toBe(
			'Wachttijd',
		)
		expect(wrapper.find('.live-tile-widget__live').text()).toBe('live')
		expect(wrapper.find('.live-tile-widget__unit').text()).toBe('min')
		expect(
			wrapper.find('.live-tile-widget__value').text().replace(/\s+/g, ' '),
		).toBe('4 min')
		expect(
			wrapper.find('.live-tile-widget__value').attributes('aria-label'),
		).toBe('Wachttijd: 4 min')
		expect(wrapper.find('.live-tile-widget__source').text()).toBe(
			'kcc-api.zuiddrecht.nl · every 60 s',
		)
		expect(wrapper.find('.live-tile-widget__label').exists()).toBe(false)
	})

	it('drops the live mark on a last known value', async () => {
		const wrapper = await render({ stale: true }, KCC)
		expect(wrapper.find('.live-tile-widget__live').exists()).toBe(false)
		expect(wrapper.find('.live-tile-widget__stale-badge').text()).toBe(
			'Showing last known value',
		)
	})

	it('keeps the plain look without caption', async () => {
		const { caption, ...plain } = KCC
		const wrapper = await render({}, plain)
		expect(caption).toBe(true)
		expect(wrapper.find('.live-tile-widget__caption').exists()).toBe(false)
		expect(wrapper.find('.live-tile-widget__source').exists()).toBe(false)
		expect(wrapper.find('.live-tile-widget__label').text()).toBe('Wachttijd')
		expect(wrapper.find('.live-tile-widget__value').text()).toBe('4 min')
	})

	it('names only the interval for a connector source', async () => {
		const wrapper = await render(
			{},
			{ ...KCC, sourceMode: 'connector', url: '', sourceId: 'kcc' },
		)
		expect(wrapper.find('.live-tile-widget__source').text()).toBe(
			'Every 60 seconds',
		)
	})
})

describe('LiveTileWidgetForm — REQ-LIVETILE-021 caption look', () => {
	const mountForm = (content) =>
		mount(LiveTileWidgetForm, { props: { value: content } })

	it('stores caption only when it is on', () => {
		const { caption, ...plain } = KCC
		expect(caption).toBe(true)
		expect(mountForm(plain).vm.assembledContent.caption).toBeUndefined()
		expect(mountForm(KCC).vm.assembledContent.caption).toBe(true)
	})
})
