/**
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest unit tests for `WeatherWidget.vue` (REQ-WEATHER-001..003). The
 * browser client (`weatherClient.js`) is mocked so these tests never
 * perform a real network call — REQ-WEATHER-002 "upstream failure
 * degrades gracefully" and the loading/stale/error states are exercised
 * deterministically.
 */

import { mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import WeatherWidget from '../WeatherWidget.vue'
import { fetchWeatherReading } from '../../../../services/weatherClient.js'

const viewer = vi.hoisted(() => ({ isAdmin: false }))
vi.mock('@nextcloud/auth', () => ({
	getCurrentUser: () => ({ uid: 'u', isAdmin: viewer.isAdmin }),
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => `/index.php${path}` }))

vi.mock('../../../../services/weatherClient.js', () => ({
	fetchWeatherReading: vi.fn(),
}))

// Vue 2's @vue/test-utils does not export `flushPromises`.
async function flushPromises() {
	await new Promise((resolve) => setTimeout(resolve, 0))
	await new Promise((resolve) => setTimeout(resolve, 0))
}

beforeEach(() => {
	globalThis.t = (_app, key, vars) => {
		if (vars && typeof key === 'string') {
			return key.replace(/\{(\w+)\}/g, (_, name) =>
				Object.hasOwn(vars, name) ? vars[name] : `{${name}}`,
			)
		}
		return key
	}
	fetchWeatherReading.mockReset()
})

describe('WeatherWidget — REQ-WEATHER-001 fetches via the placement endpoint only', () => {
	it('calls fetchWeatherReading(placement.id) on mount — never a raw provider URL', async () => {
		fetchWeatherReading.mockResolvedValue({
			location: 'Amsterdam, NL',
			tempValue: 18,
			units: 'metric',
			condition: 'partly-cloudy',
			conditionText: 'Partly cloudy',
			language: 'en',
			fetchedAt: '2024-06-15T13:00:00Z',
			stale: false,
		})
		mount(WeatherWidget, { propsData: { content: {}, placement: { id: 42 } } })
		await flushPromises()
		expect(fetchWeatherReading).toHaveBeenCalledWith(42)
	})

	it('renders an error state (never crashes) when the placement has no id yet', async () => {
		const wrapper = mount(WeatherWidget, {
			propsData: { content: {}, placement: null },
		})
		await flushPromises()
		expect(fetchWeatherReading).not.toHaveBeenCalled()
		expect(wrapper.find('.weather-widget__state--error').exists()).toBe(true)
	})
})

describe('WeatherWidget — REQ-WEATHER-003 accessible condition + temperature', () => {
	it('renders the condition via an icon AND a text label, and an aria-label on the temperature including units', async () => {
		fetchWeatherReading.mockResolvedValue({
			location: 'Amsterdam, NL',
			tempValue: 18.4,
			units: 'metric',
			condition: 'rain',
			conditionText: 'Light rain',
			language: 'en',
			fetchedAt: '2024-06-15T13:00:00Z',
			stale: false,
		})
		const wrapper = mount(WeatherWidget, {
			propsData: { content: {}, placement: { id: 1 } },
		})
		await flushPromises()

		// Icon present.
		expect(wrapper.find('.weather-widget__icon').exists()).toBe(true)
		// Text label present (not colour/icon alone).
		expect(wrapper.find('.weather-widget__condition-text').text()).toBe(
			'Light rain',
		)
		// Temperature carries an accessible label including its units.
		const temp = wrapper.find('.weather-widget__temp')
		expect(temp.text()).toBe('18°C')
		expect(temp.attributes('aria-label')).toContain('Celsius')
	})

	it('renders imperial units in the temperature and its aria-label when units=imperial', async () => {
		fetchWeatherReading.mockResolvedValue({
			location: 'New York, US',
			tempValue: 72,
			units: 'imperial',
			condition: 'clear',
			conditionText: 'Clear sky',
			language: 'en',
			fetchedAt: '2024-06-15T13:00:00Z',
			stale: false,
		})
		const wrapper = mount(WeatherWidget, {
			propsData: { content: {}, placement: { id: 2 } },
		})
		await flushPromises()

		const temp = wrapper.find('.weather-widget__temp')
		expect(temp.text()).toBe('72°F')
		expect(temp.attributes('aria-label')).toContain('Fahrenheit')
	})
})

describe('WeatherWidget — REQ-WEATHER-002 stale + error degradation', () => {
	it('shows a stale badge when the reading is marked stale, without erroring', async () => {
		fetchWeatherReading.mockResolvedValue({
			location: 'Amsterdam, NL',
			tempValue: 18,
			units: 'metric',
			condition: 'cloudy',
			conditionText: 'Cloudy',
			language: 'en',
			fetchedAt: '2024-06-15T10:00:00Z',
			stale: true,
		})
		const wrapper = mount(WeatherWidget, {
			propsData: { content: {}, placement: { id: 3 } },
		})
		await flushPromises()
		expect(wrapper.find('.weather-widget__badge').exists()).toBe(true)
	})

	it('renders the error state — never throws — when the endpoint call rejects', async () => {
		fetchWeatherReading.mockRejectedValue(new Error('network error'))
		const wrapper = mount(WeatherWidget, {
			propsData: { content: {}, placement: { id: 4 } },
		})
		await flushPromises()
		expect(wrapper.find('.weather-widget__state--error').exists()).toBe(true)
	})

	it('renders the error state when the endpoint returns an error shape with no cached reading', async () => {
		fetchWeatherReading.mockResolvedValue({ error: 'no_cached_reading' })
		const wrapper = mount(WeatherWidget, {
			propsData: { content: {}, placement: { id: 5 } },
		})
		await flushPromises()
		expect(wrapper.find('.weather-widget__state--error').exists()).toBe(true)
	})

	it('retry button re-invokes fetchWeatherReading', async () => {
		fetchWeatherReading.mockRejectedValueOnce(new Error('boom'))
		const wrapper = mount(WeatherWidget, {
			propsData: { content: {}, placement: { id: 6 } },
		})
		await flushPromises()
		expect(wrapper.find('.weather-widget__state--error').exists()).toBe(true)

		fetchWeatherReading.mockResolvedValueOnce({
			location: 'Amsterdam, NL',
			tempValue: 20,
			units: 'metric',
			condition: 'clear',
			conditionText: 'Clear',
			language: 'en',
			fetchedAt: '2024-06-15T13:00:00Z',
			stale: false,
		})
		await wrapper.find('.weather-widget__retry').trigger('click')
		await flushPromises()
		expect(fetchWeatherReading).toHaveBeenCalledTimes(2)
		expect(wrapper.find('.weather-widget__state--error').exists()).toBe(false)
	})
})

describe('WeatherWidget — REQ-PSHR-011 a public screen passes its own reading source', () => {
	it('reads through readingSource instead of the signed-in endpoint', async () => {
		const readingSource = vi.fn().mockResolvedValue({
			location: 'Zuiddrecht',
			tempValue: 12,
			units: 'metric',
			condition: 'rain',
			conditionText: 'Light rain',
			stale: false,
		})
		const wrapper = mount(WeatherWidget, {
			propsData: { content: {}, placement: { id: 2 }, readingSource },
		})
		await flushPromises()
		expect(readingSource).toHaveBeenCalledWith(2)
		expect(fetchWeatherReading).not.toHaveBeenCalled()
		expect(wrapper.vm.reading.tempValue).toBe(12)
	})

	it('shows the error state when the token-scoped read is refused', async () => {
		const readingSource = vi.fn().mockRejectedValue(new Error('404'))
		const wrapper = mount(WeatherWidget, {
			propsData: { content: {}, placement: { id: 2 }, readingSource },
		})
		await flushPromises()
		expect(wrapper.vm.reading).toBeNull()
		expect(wrapper.find('.weather-widget__state--error').exists()).toBe(true)
	})

	// add-widget-dialog-with-miniatures REQ-WDG-048: the weather card's miniature.
	it('draws its sample reading as a miniature and fetches nothing', async () => {
		const sampleReading = {
			location: 'Utrecht',
			tempValue: 7,
			units: 'metric',
			conditionCode: 'rain',
			conditionText: 'Light rain',
			stale: false,
		}
		const wrapper = mount(WeatherWidget, {
			propsData: {
				content: { sampleReading },
				placement: { id: 0 },
				preview: true,
			},
		})
		await flushPromises()
		expect(fetchWeatherReading).not.toHaveBeenCalled()
		expect(wrapper.text()).toContain('Utrecht')
		expect(wrapper.text()).toContain('Light rain')
		expect(wrapper.text()).toContain('7')
	})
})

// @spec openspec/specs/clock-weather-widgets/spec.md#requirement-req-weather-002-resolve-provider-fetch-and-cache
describe('WeatherWidget — no weather source set up', () => {
	it('shows the empty state, not the error state, on {configured: false}', async () => {
		fetchWeatherReading.mockResolvedValue({ configured: false })
		const wrapper = mount(WeatherWidget, {
			propsData: { content: {}, placement: { id: 5 } },
		})
		await flushPromises()
		expect(wrapper.find('.weather-widget__state--empty').exists()).toBe(true)
		expect(wrapper.find('.weather-widget__state--error').exists()).toBe(false)
		expect(wrapper.find('.weather-widget__reading').exists()).toBe(false)
		expect(wrapper.find('.weather-widget__hint').text()).toContain(
			'weather status',
		)
	})

	it('points at the admin when the widget has its own location', async () => {
		fetchWeatherReading.mockResolvedValue({ configured: false })
		const wrapper = mount(WeatherWidget, {
			propsData: { content: { location: 'Utrecht' }, placement: { id: 5 } },
		})
		await flushPromises()
		expect(wrapper.find('.weather-widget__hint').text()).toContain(
			'administrator',
		)
	})

	it('says where the provider is set, and links an administrator there (#3790)', async () => {
		fetchWeatherReading.mockResolvedValue({ configured: false })
		viewer.isAdmin = false
		const user = mount(WeatherWidget, {
			propsData: {
				content: { location: 'Amsterdam, NL' },
				placement: { id: 5 },
			},
		})
		await flushPromises()
		expect(user.find('.weather-widget__hint').text()).toContain('Controls tab')
		expect(
			user.find('[data-testid="weather-widget-provider-link"]').exists(),
		).toBe(false)

		viewer.isAdmin = true
		const admin = mount(WeatherWidget, {
			propsData: {
				content: { location: 'Amsterdam, NL' },
				placement: { id: 5 },
			},
		})
		await flushPromises()
		expect(
			admin
				.find('[data-testid="weather-widget-provider-link"]')
				.attributes('href'),
		).toBe(
			'/index.php/settings/admin/launchpad#controls/section-weather-provider',
		)

		const ownStatus = mount(WeatherWidget, {
			propsData: { content: {}, placement: { id: 5 } },
		})
		await flushPromises()
		expect(
			ownStatus.find('[data-testid="weather-widget-provider-link"]').exists(),
		).toBe(false)
		viewer.isAdmin = false
	})
})

describe('WeatherWidget — compact states fit a 2x2 card (weather-card-location-1222)', () => {
	it('shows one line and one action when not set up, the hint kept for assistive technology', async () => {
		fetchWeatherReading.mockResolvedValue({ configured: false })
		viewer.isAdmin = false
		const wrapper = mount(WeatherWidget, {
			propsData: { content: {}, placement: { id: 5 } },
		})
		await flushPromises()
		const state = wrapper.find('.weather-widget__state--empty')
		expect(state.findAll('.weather-widget__state-line')).toHaveLength(1)
		expect(state.findAll('a')).toHaveLength(1)
		expect(state.find('svg').exists()).toBe(false)
		expect(state.find('.weather-widget__hint').classes()).toContain(
			'hidden-visually',
		)
		const link = state.find('[data-testid="weather-widget-location-link"]')
		expect(link.text()).toBe('Set location')
		expect(link.attributes('href')).toBe('/index.php/apps/dashboard/')
		expect(
			state.find('.weather-widget__state-line').attributes('title'),
		).toContain('weather status')
	})

	it('offers no location link when the card carries its own location', async () => {
		fetchWeatherReading.mockResolvedValue({ configured: false })
		viewer.isAdmin = false
		const wrapper = mount(WeatherWidget, {
			propsData: { content: { location: 'Amsterdam' }, placement: { id: 5 } },
		})
		await flushPromises()
		expect(
			wrapper.find('[data-testid="weather-widget-location-link"]').exists(),
		).toBe(false)
	})

	it('shows the error as one line plus Retry, without an icon', async () => {
		fetchWeatherReading.mockRejectedValue(new Error('down'))
		const wrapper = mount(WeatherWidget, {
			propsData: { content: {}, placement: { id: 5 } },
		})
		await flushPromises()
		const state = wrapper.find('.weather-widget__state--error')
		expect(state.findAll('.weather-widget__state-line')).toHaveLength(1)
		expect(state.findAll('button')).toHaveLength(1)
		expect(state.find('svg').exists()).toBe(false)
	})
})

describe('WeatherWidget while loading (skeletons-follow-the-loaded-layout)', () => {
	it('waits as a counter, not a spinner, and keeps the words for assistive technology', async () => {
		fetchWeatherReading.mockReturnValue(new Promise(() => {}))
		const wrapper = mount(WeatherWidget, {
			propsData: { content: {}, placement: { id: 42 } },
		})
		await wrapper.vm.$nextTick()
		const loading = wrapper.find('[data-testid="weather-widget-loading"]')
		expect(loading.find('.cn-widget-placeholder').attributes('data-shape')).toBe(
			'counter',
		)
		expect(loading.find('.hidden-visually').exists()).toBe(true)
		expect(wrapper.html()).not.toMatch(/loading-icon/i)
	})
})

describe('WeatherWidget — content.layout row (board LpToday "Weer")', () => {
	const reading = {
		location: 'Zuiddrecht',
		tempValue: -1,
		units: 'metric',
		condition: 'clear',
		conditionText: 'Clear',
		language: 'en',
		fetchedAt: '2026-12-05T08:00:00Z',
		stale: false,
	}

	it('puts the icon first and the temperature and condition on one line under the place', async () => {
		fetchWeatherReading.mockResolvedValue(reading)
		const wrapper = mount(WeatherWidget, {
			propsData: { content: { layout: 'row' }, placement: { id: 7 } },
		})
		await flushPromises()
		const row = wrapper.find('[data-testid="weather-widget-row"]')
		expect(row.exists()).toBe(true)
		expect(wrapper.classes()).toContain('weather-widget--row')
		expect(
			row.element.firstElementChild.classList.contains('weather-widget__icon'),
		).toBe(true)
		expect(row.find('.weather-widget__location').text()).toBe('Zuiddrecht')
		const line = row.find('.weather-widget__line')
		expect(line.find('.weather-widget__temp').exists()).toBe(true)
		expect(line.find('.weather-widget__condition-text').text()).toBe('Clear')
	})

	it('keeps the centred column by default', async () => {
		fetchWeatherReading.mockResolvedValue(reading)
		const wrapper = mount(WeatherWidget, {
			propsData: { content: {}, placement: { id: 7 } },
		})
		await flushPromises()
		expect(wrapper.find('[data-testid="weather-widget-row"]').exists()).toBe(
			false,
		)
		expect(wrapper.classes()).not.toContain('weather-widget--row')
	})
})
