/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * #3856: the edit bar's Columns converts the layout: no holes, no widget
 * wider than the grid, and a count visited before gets its layout back.
 *
 * @spec openspec/specs/dashboards/spec.md#requirement-the-edit-bar-holds-a-draft-req-edit-001
 */

import { describe, expect, it } from 'vitest'
import {
	convertPlacementsToColumns,
	layoutSnapshot,
	restoreLayout,
} from '../columnConversion.js'

const TWELVE = [
	{ id: 't', gridX: 0, gridY: 0, gridWidth: 12, gridHeight: 2 },
	{ id: 1, gridX: 0, gridY: 2, gridWidth: 4, gridHeight: 3 },
	{ id: 2, gridX: 4, gridY: 2, gridWidth: 4, gridHeight: 3 },
	{ id: 3, gridX: 8, gridY: 2, gridWidth: 4, gridHeight: 3 },
	{ id: 4, gridX: 0, gridY: 5, gridWidth: 12, gridHeight: 5 },
]

const geometry = (list) => list.map((p) => [p.id, p.gridX, p.gridY, p.gridWidth])

/**
 * Whether two placements share a cell.
 *
 * @param {object} a A placement.
 * @param {object} b Another.
 * @return {boolean}
 */
function overlap(a, b) {
	return (
		a.gridX < b.gridX + b.gridWidth
		&& b.gridX < a.gridX + a.gridWidth
		&& a.gridY < b.gridY + b.gridHeight
		&& b.gridY < a.gridY + a.gridHeight
	)
}

describe('convertPlacementsToColumns', () => {
	it('scales 12 to 6: every widget exactly half as wide, no holes', () => {
		expect(geometry(convertPlacementsToColumns(TWELVE, 12, 6))).toEqual([
			['t', 0, 0, 6],
			[1, 0, 2, 2],
			[2, 2, 2, 2],
			[3, 4, 2, 2],
			[4, 0, 5, 6],
		])
	})

	it('compacts 12 to 8: tiles keep their width, two per row, in order, nothing past the grid', () => {
		const out = convertPlacementsToColumns(TWELVE, 12, 8)
		expect(geometry(out)).toEqual([
			['t', 0, 0, 8],
			[1, 0, 2, 4],
			[2, 4, 2, 4],
			[3, 0, 5, 4],
			[4, 0, 8, 8],
		])
		for (const p of out) {
			expect(p.gridX + p.gridWidth).toBeLessThanOrEqual(8)
		}
	})

	it('never lets two widgets meet after rounding an odd width', () => {
		const odd = [
			{ id: 1, gridX: 0, gridY: 0, gridWidth: 5, gridHeight: 2 },
			{ id: 2, gridX: 5, gridY: 0, gridWidth: 7, gridHeight: 2 },
		]
		const [a, b] = convertPlacementsToColumns(odd, 12, 6)
		expect(overlap(a, b)).toBe(false)
		expect(b.gridX + b.gridWidth).toBeLessThanOrEqual(6)
	})

	it('changes nothing for the same count and leaves the input alone', () => {
		const copy = JSON.parse(JSON.stringify(TWELVE))
		expect(geometry(convertPlacementsToColumns(TWELVE, 12, 12))).toEqual(
			geometry(TWELVE),
		)
		convertPlacementsToColumns(TWELVE, 12, 8)
		expect(TWELVE).toEqual(copy)
	})
})

describe('restoreLayout', () => {
	it('gives each widget its old place and puts one added since below them', () => {
		const snapshot = layoutSnapshot(TWELVE)
		const onSix = [
			...convertPlacementsToColumns(TWELVE, 12, 6),
			{ id: 9, gridX: 0, gridY: 10, gridWidth: 3, gridHeight: 2 },
		]
		const back = restoreLayout(onSix, snapshot, 6, 12)
		expect(geometry(back.slice(0, 5))).toEqual(geometry(TWELVE))
		expect(back[5]).toMatchObject({ id: 9, gridX: 0, gridY: 10, gridWidth: 6 })
	})
})
