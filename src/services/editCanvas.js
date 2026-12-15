/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * editCanvas: the dashboard's draft placements as the kit's `CnPageEditor`
 * page, and the editor's changes back into the draft (openspec change
 * edit-mode-on-the-shared-page-editor, REQ-EDIT-010; hydra
 * shared-page-editor-kit task 2.4).
 *
 * The editor runs `embedded`: every change arrives as a whole `cnPage` v1
 * page. `foldEditPage` folds that page into the draft: a moved or resized
 * widget changes only its four grid numbers, a configured one its content
 * and chrome, a removed one leaves, a new one (a duplicate, or one the host
 * placed) is added as the editor wrote it. Every other key of a placement
 * (tile content, visibility rules, `isCompulsory`, `hiddenForViewers`,
 * translations, what the next feature adds) is kept as it was.
 *
 * Imports the kit's `cnPage` module by its file, not the barrel, so it runs
 * in plain Node without Vue.
 *
 * @spec openspec/changes/archive/2026-12-09-edit-mode-on-the-shared-page-editor/specs/dashboards/spec.md#requirement-edit-mode-runs-on-the-shared-page-editor-req-edit-010
 */

import {
	fromCnPage,
	toCnPage,
} from '@conduction/nextcloud-vue/dist/esm/utils/cnPage.js'

const GEOMETRY = ['gridX', 'gridY', 'gridWidth', 'gridHeight']
const CHROME = ['showTitle', 'customTitle', 'customIcon', 'styleConfig']

/**
 * Canonical JSON (object keys sorted), so a value the editor only re-ordered compares equal.
 *
 * @param {object|Array|string|number|boolean|null|undefined} value Plain JSON data.
 * @return {string} Canonical JSON.
 */
function canonical(value) {
	return JSON.stringify(value === undefined ? null : value, (key, item) =>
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
 * @param {object|Array|string|number|boolean|null|undefined} a A value.
 * @param {object|Array|string|number|boolean|null|undefined} b Another value.
 * @return {boolean} Whether they hold the same JSON.
 */
function same(a, b) {
	return canonical(a) === canonical(b)
}

/**
 * @param {object|Array|string|number|boolean|null|undefined} value Plain JSON data.
 * @return {object|Array|string|number|boolean|null|undefined} A deep copy.
 */
function copy(value) {
	return value === undefined ? undefined : JSON.parse(JSON.stringify(value))
}

/**
 * The key a placement has on the canvas: its id, or `widget-<n>` by its place
 * when it has none, as `toCnPage` names it (a seed placement before it is stored).
 *
 * @param {object} placement The placement.
 * @param {number} index Its index in the draft.
 * @return {string} The canvas key.
 */
export function canvasKey(placement, index) {
	return placement?.id !== undefined && placement?.id !== null
		? String(placement.id)
		: `widget-${index + 1}`
}

/**
 * The draft as the editor's page.
 *
 * @param {Array<object>} placements The draft placements (`widgetId`, grid numbers, `content`, ...).
 * @param {number} [columns] The dashboard's column count.
 * @return {{version: number, columns: number, widgets: Array<object>}} The page as `cnPage` v1.
 */
export function toEditPage(placements, columns = 12) {
	return toCnPage(
		{ widgets: copy(Array.isArray(placements) ? placements : []), columns },
		'launchpad',
	)
}

/**
 * Fold one page the editor emitted back into the draft.
 *
 * @param {Array<object>} placements The draft placements before the change.
 * @param {{widgets: Array<object>}} page The page the editor emitted.
 * @return {{placements: Array<object>, moved: Array<string>, configured: Array<string>, removed: Array<string>, added: Array<string>}}
 *   The new draft placements, in the page's order, and the ids of what changed.
 */
export function foldEditPage(placements, page) {
	const before = Array.isArray(placements) ? placements : []
	const byId = new Map(
		before.map((placement, index) => [canvasKey(placement, index), placement]),
	)
	const pageWidgets = Array.isArray(page?.widgets) ? page.widgets : []
	const written = fromCnPage(page, 'launchpad')
	const result = {
		placements: [],
		moved: [],
		configured: [],
		removed: [],
		added: [],
	}
	const kept = new Set()
	written.forEach((widget, index) => {
		const id = String(pageWidgets[index]?.id)
		const old = byId.get(id)
		if (!old || kept.has(id)) {
			result.placements.push(copy(widget))
			result.added.push(id)
			return
		}
		kept.add(id)
		const next = copy(old)
		if (
			GEOMETRY.some(
				(key) => widget[key] !== undefined && widget[key] !== old[key],
			)
		) {
			GEOMETRY.forEach((key) => {
				if (widget[key] !== undefined) {
					next[key] = widget[key]
				}
			})
			result.moved.push(id)
		}
		const changed = ['content', ...CHROME].filter(
			(key) => Object.hasOwn(widget, key) && !same(widget[key], old[key]),
		)
		if (changed.length > 0) {
			changed.forEach((key) => {
				next[key] = copy(widget[key])
			})
			result.configured.push(id)
		}
		result.placements.push(next)
	})
	before.forEach((placement, index) => {
		const id = canvasKey(placement, index)
		if (!kept.has(id)) {
			result.removed.push(id)
		}
	})
	return result
}

/**
 * Fold the editor's page into the whole draft. Placements switched off
 * (`isVisible` false) never reach the canvas, so they stay as they are and
 * are not read as removed.
 *
 * @param {Array<object>} placements Every draft placement.
 * @param {{widgets: Array<object>}} page The page the editor emitted.
 * @return {{placements: Array<object>, moved: Array<string>, configured: Array<string>, removed: Array<string>, added: Array<string>}}
 *   As `foldEditPage`, the switched-off placements kept after the rest.
 */
export function foldIntoDraft(placements, page) {
	const all = Array.isArray(placements) ? placements : []
	const off = (placement) =>
		placement?.isVisible === 0 || placement?.isVisible === false
	const folded = foldEditPage(
		all.filter((placement) => !off(placement)),
		page,
	)
	return { ...folded, placements: [...folded.placements, ...all.filter(off)] }
}
