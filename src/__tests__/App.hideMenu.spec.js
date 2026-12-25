/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Which LaunchPad routes hide the app navigation (runtime-shell REQ-SHELL-009,
 * REQ-SHELL-020): only the dashboard canvas and a kiosk view. Every other page
 * renders the standard navigation and no floating More. The stand-in
 * `CnAppRoot` honours `hideMenu` as the library does.
 *
 * @spec openspec/changes/archive/2026-12-04-standard-navigation-on-app-pages/tasks.md#task-2.1
 */

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { afterEach, describe, expect, it, vi } from 'vitest'

const kiosk = vi.hoisted(() => ({ on: false }))

vi.mock('@conduction/nextcloud-vue', () => ({
	CnAppRoot: {
		name: 'CnAppRoot',
		props: ['hideMenu', 'pageGround'],
		template:
			'<div><slot v-if="!hideMenu" name="menu"><nav data-testid="cn-nav" /></slot><main /><div data-testid="header-actions"><slot name="header-actions" /></div></div>',
	},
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
vi.mock('../utils/kioskMode.js', async (importOriginal) => ({
	...(await importOriginal()),
	isKioskMode: () => kiosk.on,
}))

import App, { DASHBOARD_ROUTES } from '../App.vue'
import bundledStub from '../manifest.json'

function mountApp(routeName, route = { name: routeName }, router = undefined) {
	return mount(App, {
		props: {
			manifest: bundledStub,
			registry: {},
			pageTypes: {},
			permissions: ['user'],
		},
		global: {
			plugins: [createPinia()],
			mocks: { $route: route, ...(router ? { $router: router } : {}) },
		},
	})
}

const START_LOCATION = { name: undefined, path: '/', matched: [] }

/** The routes of the app's pages that are not the dashboard canvas. */
const APP_PAGES = [
	'Store',
	'Reports',
	'DashboardsReport',
	'Flows',
	'FlowDetail',
	'FeaturesRoadmap',
]

describe('App.hideMenu (REQ-SHELL-009, REQ-SHELL-020)', () => {
	afterEach(() => {
		kiosk.on = false
	})

	it('names the two canvas routes', () => {
		expect(DASHBOARD_ROUTES).toEqual(['Workspace', 'dashboard-detail'])
	})

	it.each(DASHBOARD_ROUTES)(
		'hides the navigation on the %s canvas route',
		(routeName) => {
			const wrapper = mountApp(routeName)
			expect(wrapper.vm.hideMenu).toBe(true)
			expect(
				wrapper.findComponent({ name: 'CnAppRoot' }).props('hideMenu'),
			).toBe(true)
			expect(wrapper.find('[data-testid="cn-nav"]').exists()).toBe(false)
			expect(wrapper.vm.chromeState.railSuppressed).toBe(true)
		},
	)

	it.each(APP_PAGES)(
		'renders the navigation and no floating More on the %s page',
		(routeName) => {
			const wrapper = mountApp(routeName)
			expect(wrapper.vm.hideMenu).toBe(false)
			expect(wrapper.find('[data-testid="cn-nav"]').exists()).toBe(true)
			expect(
				wrapper.find('[data-testid="launchpad-page-menu"]').exists(),
			).toBe(false)
			expect(wrapper.find('[data-testid="header-actions"]').text()).toBe('')
			expect(wrapper.findComponent({ name: 'StartPageMenu' }).exists()).toBe(
				false,
			)
		},
	)

	it('does not mount the navigation before the first route has resolved (#3435)', () => {
		// vue-router's start location: no name, nothing matched.
		const wrapper = mountApp(undefined, START_LOCATION, {
			isReady: () => new Promise(() => {}),
		})
		expect(wrapper.vm.hideMenu).toBe(true)
		expect(wrapper.find('[data-testid="cn-nav"]').exists()).toBe(false)
	})

	it('renders the navigation when the first navigation fails, so there is a way out', async () => {
		const wrapper = mountApp(undefined, START_LOCATION, {
			isReady: () => Promise.reject(new Error('chunk failed')),
		})
		await flushPromises()
		expect(wrapper.vm.hideMenu).toBe(false)
		expect(wrapper.find('[data-testid="cn-nav"]').exists()).toBe(true)
	})

	it('renders the navigation on a resolved route that has no name', () => {
		const wrapper = mountApp(undefined, {
			name: undefined,
			path: '/somewhere',
			matched: [{ path: '/:pathMatch(.*)*' }],
		})
		expect(wrapper.vm.hideMenu).toBe(false)
		expect(wrapper.find('[data-testid="cn-nav"]').exists()).toBe(true)
	})

	it.each([...DASHBOARD_ROUTES, 'Store'])(
		'hides the navigation in a kiosk view on %s',
		(routeName) => {
			kiosk.on = true
			const wrapper = mountApp(routeName)
			expect(wrapper.vm.hideMenu).toBe(true)
			expect(wrapper.find('[data-testid="cn-nav"]').exists()).toBe(false)
		},
	)
})
