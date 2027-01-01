/*!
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
 * The `dashboard-detail` route (`/dashboards/:id`, registered by `routesFromManifest`) opens a dashboard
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
	const routeNames = knownRouteNames(bundledPages ?? [])
	const dashboardSlugs = runtimeDashboardSlugs(runtimePages ?? [])
	return (runtimeMenu ?? [])
		.filter(Boolean)
		.map((entry) => linkedEntry(entry, { routeNames, dashboardSlugs }))
		.filter(Boolean)
}

/**
 * The router's route names: the bundled pages, plus the dashboard-by-id
 * route that routesFromManifest registers next to a start page.
 *
 * @param {object[]} pages The bundled manifest's pages.
 * @return {Set<string>}
 */
function knownRouteNames(pages) {
	const names = new Set(pages.map((page) => page?.id).filter(Boolean))
	if (pages.some((page) => page?.route === '/')) {
		names.add(DASHBOARD_DETAIL)
	}
	return names
}

/**
 * The slug of every runtime dashboard page, by page id.
 *
 * @param {object[]} pages The runtime manifest's pages.
 * @return {Map<string, string>}
 */
function runtimeDashboardSlugs(pages) {
	const slugs = new Map()
	for (const page of pages) {
		const slug = dashboardSlug(page)
		if (slug !== '') {
			slugs.set(page.id, slug)
		}
	}
	return slugs
}

/**
 * A runtime dashboard page's slug: its route without the leading slash, ''
 * for any other page or a route with more than one segment or a parameter.
 *
 * @param {object} page The page.
 * @return {string}
 */
function dashboardSlug(page) {
	if (
		page?.type !== 'dashboard'
		|| typeof page.id !== 'string'
		|| typeof page.route !== 'string'
	) {
		return ''
	}
	const slug = page.route.replace(/^\/+/, '')
	return /[/:]/.test(slug) ? '' : slug
}

/**
 * Whether a menu entry can be followed as it is: no route, a link, an action,
 * or a route the router has.
 *
 * @param {object} entry The menu entry.
 * @param {Set<string>} routeNames The router's route names.
 * @return {boolean}
 */
function followsAsIs(entry, routeNames) {
	return Boolean(
		!entry.route || entry.href || entry.action || routeNames.has(entry.route),
	)
}

/**
 * A runtime menu entry linked to a known route, or null when it cannot be followed.
 *
 * @param {object} entry The menu entry.
 * @param {{routeNames: Set<string>, dashboardSlugs: Map<string, string>}} known The router's route names, and the runtime dashboards' slugs by page id.
 * @return {object|null}
 */
function linkedEntry(entry, known) {
	const { routeNames, dashboardSlugs } = known
	if (followsAsIs(entry, routeNames)) {
		return entry
	}
	const slug = dashboardSlugs.get(entry.route)
	if (slug === undefined || !routeNames.has(DASHBOARD_DETAIL)) {
		return null
	}
	return { ...entry, route: DASHBOARD_DETAIL, params: { id: slug } }
}
