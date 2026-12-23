/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Adding a widget into a container or a tab, and moving a container on the
 * dashboard (add-widgets-into-a-container task 5; Fixes #3499, checks #3480).
 * A dashboard widget dropped onto a container stays on the dashboard grid
 * (#3480 AC3: it used to vanish into the inner grid unseen by the draft).
 *
 * In edit mode an empty container offers "Add widget here"; the picker opens
 * scoped to that holder (its kicker reads "Add to: <holder>"), the chosen type's set-up window saves the child into
 * the holder's `content.placements[]` in the edit draft, and the edit bar's
 * Save writes it. The outer grid does not move. The same affordance in the
 * open tab of a Tabs widget writes into that tab's placements. A container
 * dragged on the outer grid stays on the page (it used to drop itself into
 * its own inner grid and vanish).
 *
 * @e2e openspec/specs/container-widget/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, test } from '@playwright/test'
import {
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import { enterEditMode, saveEditDraft } from './support/dashboardSwitcher.ts'
import { adminContext } from './support/principals.ts'
import { chooseAndAdd } from './support/widgetPicker.ts'

const API = '/index.php/apps/launchpad/api'
const STAMP = Date.now().toString(36)
const HOLDER = `Bak ${STAMP}`
const SIBLING = `Buur ${STAMP}`
const CHILD = `Kind ${STAMP}`
const TAB_CHILD = `Tabkind ${STAMP}`
const TABS = `Werk ${STAMP}`
const MOVED = `Verhuisd ${STAMP}`
const TARGET = `Doel ${STAMP}`
const DROPPED = `Tegel ${STAMP}`
const EMPTY = `Werk-bak ${STAMP}`
const FILLED = `Label ${STAMP}`

type Row = {
	id: number
	widgetId: string
	gridX: number
	gridY: number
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
 * Place a widget on the seeded dashboard over the API.
 *
 * @param widgetId The widget type.
 * @param content Its content.
 * @param grid Its outer-grid spot.
 * @return the placement id.
 */
async function place(
	widgetId: string,
	content: Record<string, unknown>,
	grid: Record<string, number>,
): Promise<number> {
	const res = await admin.post(`${API}/dashboard/${dashboard!.id}/widgets`, {
		data: { widgetId, ...grid, content },
	})
	expect(res.status(), await res.text()).toBeLessThan(300)
	return Number((await res.json()).id)
}

/**
 * Open the seeded dashboard in edit mode.
 *
 * @param page The page.
 */
async function openInEditMode(page: Page): Promise<void> {
	await admin.post('/index.php/apps/launchpad/api/dashboards/active', {
		data: { uuid: dashboard!.uuid },
	})
	await page.goto('/index.php/apps/launchpad', { waitUntil: 'domcontentloaded' })
	await expect(
		page.locator(
			`[data-testid="launchpad-dashboard-region"][data-dashboard-uuid="${dashboard!.uuid}"]`,
		),
	).toBeVisible({ timeout: 30_000 })
	await enterEditMode(page)
}

/**
 * Pick the label type in the scoped picker, fill its text and save the set-up window.
 *
 * @param page The page.
 * @param text The label text.
 */
async function addLabelThroughPicker(
	page: Page,
	text: string,
	holder: string,
): Promise<void> {
	// The picker keeps its title; the holder it adds into is its kicker.
	const picker = page.getByRole('dialog', { name: /^add widget$/i })
	await expect(picker).toBeVisible({ timeout: 10_000 })
	await expect(picker.getByText(`Add to: ${holder}`)).toBeVisible()
	await chooseAndAdd(picker.locator('[data-testid="widget-picker-type-label"]'))
	const setUp = page.getByRole('dialog', { name: /set up widget/i })
	await expect(setUp).toBeVisible({ timeout: 10_000 })
	await setUp
		.getByLabel(/label text/i)
		.first()
		.fill(text)
	const save = setUp.getByRole('button', { name: /^save$/i })
	await expect(save).toBeEnabled({ timeout: 5_000 })
	await save.click()
	await expect(setUp).not.toBeVisible({ timeout: 8_000 })
}

test.beforeAll(async () => {
	admin = await adminContext()
	dashboard = await seedActiveDashboard(admin, `E2E container add ${STAMP}`)
	await place(
		'container',
		{
			title: HOLDER,
			placements: [],
			backgroundColor: 'transparent',
			padding: 'medium',
		},
		{ gridX: 0, gridY: 0, gridWidth: 6, gridHeight: 4 },
	)
	await place(
		'label',
		{ text: SIBLING },
		{ gridX: 6, gridY: 0, gridWidth: 6, gridHeight: 2 },
	)
	await place(
		'tabs',
		{
			title: TABS,
			tabs: [
				{ id: 'team', title: 'Team', placements: [] },
				{ id: 'news', title: 'News', placements: [] },
			],
		},
		{ gridX: 0, gridY: 4, gridWidth: 6, gridHeight: 4 },
	)
	await place(
		'container',
		{
			title: MOVED,
			placements: [],
			backgroundColor: 'transparent',
			padding: 'medium',
		},
		{ gridX: 6, gridY: 4, gridWidth: 4, gridHeight: 3 },
	)
	await place(
		'container',
		{
			title: TARGET,
			placements: [],
			backgroundColor: 'transparent',
			padding: 'medium',
		},
		{ gridX: 0, gridY: 8, gridWidth: 6, gridHeight: 4 },
	)
	await place(
		'label',
		{ text: DROPPED },
		{ gridX: 6, gridY: 8, gridWidth: 4, gridHeight: 2 },
	)
	await place(
		'container',
		{
			title: EMPTY,
			placements: [],
			backgroundColor: 'transparent',
			padding: 'medium',
		},
		{ gridX: 0, gridY: 12, gridWidth: 6, gridHeight: 4 },
	)
})

test.afterAll(async () => {
	await removeSeededDashboard(admin, dashboard)
	await admin.dispose()
})

// @e2e container-widget::add-a-child-widget-inside-a-container
test('Add widget here puts a child into the container, the siblings stay put', async ({
	page,
}) => {
	const before = await stored()
	const sibling = before.find((row) => row.content?.text === SIBLING)!
	await openInEditMode(page)

	const holder = page
		.locator('.container-widget')
		.filter({ has: page.getByText(HOLDER, { exact: true }) })
	await expect(holder.getByTestId('container-empty')).toBeVisible({
		timeout: 15_000,
	})
	await holder.getByTestId('container-add-here-empty').click()
	await addLabelThroughPicker(page, CHILD, HOLDER)

	// The child renders inside the container, in the draft.
	await expect(holder.getByText(CHILD)).toBeVisible({ timeout: 10_000 })
	expect(await saveEditDraft(page)).toBeLessThan(300)

	const after = await stored()
	const container = after.find((row) => row.content?.title === HOLDER)!
	expect(container.content.placements).toHaveLength(1)
	expect(
		container.content.placements[0].type
			?? container.content.placements[0].widgetId,
	).toBe('label')
	expect(container.content.placements[0].content.text).toBe(CHILD)
	// The child is not a dashboard placement of its own.
	expect(after.some((row) => row.content?.text === CHILD)).toBe(false)
	const siblingAfter = after.find((row) => row.id === sibling.id)!
	expect([siblingAfter.gridX, siblingAfter.gridY]).toEqual([
		sibling.gridX,
		sibling.gridY,
	])
})

// @e2e tabs-widget::add-a-tile-to-one-tab
test('Add widget here in the open tab writes into that tab only', async ({
	page,
}) => {
	await openInEditMode(page)
	const tabs = page
		.getByTestId('tabs-widget')
		.filter({ has: page.getByRole('tablist', { name: TABS }) })
	await expect(tabs).toHaveCount(1, { timeout: 15_000 })
	await tabs.getByRole('tab', { name: 'News' }).click()
	await tabs
		.getByRole('tabpanel')
		.getByRole('button', { name: /add widget here/i })
		.first()
		.click()
	await addLabelThroughPicker(page, TAB_CHILD, 'News')
	await expect(tabs.getByRole('tabpanel').getByText(TAB_CHILD)).toBeVisible({
		timeout: 10_000,
	})
	expect(await saveEditDraft(page)).toBeLessThan(300)

	const row = (await stored()).find((r) => r.content?.title === TABS)!
	expect(row.content.tabs[0].placements).toHaveLength(0)
	expect(row.content.tabs[1].placements).toHaveLength(1)
	expect(row.content.tabs[1].placements[0].content.text).toBe(TAB_CHILD)
})

// #3480: a dragged container used to drop into its own inner grid and vanish.
test('a container dragged on the dashboard stays on the page', async ({ page }) => {
	await openInEditMode(page)
	const moved = page
		.locator('.grid-stack-item')
		.filter({ has: page.getByText(MOVED, { exact: true }) })
		.first()
	await moved.scrollIntoViewIfNeeded()
	await expect(moved).toBeVisible({ timeout: 15_000 })
	const box = (await moved.boundingBox())!
	// Grab the container's header (its title) and move it two cells down.
	const title = moved.getByText(MOVED, { exact: true })
	const grip = (await title.boundingBox())!
	await page.mouse.move(grip.x + grip.width / 2, grip.y + grip.height / 2)
	await page.mouse.down()
	for (let step = 1; step <= 10; step++) {
		await page.mouse.move(
			grip.x + grip.width / 2,
			grip.y + grip.height / 2 + (box.height * step) / 10,
			{ steps: 2 },
		)
	}
	await page.mouse.up()

	await expect(
		page
			.locator('.container-widget')
			.filter({ has: page.getByText(MOVED, { exact: true }) }),
	).toHaveCount(1)
	await expect(moved).toBeVisible()
	expect(await saveEditDraft(page).catch(() => 200)).toBeLessThan(300)
	await page.reload()
	await expect(
		page
			.locator('.container-widget')
			.filter({ has: page.getByText(MOVED, { exact: true }) }),
	).toHaveCount(1, { timeout: 30_000 })
	const row = (await stored()).find((r) => r.content?.title === MOVED)
	expect(row).toBeTruthy()
	// It really moved: the drag went down, so its row is no longer 4.
	expect(row!.gridY).toBeGreaterThan(4)
})

// #3480 AC3: a dashboard widget dropped onto a container used to vanish into
// its inner grid, unseen by the draft; the inner grid now takes no dragged widget.
// @e2e container-widget::a-dashboard-widget-dropped-onto-a-container-stays-on-the-dashboard
test('a widget dropped onto a container stays on the dashboard grid', async ({
	page,
}) => {
	const before = (await stored()).find((r) => r.content?.text === DROPPED)!
	await openInEditMode(page)
	const target = page
		.locator('.container-widget')
		.filter({ has: page.getByText(TARGET, { exact: true }) })
	await target.scrollIntoViewIfNeeded()
	await expect(target.getByTestId('container-empty')).toBeVisible({
		timeout: 15_000,
	})
	const tile = page
		.locator('.grid-stack-item')
		.filter({ has: page.getByText(DROPPED, { exact: true }) })
		.first()
	await expect(tile).toBeVisible({ timeout: 15_000 })

	const grip = (await tile.getByText(DROPPED, { exact: true }).boundingBox())!
	const drop = (await target.getByTestId('container-empty').boundingBox())!
	await page.mouse.move(grip.x + grip.width / 2, grip.y + grip.height / 2)
	await page.mouse.down()
	for (let step = 1; step <= 10; step++) {
		await page.mouse.move(
			grip.x
				+ grip.width / 2
				+ ((drop.x + drop.width / 2 - (grip.x + grip.width / 2)) * step)
					/ 10,
			grip.y
				+ grip.height / 2
				+ ((drop.y + drop.height / 2 - (grip.y + grip.height / 2)) * step)
					/ 10,
			{ steps: 2 },
		)
	}
	await page.mouse.up()

	// Not inside the container: the container stays empty, the tile is a dashboard cell.
	await expect(target.getByTestId('container-empty')).toBeVisible()
	await expect(target.getByText(DROPPED, { exact: true })).toHaveCount(0)
	await expect(
		page
			.locator('.launchpad-container-grid')
			.getByText(DROPPED, { exact: true }),
	).toHaveCount(0)
	await expect(tile).toBeVisible()

	// Nothing is lost on save and reload: the tile is still a dashboard placement and no container holds it.
	expect(await saveEditDraft(page).catch(() => 200)).toBeLessThan(300)
	const after = await stored()
	const row = after.find((r) => r.id === before.id)
	expect(row).toBeTruthy()
	const holder = after.find((r) => r.content?.title === TARGET)!
	expect(holder.content.placements ?? []).toHaveLength(0)
	await page.reload()
	await expect(page.getByText(DROPPED, { exact: true })).toBeVisible({
		timeout: 30_000,
	})
})

/**
 * The stored inner placements of the EMPTY container.
 *
 * @return its `content.placements`.
 */
async function emptyHolderPlacements(): Promise<Array<Record<string, any>>> {
	const row = (await stored()).find((r) => r.content?.title === EMPTY)
	expect(row, 'the empty container is stored').toBeDefined()
	return row!.content.placements ?? []
}

// @e2e container-widget::no-action-outside-edit-mode
test('outside edit mode an empty container offers no Add widget here', async ({
	page,
}) => {
	await admin.post('/index.php/apps/launchpad/api/dashboards/active', {
		data: { uuid: dashboard!.uuid },
	})
	await page.goto('/index.php/apps/launchpad', { waitUntil: 'domcontentloaded' })
	const holder = page
		.locator('.container-widget')
		.filter({ has: page.getByText(EMPTY, { exact: true }) })
	await expect(holder).toHaveCount(1, { timeout: 30_000 })
	await expect(holder.getByTestId('container-add-here-empty')).toHaveCount(0)
	await expect(
		holder.getByRole('button', { name: /add widget here/i }),
	).toHaveCount(0)

	// In edit mode the same container does offer it.
	await enterEditMode(page)
	await expect(holder.getByTestId('container-add-here-empty')).toBeVisible({
		timeout: 15_000,
	})
})

// @e2e container-widget::cancel-adds-nothing
test('Cancel in the scoped picker leaves the container and the stored dashboard unchanged', async ({
	page,
}) => {
	const before = await stored()
	await openInEditMode(page)
	const holder = page
		.locator('.container-widget')
		.filter({ has: page.getByText(EMPTY, { exact: true }) })
	await holder.getByTestId('container-add-here-empty').click()
	const picker = page.getByRole('dialog', { name: /^add widget$/i })
	await expect(picker).toBeVisible({ timeout: 10_000 })
	await expect(picker.getByText(`Add to: ${EMPTY}`)).toBeVisible()
	await picker.getByRole('button', { name: /^cancel$/i }).click()
	await expect(picker).toBeHidden({ timeout: 8_000 })

	await expect(holder.getByTestId('container-empty')).toBeVisible()
	// The draft has no change, so the edit bar has nothing to save.
	await expect(
		page.locator('[data-testid="cn-page-edit-bar-save"]'),
	).toBeDisabled()
	expect(await emptyHolderPlacements()).toHaveLength(0)
	const after = await stored()
	expect(
		after.map((r) => [r.id, r.gridX, r.gridY]),
		'the draft carried no change',
	).toEqual(before.map((r) => [r.id, r.gridX, r.gridY]))
})

// @e2e container-widget::fill-an-empty-container
test('Add widget here fills an empty container at column 1, row 1 of its inner grid; nothing else moves', async ({
	page,
}) => {
	const before = await stored()
	await openInEditMode(page)
	const holder = page
		.locator('.container-widget')
		.filter({ has: page.getByText(EMPTY, { exact: true }) })
	await holder.getByTestId('container-add-here-empty').click()
	await addLabelThroughPicker(page, FILLED, EMPTY)
	await expect(holder.getByText(FILLED)).toBeVisible({ timeout: 10_000 })
	expect(await saveEditDraft(page)).toBeLessThan(300)

	const inner = await emptyHolderPlacements()
	expect(inner).toHaveLength(1)
	expect(inner[0].content.text).toBe(FILLED)
	expect(
		[Number(inner[0].gridX ?? 0), Number(inner[0].gridY ?? 0)],
		'column 1, row 1',
	).toEqual([0, 0])
	const after = await stored()
	for (const row of before) {
		const now = after.find((r) => r.id === row.id)!
		expect([now.gridX, now.gridY], `placement ${row.id} did not move`).toEqual([
			row.gridX,
			row.gridY,
		])
	}
})
