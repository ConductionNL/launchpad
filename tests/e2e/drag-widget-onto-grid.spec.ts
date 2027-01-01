/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Drag a widget from Add widget onto the grid, and place one without a mouse
 * (change drag-widget-onto-grid, REQ-WDG-051, REQ-WDG-052; board
 * LpDragWidget, design-system#1227).
 *
 * The admin edits a fresh dashboard of their own. The card is the Recent
 * activity widget, which every Nextcloud ships. Every drop and choice goes
 * into the edit draft; the test checks that nothing is stored before Save.
 *
 * Gate-19 @e2e traceability:
 *   @e2e widgets::dragging-calendar-to-a-free-spot
 *   @e2e widgets::dragging-calendar-still-lands-in-the-draft
 *   @e2e widgets::the-drop-lands-in-the-draft
 *   @e2e widgets::escape-cancels-the-drag
 *   @e2e widgets::first-free-spot-by-keyboard
 *   @e2e widgets::choosing-column-and-row
 *
 * @e2e openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { enterEditMode } from './support/dashboardSwitcher.ts'
import { adminContext, API } from './support/principals.ts'

const APP = '/index.php/apps/launchpad'
const STAMP = Date.now()
const SCREEN = { width: 1920, height: 1080 }
const CARD = 'widget-picker-widget-activity'

let admin: APIRequestContext
let dashboard: { id: number; slug: string } | null = null

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)
test.use({ viewport: SCREEN })

