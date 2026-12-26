/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Tiles from the tile form take the next free spot (launchpad #3489, recheck of
 * 8 Dec, REQ-GRID-006): Add widget → App or link tile → An app, three apps
 * ticked, Save: the three tiles land side by side in the first free row, not
 * in the first column under each other. No existing widget moves.
 *
 *   @e2e grid-layout::several-tiles-each-take-the-next-free-spot
 */

import type { APIRequestContext } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, test } from '@playwright/test'
import {
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import { openTileAppChooser, saveEditDraft } from './support/dashboardSwitcher.ts'
import { adminContext, API } from './support/principals.ts'

let admin: APIRequestContext
let dashboard: SeededDashboard | null = null

test.setTimeout(120_000)

test.beforeAll(async () => {
	admin = await adminContext()
	dashboard = await seedActiveDashboard(
		admin,
		`First free spot ${Date.now().toString(36)}`,
	)
})

test.afterAll(async () => {
	await removeSeededDashboard(admin, dashboard)
	await admin?.dispose()
})

/**
 * The dashboard's stored placements.
 *
 * @return the placements.
 */
async function placements(): Promise<
	Array<{
		id: number
		gridX: number
		gridY: number
		gridWidth: number
		gridHeight: number
	}>
> {
	const res = await admin.get(`${API}/dashboard/${dashboard!.id}`)
	expect(res.status()).toBe(200)
	const body = await res.json()
	return body.placements ?? body.dashboard?.placements ?? []
}

// @e2e grid-layout::several-tiles-each-take-the-next-free-spot
test('#3489: three app tiles from "An app" each take the next free spot', async ({
	page,
}) => {
	await page.setViewportSize({ width: 1440, height: 900 })
	await page.goto('/index.php/apps/launchpad', { waitUntil: 'domcontentloaded' })
	await expect(
		page.locator(
			`[data-testid="launchpad-dashboard-region"][data-dashboard-uuid="${dashboard!.uuid}"]`,
		),
	).toBeVisible({ timeout: 30_000 })
	const before = await placements()

	const chooser = await openTileAppChooser(page)
	const boxes = chooser.locator('input[type="checkbox"]:not(:disabled)')
	await expect(boxes.nth(2)).toBeVisible()
	for (const index of [0, 1, 2]) {
		await boxes.nth(index).check()
	}
	await page.getByTestId('tile-editor-save').click()
	await expect(chooser).toBeHidden({ timeout: 10_000 })
	expect(await saveEditDraft(page)).toBeLessThan(300)

	const after = await placements()
	const known = new Set(before.map((p) => p.id))
	const tiles = after
		.filter((p) => !known.has(p.id))
		.sort((a, b) => a.gridY - b.gridY || a.gridX - b.gridX)
	expect(tiles).toHaveLength(3)
	// Side by side in one row: same y, each starting where the one before ends.
	expect(new Set(tiles.map((t) => t.gridY)).size, JSON.stringify(tiles)).toBe(1)
	expect(tiles[1].gridX, JSON.stringify(tiles)).toBe(
		tiles[0].gridX + tiles[0].gridWidth,
	)
	expect(tiles[2].gridX, JSON.stringify(tiles)).toBe(
		tiles[1].gridX + tiles[1].gridWidth,
	)
	// Nothing that was there moved.
	for (const old of before) {
		expect(after.find((p) => p.id === old.id)).toMatchObject({
			gridX: old.gridX,
			gridY: old.gridY,
		})
	}
})
