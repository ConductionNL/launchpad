/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The publication flow once a dashboard has a reader (REQ-PUB-001, REQ-PUB-007):
 * the first share turns Save into a draft that the reader does not see, with
 * Publish now on the draft bar; and in edit mode the draft bar's Save and
 * publish stores and publishes in one request and leaves no bar behind.
 *
 * Every test gets a fresh throwaway owner whose personal dashboard holds two
 * text widgets at exact cells, and a fresh reader. Changes are real mouse
 * drags on the GridStack grid at 1600 px (12 columns).
 *
 * Gate-19 @e2e traceability:
 *   @e2e dashboards::the-first-share-starts-the-draft-flow
 *   @e2e dashboards::save-and-publish-in-edit-mode
 *
 * @spec openspec/specs/dashboards/spec.md
 */

import type { Page, Request } from '@playwright/test'
import type { OwnDashboard } from './support/ownDashboard.ts'
import type { Principal } from './support/principals.ts'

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
import {
	adminContext,
	API,
	createPrincipal,
	removePrincipal,
	shareWith,
} from './support/principals.ts'

const EDIT_BAR = '[data-testid="cn-page-edit-bar"]'
const PILL = '[data-testid="cn-page-edit-bar-draft"]'
const SAVE = '[data-testid="cn-page-edit-bar-save"]'
const DRAFT_BAR = '[data-testid="draft-bar"]'

let own: OwnDashboard | undefined
let reader: Principal | undefined
let first = 0
let second = 0

test.describe.configure({ mode: 'serial' })
test.setTimeout(150_000)

test.beforeEach(async () => {
	own = await setUpOwnDashboard('e2e-save-publish', `Mijn week ${Date.now()}`)
	first = await seedTextWidget(
		own.owner.api,
		own.id,
		{ x: 0, y: 0, w: 4, h: 2 },
		'Eerste',
	)
	second = await seedTextWidget(
		own.owner.api,
		own.id,
		{ x: 0, y: 2, w: 4, h: 2 },
		'Tweede',
	)
	const admin = await adminContext()
	try {
		reader = await createPrincipal(admin, 'e2e-save-publish-jan')
	} finally {
		await admin.dispose()
	}
})

