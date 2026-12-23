/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Add at… menu by keyboard (widgets REQ-WDG-071): a Calendar card
 * focused in the picker and opened with Enter offers a menu headed "Add
 * Calendar at" whose first item names the first free spot; choosing it puts
 * the card there. The expected spot is found by a row-by-row scan of the
 * other placements.
 *
 * @e2e openspec/specs/widgets/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { enterEditMode } from './support/dashboardSwitcher.ts'
import { adminContext, API } from './support/principals.ts'

const APP = '/index.php/apps/launchpad'
const STAMP = Date.now()

let admin: APIRequestContext
let dashboard: { id: number; slug: string } | null = null

test.setTimeout(120_000)

interface Placement {
	id: number
	widgetId: string
	gridX: number
	gridY: number
	gridWidth: number
	gridHeight: number
}

/**
 * The dashboard's stored placements.
 *
 * @return the placements.
 */
async function stored(): Promise<Placement[]> {
	const res = await admin.get(`${API}/dashboard/${dashboard!.id}`)
	expect(res.status(), await res.text()).toBe(200)
	return ((await res.json()).placements ?? []) as Placement[]
}

/**
 * The first free spot, scanning row by row from the top left, on a 12-column grid.
 *
 * @param others the placements already on the grid.
 * @param width the card's width in columns.
 * @param height the card's height in rows.
 * @return the spot.
 */
function firstFreeSpot(
	others: Placement[],
	width: number,
	height: number,
): { x: number; y: number } {
	const free = (x: number, y: number): boolean =>
		others.every(
			(o) =>
				x + width <= o.gridX
				|| o.gridX + o.gridWidth <= x
				|| y + height <= o.gridY
				|| o.gridY + o.gridHeight <= y,
		)
	for (let y = 0; y < 500; y++) {
		for (let x = 0; x + width <= 12; x++) {
			if (free(x, y)) {
				return { x, y }
			}
		}
	}
	throw new Error('no free spot found')
}

test.beforeAll(async () => {
	admin = await adminContext()
	const name = `E2E Toetsenbord vrije plek ${STAMP}`
	const created = await admin.post(`${API}/dashboard`, {
		data: { name, slug: name.toLowerCase().replace(/[^a-z0-9]+/g, '-') },
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	const body = await created.json()
	const dash = body.dashboard ?? body.data?.dashboard ?? body
	dashboard = { id: Number(dash.id), slug: String(dash.slug) }
})

test.afterAll(async () => {
	if (dashboard !== null) {
		await admin.delete(`${API}/dashboard/${dashboard.id}`)
	}
	await admin.dispose()
})

// @e2e widgets::add-at-by-keyboard-still-works
test('Enter on the focused Calendar card opens the Add Calendar at menu, and its first item places Calendar at the first free spot', async ({
	page,
}) => {
	const before = await stored()
	expect(before.some((p) => p.widgetId === 'calendar')).toBe(false)

	await page.goto(`${APP}/${dashboard!.slug}`)
	await enterEditMode(page)
	await page
		.getByRole('button', { name: /Add widget/ })
		.first()
		.click()
	const card = page.locator('[data-testid="widget-picker-type-calendar"]')
	await card.focus()
	await page.keyboard.press('Enter')
	const menu = page.locator('[data-testid="cn-widget-picker-add-at"]')
	await expect(menu).toBeVisible({ timeout: 10_000 })
	await expect(menu).toContainText('Add Calendar at')
	const first = menu.getByRole('menuitem').first()
	await expect(first).toContainText('First free spot: column')
	await first.click()

	// Calendar carries a setup window: tick the first calendar and save it.
	const setup = page.getByRole('dialog', { name: /set up widget/i })
	await expect(setup).toBeVisible({ timeout: 10_000 })
	await setup.getByText('Personal', { exact: true }).click()
	await expect(
		setup
			.getByRole('group', { name: 'Calendars' })
			.getByRole('checkbox')
			.first(),
	).toBeChecked()
	await setup.getByRole('button', { name: 'Save' }).click()
	await expect(setup).toHaveCount(0)

	// The draft shows the card; the server knows nothing about it yet.
	const calendar = page.locator('.launchpad-grid-item [data-widget-id="calendar"]')
	await expect(calendar).toHaveCount(1, { timeout: 30_000 })
	expect((await stored()).some((p) => p.widgetId === 'calendar')).toBe(false)

	// Save: the placement is stored at the first free spot for its size.
	await page.locator('[data-testid="cn-page-edit-bar-save"]').click()
	await expect
		.poll(async () => (await stored()).some((p) => p.widgetId === 'calendar'), {
			timeout: 30_000,
		})
		.toBe(true)
	const all = await stored()
	const placed = all.find((p) => p.widgetId === 'calendar')!
	const others = all.filter((p) => p !== placed && p.id !== placed.id)
	expect(placed.gridWidth).toBeGreaterThan(0)
	expect(placed.gridHeight).toBeGreaterThan(0)
	expect(firstFreeSpot(others, placed.gridWidth, placed.gridHeight)).toEqual({
		x: placed.gridX,
		y: placed.gridY,
	})
})
