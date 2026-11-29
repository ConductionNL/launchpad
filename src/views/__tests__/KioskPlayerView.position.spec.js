/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * KioskPlayerView: the dot indicator on a playlist of more than one
 * dashboard, with no position text and no countdown, and the polite
 * announcement when it moves on (dashboard-kiosk-mode REQ-KIOSKUI-003,
 * board LpKiosk as redrawn in design-system#1226).
 *
 * @spec openspec/changes/kiosk-looks-like-the-dashboard/specs/dashboard-kiosk-mode/spec.md#requirement-the-kiosk-screen-shows-where-the-playlist-is-req-kioskui-003
 */

import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import KioskPlayerView from '../KioskPlayerView.vue'

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => `/index.php${path}` }))
vi.mock('@nextcloud/l10n', () => ({
	translate: (_app, text, vars = {}) => text.replace(/\{(\w+)\}/g, (_m, k) => String(vars[k] ?? `{${k}}`)),
	t: (_app, text) => text,
	getCanonicalLocale: () => 'en-US',
}))

const PLAYLIST_URL = '/index.php/apps/launchpad/kiosk/tok'

const entry = (uuid, name) => ({ dwellSeconds: 30, dashboard: { uuid, name }, placements: [] })

/**
 * Serve a playlist: the playlist read and each entry read.
 *
 * @param {Array<object>} entries The playlist's entries.
 */
function serve(entries) {
	axios.get.mockImplementation((url) => {
		if (url === PLAYLIST_URL) {
			return Promise.resolve({ data: { playlist: { refreshSeconds: 300 }, entries } })
		}
		const uuid = url.split('/').pop()
		return Promise.resolve({ data: entries.find((e) => e.dashboard.uuid === uuid) })
	})
}

function mountPlayer() {
	return mount(KioskPlayerView, {
		props: { token: 'tok' },
		global: { stubs: { PublicDashboardGrid: { template: '<div class="grid" />' } } },
	})
}

const CANTEEN = [entry('a', 'Nieuws'), entry('b', 'Kantine'), entry('c', 'Agenda'), entry('d', 'Weer')]

beforeEach(() => {
	vi.useFakeTimers()
	vi.clearAllMocks()
})

afterEach(() => {
	vi.useRealTimers()
})

/**
 * Which dot is current, and how many there are.
 *
 * @param {object} wrapper The mounted player.
 * @return {{count: number, current: number}}
 */
function dots(wrapper) {
	const all = wrapper.findAll('[data-testid="kiosk-dot"]')
	return { count: all.length, current: all.findIndex((d) => d.classes('kiosk-player__dot--current')) }
}

describe('KioskPlayerView dot indicator (REQ-KIOSKUI-003)', () => {
	it('shows four dots with the second one current while the second dashboard plays', async () => {
		serve(CANTEEN)
		const wrapper = mountPlayer()
		await flushPromises()
		expect(dots(wrapper)).toEqual({ count: 4, current: 0 })

		await vi.advanceTimersByTimeAsync(30_000)
		expect(wrapper.text()).toContain('Kantine')
		expect(dots(wrapper)).toEqual({ count: 4, current: 1 })
		wrapper.unmount()
	})

	it('says nothing in words: no position text and no countdown', async () => {
		serve(CANTEEN)
		const wrapper = mountPlayer()
		await flushPromises()
		await vi.advanceTimersByTimeAsync(12_000)
		expect(wrapper.find('[data-testid="kiosk-position"]').exists()).toBe(false)
		expect(wrapper.find('[data-testid="kiosk-dots"]').text()).toBe('')
		expect(wrapper.text()).not.toMatch(/\d+ of \d+/)
		expect(wrapper.text()).not.toMatch(/next in/)
		wrapper.unmount()
	})

	it('shows no dots for a playlist of one dashboard', async () => {
		serve([entry('a', 'Nieuws')])
		const wrapper = mountPlayer()
		await flushPromises()
		expect(wrapper.text()).toContain('Nieuws')
		expect(wrapper.find('[data-testid="kiosk-dots"]').exists()).toBe(false)
		wrapper.unmount()
	})

	it('is hidden from screen readers and not a control', async () => {
		serve(CANTEEN)
		const wrapper = mountPlayer()
		await flushPromises()
		const indicator = wrapper.find('[data-testid="kiosk-dots"]')
		expect(indicator.attributes('aria-hidden')).toBe('true')
		expect(indicator.attributes('tabindex')).toBeUndefined()
		expect(indicator.find('button, a, [tabindex]').exists()).toBe(false)
		wrapper.unmount()
	})

	it('politely names the new dashboard when the playlist moves on', async () => {
		serve(CANTEEN)
		const wrapper = mountPlayer()
		await flushPromises()
		const live = wrapper.find('[data-testid="kiosk-announcement"]')
		expect(live.attributes('aria-live')).toBe('polite')
		expect(live.text()).toBe('')

		await vi.advanceTimersByTimeAsync(30_000)
		expect(wrapper.find('[data-testid="kiosk-announcement"]').text()).toBe('Now showing Kantine')
		wrapper.unmount()
	})

	it('announces nothing when a one-dashboard playlist starts over', async () => {
		serve([entry('a', 'Nieuws')])
		const wrapper = mountPlayer()
		await flushPromises()
		await vi.advanceTimersByTimeAsync(30_000)
		expect(wrapper.find('[data-testid="kiosk-announcement"]').text()).toBe('')
		wrapper.unmount()
	})

	it('moves the reconnect note above the dots', async () => {
		let reads = 0
		axios.get.mockImplementation((url) => {
			if (url === PLAYLIST_URL) {
				reads += 1
				return reads === 1
					? Promise.resolve({ data: { playlist: { refreshSeconds: 30 }, entries: CANTEEN } })
					: Promise.reject(Object.assign(new Error('net'), { response: { status: 502 } }))
			}
			const uuid = url.split('/').pop()
			return Promise.resolve({ data: CANTEEN.find((e) => e.dashboard.uuid === uuid) })
		})
		const wrapper = mountPlayer()
		await flushPromises()
		await vi.advanceTimersByTimeAsync(30_000)
		const note = wrapper.find('[data-testid="kiosk-reconnecting"]')
		expect(note.exists()).toBe(true)
		expect(note.classes()).toContain('kiosk-player__reconnect--above')
		wrapper.unmount()
	})
})

describe('KioskPlayerView timers', () => {
	it('runs no countdown clock at all', async () => {
		serve(CANTEEN)
		const wrapper = mountPlayer()
		await flushPromises()
		expect(wrapper.vm.tickTimer).toBeUndefined()
		expect(wrapper.vm.clockTimer).toBeUndefined()
		wrapper.unmount()
	})
})
