/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * KioskPlayerView preloads the next dashboard off screen and passes to it
 * with the playlist's transition (dashboard-kiosk-mode REQ-KIOSK-004,
 * REQ-KIOSK-010): the preloaded layer, mounted hidden and inert about 5 s
 * before its turn, is the very layer that comes in; fade and build run for
 * their planned time with the layer that leaves on top; reduced motion and
 * instant switch in one frame; the transition follows the playlist re-read.
 *
 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-4
 */

import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import KioskPlayerView from '../KioskPlayerView.vue'

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => `/index.php${path}` }))
vi.mock('@nextcloud/l10n', () => ({
	translate: (_app, text) => text,
	t: (_app, text) => text,
	getCanonicalLocale: () => 'en-US',
}))

const PLAYLIST_URL = '/index.php/apps/launchpad/kiosk/tok'

/**
 * A playlist entry with `widgets` placements.
 *
 * @param {string} uuid The dashboard uuid.
 * @param {string} name Its name.
 * @param {number} widgets How many widgets it holds.
 * @return {object} The entry.
 */
function entry(uuid, name, widgets) {
	return {
		dwellSeconds: 30,
		dashboard: { uuid, name },
		placements: Array.from({ length: widgets }, (_, i) => ({
			id: `${uuid}${i}`,
			widgetId: 'text',
		})),
	}
}

const A = entry('a', 'Nieuws', 6)
const B = entry('b', 'Kantine', 4)

/**
 * Answer the playlist read with the given transition, and entry reads.
 *
 * @param {Array<string|undefined>} transitions The transition of each playlist read; the last repeats.
 * @return {void}
 */
function serve(transitions) {
	let reads = 0
	axios.get.mockImplementation((url) => {
		if (url === PLAYLIST_URL) {
			const transition = transitions[Math.min(reads, transitions.length - 1)]
			reads += 1
			return Promise.resolve({
				data: {
					playlist: { refreshSeconds: 60, transition },
					entries: [A, B],
				},
			})
		}
		const uuid = url.split('/').pop()
		return Promise.resolve({
			data: [A, B].find((e) => e.dashboard.uuid === uuid),
		})
	})
}

let mounts = 0

/**
 * Mount the player with a grid stub that draws one cell per placement and
 * counts its own mounts, so a remount would show.
 *
 * @return {object} The wrapper.
 */
function mountPlayer() {
	return mount(KioskPlayerView, {
		props: { token: 'tok' },
		global: {
			stubs: {
				DashboardPageHeader: {
					props: ['dashboard'],
					template:
						'<header class="page-header"><h1>{{ dashboard.name }}</h1></header>',
				},
				PublicDashboardGrid: {
					props: ['placements'],
					mounted() {
						mounts += 1
					},
					template:
						'<div class="grid kiosk-player__grid"><div v-for="p in placements" :key="p.id" :data-placement-id="p.id" /></div>',
				},
			},
		},
	})
}

const layer = (wrapper, role) => wrapper.find(`[data-testid="kiosk-layer-${role}"]`)

/**
 * Set what the screen says about reduced motion.
 *
 * @param {boolean} reduce Whether it asks for reduced motion.
 * @return {void}
 */
function reducedMotion(reduce) {
	window.matchMedia = vi.fn((query) => ({
		matches: reduce && query === '(prefers-reduced-motion: reduce)',
	}))
}

beforeEach(() => {
	vi.useFakeTimers()
	vi.clearAllMocks()
	mounts = 0
	reducedMotion(false)
})

afterEach(() => {
	vi.useRealTimers()
	delete window.matchMedia
})

describe('KioskPlayerView preloads the next dashboard (REQ-KIOSK-004)', () => {
	it('mounts the next dashboard hidden and inert 5 s before its turn, and that layer comes in', async () => {
		serve(['instant'])
		const wrapper = mountPlayer()
		await flushPromises()
		expect(layer(wrapper, 'preload').exists()).toBe(false)

		await vi.advanceTimersByTimeAsync(25_000)
		await flushPromises()
		const preload = layer(wrapper, 'preload')
		expect(preload.exists()).toBe(true)
		expect(preload.find('h1').text()).toBe('Kantine')
		expect(preload.attributes('aria-hidden')).toBe('true')
		expect(preload.attributes('inert')).toBeDefined()
		expect(preload.findAll('[data-placement-id]')).toHaveLength(4)
		const element = preload.element
		const mountsBefore = mounts

		await vi.advanceTimersByTimeAsync(5_000)
		await flushPromises()
		const current = layer(wrapper, 'current')
		expect(current.element, 'the preloaded layer itself is now on screen').toBe(
			element,
		)
		expect(current.find('h1').text()).toBe('Kantine')
		expect(current.attributes('aria-hidden')).toBeUndefined()
		expect(current.attributes('inert')).toBeUndefined()
		expect(mounts, 'nothing mounted again at the switch').toBe(mountsBefore)
		expect(layer(wrapper, 'preload').exists()).toBe(false)
		wrapper.unmount()
	})
})

