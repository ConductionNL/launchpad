/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * KioskPlayerView renders the dashboard page itself: its own header and the
 * dashboard grid's geometry, with no band, clock or name of the player's own
 * (REQ-KIOSK-001, REQ-KIOSK-003), and a widget that needs a login shows its
 * sign-in state in its own card (REQ-KIOSK-009). Board LpKiosk.
 *
 * @spec openspec/changes/kiosk-looks-like-the-dashboard/specs/dashboard-kiosk-mode/spec.md#requirement-req-kiosk-001-chrome-less-kiosk-render-flag
 * @spec openspec/changes/kiosk-looks-like-the-dashboard/specs/dashboard-kiosk-mode/spec.md#requirement-req-kiosk-009-a-widget-that-needs-a-login-shows-its-sign-in-state-on-a-screen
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
vi.mock('@conduction/nextcloud-vue', () => ({
	CnTextWidget: { props: ['content'], template: '<div class="text">{{ content.text }}</div>' },
	CnSegmentedControl: { template: '<div class="segmented" />' },
	dashboardWidgetRegistry: {},
}))

const PLAYLIST_URL = '/index.php/apps/launchpad/kiosk/tok'

const VANDAAG = {
	dwellSeconds: 30,
	dashboard: { uuid: 'v', name: 'Vandaag', description: 'Wat er vandaag speelt', gridColumns: 12 },
	placements: [
		{ id: 1, widgetId: 'text', gridX: 0, gridY: 0, gridWidth: 8, gridHeight: 3, customTitle: 'Nieuws', content: { text: 'Hallo' } },
		{ id: 2, widgetId: 'nc-widget-mail', gridX: 8, gridY: 0, gridWidth: 4, gridHeight: 5, customTitle: 'Ongelezen mail' },
		{ id: 3, widgetId: 'my-cases', gridX: 0, gridY: 3, gridWidth: 6, gridHeight: 4, customTitle: 'Mijn zaken' },
	],
}

/**
 * Serve one playlist.
 *
 * @param {Array<object>} entries The entries.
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

beforeEach(() => {
	vi.useFakeTimers()
	vi.clearAllMocks()
})

afterEach(() => {
	vi.useRealTimers()
})

describe('KioskPlayerView renders the dashboard page (REQ-KIOSK-001)', () => {
	it('shows the dashboard\'s own header and no band, emblem or clock', async () => {
		serve([VANDAAG])
		const wrapper = mount(KioskPlayerView, { props: { token: 'tok' } })
		await flushPromises()
		const header = wrapper.find('[data-testid="dashboard-page-header"]')
		expect(header.exists()).toBe(true)
		expect(header.find('h1').text()).toBe('Vandaag')
		expect(header.text()).toContain('Wat er vandaag speelt')
		expect(wrapper.find('[data-testid="kiosk-clock"]').exists()).toBe(false)
		expect(wrapper.find('.kiosk-player__band').exists()).toBe(false)
		expect(wrapper.find('.kiosk-player__emblem').exists()).toBe(false)
		expect(wrapper.find('.segmented').exists()).toBe(false)
		wrapper.unmount()
	})

	it('places every widget at its column and row as the dashboard grid does', async () => {
		serve([VANDAAG])
		const wrapper = mount(KioskPlayerView, { props: { token: 'tok' } })
		await flushPromises()
		const grid = wrapper.find('[data-testid="public-dashboard-grid"]')
		expect(grid.attributes('style')).toContain('--lp-cols: 12')
		expect(grid.attributes('style')).toContain('--lp-rows: 7')
		const cells = wrapper.findAll('[data-testid="public-dashboard-cell"]')
		expect(cells.map((c) => c.attributes('data-placement-id'))).toEqual(['1', '2', '3'])
		const mail = cells[1].attributes('style')
		expect(mail).toContain('--lp-x: 8')
		expect(mail).toContain('--lp-y: 0')
		expect(mail).toContain('--lp-w: 4')
		expect(mail).toContain('--lp-h: 5')
		wrapper.unmount()
	})

	it('lets a greeting row be the header, as the dashboard page does', async () => {
		const withGround = {
			...VANDAAG,
			placements: [{ id: 9, widgetId: 'header', gridX: 0, gridY: 0, gridWidth: 12, gridHeight: 2, content: { ground: true, text: 'Goedemorgen' } }],
		}
		serve([withGround])
		const wrapper = mount(KioskPlayerView, { props: { token: 'tok' } })
		await flushPromises()
		expect(wrapper.find('[data-testid="dashboard-page-header"]').exists()).toBe(false)
		expect(wrapper.text()).toContain('Goedemorgen')
		wrapper.unmount()
	})
})

describe('KioskPlayerView sign-in state (REQ-KIOSK-009)', () => {
	it('keeps the card and heading of a widget that needs a login and says a sign-in shows it', async () => {
		serve([VANDAAG])
		const wrapper = mount(KioskPlayerView, { props: { token: 'tok' } })
		await flushPromises()
		const cells = wrapper.findAll('[data-testid="public-dashboard-cell"]')
		for (const [index, title] of [[1, 'Ongelezen mail'], [2, 'Mijn zaken']]) {
			const cell = cells[index]
			expect(cell.find('.public-share-view__widget-title').text()).toBe(title)
			const state = cell.find('[data-testid="public-widget-signin"]')
			expect(state.exists()).toBe(true)
			expect(state.text()).toContain('Sign in to see this')
			expect(state.find('button, form, input').exists()).toBe(false)
		}
		expect(cells[0].find('[data-testid="public-widget-signin"]').exists()).toBe(false)
		expect(cells[0].text()).toContain('Hallo')
		wrapper.unmount()
	})

	it('heads a card without its own title with the catalogue name the server sends', async () => {
		const named = {
			...VANDAAG,
			placements: [{ id: 7, widgetId: 'activity', gridX: 0, gridY: 0, gridWidth: 4, gridHeight: 4, catalogueTitle: 'Recent activity' }],
		}
		serve([named])
		const wrapper = mount(KioskPlayerView, { props: { token: 'tok' } })
		await flushPromises()
		const cell = wrapper.find('[data-testid="public-dashboard-cell"]')
		expect(cell.find('.public-share-view__widget-title').text()).toBe('Recent activity')
		expect(cell.find('[data-testid="public-widget-signin"]').exists()).toBe(true)
		wrapper.unmount()
	})
})
