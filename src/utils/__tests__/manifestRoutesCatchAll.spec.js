/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The catch-all keeps a dashboard's slug address (dashboard-deeplinking
 * REQ-DDL-003, REQ-DDL-006): it is an alias of the start page, not a
 * redirect that would rewrite the address to `/` in history.
 *
 * @spec openspec/specs/dashboard-deeplinking/spec.md
 */

import { describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { routesFromManifest } from '../manifestRoutes.js'

const component = { render: () => null }
const manifest = {
	pages: [
		{ id: 'Workspace', route: '/' },
		{ id: 'Store', route: '/store' },
	],
}

/**
 * A router over the given manifest, on memory history.
 *
 * @param {object} m The manifest.
 * @return {object} the router.
 */
function routerFor(m) {
	return createRouter({
		history: createMemoryHistory(),
		routes: routesFromManifest(m, component),
	})
}

describe('routesFromManifest catch-all', () => {
	it('serves a slug chain as the start page and keeps its address', async () => {
		const router = routerFor(manifest)
		await router.push('/team/sales')

		expect(router.currentRoute.value.name).toBe('Workspace')
		expect(router.currentRoute.value.fullPath).toBe('/team/sales')
	})

	it('still routes the declared pages to themselves', async () => {
		const router = routerFor(manifest)
		await router.push('/store')
		expect(router.currentRoute.value.name).toBe('Store')

		await router.push('/dashboards/7')
		expect(router.currentRoute.value.name).toBe('dashboard-detail')
	})

	it('registers one named route that opens a dashboard by id next to the start page', async () => {
		const routes = routesFromManifest(manifest, component)
		const detail = routes.filter((route) => route.name === 'dashboard-detail')

		expect(detail).toHaveLength(1)
		expect(detail[0].path).toBe('/dashboards/:id')
		expect(detail[0].component).toBe(
			routes.find((route) => route.name === 'Workspace').component,
		)
		expect(detail[0].props).toBe(true)
		expect(manifest.pages.some((page) => page.id === 'dashboard-detail')).toBe(
			false,
		)

		const router = routerFor(manifest)
		await router.push({ name: 'dashboard-detail', params: { id: '7' } })
		expect(router.currentRoute.value.fullPath).toBe('/dashboards/7')
	})

	it('carries the start page permission onto the dashboard route', () => {
		const routes = routesFromManifest(
			{
				pages: [
					{ id: 'Workspace', route: '/', permission: 'launchpad:use' },
				],
			},
			component,
		)

		expect(
			routes.find((route) => route.name === 'dashboard-detail').meta,
		).toEqual({ permission: 'launchpad:use' })
	})

	it('registers no dashboard route without a start page', () => {
		const routes = routesFromManifest(
			{ pages: [{ id: 'Store', route: '/store' }] },
			component,
		)

		expect(routes.some((route) => route.name === 'dashboard-detail')).toBe(false)
	})

	it('redirects to / when the manifest has no start page', async () => {
		const routes = routesFromManifest(
			{ pages: [{ id: 'Store', route: '/store' }] },
			component,
		)

		expect(routes.at(-1)).toEqual({ path: '/:pathMatch(.*)*', redirect: '/' })
	})
})
