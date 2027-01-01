/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Launchpad dashboards read as the one page JSON, `cnPage` v1 (hydra change
 * shared-page-editor-kit, WIDGET-KIT "never break a stored page"): a dry run
 * that reports, per dashboard, whether it reads cleanly and whether writing
 * it back gives exactly the stored placements again. Nothing is written.
 *
 * Imports the kit's `cnPage` module by its file, not the barrel, so the
 * `scripts/cnpage-dry-run.mjs` CLI runs it in plain Node without Vue.
 *
 * A dashboard is any object with a `widgets` array whose entries carry
 * `widgetId` (the seeds, an export of `/api/dashboards`, a database dump
 * turned into JSON). `gridColumns` is the column count.
 *
 * @spec openspec/specs/widgets/spec.md (launchpad, archived change adopt-shared-widget-gallery); hydra openspec/changes/shared-page-editor-kit task 2.4
 */

import {
	fromCnPage,
	migrateCnPages,
	toCnPage,
} from '@conduction/nextcloud-vue/dist/esm/utils/cnPage.js'

/**
 * A seed file's tile shorthand `{ tile: '<key>', gridX, ... }` is stored with
 * `widgetId: 'tile'` (lib/Service/DemoSeedWidgets.php expands it on load), so
 * the dry run reads it the same way; every stored placement has a `widgetId`.
 *
 * @param {object} entry A placement or a seed tile.
 * @return {object} The placement as stored.
 */
export function asStored(entry) {
	if (
		entry
		&& typeof entry === 'object'
		&& !('widgetId' in entry)
		&& typeof entry.tile === 'string'
	) {
		return { widgetId: 'tile', ...entry }
	}
	return entry
}

/**
 * JSON with object keys sorted, so a round trip that only reorders keys compares equal.
 *
 * @param {object|Array|string|number|boolean|null} value Plain JSON data.
 * @return {string} Canonical JSON.
 */
function canonical(value) {
	return JSON.stringify(value, (key, item) =>
		item && typeof item === 'object' && !Array.isArray(item)
			? Object.fromEntries(
					Object.entries(item).sort(([a], [b]) =>
						a < b ? -1 : a > b ? 1 : 0,
					),
				)
			: item,
	)
}

/**
 * @param {Array|undefined} value A widgets list.
 * @return {boolean} Whether it holds launchpad placements.
 */
function isPlacementList(value) {
	return (
		Array.isArray(value)
		&& value.some(
			(entry) =>
				entry
				&& typeof entry === 'object'
				&& ('widgetId' in entry || typeof entry.tile === 'string'),
		)
	)
}

/**
 * Every dashboard in a JSON document, wherever it sits.
 *
 * @param {object|Array} document Parsed JSON.
 * @return {Array<object>} The dashboards, in document order.
 */
export function findDashboards(document) {
	const found = []
	const walk = (node) => {
		if (Array.isArray(node)) {
			node.forEach(walk)
			return
		}
		if (!node || typeof node !== 'object') {
			return
		}
		if (isPlacementList(node.widgets)) {
			found.push(node)
			return
		}
		Object.values(node).forEach(walk)
	}
	walk(document)
	return found
}

/**
 * A stable name for a dashboard in the report.
 *
 * @param {object} dashboard The dashboard.
 * @param {number} index Its position.
 * @return {string} Its name.
 */
function dashboardId(dashboard, index) {
	return String(
		dashboard.uuid
			|| dashboard.id
			|| dashboard.key
			|| dashboard.slug
			|| dashboard.name
			|| index,
	)
}

/**
 * Dry-run the migration of dashboards to `cnPage` v1.
 *
 * @param {Array<object>} dashboards The stored dashboards.
 * @return {{dashboards: number, widgets: number, ok: number, problems: Array<{id: string, problems: string[]}>, lossy: Array<string>}} The report.
 */
export function dryRunCnPages(dashboards) {
	const list = Array.isArray(dashboards) ? dashboards : []
	const pages = list.map((dashboard, index) => ({
		id: dashboardId(dashboard, index),
		columns:
			Number(dashboard.gridColumns) > 0
				? Number(dashboard.gridColumns)
				: undefined,
		widgets: dashboard.widgets.map(asStored),
	}))
	const report = migrateCnPages(pages, 'launchpad', { dryRun: true })
	const lossy = []
	pages.forEach((page) => {
		const back = fromCnPage(toCnPage(page, 'launchpad'), 'launchpad')
		if (canonical(back) !== canonical(page.widgets)) {
			lossy.push(page.id)
		}
	})
	return {
		dashboards: report.pages.length,
		widgets: report.pages.reduce((sum, page) => sum + page.widgets, 0),
		ok: report.pages.filter((page) => page.ok).length,
		problems: report.pages
			.filter((page) => !page.ok)
			.map((page) => ({ id: page.id, problems: page.problems })),
		lossy,
	}
}
