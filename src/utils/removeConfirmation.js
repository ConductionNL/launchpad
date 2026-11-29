/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the "Remove widget?" question says about one placement (board
 * LpWidgetVerwijderen, REVIEW-LAUNCHPAD 37): which kind of widget leaves the
 * dashboard and, for a container, the tiles that go with it, row by row.
 *
 * @spec openspec/specs/widgets/spec.md#requirement-right-click-context-menu-in-edit-mode-req-wdg-015
 */

import { childLabel } from './containerChildren.js'
import { resolveWidgetTitle } from './widgetTitle.js'

/**
 * The kind of a placement as the question names it.
 *
 * @param {object|null} placement The placement.
 * @param {Function} isTile Whether a placement is a tile.
 * @return {'tile'|'container'|'widget'}
 * @spec openspec/specs/widgets/spec.md#requirement-right-click-context-menu-in-edit-mode-req-wdg-015
 */
export function removalKind(placement, isTile) {
	if (placement && isTile(placement)) {
		return 'tile'
	}
	if (placement?.widgetId === 'container') {
		return 'container'
	}
	return 'widget'
}

/**
 * The tiles a container holds, grouped by the row they sit on, top to bottom.
 * Rows are numbered from 1 in order, whatever their grid row.
 *
 * @param {object|null} content The container's content.
 * @return {Array<{row: number, titles: Array<string>}>}
 * @spec openspec/specs/widgets/spec.md#requirement-right-click-context-menu-in-edit-mode-req-wdg-015
 */
export function containerRows(content) {
	const children = Array.isArray(content?.placements)
		? content.placements.filter((child) => child && typeof child === 'object')
		: []
	const byRow = new Map()
	for (const child of children) {
		const y = Number.isFinite(child.gridY) ? child.gridY : 0
		if (!byRow.has(y)) {
			byRow.set(y, [])
		}
		byRow.get(y).push(child)
	}
	return [...byRow.keys()]
		.sort((a, b) => a - b)
		.map((y, index) => ({
			row: index + 1,
			titles: byRow.get(y)
				.slice()
				.sort((a, b) => (Number(a.gridX) || 0) - (Number(b.gridX) || 0))
				.map(childLabel),
		}))
}

/**
 * Everything the question shows for one placement.
 *
 * @param {object|null} placement The placement to remove.
 * @param {object} options The context.
 * @param {Array<object>} options.availableWidgets The widget catalogue.
 * @param {Function} options.isTile Whether a placement is a tile.
 * @return {{kind: string, title: string, rows: Array<{row: number, titles: Array<string>}>, count: number}}
 * @spec openspec/specs/widgets/spec.md#requirement-right-click-context-menu-in-edit-mode-req-wdg-015
 */
export function removeConfirmation(placement, { availableWidgets = [], isTile }) {
	const kind = removalKind(placement, isTile)
	const rows = kind === 'container' ? containerRows(placement?.content) : []
	return {
		kind,
		title: resolveWidgetTitle(placement, availableWidgets),
		rows,
		count: rows.reduce((sum, row) => sum + row.titles.length, 0),
	}
}
