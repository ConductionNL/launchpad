/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-12-first-paint-phone-notices-in-title/specs/first-paint-shell/spec.md
 */

import { describe, expect, it, vi } from 'vitest'
import {
	cellSettled,
	SETTLE_CAP_MS,
	whenFitCellsSettle,
} from '../fitCellsSettled.js'

/**
 * A size-to-content cell whose box and content child report the given heights.
 *
 * @param {{cell: number, child: number, padding?: number, capped?: boolean}} sizes The heights.
 * @return {HTMLElement} The cell.
 */
function fitCell(sizes) {
	const cell = document.createElement('div')
	cell.className = 'grid-stack-item'
	cell.setAttribute('gs-size-to-content', 'true')
	if (sizes.capped) {
		cell.classList.add('size-to-content-max')
	}
	const content = document.createElement('div')
	content.className = 'grid-stack-item-content'
	const child = document.createElement('div')
	content.appendChild(child)
	cell.appendChild(content)
	Object.defineProperty(cell, 'clientHeight', { get: () => sizes.cell })
	Object.defineProperty(content, 'clientHeight', {
		get: () => sizes.cell - (sizes.padding ?? 16),
	})
	cell.getBoundingClientRect = () => ({ height: sizes.cell })
	child.getBoundingClientRect = () => ({ height: sizes.child })
	return cell
}

describe('fitCellsSettled', () => {
	it('a cell has settled when it is its content plus padding, in whole rows', () => {
		// 16 + 284.77 = 300.77 px, 354 rows of 0.85 px = 300.9 px.
		expect(cellSettled(fitCell({ cell: 300.9, child: 284.77 }), 0.85)).toBe(true)
		expect(cellSettled(fitCell({ cell: 227.8, child: 284.77 }), 0.85)).toBe(
			false,
		)
		// Taller than its content is not settled either: it shrinks next.
		expect(cellSettled(fitCell({ cell: 136, child: 105.58 }), 0.85)).toBe(false)
		expect(cellSettled(fitCell({ cell: 122.4, child: 105.58 }), 0.85)).toBe(true)
	})

	it('a cell whose widget has not mounted or is loading has not settled', () => {
		const cell = fitCell({ cell: 300.9, child: 284.77 })
		const lazy = document.createElement('div')
		lazy.className = 'launchpad-lazy-mount'
		lazy.dataset.mounted = 'false'
		cell.querySelector('.grid-stack-item-content > div').appendChild(lazy)
		expect(cellSettled(cell, 0.85)).toBe(false)
		lazy.dataset.mounted = 'true'
		expect(cellSettled(cell, 0.85)).toBe(true)
		lazy.setAttribute('aria-busy', 'true')
		expect(cellSettled(cell, 0.85)).toBe(false)
	})

	it('a capped cell, or one it cannot measure, counts as settled', () => {
		expect(
			cellSettled(fitCell({ cell: 100, child: 500, capped: true }), 0.85),
		).toBe(true)
		expect(cellSettled(fitCell({ cell: 100, child: 500 }), 0)).toBe(true)
	})

	it('runs at once without a size-to-content cell', () => {
		const done = vi.fn()
		whenFitCellsSettle(document.createElement('div'), done)
		whenFitCellsSettle(null, done)
		expect(done).toHaveBeenCalledTimes(2)
	})

	it('waits frame by frame until the cell has grown to its content', () => {
		const sizes = { cell: 227.8, child: 284.77 }
		const root = document.createElement('div')
		root.appendChild(fitCell(sizes))
		document.body.appendChild(root)
		root.style.setProperty('--gs-cell-height', '0.85px')
		const frames = []
		const done = vi.fn()
		whenFitCellsSettle(root, done, {
			frame: (fn) => frames.push(fn),
			now: () => 0,
		})
		expect(done).not.toHaveBeenCalled()
		frames.shift()()
		expect(done).not.toHaveBeenCalled()
		sizes.cell = 300.9
		frames.shift()()
		expect(done).toHaveBeenCalledTimes(1)
		root.remove()
	})

	it('leaves a grid that left the page to the grid that replaced it', () => {
		const root = document.createElement('div')
		root.appendChild(fitCell({ cell: 100, child: 300 }))
		document.body.appendChild(root)
		root.style.setProperty('--gs-cell-height', '0.85px')
		const frames = []
		const done = vi.fn()
		whenFitCellsSettle(root, done, {
			frame: (fn) => frames.push(fn),
			now: () => 0,
		})
		root.remove()
		frames.shift()()
		expect(done).not.toHaveBeenCalled()
		expect(frames).toHaveLength(0)
	})

	it('gives up waiting after the cap', () => {
		const root = document.createElement('div')
		root.appendChild(fitCell({ cell: 100, child: 300 }))
		document.body.appendChild(root)
		root.style.setProperty('--gs-cell-height', '0.85px')
		let clock = 0
		const frames = []
		const done = vi.fn()
		whenFitCellsSettle(root, done, {
			frame: (fn) => frames.push(fn),
			now: () => clock,
		})
		clock = SETTLE_CAP_MS
		frames.shift()()
		expect(done).toHaveBeenCalledTimes(1)
		root.remove()
	})
})
