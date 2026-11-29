/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Where a dragged or Add at… widget lands (REQ-WDG-051, REQ-WDG-052).
 *
 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-add-at-places-a-widget-without-a-mouse-req-wdg-052
 */

import { describe, expect, it } from 'vitest'
import { bottomSpot, cellAt, firstFreeSpot, isTaken, pushedBy, shiftedDownBy, topSpot } from '../dropSpot.js'

const p = (id, gridX, gridY, gridWidth, gridHeight, extra = {}) => ({ id, gridX, gridY, gridWidth, gridHeight, ...extra })

/** Mijn werkplek: a full-width row, then two widgets that leave columns 7-12 of rows 3-5 free. */
const WERKPLEK = [
	p(1, 0, 0, 12, 2),
	p(2, 0, 2, 6, 4),
	p(3, 6, 6, 6, 3),
]

describe('cellAt', () => {
	const grid = { left: 28, top: 163, width: 1200 }

	it('puts the widget\'s corner in the cell under the pointer', () => {
		// Column 7 (0-based 6) starts at 28 + 6 * 100; row 3 (0-based 2) at 163 + 120.
		expect(cellAt({ clientX: 28 + 650, clientY: 163 + 130 }, grid, 12, { w: 4, h: 3 })).toEqual({ x: 6, y: 2 })
	})

	it('keeps a wide widget inside the columns and the grid', () => {
		expect(cellAt({ clientX: 28 + 1190, clientY: 100 }, grid, 12, { w: 4, h: 3 })).toEqual({ x: 8, y: 0 })
		expect(cellAt({ clientX: 0, clientY: 163 }, grid, 12, { w: 4, h: 3 })).toEqual({ x: 0, y: 0 })
	})
})

describe('isTaken', () => {
	it('tells a free spot from a taken one, ignoring hidden and nested widgets', () => {
		expect(isTaken({ x: 6, y: 2, w: 4, h: 3 }, WERKPLEK)).toBe(false)
		expect(isTaken({ x: 4, y: 2, w: 4, h: 3 }, WERKPLEK)).toBe(true)
		expect(isTaken({ x: 6, y: 2, w: 4, h: 3 }, [...WERKPLEK, p(9, 6, 2, 2, 2, { isVisible: 0 }), p(10, 6, 2, 2, 2, { parentId: 4 })])).toBe(false)
	})
})

describe('firstFreeSpot', () => {
	it('scans row by row from the top-left: Calendar 4 by 3 goes to column 7, row 3', () => {
		expect(firstFreeSpot({ w: 4, h: 3 }, WERKPLEK, 12)).toEqual({ x: 6, y: 2, w: 4, h: 3 })
	})

	it('goes below everything when nothing fits higher, and to the corner on an empty grid', () => {
		expect(firstFreeSpot({ w: 12, h: 1 }, WERKPLEK, 12)).toEqual({ x: 0, y: 9, w: 12, h: 1 })
		expect(firstFreeSpot({ w: 4, h: 3 }, [], 12)).toEqual({ x: 0, y: 0, w: 4, h: 3 })
	})
})

describe('topSpot and bottomSpot', () => {
	it('top is the first cell; bottom is under the lowest widget, after it', () => {
		expect(topSpot({ w: 4, h: 3 }, 12)).toEqual({ x: 0, y: 0, w: 4, h: 3 })
		expect(bottomSpot({ w: 4, h: 3 }, WERKPLEK, 12)).toEqual({ x: 0, y: 9, w: 4, h: 3, afterId: 3 })
		expect(bottomSpot({ w: 4, h: 3 }, [], 12)).toEqual({ x: 0, y: 0, w: 4, h: 3, afterId: null })
	})
})

describe('pushedBy (widgets below move down)', () => {
	it('moves nothing for a free spot', () => {
		expect(pushedBy({ x: 6, y: 2, w: 4, h: 3 }, WERKPLEK)).toEqual([])
	})

	it('moves the widgets in the way, and those they push into, just far enough', () => {
		expect(pushedBy({ x: 0, y: 0, w: 4, h: 3 }, WERKPLEK)).toEqual([
			{ id: 1, gridY: 3 },
			{ id: 2, gridY: 5 },
		])
	})

	it('leaves a widget nothing pushes into where it is', () => {
		expect(pushedBy({ x: 0, y: 0, w: 12, h: 2 }, WERKPLEK)).toEqual([
			{ id: 1, gridY: 2 },
			{ id: 2, gridY: 4 },
		])
	})

	it('shifts the whole dashboard down for the top spot', () => {
		expect(shiftedDownBy({ x: 0, y: 0, w: 12, h: 2 }, WERKPLEK)).toEqual([
			{ id: 1, gridY: 2 },
			{ id: 2, gridY: 4 },
			{ id: 3, gridY: 8 },
		])
	})
})
