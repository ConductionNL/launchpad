/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Children inside a container in edit mode (REQ-CONT-005, Refs #3499 AC3 and
 * AC4): a child moves and resizes inside the container's own grid and is
 * removed from its menu, the change is stored on Save, and the widgets around
 * the container stay where they are. An empty container and an empty open tab
 * say what they are for in edit mode and show nothing of that in view mode.
 *
 * Before #3499 AC3 a moved or resized child snapped back after Save: the inner
 * grid's change handler looked for a data attribute the children do not carry.
 *
 *   @e2e container-widget::a-child-moved-inside-the-container-stays-there
 *   @e2e container-widget::a-child-resized-inside-the-container-keeps-its-new-size
 *   @e2e container-widget::a-child-removed-from-its-menu-is-gone-after-save
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, test } from '@playwright/test'
import {
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import { enterEditMode, saveEditDraft } from './support/dashboardSwitcher.ts'
import { adminContext } from './support/principals.ts'

const API = '/index.php/apps/launchpad/api'
const STAMP = Date.now().toString(36)
const HOLDER = `Bak ${STAMP}`
const FIRST = `Eerste ${STAMP}`
const SECOND = `Tweede ${STAMP}`
const SIBLING = `Buur ${STAMP}`
const EMPTY = `Leeg ${STAMP}`
const TABS = `Werk ${STAMP}`

type Child = {
	id?: string
	type?: string
	widgetId?: string
	gridX: number
	gridY: number
	gridWidth: number
	gridHeight: number
	content: Record<string, any>
}
type Row = {
	id: number
	widgetId: string
	gridX: number
	gridY: number
	gridWidth: number
	gridHeight: number
	content: Record<string, any>
}

let admin: APIRequestContext
let dashboard: SeededDashboard | null = null

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)

/**
 * The placements of the seeded dashboard as stored.
 *
 * @return the rows.
 */
async function stored(): Promise<Row[]> {
	const res = await admin.get(`${API}/dashboard/${dashboard!.id}`)
	expect(res.status(), await res.text()).toBe(200)
	const body = await res.json()
	const data = body.data ?? body
	return (data.placements ?? data.dashboard?.placements ?? []) as Row[]
}

/**
 * The stored children of the holder container.
 *
 * @return the children.
 */
async function storedChildren(): Promise<Child[]> {
	const holder = (await stored()).find((row) => row.content?.title === HOLDER)!
	return (holder.content.placements ?? []) as Child[]
}

/**
 * Place a widget on the seeded dashboard over the API.
 *
 * @param widgetId The widget type.
 * @param content Its content.
 * @param grid Its outer-grid spot.
 */
async function place(
	widgetId: string,
	content: Record<string, unknown>,
	grid: Record<string, number>,
): Promise<void> {
	const res = await admin.post(`${API}/dashboard/${dashboard!.id}/widgets`, {
		data: { widgetId, ...grid, content },
	})
	expect(res.status(), await res.text()).toBeLessThan(300)
}

/**
 * Open the seeded dashboard, in edit mode unless asked otherwise.
 *
 * @param page The page.
 * @param edit Whether to enter edit mode.
 */
async function open(page: Page, edit = true): Promise<void> {
	await admin.post(`${API}/dashboards/active`, { data: { uuid: dashboard!.uuid } })
	await page.goto('/index.php/apps/launchpad', { waitUntil: 'domcontentloaded' })
	await expect(
		page.locator(
			`[data-testid="launchpad-dashboard-region"][data-dashboard-uuid="${dashboard!.uuid}"]`,
		),
	).toBeVisible({ timeout: 30_000 })
	if (edit) {
		await enterEditMode(page)
	}
}

/**
 * The inner-grid cell of a child, found by its label text.
 *
 * @param page The page.
 * @param text The child's label text.
 * @return the cell.
 */
function childCell(page: Page, text: string): Locator {
	return page
		.locator('.launchpad-container-grid > .grid-stack-item')
		.filter({ has: page.getByText(text, { exact: true }) })
}

