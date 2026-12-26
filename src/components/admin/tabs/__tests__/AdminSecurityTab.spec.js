/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Security tab mounts the cards of board LpAdminSecurity in its
 * order, with the embeds and the app catalogue as the sections an old
 * address scrolls to.
 *
 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-the-security-tab-clusters-what-reaches-outside-req-adm-039
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { h } from 'vue'
import AdminSecurityTab from '../AdminSecurityTab.vue'

const CARDS = [
	'AllowedSitesSettings',
	'DiscoverableServicesSettings',
	'AppCatalogueTab',
	'TileLaunchSettings',
	'EmbedsTab',
	'EmbedTelemetryToggle',
	'OfficeNetworksSettings',
]

/**
 * Mount the tab with every card stubbed.
 *
 * @return {import('@vue/test-utils').VueWrapper}
 */
function mountTab() {
	const stubs = {
		CnSettingsSection: {
			name: 'CnSettingsSection',
			props: ['name'],
			render() {
				return h(
					'div',
					{ 'data-section': this.name },
					this.$slots.default?.(),
				)
			},
		},
	}
	for (const name of CARDS) {
		stubs[name] = {
			name,
			props: ['groups'],
			render: () => h('div', { 'data-card': name }),
		}
	}
	return mount(AdminSecurityTab, {
		global: { provide: { allGroups: ['admin', 'ict'] }, stubs },
	})
}

describe('AdminSecurityTab', () => {
	it("mounts the cards in the board's order", () => {
		const wrapper = mountTab()
		expect(
			wrapper
				.findAll('[data-card]')
				.map((card) => card.attributes('data-card')),
		).toEqual(CARDS)
	})

	it('holds the embeds and app catalogue sections an old address opens', () => {
		const wrapper = mountTab()
		expect(
			wrapper
				.find(
					'[data-admin-section="embeds"][data-section="Embed tokens"] [data-card="EmbedsTab"]',
				)
				.exists(),
		).toBe(true)
		expect(
			wrapper
				.find(
					'[data-admin-section="app-catalogue"][data-card="AppCatalogueTab"]',
				)
				.exists(),
		).toBe(true)
		expect(
			wrapper.findComponent({ name: 'AppCatalogueTab' }).props('groups'),
		).toEqual(['admin', 'ict'])
	})
})
