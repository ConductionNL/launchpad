/**
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest unit tests for `useGridManager.js` covering both halves of the
 * combined composable:
 *
 *   - REQ-GRID-007 (Responsive breakpoints): the BREAKPOINTS table has the
 *     four expected entries, monotonically descending column counts, and
 *     `getColumnOpts()` wires the `moveScale` layout + `breakpointForWindow`
 *     flag.
 *   - REQ-GRID-012 (Cell geometry constants): `CELL_HEIGHT === 68`,
 *     `GRID_MARGIN === 8`, and the height-math scenario.
 *   - syncCellHeightCssVar() writes the `--launchpad-cell-height` custom
 *     property on `:root` from the JS constant.
 *   - REQ-WDG-015..017 (Right-click context menu): edit-mode opens the
 *     popover, view-mode falls through, viewport clamping, swap-not-stack,
 *     outside-click closes, listener cleanup.
 *   - REQ-GRID-006 (Widget Auto-Layout) + REQ-GRID-014 (single placement
 *     authority): `placeNewWidget()` always appends the new widget in a
 *     fresh row below all existing widgets (`x=0`, `y=` lowest occupied
 *     bottom edge) and never moves existing widgets, applies the 4×4
 *     default size, and is the ONLY caller of `grid.addWidget(`
 *     in `src/` (architectural enforcement via grep test).
 *
 * These constants are the single source of truth referenced by
 * `DashboardGrid.vue` and `css/launchpad.css`; flipping any value here will
 * fail this spec and force an explicit downstream update.
 */

import { readdirSync, readFileSync, statSync } from 'fs'
import { join, relative } from 'path'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { toRaw } from 'vue'
import {
	BREAKPOINTS,
	CELL_HEIGHT,
	CELL_HEIGHT_CSS_VAR,
	COLUMN_LAYOUT,
	DEFAULT_COLUMNS,
	DEFAULT_H,
	DEFAULT_W,
	defaultSizeFor,
	getColumnOpts,
	GRID_MARGIN,
	MIN_CELLS,
	nudgePlacement,
	placeNewWidget,
	syncCellHeightCssVar,
} from '../useGridManager.js'

beforeEach(() => {
	globalThis.t = (_app, key) => key
})

/**
 * Build a fake right-click event whose `preventDefault` we can spy on.
 *
 * @param {number} clientX cursor x coordinate
 * @param {number} clientY cursor y coordinate
 * @return {{clientX: number, clientY: number, preventDefault: () => void, target: object}}
 */
function makeEvent(clientX, clientY) {
	return {
		clientX,
		clientY,
		preventDefault: vi.fn(),
		target: { closest: () => null },
	}
}