/**
 * Drag with the mouse in small steps, so GridStack sees a real drag.
 *
 * @param page The page.
 * @param from The start point.
 * @param from.x The start x.
 * @param from.y The start y.
 * @param dx Horizontal distance.
 * @param dy Vertical distance.
 */
async function drag(
	page: Page,
	from: { x: number; y: number },
	dx: number,
	dy: number,
): Promise<void> {
	await page.mouse.move(from.x, from.y)
	await page.mouse.down()
	for (let step = 1; step <= 10; step++) {
		await page.mouse.move(from.x + (dx * step) / 10, from.y + (dy * step) / 10, {
			steps: 2,
		})
	}
	await page.mouse.up()
}

test.beforeAll(async () => {
	admin = await adminContext()
	dashboard = await seedActiveDashboard(admin, `E2E container children ${STAMP}`)
	await place(
		'container',
		{
			title: HOLDER,
			backgroundColor: 'transparent',
			padding: 'medium',
			placements: [
				{
					id: `a-${STAMP}`,
					type: 'label',
					gridX: 0,
					gridY: 0,
					gridWidth: 2,
					gridHeight: 2,
					content: { text: FIRST },
				},
				{
					id: `b-${STAMP}`,
					type: 'label',
					gridX: 2,
					gridY: 0,
					gridWidth: 2,
					gridHeight: 2,
					content: { text: SECOND },
				},
			],
		},
		{ gridX: 0, gridY: 0, gridWidth: 6, gridHeight: 8 },
	)
	await place(
		'label',
		{ text: SIBLING },
		{ gridX: 6, gridY: 0, gridWidth: 6, gridHeight: 2 },
	)
	await place(
		'container',
		{
			title: EMPTY,
			placements: [],
			backgroundColor: 'transparent',
			padding: 'medium',
		},
		{ gridX: 6, gridY: 2, gridWidth: 6, gridHeight: 3 },
	)
	await place(
		'tabs',
		{ title: TABS, tabs: [{ id: 'team', title: 'Team', placements: [] }] },
		{ gridX: 6, gridY: 5, gridWidth: 6, gridHeight: 3 },
	)
})

test.afterAll(async () => {
	await removeSeededDashboard(admin, dashboard)
	await admin.dispose()
})

// @e2e container-widget::a-child-moved-inside-the-container-stays-there
test('a child moved inside the container is stored there, the widgets around it stay put', async ({
	page,
}) => {
	const sibling = (await stored()).find((row) => row.content?.text === SIBLING)!
	await open(page)
	const cell = childCell(page, FIRST)
	await expect(cell).toBeVisible({ timeout: 15_000 })
	await cell.scrollIntoViewIfNeeded()
	const box = (await cell.boundingBox())!
	// Onto the second child's column, inside the container's own grid. The
	// inner grid packs upwards, so where the child lands is read back from the
	// grid; it is grabbed by its edge (not the label text).
	const second = (await childCell(page, SECOND).boundingBox())!
	await drag(
		page,
		{ x: box.x + 12, y: box.y + 12 },
		second.x - box.x,
		box.height * 0.6,
	)
	await expect(cell).not.toHaveAttribute('gs-x', '0')
	const landed = [
		Number(await cell.getAttribute('gs-x')),
		Number(await cell.getAttribute('gs-y')),
	]
	expect(await saveEditDraft(page)).toBeLessThan(300)

	const first = (await storedChildren()).find(
		(child) => child.content?.text === FIRST,
	)!
	expect([first.gridX, first.gridY]).toEqual(landed)
	// Still a child: not a dashboard placement of its own.
	expect((await stored()).some((row) => row.content?.text === FIRST)).toBe(false)
	const siblingAfter = (await stored()).find((row) => row.id === sibling.id)!
	expect([
		siblingAfter.gridX,
		siblingAfter.gridY,
		siblingAfter.gridWidth,
		siblingAfter.gridHeight,
	]).toEqual([sibling.gridX, sibling.gridY, sibling.gridWidth, sibling.gridHeight])

	// It stays there after a reload.
	await page.reload()
	await expect(childCell(page, FIRST)).toBeVisible({ timeout: 30_000 })
	await expect(childCell(page, FIRST)).toHaveAttribute('gs-x', String(first.gridX))
	await expect(childCell(page, FIRST)).toHaveAttribute('gs-y', String(first.gridY))
})

