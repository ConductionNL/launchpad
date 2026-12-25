/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What restoring a version changes on the dashboard (board LpRestoreVersion):
 * a widget comes back, a widget disappears, a widget is N wide again.
 *
 * A restore writes the version's placements as new rows, so placement ids do
 * not survive one. Placements are matched on their id first, then on what
 * they show (widget type, own title, content), ignoring where they sit.
 */

import { resolveWidgetTitle } from './widgetTitle.js'

const GRID_FIELDS = new Set([
	'id',
	'dashboardId',
	'gridX',
	'gridY',
	'gridWidth',
	'gridHeight',
	'sortOrder',
	'createdAt',
	'updatedAt',
	'version',
])

/**
 * What a placement shows, without where it sits: two rows with the same key
 * are the same widget.
 *
 * @param {object} placement A placement.
 * @return {string} The key.
 */
function contentKey(placement) {
	const fields = Object.keys(placement ?? {})
		.filter((key) => !GRID_FIELDS.has(key))
		.sort()
	return JSON.stringify(fields.map((key) => [key, plain(placement[key])]))
}

/**
 * A value with empty objects and empty lists alike: PHP writes an empty
 * object as `[]` once it has decoded it.
 *
 * @param {unknown} value The value.
 * @return {unknown} The value, with every empty object or list as null.
 */
function plain(value) {
	if (value === null || typeof value !== 'object') {
		return value
	}
	if (Array.isArray(value)) {
		return value.length === 0 ? null : value.map(plain)
	}
	const keys = Object.keys(value).sort()
	return keys.length === 0
		? null
		: Object.fromEntries(keys.map((key) => [key, plain(value[key])]))
}

/**
 * Pair the version's placements with the current ones: by id, then by content.
 *
 * @param {Array<object>} version The version's placements.
 * @param {Array<object>} current The current placements.
 * @return {{pairs: Array<[object, object]>, back: Array<object>, gone: Array<object>}} The pairs and the unpaired.
 */
function pair(version, current) {
	const left = [...current]
	const pairs = []
	const unmatched = []
	for (const placement of version) {
		const index = left.findIndex(
			(other) =>
				other.id !== undefined
				&& String(other.id) === String(placement.id)
				&& contentKey(other) === contentKey(placement),
		)
		if (index === -1) {
			unmatched.push(placement)
			continue
		}
		pairs.push([placement, left.splice(index, 1)[0]])
	}
	const back = []
	for (const placement of unmatched) {
		const index = left.findIndex(
			(other) => contentKey(other) === contentKey(placement),
		)
		if (index === -1) {
			back.push(placement)
			continue
		}
		pairs.push([placement, left.splice(index, 1)[0]])
	}
	return { pairs, back, gone: left }
}

/**
 * The changes a restore makes, in the board's order: widgets that come back,
 * widgets that disappear, widgets with another width.
 *
 * @param {Array<object>} versionPlacements The placements in the version.
 * @param {Array<object>} currentPlacements The dashboard's placements now.
 * @param {Array<object>} [availableWidgets] The widget catalogue, for names.
 * @return {Array<{kind: ('back'|'gone'|'width'), name: string, width?: number}>} The changes.
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-restoring-asks-first-and-can-be-undone-req-versui-003
 */
export function restoreChanges(
	versionPlacements,
	currentPlacements,
	availableWidgets = [],
) {
	const version = Array.isArray(versionPlacements)
		? versionPlacements.filter(Boolean)
		: []
	const current = Array.isArray(currentPlacements)
		? currentPlacements.filter(Boolean)
		: []
	const { pairs, back, gone } = pair(version, current)
	const name = (placement) => resolveWidgetTitle(placement, availableWidgets)
	const widths = pairs
		.filter(
			([then, now]) =>
				Number(then.gridWidth) !== Number(now.gridWidth)
				&& Number.isFinite(Number(then.gridWidth)),
		)
		.map(([then]) => ({
			kind: 'width',
			name: name(then),
			width: Number(then.gridWidth),
		}))
	return [
		...back.map((placement) => ({ kind: 'back', name: name(placement) })),
		...gone.map((placement) => ({ kind: 'gone', name: name(placement) })),
		...widths,
	]
}
