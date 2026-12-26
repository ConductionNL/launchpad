/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A widget move in edit mode is a draft change, Undo (the edit bar's button or
 * Ctrl+Z) takes it back, and Save on a dashboard shared with nobody publishes
 * at once (REQ-EDIT-001, REQ-EDIT-010, the publication flow's private case).
 *
 * Every test gets a fresh throwaway account whose only, unshared, personal
 * dashboard holds two text widgets at exact cells. The move is a real mouse
 * drag on the GridStack grid at 1600 px (12 columns).
 *
 * Gate-19 @e2e traceability:
 *   @e2e dashboards::a-move-is-a-draft-change
 *   @e2e dashboards::a-move-through-the-editor-is-a-draft-change
 *   @e2e dashboards::undo-takes-a-change-back
 *   @e2e dashboards::a-private-personal-dashboard
 *
 * @spec openspec/specs/dashboards/spec.md
 */

import type { Page, Request } from '@playwright/test'
import type { OwnDashboard } from './support/ownDashboard.ts'

import { expect, test } from '@playwright/test'
import { enterEditMode } from './support/dashboardSwitcher.ts'
import {
	openOwnDashboard,
	placementRects,
	renderedRects,
	seedTextWidget,
	setUpOwnDashboard,
	tearDownOwnDashboard,
} from './support/ownDashboard.ts'

const API = '/index.php/apps/launchpad/api'
const BAR = '[data-testid="cn-page-edit-bar"]'
const PILL = '[data-testid="cn-page-edit-bar-draft"]'
const SAVE = '[data-testid="cn-page-edit-bar-save"]'
const UNDO = '[data-testid="cn-page-edit-bar-undo"]'

let own: OwnDashboard | undefined
let first = 0
let second = 0

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)

test.beforeEach(async () => {
	own = await setUpOwnDashboard('e2e-move-undo', `Mijn week ${Date.now()}`)
	first = await seedTextWidget(
		own.owner.api,
		own.id,
		{ x: 0, y: 0, w: 4, h: 2 },
		'Eerste',
	)
	second = await seedTextWidget(
		own.owner.api,
		own.id,
		{ x: 8, y: 0, w: 4, h: 2 },
		'Tweede',
	)
})

test.afterEach(async () => {
	await tearDownOwnDashboard(own)
	own = undefined
})

/**
 * Record every request that would store something on a dashboard or widget.
 *
 * @param page The page.
 * @return The writes sent from here on.
 */
function recordWrites(page: Page): Request[] {
	const writes: Request[] = []
	page.on('request', (req) => {
		const writing = ['PUT', 'POST', 'PATCH', 'DELETE'].includes(req.method())
		// The co-editing presence and the view count are not changes to the dashboard.
		if (
			writing
			&& /\/apps\/launchpad\/api\/(dashboard|widgets)/.test(req.url())
			&& !/\/(presence|view-event)$/.test(req.url())
		) {
			writes.push(req)
		}
	})
	return writes
}

/**
 * Drag the first widget four columns to the right, into an empty cell.
 *
 * @param page The page.
 */
async function moveFirstWidget(page: Page): Promise<void> {
	const content = page.locator(
		`.grid-stack > .grid-stack-item[gs-id="${first}"] .grid-stack-item-content`,
	)
	// GridStack animates a widget back after an undo: start from where it rests.
	let last = ''
	await expect
		.poll(
			async () => {
				const now = JSON.stringify(await content.boundingBox())
				const still = now === last
				last = now
				return still
			},
			{ intervals: [250] },
		)
		.toBe(true)
	const grid = await page.locator('.grid-stack').first().boundingBox()
	const colW = grid!.width / 12
	const box = await content.boundingBox()
	const startX = box!.x + box!.width / 2
	const startY = box!.y + box!.height * 0.8
	// Keep the grab point: the widget's left edge lands on column 4.
	const targetX = grid!.x + 4 * colW + (startX - box!.x)
	await page.mouse.move(startX, startY)
	await page.mouse.down()
	await page.mouse.move(startX + 6, startY + 6, { steps: 3 })
	await page.mouse.move(targetX, startY, { steps: 20 })
	await page.mouse.up()
}