// @e2e container-widget::a-child-resized-inside-the-container-keeps-its-new-size
test('a child resized inside the container keeps its new size', async ({ page }) => {
	const before = (await storedChildren()).find(
		(child) => child.content?.text === SECOND,
	)!
	const holderBefore = (await stored()).find(
		(row) => row.content?.title === HOLDER,
	)!
	await open(page)
	const cell = childCell(page, SECOND)
	await expect(cell).toBeVisible({ timeout: 15_000 })
	await cell.scrollIntoViewIfNeeded()
	await cell.hover()
	const handle = cell.locator('.ui-resizable-se').first()
	await expect(handle).toBeVisible({ timeout: 5_000 })
	const box = (await handle.boundingBox())!
	const cellBox = (await cell.boundingBox())!
	await drag(
		page,
		{ x: box.x + box.width / 2, y: box.y + box.height / 2 },
		0,
		cellBox.height,
	)
	expect(await saveEditDraft(page)).toBeLessThan(300)

	const after = (await storedChildren()).find(
		(child) => child.content?.text === SECOND,
	)!
	expect(after.gridHeight).toBeGreaterThan(before.gridHeight)
	const holderAfter = (await stored()).find((row) => row.id === holderBefore.id)!
	expect([holderAfter.gridX, holderAfter.gridY]).toEqual([
		holderBefore.gridX,
		holderBefore.gridY,
	])
})

// @e2e container-widget::a-child-removed-from-its-menu-is-gone-after-save
test('a child removed from its menu is gone from the container after Save', async ({
	page,
}) => {
	await open(page)
	const cell = childCell(page, SECOND)
	await expect(cell).toBeVisible({ timeout: 15_000 })
	await cell.scrollIntoViewIfNeeded()
	await cell.hover()
	await cell.getByRole('button', { name: /widget menu/i }).click()
	await page.getByRole('menuitem', { name: /remove widget/i }).click()
	// Deleting may ask first (the kit's remove dialog); confirm when it does.
	const ask = page.getByRole('dialog', { name: /remove|delete/i })
	if (await ask.isVisible({ timeout: 2_000 }).catch(() => false)) {
		await ask.getByRole('button', { name: /^(remove|delete)/i }).click()
	}
	await expect(childCell(page, SECOND)).toHaveCount(0, { timeout: 10_000 })
	expect(await saveEditDraft(page)).toBeLessThan(300)

	const children = await storedChildren()
	expect(children.map((child) => child.content?.text)).toEqual([FIRST])
})

test('an empty container and an empty tab say how to fill them in edit mode only', async ({
	page,
}) => {
	await open(page, false)
	const empty = page
		.locator('.container-widget')
		.filter({ has: page.getByText(EMPTY, { exact: true }) })
	await expect(empty).toBeVisible({ timeout: 15_000 })
	await expect(empty.getByTestId('container-empty')).toHaveCount(0)
	await expect(page.getByRole('button', { name: /add widget here/i })).toHaveCount(
		0,
	)

	await enterEditMode(page)
	await expect(empty.getByTestId('container-empty')).toBeVisible({
		timeout: 15_000,
	})
	await expect(empty.getByTestId('container-empty')).toContainText(
		/nothing in this container yet/i,
	)
	await expect(empty.getByTestId('container-add-here-empty')).toBeVisible()
	const tabs = page
		.getByTestId('tabs-widget')
		.filter({ has: page.getByRole('tablist', { name: TABS }) })
	await expect(
		tabs.getByRole('tabpanel').getByTestId('container-empty'),
	).toBeVisible()
	await expect(
		tabs.getByRole('tabpanel').getByRole('button', { name: /add widget here/i }),
	).toBeVisible()
})