test.afterEach(async () => {
	if (reader) {
		const admin = await adminContext()
		try {
			await removePrincipal(admin, reader.username).catch(() => undefined)
		} finally {
			await admin.dispose()
		}
		await reader.api.dispose()
		reader = undefined
	}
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
 * Drag one widget so its left edge lands on a column, keeping its row.
 *
 * @param page The page.
 * @param id The placement id.
 * @param column The target column.
 */
async function moveWidget(page: Page, id: number, column: number): Promise<void> {
	const content = page.locator(
		`.grid-stack > .grid-stack-item[gs-id="${id}"] .grid-stack-item-content`,
	)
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
	const targetX = grid!.x + column * colW + (startX - box!.x)
	await page.mouse.move(startX, startY)
	await page.mouse.down()
	await page.mouse.move(startX + 6, startY + 6, { steps: 3 })
	await page.mouse.move(targetX, startY, { steps: 20 })
	await page.mouse.up()
	await expect
		.poll(async () => (await renderedRects(page)).get(id)?.x)
		.toBe(column)
}

/**
 * The version rows of the dashboard, newest first.
 *
 * @return The rows.
 */
async function versions(): Promise<Array<{ versionNumber: number; state: string }>> {
	const res = await own!.owner.api.get(`${API}/dashboards/${own!.uuid}/versions`)
	expect(res.status(), await res.text()).toBe(200)
	const body = await res.json()
	const rows = ((body.data ?? body).versions ?? []) as Array<{
		versionNumber: number
		state: string
	}>
	return [...rows].sort((a, b) => b.versionNumber - a.versionNumber)
}

/**
 * Where the reader gets the first widget when they open the dashboard.
 *
 * @return The x of the first widget as the reader receives it.
 */
async function readerSeesFirstAt(): Promise<number> {
	const res = await reader!.api.get(`${API}/dashboard/${own!.id}`)
	expect(res.status(), await res.text()).toBe(200)
	const body = await res.json()
	const data = body.data ?? body
	const row = (
		(data.placements ?? []) as Array<{ id: number; gridX: number }>
	).find((p) => Number(p.id) === first)
	expect(row, JSON.stringify(data.placements)).toBeTruthy()
	return Number(row!.gridX)
}

/**
 * Move a widget in edit mode and choose Save on the edit bar.
 *
 * @param page The page.
 * @param id The placement.
 * @param column The target column.
 */
async function moveAndSave(page: Page, id: number, column: number): Promise<void> {
	await enterEditMode(page)
	await moveWidget(page, id, column)
	const saved = page.waitForResponse(
		(res) =>
			res.request().method() === 'PUT'
			&& new URL(res.url()).pathname.endsWith(
				`/apps/launchpad/api/dashboard/${own!.id}`,
			),
	)
	await page.locator(SAVE).click()
	expect((await saved).status()).toBe(200)
	await expect(page.locator(EDIT_BAR)).toHaveCount(0)
}

// @e2e dashboards::the-first-share-starts-the-draft-flow
test('after the first share a save is a draft: the reader keeps the published layout, the owner gets Publish now', async ({
	browser,
}) => {
	const { context, page } = await openOwnDashboard(browser, own!, 2)
	try {
		// Unshared: Save publishes at once.
		await moveAndSave(page, first, 4)
		const before = await versions()
		expect(
			before[0].state,
			'CONTROL: a save on an unshared dashboard publishes',
		).toBe('published')
		await expect(page.locator(DRAFT_BAR)).toHaveCount(0)

		// The first share, then a change.
		await shareWith(own!.owner.api, own!.id, reader!.username, 'view_only')
		expect(
			await readerSeesFirstAt(),
			'CONTROL: the reader gets the published layout',
		).toBe(4)
		await moveAndSave(page, first, 8)

		const after = await versions()
		expect(after[0].versionNumber).toBeGreaterThan(before[0].versionNumber)
		expect(after[0].state, 'the save after the first share is a draft').toBe(
			'draft',
		)
		expect(after.find((v) => v.state === 'published')?.versionNumber).toBe(
			before[0].versionNumber,
		)

		// The reader still gets the published version; the owner works in the draft.
		expect(await readerSeesFirstAt()).toBe(4)
		expect((await renderedRects(page)).get(first)?.x).toBe(8)
		await expect(page.locator(DRAFT_BAR)).toBeVisible()
		await expect(page.locator(DRAFT_BAR)).toHaveAttribute(
			'data-situation',
			'publisher',
		)
		await expect(page.getByTestId('draft-bar-publish')).toBeVisible()
		await expect(page.getByTestId('draft-bar-publish')).toHaveText(/Publish now/)
	} finally {
		await context.close()
	}
})

// @e2e dashboards::save-and-publish-in-edit-mode
test('Save and publish under the edit bar stores and publishes two changes in one request and leaves no bar', async ({
	browser,
}) => {
	await shareWith(own!.owner.api, own!.id, reader!.username, 'view_only')
	const { context, page } = await openOwnDashboard(browser, own!, 2)
	try {
		await enterEditMode(page)
		// A dashboard with a reader shows the draft bar under the edit bar.
		await expect(page.locator(DRAFT_BAR)).toHaveAttribute(
			'data-situation',
			'edit',
		)
		const writes = recordWrites(page)

		await moveWidget(page, first, 4)
		await moveWidget(page, second, 8)
		await expect(page.locator(PILL)).toHaveText('Draft · 2 changes')
		expect(writes, 'CONTROL: nothing is stored before the choice').toEqual([])

		const button = page.getByTestId('draft-bar-save-publish')
		await expect(button).toBeVisible()
		const answered = page.waitForResponse(
			(res) =>
				res.request().method() === 'PUT'
				&& new URL(res.url()).pathname.endsWith(
					`/apps/launchpad/api/dashboard/${own!.id}`,
				),
		)
		await button.click()
		expect((await answered).status()).toBe(200)

		await expect(page.locator(EDIT_BAR)).toHaveCount(0)
		await expect(page.locator(DRAFT_BAR)).toHaveCount(0)
		expect(
			writes.map(
				(r) =>
					`${r.method()} ${new URL(r.url()).pathname.replace(/^\/index\.php/, '')}`,
			),
			'one request saves and publishes',
		).toEqual([`PUT /apps/launchpad/api/dashboard/${own!.id}`])

		const rows = await versions()
		expect(rows[0].state).toBe('published')
		expect(rows.filter((v) => v.state === 'draft')).toHaveLength(0)
		expect((await placementRects(own!.owner.api, own!.id)).get(second)?.x).toBe(
			8,
		)
		expect(
			await readerSeesFirstAt(),
			'the reader gets the published changes',
		).toBe(4)

		await page.reload()
		await expect
			.poll(async () => (await renderedRects(page)).get(second)?.x, {
				timeout: 30_000,
			})
			.toBe(8)
		await expect(page.locator(DRAFT_BAR)).toHaveCount(0)
	} finally {
		await context.close()
	}
})