test.beforeAll(async () => {
	admin = await adminContext()
	const name = `E2E Slepen ${STAMP}`
	const created = await admin.post(`${API}/dashboard`, {
		data: { name, slug: `e2e-slepen-${STAMP}` },
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	const body = await created.json()
	const dash = body.dashboard ?? body.data?.dashboard ?? body
	dashboard = {
		id: Number(dash.id),
		slug: String(dash.slug ?? `e2e-slepen-${STAMP}`),
	}
})

test.afterAll(async () => {
	if (dashboard !== null) {
		await admin.delete(`${API}/dashboard/${dashboard.id}`)
	}
	await admin.dispose()
})

/**
 * How many placements the server holds for the dashboard.
 *
 * @return The count.
 */
async function storedCount(): Promise<number> {
	const res = await admin.get(`${API}/dashboard/${dashboard!.id}`)
	expect(res.status()).toBe(200)
	const body = await res.json()
	return (body.placements ?? []).length
}

/**
 * Open the dashboard in edit mode with Add widget open, the card in view.
 *
 * @param page The page.
 * @return The card.
 */
async function openPicker(page: Page): Promise<Locator> {
	await page.goto(`${APP}/${dashboard!.slug}`)
	await enterEditMode(page)
	await page.getByTestId('cn-page-edit-bar-add-widget').click()
	const card = page.getByTestId(CARD)
	await expect(card).toBeVisible({ timeout: 15_000 })
	await card.scrollIntoViewIfNeeded()
	return card
}

/**
 * The Add widget window collapsed into its tray while a card is dragged, found
 * by its role and name (what a screen reader announces).
 *
 * @param page The page.
 * @return The tray.
 */
function tray(page: Page): Locator {
	return page.getByRole('region', {
		name: /Add widget, collapsed while dragging|Widget toevoegen, ingeklapt tijdens het slepen/,
	})
}

/**
 * The draft placements the grid shows: `[x, y, w, h]` per new widget.
 *
 * @param page The page.
 * @return The new widgets' cells.
 */
async function draftCells(page: Page): Promise<number[][]> {
	return page.evaluate(() =>
		[...document.querySelectorAll('.grid-stack > .grid-stack-item')]
			.filter((item) =>
				String(
					item
						.querySelector('[data-placement-id]')
						?.getAttribute('data-placement-id') ?? '',
				).startsWith('draft'),
			)
			.map((item) =>
				['gs-x', 'gs-y', 'gs-w', 'gs-h'].map((name) =>
					Number(item.getAttribute(name) ?? 0),
				),
			),
	)
}

// @e2e widgets::dragging-calendar-to-a-free-spot
// @e2e widgets::dragging-calendar-still-lands-in-the-draft
// @e2e widgets::the-drop-lands-in-the-draft
test('dragging a card onto the grid shows the tray and the outline, and drops it into the draft there', async ({
	page,
}) => {
	const before = await storedCount()
	const card = await openPicker(page)
	const grid = (await page
		.locator('.cn-dashboard-grid .grid-stack')
		.boundingBox())!
	const from = (await card.boundingBox())!

	await page.mouse.move(from.x + from.width / 2, from.y + from.height / 2)
	await page.mouse.down()
	await page.mouse.move(
		from.x + from.width / 2 + 10,
		from.y + from.height / 2 + 10,
		{ steps: 3 },
	)
	// Column 7, row 3: the middle of the seventh column, the middle of the third row.
	await page.mouse.move(grid.x + (grid.width * 6.5) / 12, grid.y + 60 * 2 + 30, {
		steps: 15,
	})

	await expect(tray(page)).toBeVisible()
	// The tray names the dragged card among the others.
	await expect(
		tray(page).locator('.cn-widget-picker-tray__card--dragged'),
	).toHaveCount(1)
	await expect(
		tray(page).locator('.cn-widget-picker-tray__card--dragged'),
	).toContainText(/activit/i)
	const outline = page.getByTestId('cn-widget-drop-outline')
	await expect(outline).toBeVisible()
	await expect(page.getByTestId('cn-widget-drop-outline-line')).toContainText(
		/^(Column 7, row 3|Kolom 7, rij 3) · /,
	)

	await page.mouse.up()
	await expect(tray(page)).toHaveCount(0)
	await expect(
		page.getByRole('dialog', { name: /add widget|widget toevoegen/i }),
	).toBeVisible()
	await expect
		.poll(() => draftCells(page))
		.toEqual([[6, 2, expect.any(Number), expect.any(Number)]])
	expect(await storedCount(), 'nothing is stored before Save').toBe(before)
})

// @e2e widgets::escape-cancels-the-drag
test('Escape in Choose column and row adds nothing and the window is back', async ({
	page,
}) => {
	const card = await openPicker(page)
	await card.focus()
	await page.keyboard.press('Enter')
	await page.getByTestId('cn-widget-picker-add-at-choose').click()
	await expect(page.getByTestId('cn-widget-drop-outline')).toBeVisible()
	await page.keyboard.press('Escape')
	await expect(page.getByTestId('cn-widget-drop-outline')).toHaveCount(0)
	await expect(tray(page)).toHaveCount(0)
	expect(await draftCells(page)).toEqual([])
})

// @e2e widgets::first-free-spot-by-keyboard
test('Enter on a card opens Add at… with the first free spot in its label, and places it there', async ({
	page,
}) => {
	const card = await openPicker(page)
	await card.focus()
	await page.keyboard.press('Enter')
	const menu = page.getByTestId('cn-widget-picker-add-at')
	await expect(menu.getByRole('menu')).toBeVisible()
	const first = menu.getByRole('menuitem').first()
	await expect(first).toBeFocused()
	const label = (await first.textContent()) ?? ''
	const match = label.match(/(\d+)\D+(\d+)/)
	expect(match, `a column and row in "${label}"`).not.toBeNull()
	await expect(menu.getByRole('menuitem')).toHaveCount(4)

	await page.keyboard.press('Enter')
	await expect
		.poll(() => draftCells(page))
		.toEqual([
			[
				Number(match![1]) - 1,
				Number(match![2]) - 1,
				expect.any(Number),
				expect.any(Number),
			],
		])
})

// @e2e widgets::choosing-column-and-row
test('Choose column and row moves the outline with the arrows and Enter places it', async ({
	page,
}) => {
	const card = await openPicker(page)
	await card.focus()
	await page.keyboard.press('Enter')
	const free =
		(await page.getByTestId('cn-widget-picker-add-at-free').textContent()) ?? ''
	const [, column, row] = free.match(/(\d+)\D+(\d+)/)!.map(Number)
	await page.getByTestId('cn-widget-picker-add-at-choose').click()
	await expect(page.getByTestId('cn-widget-drop-outline')).toBeVisible()
	await expect(
		page.getByText(
			/Arrow keys choose, Enter places, Esc goes back to the card\.|Pijltjes kiezen, Enter plaatst, Esc terug naar de kaart\./,
		),
	).toBeVisible()
	await page.keyboard.press('ArrowRight')
	await page.keyboard.press('ArrowRight')
	await page.keyboard.press('Enter')
	const cells = await draftCells(page)
	expect(cells).toHaveLength(1)
	expect(cells[0][1]).toBe(row - 1)
	// Two to the right, unless the widget already touched the last column.
	expect(cells[0][0]).toBeGreaterThan(column - 1)
})
