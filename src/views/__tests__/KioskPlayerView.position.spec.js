/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * KioskPlayerView: the screen is the dashboard page without a bar of its own
 * (REQ-KIOSK-001): no band, clock or position text, only the dashboard's own
 * page header and grid; a playlist of more than one dashboard shows quiet
 * dots and politely announces each change (REQ-KIOSKUI-003, board LpKiosk).
 *
 * @spec openspec/changes/archive/2026-11-29-kiosk-looks-like-the-dashboard/specs/dashboard-kiosk-mode/spec.md#requirement-req-kiosk-001-chrome-less-kiosk-render-flag
 * @spec openspec/changes/archive/2026-11-29-kiosk-looks-like-the-dashboard/specs/dashboard-kiosk-mode/spec.md#requirement-the-kiosk-screen-shows-where-the-playlist-is-req-kioskui-003
 */

import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import KioskPlayerView from '../KioskPlayerView.vue'

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => `/index.php${path}` }))
vi.mock('@nextcloud/l10n', () => {
	const translate = (_app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (_m, k) => String(vars[k] ?? `{${k}}`))
	return { translate, t: translate, getCanonicalLocale: () => 'en-US' }
})

const PLAYLIST_URL = '/index.php/apps/launchpad/kiosk/tok'

function entry(uuid, name) {
	return {
		dwellSeconds: 30,
		dashboard: { uuid, name },
		placements: [],
	}
}

/**
 * Serve a playlist: the playlist read and each entry read.
 *
 * @param {Array<object>} entries The playlist's entries.
 */
function serve(entries) {
	axios.get.mockImplementation((url) => {
		if (url === PLAYLIST_URL) {
			return Promise.resolve({
				data: { playlist: { refreshSeconds: 300 }, entries },
			})
		}
		const uuid = url.split('/').pop()
		return Promise.resolve({
			data: entries.find((e) => e.dashboard.uuid === uuid),
		})
	})
}

function mountPlayer() {
	return mount(KioskPlayerView, {
		props: { token: 'tok' },
		global: {
			stubs: {
				PublicDashboardGrid: {
					props: { screen: Boolean },
					template: '<div class="grid" :data-screen="String(screen)" />',
				},
				DashboardPageHeader: {
					props: ['dashboard', 'source'],
					template:
						'<header class="page-header" :data-source="source"><h1>{{ dashboard.name }}</h1></header>',
				},
			},
		},
	})
}

const CANTEEN = [
	entry('a', 'Nieuws'),
	entry('b', 'Kantine'),
	entry('c', 'Agenda'),
	entry('d', 'Weer'),
]

beforeEach(() => {
	vi.useFakeTimers()
	vi.clearAllMocks()
})

afterEach(() => {
	vi.useRealTimers()
})

/**
 * The dots of the indicator, true for the current one.
 *
 * @param {object} wrapper The mounted player.
 * @return {Array<boolean>}
 */
function dots(wrapper) {
	return wrapper
		.findAll('[data-testid="kiosk-dot"]')
		.map((d) => d.classes().includes('kiosk-player__dot--current'))
}

describe('KioskPlayerView is the dashboard page (REQ-KIOSK-001)', () => {
	it('renders the dashboard page header and the grid in screen mode, and no bar of its own', async () => {
		serve(CANTEEN)
		const wrapper = mountPlayer()
		await flushPromises()
		expect(wrapper.find('.page-header h1').text()).toBe('Nieuws')
		expect(wrapper.find('.grid').attributes('data-screen')).toBe('true')
		expect(wrapper.find('.kiosk-player__band').exists()).toBe(false)
		expect(wrapper.find('[data-testid="kiosk-clock"]').exists()).toBe(false)
		expect(wrapper.find('[data-testid="kiosk-position"]').exists()).toBe(false)
		expect(wrapper.text()).not.toMatch(/next in|of 4/)
		wrapper.unmount()
	})

	it("takes the dashboard page's board look, container and kind label", async () => {
		serve([
			{
				...entry('a', 'Mijn dashboard'),
				dashboard: { uuid: 'a', name: 'Mijn dashboard', type: 'user' },
			},
			{
				...entry('b', 'Kantine'),
				dashboard: { uuid: 'b', name: 'Kantine', type: 'group' },
			},
		])
		const wrapper = mountPlayer()
		await flushPromises()
		expect(wrapper.find('.kiosk-player').classes()).toContain('cn-look-board')
		expect(wrapper.find('[data-testid="kiosk-dashboard"]').classes()).toContain(
			'launchpad-container',
		)
		expect(wrapper.find('.page-header').attributes('data-source')).toBe('user')
		await vi.advanceTimersByTimeAsync(30_000)
		await flushPromises()
		expect(wrapper.find('.page-header h1').text()).toBe('Kantine')
		expect(wrapper.find('.page-header').attributes('data-source')).toBe('')
		wrapper.unmount()
	})

	it('leaves the page header out when a greeting row on the page ground takes its place', async () => {
		serve([
			{
				...entry('a', 'Vandaag'),
				placements: [
					{ id: 1, widgetId: 'header', content: { ground: true } },
				],
			},
		])
		const wrapper = mountPlayer()
		await flushPromises()
		expect(wrapper.find('.page-header').exists()).toBe(false)
		expect(wrapper.find('.grid').exists()).toBe(true)
		wrapper.unmount()
	})
})

describe('KioskPlayerView dots (REQ-KIOSKUI-003)', () => {
	it('shows four dots with the second darker while the second of four shows', async () => {
		serve(CANTEEN)
		const wrapper = mountPlayer()
		await flushPromises()
		expect(dots(wrapper)).toEqual([true, false, false, false])

		await vi.advanceTimersByTimeAsync(30_000)
		expect(wrapper.find('.page-header h1').text()).toBe('Kantine')
		expect(dots(wrapper)).toEqual([false, true, false, false])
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

	it('is hidden from screen readers and holds no text or control', async () => {
		serve(CANTEEN)
		const wrapper = mountPlayer()
		await flushPromises()
		const indicator = wrapper.find('[data-testid="kiosk-dots"]')
		expect(indicator.attributes('aria-hidden')).toBe('true')
		expect(indicator.attributes('tabindex')).toBeUndefined()
		expect(indicator.text()).toBe('')
		expect(indicator.findAll('button, a, [tabindex]')).toHaveLength(0)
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
		expect(wrapper.find('[data-testid="kiosk-announcement"]').text()).toBe(
			'Now showing Kantine',
		)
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
					? Promise.resolve({
							data: {
								playlist: { refreshSeconds: 30 },
								entries: CANTEEN,
							},
						})
					: Promise.reject(
							Object.assign(new Error('net'), {
								response: { status: 502 },
							}),
						)
			}
			const uuid = url.split('/').pop()
			return Promise.resolve({
				data: CANTEEN.find((e) => e.dashboard.uuid === uuid),
			})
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
