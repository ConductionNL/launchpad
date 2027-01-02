/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { describe, expect, it } from 'vitest'
import bundledStub from '../../manifest.json'
import { routesFromManifest } from '../manifestRoutes.js'
import { linkRuntimeMenu } from '../runtimeDashboardMenu.js'

const UUID = 'e7ca0df0-ba08-4f3d-9452-89966249f71c'
const runtimePages = [
	{ id: `dashboard-${UUID}`, route: `/${UUID}`, type: 'dashboard', title: 'Team' },
]
const runtimeEntry = {
	id: `menu-${UUID}`,
	label: 'Team',
	route: `dashboard-${UUID}`,
	order: 0,
	icon: 'ViewDashboardOutline',
}

describe('linkRuntimeMenu', () => {
	it('links a runtime dashboard entry to the dashboard-detail route with its slug', () => {
		expect(
			linkRuntimeMenu([runtimeEntry], runtimePages, bundledStub.pages),
		).toEqual([
			{ ...runtimeEntry, route: 'dashboard-detail', params: { id: UUID } },
		])
	})

	it('names only routes the router has: the bundled pages and the dashboard-by-id route', () => {
		const routeNames = new Set(
			routesFromManifest(bundledStub, { render: () => null })
				.map((route) => route.name)
				.filter(Boolean),
		)
		for (const entry of linkRuntimeMenu(
			[runtimeEntry],
			runtimePages,
			bundledStub.pages,
		)) {
			expect(routeNames.has(entry.route)).toBe(true)
		}
	})

	it('leaves out an entry whose route is neither a known route nor a runtime dashboard', () => {
		expect(
			linkRuntimeMenu(
				[{ id: 'x', label: 'X', route: 'dashboard-gone' }],
				runtimePages,
				bundledStub.pages,
			),
		).toEqual([])
	})

	it('keeps entries that already name a known route, an href or no route', () => {
		const entries = [
			{ id: 'a', label: 'Store', route: 'Store' },
			{ id: 'b', label: 'Docs', href: 'https://example.org' },
			{ id: 'c', label: 'Plain' },
		]
		expect(linkRuntimeMenu(entries, runtimePages, bundledStub.pages)).toEqual(
			entries,
		)
	})

	it('answers an empty list for a runtime manifest without a menu', () => {
		expect(linkRuntimeMenu(undefined, undefined, bundledStub.pages)).toEqual([])
	})
})