describe('KioskPlayerView transitions (REQ-KIOSK-010)', () => {
	it('fade keeps the leaving dashboard on top for 400 ms, then it goes', async () => {
		serve(['fade'])
		const wrapper = mountPlayer()
		await flushPromises()
		await vi.advanceTimersByTimeAsync(30_000)
		await flushPromises()

		expect(layer(wrapper, 'current').find('h1').text()).toBe('Kantine')
		expect(layer(wrapper, 'current').classes()).toContain(
			'kiosk-player__layer--fade-in',
		)
		const outgoing = layer(wrapper, 'outgoing')
		expect(outgoing.find('h1').text()).toBe('Nieuws')
		expect(outgoing.classes()).toContain('kiosk-player__layer--fade-out')
		expect(outgoing.attributes('style')).toContain('--kiosk-switch-ms: 400ms')
		expect(wrapper.find('[data-testid="kiosk-dashboard"]').classes()).toContain(
			'kiosk-player__dashboard--switching',
		)

		await vi.advanceTimersByTimeAsync(399)
		expect(layer(wrapper, 'outgoing').exists()).toBe(true)
		await vi.advanceTimersByTimeAsync(1)
		expect(layer(wrapper, 'outgoing').exists()).toBe(false)
		expect(layer(wrapper, 'current').classes()).not.toContain(
			'kiosk-player__layer--fade-in',
		)
		expect(
			wrapper.find('[data-testid="kiosk-dashboard"]').classes(),
		).not.toContain('kiosk-player__dashboard--switching')
		wrapper.unmount()
	})

	it('build staggers the six leaving widgets 60 ms apart, then the four coming in, under 3 s', async () => {
		serve(['build'])
		const wrapper = mountPlayer()
		await flushPromises()
		await vi.advanceTimersByTimeAsync(30_000)
		await flushPromises()

		const outgoing = layer(wrapper, 'outgoing')
		expect(outgoing.classes()).toContain('kiosk-player__layer--build-out')
		// The header row and the six cells, in order.
		const outDelays = [
			outgoing.find('header'),
			...outgoing.findAll('[data-placement-id]'),
		].map((p) => p.element.style.animationDelay)
		expect(outDelays).toEqual([
			'0ms',
			'60ms',
			'120ms',
			'180ms',
			'240ms',
			'300ms',
			'360ms',
		])
		const current = layer(wrapper, 'current')
		expect(current.classes()).toContain('kiosk-player__layer--build-in')
		const inDelays = [
			current.find('header'),
			...current.findAll('[data-placement-id]'),
		].map((p) => p.element.style.animationDelay)
		expect(inDelays).toEqual(['610ms', '670ms', '730ms', '790ms', '850ms'])

		// 850 + 250 ms: the whole switch, well under 3 s.
		await vi.advanceTimersByTimeAsync(1099)
		expect(layer(wrapper, 'outgoing').exists()).toBe(true)
		await vi.advanceTimersByTimeAsync(1)
		expect(layer(wrapper, 'outgoing').exists()).toBe(false)
		expect(
			current
				.findAll('[data-placement-id]')
				.map((p) => p.element.style.animationDelay),
		).toEqual(['', '', '', ''])
		wrapper.unmount()
	})

	it('under reduced motion every transition is instant', async () => {
		reducedMotion(true)
		serve(['build'])
		const wrapper = mountPlayer()
		await flushPromises()
		await vi.advanceTimersByTimeAsync(30_000)
		await flushPromises()
		expect(layer(wrapper, 'current').find('h1').text()).toBe('Kantine')
		expect(layer(wrapper, 'outgoing').exists()).toBe(false)
		expect(
			layer(wrapper, 'current')
				.classes()
				.filter((c) => c.endsWith('-in')),
		).toEqual([])
		wrapper.unmount()
	})

	it('follows the transition of the playlist re-read, and an unknown one fades', async () => {
		serve(['instant', 'scroll', 'wipe'])
		const wrapper = mountPlayer()
		await flushPromises()
		expect(wrapper.vm.transition).toBe('instant')
		await vi.advanceTimersByTimeAsync(30_000)
		await flushPromises()
		expect(
			layer(wrapper, 'outgoing').exists(),
			'instant leaves nothing behind',
		).toBe(false)

		// The 60 s re-read brings scroll: the next switch slides.
		await vi.advanceTimersByTimeAsync(30_000)
		await flushPromises()
		expect(wrapper.vm.transition).toBe('scroll')
		expect(layer(wrapper, 'current').find('h1').text()).toBe('Nieuws')
		expect(layer(wrapper, 'outgoing').classes()).toContain(
			'kiosk-player__layer--scroll-out',
		)
		expect(layer(wrapper, 'current').classes()).toContain(
			'kiosk-player__layer--scroll-in',
		)

		await vi.advanceTimersByTimeAsync(60_000)
		await flushPromises()
		expect(wrapper.vm.transition).toBe('fade')
		wrapper.unmount()
	})

	it('a revoked link clears every layer', async () => {
		let reads = 0
		axios.get.mockImplementation((url) => {
			if (url === PLAYLIST_URL) {
				reads += 1
				return reads === 1
					? Promise.resolve({
							data: {
								playlist: { refreshSeconds: 30, transition: 'fade' },
								entries: [A, B],
							},
						})
					: Promise.reject(
							Object.assign(new Error('gone'), {
								response: { status: 404 },
							}),
						)
			}
			return Promise.resolve({ data: B })
		})
		const wrapper = mountPlayer()
		await flushPromises()
		await vi.advanceTimersByTimeAsync(25_000)
		await flushPromises()
		expect(layer(wrapper, 'preload').exists()).toBe(true)
		await vi.advanceTimersByTimeAsync(5_000)
		await flushPromises()
		expect(wrapper.find('[data-testid="kiosk-unavailable"]').exists()).toBe(true)
		expect(wrapper.findAll('.kiosk-player__layer')).toHaveLength(0)
		wrapper.unmount()
	})
})
