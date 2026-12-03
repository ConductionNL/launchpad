/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest unit tests for the behaviour of `WorkspaceApp.vue` beyond its
 * chrome: the `/dashboards/:id` route parameter selecting a dashboard,
 * creating a first dashboard from the empty state (and logging a failure),
 * which footer the active dashboard resolves to, and the org navigation rail.
 *
 * The two stores and the logger are doubled; child components are stubbed.
 */

import { mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'
import WorkspaceApp from '../WorkspaceApp.vue'

const dashboardStore = {
	activeDashboardId: null,
	openDashboard: vi.fn(),
	createDashboard: vi.fn(),
}
const logged = []

vi.mock('../../stores/dashboard.js', () => ({
	useDashboardStore: () => dashboardStore,
}))
vi.mock('../../utils/logger.js', () => ({
	logger: { error: (...args) => logged.push(args) },
}))

/**
 * Mount the shell.
 *
 * @param {object} options The options
 * @param {object} [options.provide] Injected initial state
 * @param {object} [options.route] The current route
 * @return {object} The wrapper
 */
function mountShell({ provide = {}, route = { params: {} } } = {}) {
	return mount(WorkspaceApp, {
		global: {
			provide,
			mocks: { $route: route },
			stubs: {
				Views: { name: 'Views', render: () => h('div', { class: 'views-stub' }) },
				DashboardFooter: { name: 'DashboardFooter', props: ['footer', 'locale'], render: () => null },
				StartPageMenu: true,
				TileSidePanel: true,
				NcButton: {
					name: 'NcButton',
					emits: ['click'],
					render() {
						return h('button', { class: this.$attrs.class, onClick: () => this.$emit('click') })
					},
				},
				MenuIcon: true,
			},
		},
	})
}

const footerOf = (wrapper) => wrapper.findComponent({ name: 'DashboardFooter' }).props('footer')

beforeEach(() => {
	vi.clearAllMocks()
	logged.length = 0
	dashboardStore.activeDashboardId = null
	dashboardStore.activeDashboard = null
	document.documentElement.removeAttribute('data-page-name')
})

describe('WorkspaceApp page name', () => {
	const pageName = () => document.documentElement.getAttribute('data-page-name')

	it('names the page after the dashboard its address opens', () => {
		dashboardStore.activeDashboardId = 'b'
		dashboardStore.activeDashboard = { id: 'b', name: 'Dashboard' }
		const wrapper = mountShell({ route: { params: { id: 'b' } } })

		expect(pageName()).toBe('Dashboard')
		wrapper.unmount()
		expect(pageName()).toBe(null)
	})

	it('names the page after the dashboard its uuid opens', () => {
		dashboardStore.activeDashboardId = 7
		dashboardStore.activeDashboard = { id: 7, uuid: '3f6b2d84-7c1e-4a09-b5d2-6e8f0a1c0d03', name: 'Dashboard' }
		const wrapper = mountShell({ route: { params: { id: '3f6b2d84-7c1e-4a09-b5d2-6e8f0a1c0d03' } } })

		expect(pageName()).toBe('Dashboard')
		wrapper.unmount()
	})

	it('names nothing on the start page', () => {
		dashboardStore.activeDashboardId = 'b'
		dashboardStore.activeDashboard = { id: 'b', name: 'Start' }
		mountShell().unmount()
		const wrapper = mountShell()

		expect(pageName()).toBe(null)
		wrapper.unmount()
	})

	it('names the page after the dashboard its slug address resolves to', () => {
		const uuid = '3f6b2d84-7c1e-4a09-b5d2-6e8f0a1c0d03'
		dashboardStore.activeDashboard = { id: 7, uuid, name: 'Dashboard' }
		const wrapper = mountShell({
			provide: { activeDashboardId: uuid, deepLinkPath: '/demo-kcc' },
			route: { params: { pathMatch: ['demo-kcc'] } },
		})

		expect(pageName()).toBe('Dashboard')
		wrapper.unmount()
		expect(pageName()).toBe(null)
	})

	it('names the page after a nested slug address', () => {
		const uuid = 'u-1'
		dashboardStore.activeDashboard = { id: 7, uuid, name: 'Q1' }
		const wrapper = mountShell({
			provide: { activeDashboardId: uuid, deepLinkPath: '/finance/q1/' },
			route: { params: { pathMatch: ['finance', 'q1'] } },
		})

		expect(pageName()).toBe('Q1')
		wrapper.unmount()
	})

	it('names nothing on an address the server did not resolve', () => {
		const uuid = 'u-1'
		dashboardStore.activeDashboard = { id: 7, uuid, name: 'Vandaag' }
		const wrapper = mountShell({
			provide: { activeDashboardId: uuid, deepLinkPath: '/vandaag' },
			route: { params: { pathMatch: ['start'] } },
		})

		expect(pageName()).toBe(null)
		wrapper.unmount()
	})

	it('names nothing on a slug address while another dashboard is open', () => {
		dashboardStore.activeDashboard = { id: 8, uuid: 'other', name: 'Team' }
		const wrapper = mountShell({
			provide: { activeDashboardId: 'u-1', deepLinkPath: '/demo-kcc' },
			route: { params: { pathMatch: ['demo-kcc'] } },
		})

		expect(pageName()).toBe(null)
		wrapper.unmount()
	})

	it('names nothing on the start page even when the server knows the slug', () => {
		dashboardStore.activeDashboard = { id: 7, uuid: 'u-1', name: 'Vandaag' }
		const wrapper = mountShell({ provide: { activeDashboardId: 'u-1', deepLinkPath: '/vandaag' } })

		expect(pageName()).toBe(null)
		wrapper.unmount()
	})

	it('names nothing while another dashboard than the addressed one is open', () => {
		dashboardStore.activeDashboardId = 'a'
		dashboardStore.activeDashboard = { id: 'a', name: 'Team' }
		const wrapper = mountShell({ route: { params: { id: 'b' } } })

		expect(pageName()).toBe(null)
		wrapper.unmount()
	})
})

describe('WorkspaceApp route parameter', () => {
	it('switches to the dashboard the route names', () => {
		dashboardStore.activeDashboardId = 'a'
		mountShell({ route: { params: { id: 'b' } } })

		expect(dashboardStore.openDashboard).toHaveBeenCalledWith('b')
	})

	it('does not switch to the dashboard that is already active, compared as text', () => {
		dashboardStore.activeDashboardId = 7
		mountShell({ route: { params: { id: '7' } } })

		expect(dashboardStore.openDashboard).not.toHaveBeenCalled()
	})

	it('does nothing without a dashboard in the route', () => {
		for (const id of [undefined, null, '']) {
			mountShell({ route: { params: { id } } }).unmount()
		}

		expect(dashboardStore.openDashboard).not.toHaveBeenCalled()
	})
})

describe('WorkspaceApp first dashboard', () => {
	it('creates a first dashboard from the empty state', async () => {
		dashboardStore.createDashboard.mockResolvedValue({})
		const wrapper = mountShell({ provide: { allowUserDashboards: true } })

		await wrapper.find('.workspace-shell__empty-cta').trigger('click')

		expect(dashboardStore.createDashboard).toHaveBeenCalledWith({ name: 'My workspace', widgets: 'starters' })
		expect(logged).toEqual([])
		wrapper.unmount()
	})

	it('creates an empty first dashboard from Start empty', async () => {
		dashboardStore.createDashboard.mockResolvedValue({})
		const wrapper = mountShell({ provide: { allowUserDashboards: true } })

		await wrapper.find('.workspace-shell__empty-blank').trigger('click')

		expect(dashboardStore.createDashboard).toHaveBeenCalledWith({ name: 'My workspace', widgets: 'none' })
		wrapper.unmount()
	})

	it('logs a first dashboard that cannot be created', async () => {
		const failure = new Error('quota')
		dashboardStore.createDashboard.mockRejectedValue(failure)
		const wrapper = mountShell({ provide: { allowUserDashboards: true } })

		await wrapper.vm.onCreateFirstDashboard()

		expect(logged).toEqual([['[WorkspaceApp] Failed to create first dashboard:', failure]])
		wrapper.unmount()
	})
})

describe('WorkspaceApp active dashboard', () => {
	const instanceFooter = { text: 'Instance footer' }

	it('uses the instance footer without an active dashboard', () => {
		const wrapper = mountShell({ provide: { effectiveFooter: instanceFooter } })

		expect(footerOf(wrapper)).toEqual(instanceFooter)
		expect(wrapper.findComponent({ name: 'DashboardFooter' }).props('locale')).toBe('en')
		wrapper.unmount()
	})

	it('uses the active dashboard\'s own footer, even when it hides the footer', () => {
		const own = { text: 'Team footer' }
		const withOwn = mountShell({
			provide: { activeDashboardId: 'u1', effectiveFooter: instanceFooter, userDashboards: [{ id: 'u1', name: 'Mine', effectiveFooter: own }] },
		})
		expect(footerOf(withOwn)).toEqual(own)
		withOwn.unmount()

		const hidden = mountShell({
			provide: { activeDashboardId: 'g1', effectiveFooter: instanceFooter, groupDashboards: [null, { id: 'g1', name: 'Team', effectiveFooter: null }] },
		})
		expect(footerOf(hidden)).toBeNull()
		hidden.unmount()
	})

	it('falls back to the instance footer when the dashboard has none or is unknown', () => {
		for (const dashboards of [[{ id: 'u1', name: 'Mine' }], []]) {
			const wrapper = mountShell({
				provide: { activeDashboardId: 'u1', effectiveFooter: instanceFooter, userDashboards: dashboards },
			})
			expect(footerOf(wrapper)).toEqual(instanceFooter)
			wrapper.unmount()
		}
	})
})

describe('WorkspaceApp without the organisation menu rail', () => {
	/** @spec openspec/changes/archive/2026-11-30-menu-widget/tasks.md#task-6 */
	it('renders no rail beside the dashboard, the menu is a widget on it', () => {
		const wrapper = mountShell()

		expect(wrapper.find('nav').exists()).toBe(false)
		expect(wrapper.classes()).toEqual(['workspace-shell'])
		wrapper.unmount()
	})
})
