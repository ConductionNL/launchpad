/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * PublicDashboardGrid draws the boards' row pitch: 52 px rows with 16 px
 * between them on a kiosk screen, and rows of at least 52 px on a share or
 * embed page (grid-layout REQ-GRID-012). jsdom lays nothing out, so the
 * component's own style rules are read.
 *
 * @spec openspec/changes/archive/2026-11-29-grid-row-pitch-follows-the-boards/specs/grid-layout/spec.md#requirement-cell-geometry-constants-req-grid-012
 */

import { readFileSync } from 'node:fs'
import path from 'node:path'
import { describe, expect, it } from 'vitest'
import { CELL_HEIGHT, GRID_MARGIN } from '../../composables/useGridManager.js'

const source = readFileSync(
	path.resolve(__dirname, '../PublicDashboardGrid.vue'),
	'utf8',
)

/**
 * The declarations of the one rule whose selector is exactly `selector`.
 *
 * @param {string} selector The rule's selector.
 * @return {string} The declarations.
 */
function rule(selector) {
	const start = source.indexOf(`\n${selector} {`)
	expect(start, selector).toBeGreaterThan(-1)
	return source.slice(start, source.indexOf('}', start))
}

describe('PublicDashboardGrid row pitch', () => {
	it('a kiosk screen draws the workspace card height: 52 px rows and a 16 px gap', () => {
		const screen = rule(
			'.public-dashboard-grid--screen .public-share-view__grid',
		)
		expect(screen).toContain(
			`grid-auto-rows: ${CELL_HEIGHT - 2 * GRID_MARGIN}px;`,
		)
		expect(screen).toContain(`gap: ${2 * GRID_MARGIN}px;`)
		expect(CELL_HEIGHT - 2 * GRID_MARGIN).toBe(52)
	})

	it('a share or embed page gives every row at least 52 px', () => {
		const grid = rule('.public-share-view__grid')
		expect(grid).toContain('grid-auto-rows: minmax(52px, auto);')
		expect(grid).toContain('gap: 16px;')
	})
})
