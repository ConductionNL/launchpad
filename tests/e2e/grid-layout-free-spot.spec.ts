/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-GRID-006 first free spot from the tile form: three app tiles added in
 * one go from "An app" land side by side under the title, at (0,2), (4,2) and
 * (8,2). Driven as the owner of a fresh account; the stored rows are read back
 * from the server and the rendered grid is checked too.
 *
 * The tile form places a `tile` at the generic 4x4 default (`defaultSizeFor`,
 * no own size for `tile`); the scenarios name that size. "A hole left by a
 * removed widget is filled" is driven the same way: two app tiles from "An
 * app", the first into the 4-wide hole, the second below the lowest widget.
 *
 * Gate-19 @e2e traceability:
 *   @e2e grid-layout::several-tiles-each-take-the-next-free-spot
 *   @e2e grid-layout::a-hole-left-by-a-removed-widget-is-filled
 *
 * @spec openspec/specs/grid-layout/spec.md
 */

import type { Page } from '@playwright/test'
import type { OwnDashboard, Rect } from './support/ownDashboard.ts'

import { expect, test } from '@playwright/test'
import { openTileAppChooser, saveEditDraft } from './support/dashboardSwitcher.ts'
import {
	openOwnDashboard,
	placementRects,
	renderedRects,
	seedTextWidget,
	setUpOwnDashboard,
	tearDownOwnDashboard,
	TOP_LEVEL_ITEMS,
} from './support/ownDashboard.ts'

let own: OwnDashboard | undefined

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)

test.afterEach(async () => {
	await tearDownOwnDashboard(own)
	own = undefined
})

/**
 * Tick the first `count` apps in the tile form's "An app" list and save the draft.
 *
 * @param page The page, on the dashboard.
 * @param count How many apps to tick.
 */
async function addAppTiles(page: Page, count: number): Promise<void> {
	const chooser = await openTileAppChooser(page)
	const boxes = chooser.locator('input[type="checkbox"]:not(:disabled)')
	await expect(boxes.nth(count - 1)).toBeVisible()
	for (let index = 0; index < count; index++) {
		await boxes.nth(index).check()
	}
	await page.getByTestId('tile-editor-save').click()
	await expect(chooser).toBeHidden({ timeout: 10_000 })
	expect(await saveEditDraft(page)).toBeLessThan(300)
}

/**
 * The rectangles the server holds that were not there before, top-left first.
 *
 * @param before The rectangles before, by placement id.
 * @return The new ones.
 */
async function newRects(
	before: Map<number, Rect>,
): Promise<Array<{ id: number } & Rect>> {
	const after = await placementRects(own!.owner.api, own!.id)
	return [...after.entries()]
		.filter(([id]) => !before.has(id))
		.map(([id, rect]) => ({ id, ...rect }))
		.sort((a, b) => a.y - b.y || a.x - b.x)
}

// @e2e grid-layout::several-tiles-each-take-the-next-free-spot
test('three app tiles added in one go land at (0,2), (4,2) and (8,2), side by side', async ({
	browser,
}) => {
	own = await setUpOwnDashboard('e2e-grid-tiles', `E2E grid tiles ${Date.now()}`)
	const start = await placementRects(own.owner.api, own.id)
	expect(start.size, 'only the title is on the dashboard').toBe(0)

	const { context, page } = await openOwnDashboard(browser, own, 0)
	try {
		await addAppTiles(page, 3)
		const tiles = await newRects(start)
		// y 0 under the title is row 2 of the full grid.
		expect(tiles.map(({ x, y, w }) => ({ x, y, w }))).toEqual([
			{ x: 0, y: 0, w: 4 },
			{ x: 4, y: 0, w: 4 },
			{ x: 8, y: 0, w: 4 },
		])
		// The tile form's size, as the scenario says.
		expect(tiles.map((tile) => tile.h)).toEqual([4, 4, 4])
		await expect(page.locator(TOP_LEVEL_ITEMS)).toHaveCount(4)
		const rendered = await renderedRects(page)
		for (const tile of tiles) {
			expect(rendered.get(tile.id)).toEqual({
				x: tile.x,
				y: tile.y,
				w: tile.w,
				h: tile.h,
			})
		}
	} finally {
		await context.close()
	}
})

// @e2e grid-layout::a-hole-left-by-a-removed-widget-is-filled
test('a tile fills the 4-wide hole under the title, the next one goes below the lowest widget', async ({
	browser,
}) => {
	own = await setUpOwnDashboard('e2e-grid-hole', `E2E grid hole ${Date.now()}`)
	// y counts from under the title: (0,2) on the full grid is y 0 here.
	await seedTextWidget(own.owner.api, own.id, { x: 0, y: 0, w: 4, h: 4 }, 'Left')
	await seedTextWidget(own.owner.api, own.id, { x: 8, y: 0, w: 4, h: 4 }, 'Right')
	await seedTextWidget(
		own.owner.api,
		own.id,
		{ x: 0, y: 4, w: 12, h: 5 },
		'Full width',
	)
	const start = await placementRects(own.owner.api, own.id)
	expect(start.size).toBe(3)

	const { context, page } = await openOwnDashboard(browser, own, 3)
	try {
		await addAppTiles(page, 2)
		const tiles = await newRects(start)
		expect(tiles.map(({ x, y, w, h }) => ({ x, y, w, h }))).toEqual([
			{ x: 4, y: 0, w: 4, h: 4 },
			{ x: 0, y: 9, w: 4, h: 4 },
		])
		// No existing widget moved.
		const after = await placementRects(own.owner.api, own.id)
		for (const [id, rect] of start) {
			expect(after.get(id)).toEqual(rect)
		}
		const rendered = await renderedRects(page)
		for (const tile of tiles) {
			expect(rendered.get(tile.id)).toEqual({
				x: tile.x,
				y: tile.y,
				w: tile.w,
				h: tile.h,
			})
		}
	} finally {
		await context.close()
	}
})
