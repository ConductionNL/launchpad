/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * LaunchPad's navigation entries (runtime-shell REQ-SHELL-009, REQ-SHELL-020).
 *
 * Which route hides the panel is App.hideMenu.spec.js. Here: the route-no-loss
 * rule (every entry the panel shows has a destination in the canvas More
 * menu, and every router destination is a page the app declares) and the
 * panel's sections.
 */

import { mount } from '@vue/test-utils'
import fs from 'node:fs'
import path from 'node:path'
import { createPinia } from 'pinia'
import { describe, expect, it, vi } from 'vitest'

vi.mock('@conduction/nextcloud-vue', () => ({
	CnAppRoot: {
		name: 'CnAppRoot',
		props: ['hideMenu', 'pageGround'],
		template:
			'<div><slot v-if="!hideMenu" name="menu"><nav data-testid="cn-nav" /></slot><main /><slot name="header-actions" /></div>',
	},
	// The user settings dialog's library sections (src/views/settings/UserSettings.vue).
	CnCredentials: { name: 'CnCredentials', template: '<div />' },
	CnNotificationPreferences: {
		name: 'CnNotificationPreferences',
		template: '<div />',
	},
}))
vi.mock('../services/iconCatalogue.js', () => ({
	ICON_CATALOGUE: [],
	LAZY_ICON_CATALOGUE: [],
	loadIconCatalogue: () => Promise.resolve([]),
}))

import App, { panelEntriesFor } from '../App.vue'
import {
	isExternal,
	resolveMenuItem,
	settingsMenuItems,
	startPageSections,
} from '../components/Workspace/moreMenuItems.js'
import bundledStub from '../manifest.json'
import { routesFromManifest } from '../utils/manifestRoutes.js'
import { applyManifestFragments } from '../utils/mergeManifestFragments.js'

/**
 * The manifest main.js builds: the bundled stub with every fragment
 * merged, read from disk because `require.context` is webpack-only.
 *
 * @return {object} The merged manifest.
 */
function mergedManifest() {
	const dir = path.resolve(__dirname, '../manifest.d')
	const fragments = fs
		.readdirSync(dir)
		.filter((name) => name.endsWith('.json'))
		.sort()
		.map((name) => JSON.parse(fs.readFileSync(path.join(dir, name), 'utf8')))
	return applyManifestFragments(bundledStub, fragments)
}

function mountApp({ routeName, permissions = ['user'] }) {
	return mount(App, {
		props: {
			manifest: mergedManifest(),
			registry: {},
			pageTypes: {},
			permissions,
		},
		global: {
			plugins: [createPinia()],
			mocks: { $route: { name: routeName } },
		},
	})
}

describe('App on the page ground (REQ-SHELL-012)', () => {
	it('asks the root to draw its pages on the page ground', () => {
		const wrapper = mountApp({ routeName: 'Workspace' })
		expect(
			wrapper.findComponent({ name: 'CnAppRoot' }).props('pageGround'),
		).toBe(true)
	})
})

