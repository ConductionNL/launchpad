/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin page in Nextcloud's settings framework: the open tab is the URL
 * fragment, a former tab's fragment opens its host tab at that section, and
 * only the held tabs show (admin-settings REQ-ADM-032, REQ-ADM-034).
 *
 * @spec openspec/changes/archive/2026-11-28-admin-page-in-nextcloud-settings/specs/admin-settings/spec.md#requirement-the-admin-page-lives-in-nextclouds-settings-framework-req-adm-036
 */

import { describe, expect, it, vi } from 'vitest'
import {
	ADMIN_TABS,
	adminPageUrl,
	adminTab,
	FOLDED_ADMIN_TABS,
	heldTab,
	heldTabs,
	parseAdminFragment,
	renamedAdminFragment,
} from '../../utils/adminPage.js'

vi.mock('@nextcloud/router', async (importOriginal) => ({
	...(await importOriginal()),
	generateUrl: (path) => `/index.php${path}`,
}))
vi.mock('../../components/admin/AdminSettings.vue', () => ({
	default: { name: 'AdminSettings', render: () => null },
}))

const { default: AdminRoot } = await import('../AdminRoot.vue')

describe('admin page address', () => {
	it("lists the tabs in the boards' order, Announcements second and Security after Sharing", () => {
		expect(ADMIN_TABS).toHaveLength(13)
		expect(ADMIN_TABS.indexOf('security')).toBe(
			ADMIN_TABS.indexOf('sharing') + 1,
		)
		expect(ADMIN_TABS).not.toContain('org-navigation')
		expect(ADMIN_TABS.slice(0, 3)).toEqual([
			'general',
			'announcements',
			'templates',
		])
		for (const host of Object.values(FOLDED_ADMIN_TABS)) {
			expect(ADMIN_TABS).toContain(host)
		}
	})

	it('reads the tab and section from the fragment', () => {
		expect(parseAdminFragment('#sharing')).toEqual({
			tab: 'sharing',
			section: '',
		})
		expect(parseAdminFragment('#embeds')).toEqual({
			tab: 'security',
			section: 'embeds',
		})
		expect(parseAdminFragment('#app-catalogue')).toEqual({
			tab: 'security',
			section: 'app-catalogue',
		})
		// menu-widget task 6: the former Organisation menu tab opens General.
		expect(parseAdminFragment('#org-navigation')).toEqual({
			tab: 'general',
			section: 'org-navigation',
		})
		expect(parseAdminFragment('#operations')).toEqual({
			tab: 'controls',
			section: '',
		})
		expect(parseAdminFragment('#versioning-audit')).toEqual({
			tab: 'versions-analytics',
			section: '',
		})
		expect(parseAdminFragment('#announcements/abc/receipts')).toEqual({
			tab: 'announcements',
			section: '',
		})
		expect(parseAdminFragment('')).toEqual({ tab: 'general', section: '' })
		expect(parseAdminFragment('#constructor')).toEqual({
			tab: 'general',
			section: '',
		})
		expect(adminTab('toString')).toBe('general')
	})

	it('links to the settings page with the tab in the fragment and a query before it', () => {
		expect(adminPageUrl()).toBe('/index.php/settings/admin/launchpad#general')
		expect(adminPageUrl('templates')).toBe(
			'/index.php/settings/admin/launchpad#templates',
		)
		expect(adminPageUrl('embeds', 'embedType=widget&embedId=5')).toBe(
			'/index.php/settings/admin/launchpad?embedType=widget&embedId=5#embeds',
		)
		expect(adminPageUrl('nonsense')).toBe(
			'/index.php/settings/admin/launchpad#general',
		)
	})

	it('keeps the held tabs in the page order, every tab when none is sent', () => {
		expect(heldTabs(['templates', 'general'])).toEqual(['general', 'templates'])
		expect(heldTabs([])).toEqual(ADMIN_TABS)
		expect(heldTabs(undefined)).toEqual(ADMIN_TABS)
		expect(heldTab('sharing', ['announcements'])).toBe('announcements')
		expect(heldTab('announcements', ['announcements'])).toBe('announcements')
		expect(heldTab('general', [])).toBe('')
	})
})

describe('AdminRoot', () => {
	const ctx = (hash, adminTabs = []) => {
		const c = { hash, adminTabs }
		c.tabs = AdminRoot.computed.tabs.call(c)
		c.currentTab = AdminRoot.computed.currentTab.call(c)
		c.currentSection = AdminRoot.computed.currentSection.call(c)
		return c
	}

	it("opens the fragment's tab, and a folded tab at its section", () => {
		expect(ctx('#sharing').currentTab).toBe('sharing')
		const embeds = ctx('#embeds')
		expect(embeds.currentTab).toBe('security')
		expect(embeds.currentSection).toBe('embeds')
	})

	it('hands the tab pill counts from the initial state to the page, none by default', () => {
		expect(AdminRoot.inject.adminTabCounts).toMatchObject({
			from: 'adminTabCounts',
		})
		expect(AdminRoot.inject.adminTabCounts.default()).toEqual({})
	})

	it('shows an announcements manager only the Announcements tab', () => {
		const manager = ctx('#sharing', ['announcements'])
		expect(manager.tabs).toEqual(['announcements'])
		expect(manager.currentTab).toBe('announcements')
	})

	it('names the fragments after the tabs, the former names still opening them (REQ-ADM-036)', () => {
		expect(ADMIN_TABS).toContain('versions-analytics')
		expect(ADMIN_TABS).toContain('controls')
		expect(ADMIN_TABS).not.toContain('operations')
		expect(renamedAdminFragment('#operations')).toBe('#controls')
		expect(renamedAdminFragment('versioning-audit/section-x')).toBe(
			'#versions-analytics/section-x',
		)
		expect(renamedAdminFragment('#sharing/section-dashboard-registry')).toBe(
			'#sharing/section-dashboard-registry',
		)
		expect(renamedAdminFragment('')).toBe('')
	})

	it('leaves writing the open tab to the shell and only follows it', () => {
		const pushState = vi.spyOn(globalThis.history, 'pushState')
		const c = ctx('#general')
		AdminRoot.methods.onTabChange.call(c, 'kiosk')
		expect(c.hash).toBe('#kiosk')
		expect(pushState).not.toHaveBeenCalled()
		expect(AdminRoot.methods.openTab).toBeUndefined()
	})

	it('puts a former tab name in the address under its current one', () => {
		const replaceState = vi.spyOn(globalThis.history, 'replaceState')
		globalThis.location.hash = '#operations'
		const c = {}
		AdminRoot.methods.renameFragment.call(c)
		expect(c.hash).toBe('#controls')
		expect(replaceState).toHaveBeenCalledWith(
			globalThis.history.state,
			'',
			'#controls',
		)
		replaceState.mockClear()
		globalThis.location.hash = '#sharing'
		AdminRoot.methods.renameFragment.call(c)
		expect(c.hash).toBe('#sharing')
		expect(replaceState).not.toHaveBeenCalled()
		globalThis.location.hash = ''
	})

	it('follows the fragment on Back and Forward', () => {
		const c = { hash: '' }
		c.renameFragment = AdminRoot.methods.renameFragment.bind(c)
		globalThis.location.hash = '#templates'
		AdminRoot.methods.onHashChange.call(c)
		expect(c.hash).toBe('#templates')
		globalThis.location.hash = ''
	})
})
