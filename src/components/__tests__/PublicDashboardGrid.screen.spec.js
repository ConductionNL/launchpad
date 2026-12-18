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
import { resolveWidgetTitle } from '../../utils/widgetTitle.js'

vi.mock('@nextcloud/l10n', () => ({ translate: (_app, text) => text }))

/** The dashboard's card, drawn with its heading and its content. */
const CardStub = {
	name: 'CnWidgetWrapper',
	props: ['title', 'showTitle', 'chrome'],
	template:
		'<section class="card-stub"><h3 v-if="showTitle" class="card-stub__title">{{ title }}</h3><slot /></section>',
}

/** The dashboard's tile, keeping the fields it is handed. */
const TileStub = {
	name: 'CnDashTileWidget',
	props: ['content', 'placement'],
	template: '<div class="tile-stub" />',
}

const PLACEMENTS = [
	{
		id: 1,
		widgetId: 'nc-widget',
		customTitle: 'Ongelezen mail',
		gridX: 0,
		gridY: 0,
		gridWidth: 3,
		gridHeight: 7,
	},
	{
		id: 2,
		widgetId: 'label',
		gridX: 3,
		gridY: 0,
		gridWidth: 3,
		gridHeight: 2,
		content: { label: 'Kantine' },
	},
]

/**
 * @param {object} props Extra props.
 * @return {object} The mounted grid.
 */
function mountGrid(props = {}) {
	return mount(PublicDashboardGrid, {
		props: { placements: PLACEMENTS, ...props },
		global: { stubs: { CnWidgetWrapper: CardStub, CnDashTileWidget: TileStub } },
	})
}

describe('PublicDashboardGrid on a screen', () => {
	it("draws a section heading, which holds no one's data, instead of asking to sign in (board LpKiosk)", async () => {
		const wrapper = mountGrid({
			screen: true,
			placements: [
				{
					id: 3,
					widgetId: 'section-heading',
					gridX: 0,
					gridY: 0,
					gridWidth: 12,
					gridHeight: 1,
					content: {
						title: "Today's work",
						description: 'Mail, calendar, cases and work packages',
					},
				},
			],
		})
		await new Promise((resolve) => setTimeout(resolve, 0))
		await wrapper.vm.$nextTick()
		const cell = wrapper.find('[data-placement-id="3"]')
		expect(cell.find('[data-testid="kiosk-signin-state"]').exists()).toBe(false)
		await vi.waitFor(() =>
			expect(
				cell.find('[data-testid="section-heading-widget"]').exists(),
			).toBe(true),
		)
		expect(cell.text()).toContain("Today's work")
	})

	it("shows the sign-in state under the widget's own heading, in its card", () => {
		const wrapper = mountGrid({ screen: true })
		const cell = wrapper.find('[data-placement-id="1"]')
		const card = cell.findComponent(CardStub)
		expect(card.props('chrome')).toBe('nc-dashboard')
		expect(cell.find('.card-stub__title').text()).toBe('Ongelezen mail')
		const state = cell.find('[data-testid="kiosk-signin-state"]')
		expect(state.exists()).toBe(true)
		// Plain text, not a live region: the screen's only status is the reconnect note.
		expect(state.attributes('role')).toBeUndefined()
		expect(state.text()).toContain('Sign in to see this')
		expect(state.findAll('button, a, input, form')).toHaveLength(0)
		expect(cell.text()).not.toContain('only visible to signed-in users')
	})

	it("heads a card without its own title with the widget's name, as the dashboard does", () => {
		const files = {
			id: 4,
			widgetId: 'files',
			showTitle: 1,
			gridX: 0,
			gridY: 0,
			gridWidth: 12,
			gridHeight: 5,
		}
		const wrapper = mountGrid({ screen: true, placements: [files] })
		const title = wrapper
			.find('[data-placement-id="4"] .card-stub__title')
			.text()
		expect(title).toBe(resolveWidgetTitle(files, []))
		expect(title).not.toBe('Widget')
	})

	it("draws a tile with the dashboard's own tile and its fields", () => {
		const tile = {
			id: 5,
			widgetId: 'tile',
			tileType: 'preset',
			tileTitle: 'Sendent',
			tileIcon: '/img/sendent-white.svg',
			tileIconType: 'url',
			tileBackgroundColor: '#141B62',
			tileTextColor: '#ffffff',
			tileLinkType: 'url',
			tileLinkValue: 'https://sendent.nl',
			gridX: 0,
			gridY: 0,
			gridWidth: 2,
			gridHeight: 3,
			content: { mode: 'link' },
		}
		const wrapper = mountGrid({ screen: true, placements: [tile] })
		const drawn = wrapper.findComponent(TileStub)
		expect(drawn.exists()).toBe(true)
		expect(drawn.props('content')).toEqual({
			title: 'Sendent',
			icon: '/img/sendent-white.svg',
			iconType: 'url',
			backgroundColor: '#141B62',
			textColor: '#ffffff',
			linkType: 'url',
			linkValue: 'https://sendent.nl',
		})
		expect(wrapper.find('.public-share-view__tile').exists()).toBe(false)
	})

	it('draws a link tile that keeps its fields in its content as a tile, not as a sign-in card', () => {
		const tile = {
			id: 6,
			widgetId: 'tile',
			content: {
				mode: 'link',
				title: 'Intranet',
				icon: 'icon-link',
				iconType: 'class',
				linkType: 'url',
				linkValue: 'https://intra.example',
			},
			gridX: 0,
			gridY: 0,
			gridWidth: 2,
			gridHeight: 3,
		}
		const wrapper = mountGrid({ screen: true, placements: [tile] })
		expect(wrapper.findComponent(TileStub).props('content').title).toBe(
			'Intranet',
		)
		expect(wrapper.find('[data-testid="kiosk-signin-state"]').exists()).toBe(
			false,
		)
	})

	it('keeps the card at its place and size on the grid', () => {
		const wrapper = mountGrid({ screen: true })
		const style = wrapper.find('[data-placement-id="1"]').element.style
		expect(style.gridColumn).toBe('1 / span 3')
		expect(style.gridRow).toBe('1 / span 7')
		expect(wrapper.find('.public-dashboard-grid').classes()).toContain(
			'public-dashboard-grid--screen',
		)
	})

	it('gives a widget without a position its rows on a screen', () => {
		const wrapper = mount(PublicDashboardGrid, {
			props: {
				screen: true,
				placements: [
					{ id: 3, widgetId: 'calendar', gridWidth: 4, gridHeight: 5 },
				],
			},
		})
		const style = wrapper.find('[data-placement-id="3"]').element.style
		expect(style.gridColumn).toBe('span 4')
		expect(style.gridRow).toBe('span 5')
	})

	it('shows a widget for everyone as before', () => {
		const wrapper = mountGrid({ screen: true })
		expect(wrapper.find('[data-placement-id="2"]').text()).toContain('Kantine')
		expect(
			wrapper
				.find('[data-placement-id="2"] [data-testid="kiosk-signin-state"]')
				.exists(),
		).toBe(false)
	})

	it('keeps the public share wording off a screen', () => {
		const wrapper = mountGrid()
		expect(wrapper.find('[data-testid="kiosk-signin-state"]').exists()).toBe(
			false,
		)
		expect(wrapper.find('[data-placement-id="1"]').text()).toContain(
			'only visible to signed-in users',
		)
	})
})
