/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * PublicDashboardGrid on a screen (`screen`): the dashboard page's geometry,
 * and a widget that needs a login keeps its card and heading and shows its
 * sign-in state (dashboard-kiosk-mode REQ-KIOSK-001, REQ-KIOSK-009, board
 * LpKiosk).
 *
 * @spec openspec/changes/archive/2026-11-29-kiosk-looks-like-the-dashboard/specs/dashboard-kiosk-mode/spec.md#requirement-req-kiosk-009-a-widget-that-needs-a-login-shows-its-sign-in-state-on-a-screen
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import PublicDashboardGrid from '../PublicDashboardGrid.vue'

vi.mock('@nextcloud/l10n', () => ({ translate: (_app, text) => text }))

const PLACEMENTS = [
	{ id: 1, widgetId: 'nc-widget', customTitle: 'Ongelezen mail', gridX: 0, gridY: 0, gridWidth: 3, gridHeight: 7 },
	{ id: 2, widgetId: 'label', gridX: 3, gridY: 0, gridWidth: 3, gridHeight: 2, content: { label: 'Kantine' } },
]

/**
 * @param {object} props Extra props.
 * @return {object} The mounted grid.
 */
function mountGrid(props = {}) {
	return mount(PublicDashboardGrid, { props: { placements: PLACEMENTS, ...props } })
}

describe('PublicDashboardGrid on a screen', () => {
	it('shows the sign-in state under the widget\'s own heading, in its card', () => {
		const wrapper = mountGrid({ screen: true })
		const cell = wrapper.find('[data-placement-id="1"]')
		expect(cell.find('.public-share-view__widget-title').text()).toBe('Ongelezen mail')
		const state = cell.find('[data-testid="kiosk-signin-state"]')
		expect(state.exists()).toBe(true)
		// Plain text, not a live region: the screen's only status is the reconnect note.
		expect(state.attributes('role')).toBeUndefined()
		expect(state.text()).toContain('Sign in to see this')
		expect(state.findAll('button, a, input, form')).toHaveLength(0)
		expect(cell.text()).not.toContain('only visible to signed-in users')
	})

	it('keeps the card at its place and size on the grid', () => {
		const wrapper = mountGrid({ screen: true })
		const style = wrapper.find('[data-placement-id="1"]').element.style
		expect(style.gridColumn).toBe('1 / span 3')
		expect(style.gridRow).toBe('1 / span 7')
		expect(wrapper.find('.public-dashboard-grid').classes()).toContain('public-dashboard-grid--screen')
	})

	it('gives a widget without a position its rows on a screen', () => {
		const wrapper = mount(PublicDashboardGrid, {
			props: { screen: true, placements: [{ id: 3, widgetId: 'calendar', gridWidth: 4, gridHeight: 5 }] },
		})
		const style = wrapper.find('[data-placement-id="3"]').element.style
		expect(style.gridColumn).toBe('span 4')
		expect(style.gridRow).toBe('span 5')
	})

	it('shows a widget for everyone as before', () => {
		const wrapper = mountGrid({ screen: true })
		expect(wrapper.find('[data-placement-id="2"]').text()).toContain('Kantine')
		expect(wrapper.find('[data-placement-id="2"] [data-testid="kiosk-signin-state"]').exists()).toBe(false)
	})

	it('keeps the public share wording off a screen', () => {
		const wrapper = mountGrid()
		expect(wrapper.find('[data-testid="kiosk-signin-state"]').exists()).toBe(false)
		expect(wrapper.find('[data-placement-id="1"]').text()).toContain('only visible to signed-in users')
	})
})