// @e2e dashboards::a-move-is-a-draft-change
// @e2e dashboards::a-move-through-the-editor-is-a-draft-change
test('a move counts in the draft pill, enables Save and stores nothing', async ({
	browser,
}) => {
	const { context, page } = await openOwnDashboard(browser, own!, 2)
	try {
		await enterEditMode(page)
		await expect(page.locator(PILL)).toHaveText('No changes')
		const writes = recordWrites(page)

		await moveFirstWidget(page)

		await expect
			.poll(async () => (await renderedRects(page)).get(first)?.x)
			.toBe(4)
		await expect(page.locator(PILL)).toHaveText('Draft · 1 change')
		await expect(page.locator(SAVE)).toBeEnabled()
		// Nothing stored: no request went out, and the server keeps the old cell.
		expect(writes.map((r) => `${r.method()} ${r.url()}`)).toEqual([])
		expect((await placementRects(own!.owner.api, own!.id)).get(first)).toEqual({
			x: 0,
			y: 0,
			w: 4,
			h: 2,
		})
	} finally {
		await context.close()
	}
})

// @e2e dashboards::undo-takes-a-change-back
test('Undo on the edit bar, and Ctrl+Z, put the moved widget back with No changes', async ({
	browser,
}) => {
	const { context, page } = await openOwnDashboard(browser, own!, 2)
	try {
		await enterEditMode(page)
		const writes = recordWrites(page)

		await moveFirstWidget(page)
		await expect(page.locator(PILL)).toHaveText('Draft · 1 change')
		await expect(page.locator(UNDO)).toBeEnabled()

		await page.locator(UNDO).click()
		await expect
			.poll(async () => (await renderedRects(page)).get(first))
			.toEqual({ x: 0, y: 0, w: 4, h: 2 })
		await expect(page.locator(PILL)).toHaveText('No changes')
		await expect(page.locator(SAVE)).toBeDisabled()

		// Ctrl+Z does the same.
		await moveFirstWidget(page)
		await expect(page.locator(PILL)).toHaveText('Draft · 1 change')
		// Ctrl+Z reaches the editor from a widget that has the focus, as a
		// keyboard user has it (the grid item is a tab stop in edit mode).
		await page
			.locator(`.grid-stack > .grid-stack-item[gs-id="${first}"]`)
			.focus()
		await page.keyboard.press('Control+z')
		await expect
			.poll(async () => (await renderedRects(page)).get(first))
			.toEqual({ x: 0, y: 0, w: 4, h: 2 })
		await expect(page.locator(PILL)).toHaveText('No changes')

		expect((await renderedRects(page)).get(second)).toEqual({
			x: 8,
			y: 0,
			w: 4,
			h: 2,
		})
		expect(writes.map((r) => `${r.method()} ${r.url()}`)).toEqual([])
	} finally {
		await context.close()
	}
})

// @e2e dashboards::a-private-personal-dashboard
test('Save on a personal dashboard shared with nobody publishes the new version, with no draft bar', async ({
	browser,
}) => {
	const { context, page } = await openOwnDashboard(browser, own!, 2)
	try {
		await enterEditMode(page)
		await moveFirstWidget(page)
		await expect(page.locator(PILL)).toHaveText('Draft · 1 change')

		const saved = page.waitForResponse(
			(res) =>
				res.request().method() === 'PUT'
				&& new URL(res.url()).pathname.endsWith(
					`/apps/launchpad/api/dashboard/${own!.id}`,
				),
		)
		await page.locator(SAVE).click()
		expect((await saved).status()).toBe(200)
		await expect(page.locator(BAR)).toHaveCount(0)

		// The newest version is the published one; there is no draft.
		const res = await own!.owner.api.get(
			`${API}/dashboards/${own!.uuid}/versions`,
		)
		expect(res.status(), await res.text()).toBe(200)
		const body = await res.json()
		const versions = ((body.data ?? body).versions ?? []) as Array<{
			versionNumber: number
			state: string
		}>
		expect(versions.length).toBeGreaterThan(0)
		const newest = [...versions].sort(
			(a, b) => b.versionNumber - a.versionNumber,
		)[0]
		expect(newest.state).toBe('published')
		expect(versions.filter((v) => v.state === 'draft')).toHaveLength(0)

		// The page shows no draft bar, also after a reload.
		await expect(page.locator('[data-testid="draft-bar"]')).toHaveCount(0)
		await page.reload()
		await expect
			.poll(async () => (await renderedRects(page)).get(first)?.x, {
				timeout: 30_000,
			})
			.toBe(4)
		await expect(page.locator('[data-testid="draft-bar"]')).toHaveCount(0)
	} finally {
		await context.close()
	}
})