describe('useGridManager — grid configuration', () => {
	describe('REQ-GRID-012 cell geometry constants', () => {
		it('CELL_HEIGHT is 68 px', () => {
			expect(CELL_HEIGHT).toBe(68)
		})

		it('GRID_MARGIN is 8 px', () => {
			expect(GRID_MARGIN).toBe(8)
		})

		it('DEFAULT_COLUMNS is 12', () => {
			expect(DEFAULT_COLUMNS).toBe(12)
		})

		it("a card of 4 rows is the board's 4 rows of 52 px and 3 gaps of 16 px", () => {
			const rows = 4
			expect(rows * CELL_HEIGHT - 2 * GRID_MARGIN).toBe(
				rows * 52 + (rows - 1) * 16,
			)
		})
	})

	describe('REQ-GRID-007 responsive breakpoints', () => {
		it('BREAKPOINTS has exactly four entries', () => {
			expect(BREAKPOINTS).toHaveLength(4)
		})

		it('BREAKPOINTS entries match the spec table 1400/1100/768/480', () => {
			expect(BREAKPOINTS).toEqual([
				{ w: 1400, c: 12 },
				{ w: 1100, c: 8 },
				{ w: 768, c: 4 },
				{ w: 480, c: 1 },
			])
		})

		it('column counts descend monotonically as widths shrink', () => {
			for (let i = 1; i < BREAKPOINTS.length; i++) {
				expect(BREAKPOINTS[i].w).toBeLessThan(BREAKPOINTS[i - 1].w)
				expect(BREAKPOINTS[i].c).toBeLessThan(BREAKPOINTS[i - 1].c)
			}
		})

		it('BREAKPOINTS is frozen so callers cannot mutate the canonical table', () => {
			expect(Object.isFrozen(BREAKPOINTS)).toBe(true)
		})

		it('COLUMN_LAYOUT is "moveScale"', () => {
			expect(COLUMN_LAYOUT).toBe('moveScale')
		})

		it('getColumnOpts() returns a fresh deep copy of breakpoints + the moveScale layout + breakpointForWindow', () => {
			const opts = getColumnOpts()
			expect(opts.layout).toBe('moveScale')
			expect(opts.breakpointForWindow).toBe(true)
			expect(opts.breakpoints).toEqual([
				{ w: 1400, c: 12 },
				{ w: 1100, c: 8 },
				{ w: 768, c: 4 },
				{ w: 480, c: 1 },
			])
			opts.breakpoints[0].c = 99
			expect(BREAKPOINTS[0].c).toBe(12)
		})
	})

	describe('CSS custom-property sync', () => {
		it('syncCellHeightCssVar writes the cell height to documentElement', () => {
			document.documentElement.style.removeProperty(CELL_HEIGHT_CSS_VAR)
			syncCellHeightCssVar()
			const value =
				document.documentElement.style.getPropertyValue(CELL_HEIGHT_CSS_VAR)
			expect(value).toBe(`${CELL_HEIGHT}px`)
		})

		it('CELL_HEIGHT_CSS_VAR is the documented `--launchpad-cell-height` name', () => {
			expect(CELL_HEIGHT_CSS_VAR).toBe('--launchpad-cell-height')
		})
	})

	describe('REQ-GRID-006/014 placeNewWidget() — first free spot, else under the lowest widget (#3489)', () => {
		it('exports the documented default constants', () => {
			expect(DEFAULT_W).toBe(4)
			expect(DEFAULT_H).toBe(4)
		})

		it('takes the free spot beside the only existing widget without moving it', () => {
			const placements = [
				{ id: 'a', gridX: 0, gridY: 0, gridWidth: 6, gridHeight: 4 },
			]
			const result = placeNewWidget({ w: 4, h: 4 }, placements, {
				gridColumns: 12,
			})
			expect(result).toMatchObject({ x: 6, y: 0, w: 4, h: 4, pushed: [] })
			expect(placements[0]).toMatchObject({ gridX: 0, gridY: 0 })
		})

		it('appends under the lowest widget when the row is full', () => {
			const placements = [
				{ id: 'a', gridX: 0, gridY: 0, gridWidth: 10, gridHeight: 4 },
			]
			const result = placeNewWidget({ w: 4, h: 4 }, placements, {
				gridColumns: 12,
			})
			expect(result).toMatchObject({ x: 0, y: 4, w: 4, h: 4, pushed: [] })
		})

		it('fills a hole left by a removed widget, scanning rows from the top left (issue #3489 layout)', () => {
			// Title 12x2, tiles at 0,2 and 8,2 (the one at 4,2 removed), Files 12x5 at 0,5.
			const placements = [
				{ id: 'title', gridX: 0, gridY: 0, gridWidth: 12, gridHeight: 2 },
				{ id: 't1', gridX: 0, gridY: 2, gridWidth: 4, gridHeight: 3 },
				{ id: 't3', gridX: 8, gridY: 2, gridWidth: 4, gridHeight: 3 },
				{ id: 'files', gridX: 0, gridY: 5, gridWidth: 12, gridHeight: 5 },
			]
			expect(
				placeNewWidget({ w: 4, h: 3 }, placements, { gridColumns: 12 }),
			).toMatchObject({ x: 4, y: 2 })
			// Too tall for the hole: under the lowest widget.
			expect(
				placeNewWidget({ w: 4, h: 4 }, placements, { gridColumns: 12 }),
			).toMatchObject({ x: 0, y: 10 })
		})

		it('each next tile takes the next free spot', () => {
			const placements = [
				{ id: 'title', gridX: 0, gridY: 0, gridWidth: 12, gridHeight: 2 },
			]
			for (const expected of [
				[0, 2],
				[4, 2],
				[8, 2],
				[0, 5],
			]) {
				const spot = placeNewWidget({ w: 4, h: 3 }, placements, {
					gridColumns: 12,
				})
				expect([spot.x, spot.y]).toEqual(expected)
				placements.push({
					id: placements.length,
					gridX: spot.x,
					gridY: spot.y,
					gridWidth: 4,
					gridHeight: 3,
				})
			}
		})

		it('respects a narrower grid (8 columns)', () => {
			const placements = [
				{ id: 'a', gridX: 0, gridY: 0, gridWidth: 6, gridHeight: 4 },
			]
			expect(
				placeNewWidget({ w: 4, h: 4 }, placements, { gridColumns: 8 }),
			).toMatchObject({ x: 0, y: 4 })
		})

		it('applies the 4×4 default size when the spec omits w/h', () => {
			const result = placeNewWidget({}, [], { gridColumns: 12 })
			expect(result).toMatchObject({ x: 0, y: 0, w: 4, h: 4, pushed: [] })
		})

		it('honours an explicit smaller size (e.g. tiles default to 2×2)', () => {
			const result = placeNewWidget({ w: 2, h: 2 }, [], { gridColumns: 12 })
			expect(result).toMatchObject({ w: 2, h: 2 })
		})

		it('takes the first hole between widgets and never pushes existing widgets', () => {
			// A full top region plus a widget that already lives lower down.
			const placements = [
				{ id: 'a', gridX: 0, gridY: 0, gridWidth: 4, gridHeight: 4 },
				{ id: 'b', gridX: 4, gridY: 0, gridWidth: 4, gridHeight: 4 },
				{ id: 'c', gridX: 8, gridY: 0, gridWidth: 4, gridHeight: 4 },
				{ id: 'd', gridX: 0, gridY: 6, gridWidth: 4, gridHeight: 2 },
			]
			const result = placeNewWidget({ w: 4, h: 4 }, placements, {
				gridColumns: 12,
			})
			// The hole at 4,4 (rows 4-7 right of `d`) fits the 4x4 widget.
			expect(result).toMatchObject({ x: 4, y: 4, w: 4, h: 4, pushed: [] })
		})

		it('uses the bottom edge of the lowest widget even when it is not the last in the array', () => {
			const placements = [
				{ id: 'low', gridX: 0, gridY: 5, gridWidth: 12, gridHeight: 3 }, // bottom edge = 8
				{ id: 'high', gridX: 0, gridY: 0, gridWidth: 12, gridHeight: 2 }, // bottom edge = 2
			]
			const result = placeNewWidget({ w: 6, h: 4 }, placements, {
				gridColumns: 12,
			})
			expect(result).toMatchObject({ x: 0, y: 8, pushed: [] })
		})

		it('handles an empty grid by returning (0, 0)', () => {
			const result = placeNewWidget({ w: 4, h: 4 }, [], { gridColumns: 12 })
			expect(result).toMatchObject({ x: 0, y: 0, w: 4, h: 4, pushed: [] })
		})

		it('tolerates placements with missing grid fields (treats them as 1-row at y=0)', () => {
			const placements = [
				{ id: 'a' }, // no coords → contributes bottom edge 1
			]
			const result = placeNewWidget({ w: 4, h: 4 }, placements, {
				gridColumns: 12,
			})
			expect(result).toMatchObject({ x: 0, y: 1, pushed: [] })
		})

		it('does not mutate the input placements array', () => {
			const placements = [
				{ id: 'a', gridX: 0, gridY: 0, gridWidth: 12, gridHeight: 4 },
			]
			const snapshot = JSON.stringify(placements)
			placeNewWidget({ w: 4, h: 4 }, placements, { gridColumns: 12 })
			expect(JSON.stringify(placements)).toBe(snapshot)
		})
	})

	describe('REQ-GRID-014 architectural enforcement (grep guard)', () => {
		// Recursively walk a directory and return absolute paths of all
		// `.js` and `.vue` files. Skips `node_modules` and `__tests__`
		// (the test file itself documents the rule and references the
		// forbidden pattern in comments).
		function walkSrc(dir, acc = []) {
			for (const entry of readdirSync(dir)) {
				const full = join(dir, entry)
				const st = statSync(full)
				if (st.isDirectory()) {
					if (entry === 'node_modules') continue
					walkSrc(full, acc)
				} else if (
					st.isFile()
					&& (entry.endsWith('.js') || entry.endsWith('.vue'))
				) {
					acc.push(full)
				}
			}
			return acc
		}

		it('only `useGridManager.js` (and its test) reference `grid.addWidget(`', () => {
			// Pattern: literal `grid.addWidget(`. Captures the canonical
			// GridStack API call across `.js` and `.vue` files. Variants
			// like `gridInstance.addWidget(` would slip past — that's
			// intentional, the rule polices the canonical name and code
			// review handles aliases.
			const PATTERN = /\bgrid\.addWidget\s*\(/
			const srcDir = join(__dirname, '..', '..')
			const files = walkSrc(srcDir)
			const offenders = []
			for (const file of files) {
				const rel = relative(srcDir, file).replace(/\\/g, '/')
				// Skip the helper file itself and this test file.
				if (rel === 'composables/useGridManager.js') continue
				if (rel === 'composables/__tests__/useGridManager.spec.js') continue
				const text = readFileSync(file, 'utf8')
				if (PATTERN.test(text)) {
					offenders.push(rel)
				}
			}
			expect(offenders).toEqual([])
		})
	})
})

describe('useGridManager — context menu', () => {
	it('REQ-WDG-015: edit mode right-click opens popover at cursor position', async () => {
		const { useGridManager } = await import('../useGridManager.js')
		const canEdit = { value: true }
		const grid = useGridManager({
			canEdit,
			viewport: { innerWidth: 1920, innerHeight: 1080 },
		})
		const event = makeEvent(300, 400)
		const widget = { id: 7 }
		grid.onWidgetRightClick(event, widget)
		expect(event.preventDefault).toHaveBeenCalledOnce()
		expect(grid.state.contextMenuOpen).toBe(true)
		expect(grid.state.contextMenuPosition).toEqual({ x: 300, y: 400 })
		// `state` is `reactive()`, and Vue 3 hands back a Proxy rather than
		// the object that was stored, so a bare `toBe` compares proxy to
		// raw and fails. `toRaw` unwraps it, keeping this an identity
		// assertion (the widget must be the SAME object, not a copy).
		expect(toRaw(grid.state.selectedWidget)).toBe(widget)
	})

	it('REQ-WDG-015: view mode right-click does not open popover and does not preventDefault', async () => {
		const { useGridManager } = await import('../useGridManager.js')
		const canEdit = { value: false }
		const grid = useGridManager({
			canEdit,
			viewport: { innerWidth: 1920, innerHeight: 1080 },
		})
		const event = makeEvent(300, 400)
		grid.onWidgetRightClick(event, { id: 7 })
		expect(event.preventDefault).not.toHaveBeenCalled()
		expect(grid.state.contextMenuOpen).toBe(false)
		expect(grid.state.selectedWidget).toBeNull()
	})

	it('REQ-WDG-017: clamps left when popover would overflow right edge', async () => {
		const { useGridManager } = await import('../useGridManager.js')
		const canEdit = { value: true }
		const grid = useGridManager({
			canEdit,
			viewport: { innerWidth: 800, innerHeight: 600 },
			menuWidth: 150,
			menuHeight: 100,
		})
		grid.onWidgetRightClick(makeEvent(750, 200), { id: 1 })
		expect(grid.state.contextMenuPosition.x).toBe(650)
		expect(grid.state.contextMenuPosition.x + 150).toBeLessThanOrEqual(800)
	})

	it('REQ-WDG-017: clamps top when popover would overflow bottom edge', async () => {
		const { useGridManager } = await import('../useGridManager.js')
		const canEdit = { value: true }
		const grid = useGridManager({
			canEdit,
			viewport: { innerWidth: 800, innerHeight: 600 },
			menuWidth: 150,
			menuHeight: 100,
		})
		grid.onWidgetRightClick(makeEvent(400, 580), { id: 1 })
		expect(grid.state.contextMenuPosition.y).toBe(500)
		expect(grid.state.contextMenuPosition.y + 100).toBeLessThanOrEqual(600)
	})

	it('REQ-WDG-017: leaves coordinates untouched when popover fits', async () => {
		const { useGridManager } = await import('../useGridManager.js')
		const canEdit = { value: true }
		const grid = useGridManager({
			canEdit,
			viewport: { innerWidth: 1920, innerHeight: 1080 },
			menuWidth: 150,
			menuHeight: 132,
		})
		grid.onWidgetRightClick(makeEvent(300, 400), { id: 1 })
		expect(grid.state.contextMenuPosition).toEqual({ x: 300, y: 400 })
	})

	it('REQ-WDG-016: right-clicking a different widget swaps popover position (no stacking)', async () => {
		const { useGridManager } = await import('../useGridManager.js')
		const canEdit = { value: true }
		const grid = useGridManager({
			canEdit,
			viewport: { innerWidth: 1920, innerHeight: 1080 },
		})
		grid.onWidgetRightClick(makeEvent(100, 100), { id: 'a' })
		expect(grid.state.selectedWidget.id).toBe('a')
		expect(grid.state.contextMenuPosition).toEqual({ x: 100, y: 100 })
		grid.onWidgetRightClick(makeEvent(500, 500), { id: 'b' })
		expect(grid.state.selectedWidget.id).toBe('b')
		expect(grid.state.contextMenuPosition).toEqual({ x: 500, y: 500 })
		expect(grid.state.contextMenuOpen).toBe(true)
	})

	it('REQ-WDG-016: closeContextMenu clears state', async () => {
		const { useGridManager } = await import('../useGridManager.js')
		const canEdit = { value: true }
		const grid = useGridManager({
			canEdit,
			viewport: { innerWidth: 1920, innerHeight: 1080 },
		})
		grid.onWidgetRightClick(makeEvent(100, 100), { id: 'a' })
		grid.closeContextMenu()
		expect(grid.state.contextMenuOpen).toBe(false)
		expect(grid.state.selectedWidget).toBeNull()
	})

	it('REQ-WDG-016: outside click via document listener closes popover', async () => {
		const { useGridManager } = await import('../useGridManager.js')
		const canEdit = { value: true }
		const grid = useGridManager({
			canEdit,
			viewport: { innerWidth: 1920, innerHeight: 1080 },
		})
		grid.attach()
		grid.onWidgetRightClick(makeEvent(100, 100), { id: 'a' })
		expect(grid.state.contextMenuOpen).toBe(true)

		const outsideTarget = document.createElement('div')
		document.body.appendChild(outsideTarget)
		const evt = new MouseEvent('click', { bubbles: true })
		Object.defineProperty(evt, 'target', { value: outsideTarget })
		document.dispatchEvent(evt)

		expect(grid.state.contextMenuOpen).toBe(false)
		grid.detach()
		outsideTarget.remove()
	})

	it('REQ-WDG-016: click inside .widget-context-menu does NOT close popover', async () => {
		const { useGridManager } = await import('../useGridManager.js')
		const canEdit = { value: true }
		const grid = useGridManager({
			canEdit,
			viewport: { innerWidth: 1920, innerHeight: 1080 },
		})
		grid.attach()
		grid.onWidgetRightClick(makeEvent(100, 100), { id: 'a' })

		const wrapper = document.createElement('div')
		wrapper.className = 'widget-context-menu'
		const inner = document.createElement('button')
		wrapper.appendChild(inner)
		document.body.appendChild(wrapper)

		const evt = new MouseEvent('click', { bubbles: true })
		Object.defineProperty(evt, 'target', { value: inner })
		document.dispatchEvent(evt)

		expect(grid.state.contextMenuOpen).toBe(true)
		grid.detach()
		wrapper.remove()
	})

	it('REQ-WDG-016: detach removes the document click listener (no leaks across mounts)', async () => {
		const { useGridManager } = await import('../useGridManager.js')
		const canEdit = { value: true }
		const grid = useGridManager({
			canEdit,
			viewport: { innerWidth: 1920, innerHeight: 1080 },
		})
		const removeSpy = vi.spyOn(document, 'removeEventListener')
		grid.attach()
		grid.detach()
		const removeCalls = removeSpy.mock.calls.filter((c) => c[0] === 'click')
		expect(removeCalls.length).toBeGreaterThan(0)
		expect(grid.state.contextMenuOpen).toBe(false)
		removeSpy.mockRestore()
	})

	it('REQ-WDG-015 edit: triggerEdit forwards selected widget to onEdit and closes popover', async () => {
		const { useGridManager } = await import('../useGridManager.js')
		const canEdit = { value: true }
		const onEdit = vi.fn()
		const grid = useGridManager({
			canEdit,
			onEdit,
			viewport: { innerWidth: 1920, innerHeight: 1080 },
		})
		const widget = { id: 'edit-me' }
		grid.onWidgetRightClick(makeEvent(100, 100), widget)
		grid.triggerEdit()
		expect(onEdit).toHaveBeenCalledWith(widget)
		expect(grid.state.contextMenuOpen).toBe(false)
	})

	it('REQ-WDG-015 remove: triggerRemove forwards selected widget to onRemove and closes popover', async () => {
		const { useGridManager } = await import('../useGridManager.js')
		const canEdit = { value: true }
		const onRemove = vi.fn()
		const grid = useGridManager({
			canEdit,
			onRemove,
			viewport: { innerWidth: 1920, innerHeight: 1080 },
		})
		const widget = { id: 'kill-me' }
		grid.onWidgetRightClick(makeEvent(100, 100), widget)
		grid.triggerRemove()
		expect(onRemove).toHaveBeenCalledWith(widget)
		expect(grid.state.contextMenuOpen).toBe(false)
	})

	it('REQ-WDG-015 cancel: closeContextMenu fires no API callback', async () => {
		const { useGridManager } = await import('../useGridManager.js')
		const canEdit = { value: true }
		const onEdit = vi.fn()
		const onRemove = vi.fn()
		const grid = useGridManager({
			canEdit,
			onEdit,
			onRemove,
			viewport: { innerWidth: 1920, innerHeight: 1080 },
		})
		grid.onWidgetRightClick(makeEvent(100, 100), { id: 'x' })
		grid.closeContextMenu()
		expect(onEdit).not.toHaveBeenCalled()
		expect(onRemove).not.toHaveBeenCalled()
	})
})

describe('nudgePlacement (keyboard-accessible repositioning)', () => {
	const base = { id: 'a', gridX: 3, gridY: 2, gridWidth: 4, gridHeight: 4 }

	it('MIN_CELLS mirrors the gs-min floor', () => {
		expect(MIN_CELLS).toBe(2)
	})

	it('move-right / move-down shift by one cell', () => {
		expect(nudgePlacement(base, 'move-right', []).gridX).toBe(4)
		expect(nudgePlacement(base, 'move-down', []).gridY).toBe(3)
	})

	it('move-up / move-left clamp at the grid origin', () => {
		const atOrigin = { id: 'a', gridX: 0, gridY: 0, gridWidth: 4, gridHeight: 4 }
		expect(nudgePlacement(atOrigin, 'move-up', []).gridY).toBe(0)
		expect(nudgePlacement(atOrigin, 'move-left', []).gridX).toBe(0)
	})

	it('move-right clamps at the right edge (x + w <= columns)', () => {
		const nearEdge = { id: 'a', gridX: 8, gridY: 0, gridWidth: 4, gridHeight: 4 }
		// columns = 12, w = 4 → max x is 8, so move-right is a no-op.
		expect(
			nudgePlacement(nearEdge, 'move-right', [], { gridColumns: 12 }).gridX,
		).toBe(8)
	})

	it('grow-width / grow-height increase size by one cell', () => {
		expect(nudgePlacement(base, 'grow-width', []).gridWidth).toBe(5)
		expect(nudgePlacement(base, 'grow-height', []).gridHeight).toBe(5)
	})

	it('shrink-width / shrink-height floor at MIN_CELLS', () => {
		const small = { id: 'a', gridX: 0, gridY: 0, gridWidth: 2, gridHeight: 2 }
		expect(nudgePlacement(small, 'shrink-width', []).gridWidth).toBe(2)
		expect(nudgePlacement(small, 'shrink-height', []).gridHeight).toBe(2)
	})

	it('grow-width cannot exceed the column count', () => {
		const wide = { id: 'a', gridX: 0, gridY: 0, gridWidth: 12, gridHeight: 4 }
		expect(
			nudgePlacement(wide, 'grow-width', [], { gridColumns: 12 }).gridWidth,
		).toBe(12)
	})

	it('reports collisions with other placements as push-downs (drag parity)', () => {
		const target = { id: 'a', gridX: 0, gridY: 0, gridWidth: 4, gridHeight: 2 }
		const others = [
			{ id: 'b', gridX: 0, gridY: 1, gridWidth: 4, gridHeight: 2 },
			{ id: 'c', gridX: 8, gridY: 8, gridWidth: 2, gridHeight: 2 },
		]
		// Growing height to overlap 'b' should push 'b' below the new rect.
		const result = nudgePlacement(target, 'grow-height', others)
		expect(result.gridHeight).toBe(3)
		expect(result.pushed).toEqual([{ id: 'b', gridY: 3 }])
	})

	it('an unknown action is a no-op', () => {
		const result = nudgePlacement(base, 'not-a-real-action', [])
		expect(result).toMatchObject({
			gridX: 3,
			gridY: 2,
			gridWidth: 4,
			gridHeight: 4,
		})
	})
})

describe('quicklinks sizing — REQ-QLNK-011', () => {
	it('a new quicklinks widget is 4 columns by 2 rows', () => {
		expect(defaultSizeFor('quicklinks', 12)).toEqual({ w: 4, h: 2 })
	})
})

describe('default sizes that fit the content (#3747, #3734, #3743)', () => {
	it('a new label keeps the default width and is two rows tall (#3747)', () => {
		expect(defaultSizeFor('label', 12)).toEqual({ w: 4, h: 2 })
		expect(defaultSizeFor('label', 3)).toEqual({ w: 3, h: 2 })
	})

	it('a new banner spans every column and is two rows tall', () => {
		expect(defaultSizeFor('banner', 12)).toEqual({ w: 12, h: 2 })
		expect(defaultSizeFor('banner', 6)).toEqual({ w: 6, h: 2 })
	})

	it('a new chart, graph, pie chart and activity report are taller than the 4 by 4 default', () => {
		expect(defaultSizeFor('chart', 12)).toEqual({ w: 4, h: 6 })
		expect(defaultSizeFor('graph', 12)).toEqual({ w: 4, h: 6 })
		expect(defaultSizeFor('pie-chart', 12)).toEqual({ w: 4, h: 5 })
		expect(defaultSizeFor('activity-report', 12)).toEqual({ w: 4, h: 6 })
	})

	it('a new map, embedded page and week strip are eight rows tall, room for a 400 px frame', () => {
		expect(defaultSizeFor('map', 12)).toEqual({ w: 4, h: 8 })
		expect(defaultSizeFor('iframe', 12)).toEqual({ w: 4, h: 8 })
		expect(defaultSizeFor('week-strip', 12)).toEqual({ w: 4, h: 8 })
		expect(defaultSizeFor('week-strip', 2)).toEqual({ w: 2, h: 8 })
	})

	it('a new active filters panel starts two rows tall and may still shrink to one row', () => {
		expect(defaultSizeFor('active-filters', 12)).toEqual({ w: 12, h: 2 })
		const rect = {
			id: 1,
			gridX: 0,
			gridY: 0,
			gridWidth: 12,
			gridHeight: 2,
			widgetId: 'active-filters',
		}
		expect(nudgePlacement(rect, 'shrink-height', []).gridHeight).toBe(1)
	})

	it('an own width never exceeds the dashboard columns', () => {
		expect(defaultSizeFor('quicklinks', 3)).toEqual({ w: 3, h: 2 })
	})

	it('an inherited object key is no widget type', () => {
		expect(defaultSizeFor('toString', 12)).toEqual({
			w: DEFAULT_W,
			h: DEFAULT_H,
		})
	})
})

describe('divider sizing — REQ-DIV-006', () => {
	it('a new divider spans every column and is one row tall; other widgets keep the default', () => {
		expect(defaultSizeFor('divider', 12)).toEqual({ w: 12, h: 1 })
		expect(defaultSizeFor('divider', 6)).toEqual({ w: 6, h: 1 })
		expect(defaultSizeFor('calendar', 12)).toEqual({
			w: DEFAULT_W,
			h: DEFAULT_H,
		})
	})

	it('a divider shrinks to one row; any other widget stops at two', () => {
		const rect = { id: 1, gridX: 0, gridY: 0, gridWidth: 8, gridHeight: 2 }
		expect(
			nudgePlacement({ ...rect, widgetId: 'divider' }, 'shrink-height', [])
				.gridHeight,
		).toBe(1)
		expect(
			nudgePlacement(
				{ ...rect, widgetId: 'divider', gridHeight: 1 },
				'shrink-height',
				[],
			).gridHeight,
		).toBe(1)
		expect(
			nudgePlacement({ ...rect, widgetId: 'text' }, 'shrink-height', [])
				.gridHeight,
		).toBe(2)
	})
})