describe('Route no loss: every panel destination stays reachable', () => {
	const manifest = mergedManifest()
	const routeNames = new Set(
		routesFromManifest(manifest, {})
			.map((r) => r.name)
			.filter(Boolean),
	)

	/**
	 * What CnAppNav renders from this manifest for a permission set: every
	 * entry in a panel section whose permission the account holds. The
	 * panel's own filter, restated here so this test does not pass by
	 * agreeing with `panelEntriesFor` on a wrong answer.
	 *
	 * @param {string[]} permissions The account's permissions.
	 * @return {object[]} The entries.
	 */
	function panelWouldShow(permissions) {
		return manifest.menu.filter(
			(item) =>
				['main', 'footer', 'settings'].includes(item.section ?? 'main')
				&& (!item.permission || permissions.includes(item.permission)),
		)
	}

	it.each([
		['a member', ['user']],
		['an administrator', ['user', 'admin']],
	])('offers %s every entry the panel would have shown', (_who, permissions) => {
		const shown = panelWouldShow(permissions)
		expect(shown.length).toBeGreaterThan(0)
		const offered = panelEntriesFor(manifest, permissions)
		expect(offered.map((e) => e.id).sort()).toEqual(
			shown.map((e) => e.id).sort(),
		)
		for (const entry of offered) {
			const item = resolveMenuItem(entry, () => {})
			expect(item, `${entry.id} has no destination`).not.toBeNull()
			if (item.to) {
				expect(
					routeNames.has(item.to.name),
					`${entry.id} -> ${item.to.name}`,
				).toBe(true)
			} else {
				expect(Boolean(item.href || item.onClick)).toBe(true)
			}
		}
	})

	it.each([
		['a member', ['user'], false],
		['an administrator', ['user', 'admin'], true],
	])(
		"puts every entry under More's Settings for %s, but the two offered elsewhere",
		(_who, permissions, isAdmin) => {
			const entries = panelEntriesFor(manifest, permissions)
			const chrome = {
				railSuppressed: true,
				entries,
				isAdmin,
				includePersonalSettings: true,
			}
			const ids = settingsMenuItems(startPageSections(chrome, () => {})).map(
				(item) => item.id,
			)
			// The Dashboards group stands in for the dashboards entry, and the
			// admin settings link for the admin settings route.
			const elsewhere = ['dashboards', 'admin-settings']
			for (const entry of entries.filter((e) => !elsewhere.includes(e.id))) {
				expect(ids, `${entry.id} is not under Settings`).toContain(entry.id)
			}
			expect(ids.includes('admin-settings-link')).toBe(isAdmin)
			expect(ids[0]).toBe('personal-settings')
		},
	)

	it('hides the admin entries from a member, as the panel does', () => {
		const ids = panelEntriesFor(manifest, ['user']).map((e) => e.id)
		expect(ids).not.toContain('admin-settings')
		expect(ids).not.toContain('admin-templates')
		expect(ids).toContain('Documentation')
		expect(ids).toContain('StoreMenu')
		expect(ids).toContain('ReportsMenu')
		expect(ids).toContain('FeaturesRoadmapMenu')
	})

	it('keeps Dashboards the only main entry, with Documentation first in the footer', () => {
		const entries = panelEntriesFor(manifest, ['user', 'admin'])
		const of = (section) =>
			entries.filter((e) => (e.section ?? 'main') === section).map((e) => e.id)
		expect(of('main')).toEqual(['dashboards'])
		expect(of('footer')[0]).toBe('Documentation')
		expect(of('footer')).toContain('FeaturesRoadmapMenu')
	})

	it("puts Marketplace, Templates, Reports and Flows in the Settings foldout, in the More menu's order", () => {
		const entries = panelEntriesFor(manifest, ['user', 'admin'])
		const settings = entries
			.filter((e) => e.section === 'settings')
			.map((e) => e.id)
		expect(settings.slice(0, 4)).toEqual([
			'StoreMenu',
			'admin-templates',
			'ReportsMenu',
			'FlowsMenu',
		])
		// REQ-SHELL-020: Marketplace left the footer for the foldout.
		expect(
			entries.filter((e) => e.section === 'footer').map((e) => e.id),
		).not.toContain('StoreMenu')
	})

	it.each([
		['DashboardsReport', '/reports/dashboards', 'Reports'],
		['ReportLibrary', '/reports/library', 'Reports'],
		['FlowDetail', '/flows/:id', 'Flows'],
	])(
		"places the %s page below its menu entry's route, so CnAppNav marks that entry",
		(pageId, path, parentId) => {
			const page = manifest.pages.find((p) => p.id === pageId)
			const parent = manifest.pages.find((p) => p.id === parentId)
			expect(page.route).toBe(path)
			expect(page.route.startsWith(parent.route + '/')).toBe(true)
			expect(manifest.menu.some((e) => e.route === parentId)).toBe(true)
		},
	)

	it('opens a scheme-prefixed link in a new tab and an app path in the same one', () => {
		expect(isExternal('https://launchpad.conduction.nl')).toBe(true)
		expect(isExternal('/index.php/settings/admin/launchpad')).toBe(false)
		expect(
			resolveMenuItem({ id: 'x', label: 'X', href: 'https://a.b' }, null)
				.external,
		).toBe(true)
	})

	it('resolves an action entry to a button only when the opener exists', () => {
		const entry = {
			id: 'me',
			label: 'Me',
			action: 'user-settings',
			route: 'ignored',
		}
		expect(resolveMenuItem(entry, null)).toBeNull()
		const open = () => {}
		expect(resolveMenuItem(entry, open)).toMatchObject({ onClick: open })
	})
})
