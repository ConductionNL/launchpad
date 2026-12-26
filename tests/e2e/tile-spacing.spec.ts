/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * One tile spacing everywhere (review item 29, board LpToday): every App or
 * link tile fills its own grid cell, so the only space between two tiles is
 * the grid's gutter, and every tile has the board's 8px corners. On the start
 * page a link tile (the shared link tile, under the widget wrapper) kept the
 * renderer's 16px padding: the 'Working together' tiles stood 48px apart and
 * 32px smaller than their cells, against 16px between the app tiles of 'My
 * apps'.
 *
 * Reads the start page every installation gets (REQ-DWB-008: the Vandaag
 * layout, whose 'Working together' row holds three link tiles side by side).
 *
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 */

import { expect, test } from '@playwright/test'

test('the start page link tiles fill their cells: the grid gutter is the only space between them, corners 8px', async ({
	page,
}) => {
	test.setTimeout(120_000)
	await page.goto('/index.php/apps/launchpad/start')

	const tiles = page.locator('.launchpad-grid-item:has(.cn-dash-tile-widget)')
	await expect(tiles.first()).toBeAttached({ timeout: 30_000 })
	const count = await tiles.count()
	expect(
		count,
		'the Working together row holds several link tiles',
	).toBeGreaterThanOrEqual(2)

	const boxes: Array<{
		cell: { x: number; y: number; width: number; height: number }
		box: { x: number; y: number; width: number; height: number }
	}> = []
	for (let i = 0; i < count; i++) {
		const item = tiles.nth(i)
		await item.scrollIntoViewIfNeeded()
		const tile = item.locator('.cn-dash-tile-widget')
		await expect(tile).toBeVisible({ timeout: 30_000 })
		await expect(tile).toHaveCSS('border-radius', '8px')
		const cell = (await item.boundingBox())!
		const box = (await tile.boundingBox())!
		// Each link tile is as large as its cell: no inset of its own.
		expect(
			Math.abs(box.x - cell.x),
			'the tile starts at its cell',
		).toBeLessThanOrEqual(1)
		expect(
			Math.abs(box.y - cell.y),
			'the tile starts at its cell',
		).toBeLessThanOrEqual(1)
		expect(
			Math.abs(box.width - cell.width),
			'the tile is as wide as its cell',
		).toBeLessThanOrEqual(1)
		expect(
			Math.abs(box.height - cell.height),
			'the tile is as tall as its cell',
		).toBeLessThanOrEqual(1)
		boxes.push({ cell, box })
	}

	// Two tiles on one row stand one gutter apart: the gutter between their
	// cells, nothing more.
	const row = boxes
		.filter((b) => Math.abs(b.box.y - boxes[0].box.y) <= 1)
		.sort((a, b) => a.box.x - b.box.x)
	expect(row.length, 'at least two link tiles share a row').toBeGreaterThanOrEqual(
		2,
	)
	for (let i = 1; i < row.length; i++) {
		const tileGap = row[i].box.x - (row[i - 1].box.x + row[i - 1].box.width)
		const cellGap = row[i].cell.x - (row[i - 1].cell.x + row[i - 1].cell.width)
		expect(
			Math.abs(tileGap - cellGap),
			'the gutter is the only space between two tiles',
		).toBeLessThanOrEqual(1)
		expect(tileGap, 'two tiles stand one gutter apart').toBeLessThanOrEqual(17)
	}
})
