/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The runtime manifest's dashboard entries, linked to a route the router has.
 *
 * `GET /api/manifest` (ManifestController) contributes one page
 * (`dashboard-<slug>`, route `/<slug>`) and one menu entry per OpenRegister
 * dashboard the user owns or was granted. The router, though, is built once at
 * boot from the bundled manifest (`routesFromManifest` in main.js), so those
 * page ids are never route names. A menu entry naming one made every
 * `NcAppNavigationItem` render throw vue-router's MATCHER_NOT_FOUND, logged as
 * a console error per entry on every page load, and the entry led nowhere.
 *
 * The bundled `dashboard-detail` route (`/dashboards/:id`) opens a dashboard
 * by id, uuid or slug, so a runtime dashboard entry links there with its slug.
 * A runtime entry that names neither a known route nor a runtime dashboard
 * page is left out: it cannot be followed.
 */

const DASHBOARD_DETAIL = 'dashboard-detail'

/**
 * Link the runtime menu entries to routes the router knows.
 *
 * @param {object[]} runtimeMenu The runtime manifest's menu entries.
 * @param {object[]} runtimePages The runtime manifest's pages.
 * @param {object[]} bundledPages The bundled manifest's pages, which are the router's routes.
 * @return {object[]} The runtime menu entries that can be followed, each naming a known route.
 * @spec openspec/specs/runtime-or-consumption/spec.md
 */
export function linkRuntimeMenu(runtimeMenu, runtimePages, bundledPages) {
	const routeNames = new Set(
		(bundledPages ?? []).map((page) => page?.id).filter(Boolean),
	)
	const dashboardSlugs = new Map()
	for (const page of runtimePages ?? []) {
		if (
			page?.type === 'dashboard'
			&& typeof page.id === 'string'
			&& typeof page.route === 'string'
		) {
			const slug = page.route.replace(/^\/+/, '')
			if (slug !== '' && !slug.includes('/') && !slug.includes(':')) {
				dashboardSlugs.set(page.id, slug)
			}
		}
	}

	const linked = []
	for (const entry of runtimeMenu ?? []) {
		if (!entry) {
			continue
		}
		if (
			!entry.route
			|| entry.href
			|| entry.action
			|| routeNames.has(entry.route)
		) {
			linked.push(entry)
			continue
		}
		const slug = dashboardSlugs.get(entry.route)
		if (slug !== undefined && routeNames.has(DASHBOARD_DETAIL)) {
			linked.push({ ...entry, route: DASHBOARD_DETAIL, params: { id: slug } })
		}
	}
	return linked
}
