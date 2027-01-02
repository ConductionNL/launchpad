/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * KioskPlayerView draws each entry of the rotation as the dashboard page
 * without a bar of the screen's own: no header row, no clock, dashboard name
 * or countdown, the entry's widgets in the order and at the positions the
 * dashboard gives them, and the dot indicator as the only element outside the
 * grid (dashboard-kiosk-mode, "Every entry of the rotation is the dashboard
 * page without a bar").
 *
 * @spec openspec/specs/dashboard-kiosk-mode/spec.md#scenario-every-entry-of-the-rotation-is-the-dashboard-page-without-a-bar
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

function title(id) {
	return {
		id,
		widgetId: 'title',
		gridX: 0,
		gridY: 0,
		gridWidth: 12,
		gridHeight: 2,
	}
}
function card(id, gridX, gridY) {
	return {
		id,
		widgetId: 'news',
		gridX,
		gridY,
		gridWidth: 6,
		gridHeight: 4,
	}
}

const entries = [
	{
		dwellSeconds: 10,
		dashboard: { uuid: 'a', name: 'Nieuws' },
		placements: [title(1), card(2, 0, 2), card(3, 6, 2)],
	},
	{
		dwellSeconds: 10,
		dashboard: { uuid: 'b', name: 'Kantine' },
		placements: [title(4), card(5, 6, 2), card(6, 0, 2)],
	},
]
const payload = {
	playlist: {
		id: 1,
		name: 'Lobby',
		token: 'tok',
		refreshSeconds: 300,
		entries: [],
	},
	entries,
}

const PLAYLIST_URL = '/index.php/apps/launchpad/kiosk/tok'

// The grid stub lists the placements it is given, so the order and the
// positions the screen hands to the grid can be read back.
const GridStub = {
	props: ['placements'],
	template:
		'<div class="grid"><span v-for="p in placements" :key="p.id" class="cell" :data-id="p.id" :data-box="[p.gridX, p.gridY, p.gridWidth, p.gridHeight].join(\',\')" /></div>',
}

function mountPlayer() {
	return mount(KioskPlayerView, {
		props: { token: 'tok' },
		global: { stubs: { PublicDashboardGrid: GridStub } },
	})
}

/**
 * What the current layer holds outside its grid: every element that is not the
 * grid or something inside it.
 *
 * @param {object} wrapper The mounted player.
 * @return {string[]} The test ids or class names found outside the grid.
 */
function outsideTheGrid(wrapper) {
	const layer = wrapper.get('[data-testid="kiosk-layer-current"]').element
	return [...layer.children]
		.filter((child) => !child.classList.contains('grid'))
		.map((child) => child.getAttribute('data-testid') || child.className)
}

beforeEach(() => {
	vi.useFakeTimers()
	vi.clearAllMocks()
	axios.get.mockImplementation((url) => {
		if (url === PLAYLIST_URL) {
			return Promise.resolve({ data: payload })
		}
		return Promise.resolve({
			data: entries.find((e) => e.dashboard.uuid === url.split('/').pop()),
		})
	})
})

afterEach(() => {
	vi.useRealTimers()
})

describe('KioskPlayerView without a bar of its own', () => {
	it('shows every entry as its dashboard page: no header, no bar, the widgets in the dashboards order', async () => {
		const wrapper = mountPlayer()
		await flushPromises()

		for (const entry of entries) {
			const layer = wrapper.get('[data-testid="kiosk-layer-current"]')
			expect(layer.find('#header').exists()).toBe(false)
			expect(
				layer.find('[data-testid="dashboard-page-header"]').exists(),
			).toBe(false)
			expect(layer.find('[data-testid="kiosk-clock"]').exists()).toBe(false)
			expect(layer.find('[data-testid="kiosk-countdown"]').exists()).toBe(
				false,
			)
			expect(outsideTheGrid(wrapper)).toEqual([])

			const shown = layer
				.findAll('.cell')
				.map((cell) => [
					Number(cell.attributes('data-id')),
					cell.attributes('data-box'),
				])
			expect(shown).toEqual(
				entry.placements.map((p) => [
					p.id,
					[p.gridX, p.gridY, p.gridWidth, p.gridHeight].join(','),
				]),
			)

			await vi.advanceTimersByTimeAsync(10_000)
		}

		wrapper.unmount()
	})

	it('keeps the dot indicator as the only visible element beside the grids', async () => {
		const wrapper = mountPlayer()
		await flushPromises()

		const dashboard = wrapper.get('[data-testid="kiosk-dashboard"]').element
		const beside = [...dashboard.children]
			.filter((child) => !child.classList.contains('kiosk-player__layer'))
			.map((child) => child.getAttribute('data-testid'))
		// The announcement is the screen readers' live region, drawn one pixel and clipped (kiosk-player__announce).
		expect(beside).toEqual(['kiosk-dots', 'kiosk-announcement'])
		expect(
			wrapper.get('[data-testid="kiosk-announcement"]').classes(),
		).toContain('kiosk-player__announce')

		wrapper.unmount()
	})
})
