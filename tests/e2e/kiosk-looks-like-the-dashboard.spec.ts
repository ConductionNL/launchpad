/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The screen view of a dashboard is the dashboard page itself (change
 * kiosk-looks-like-the-dashboard, board LpKiosk as redrawn in
 * design-system#1226): the dashboard's own header and grid, the same widgets
 * in the same order at the same place relative to the grid, no Nextcloud top
 * bar and no band, clock or position text of the player's own; a widget that
 * needs a login keeps its card and heading and shows its sign-in state.
 *
 * The admin owns the dashboard (signed-in page); the screen is a logged-out
 * browser on a one-entry playlist of it. Both at 1920 by 1080.
 *
 * Written from the change's scenarios; it runs in the nightly against a live
 * instance.
 *
 * @e2e openspec/changes/kiosk-looks-like-the-dashboard/specs/dashboard-kiosk-mode/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { adminContext, API } from './support/principals.ts'

const APP = '/index.php/apps/launchpad'
const STAMP = Date.now()
const SCREEN = { width: 1920, height: 1080 }
const LOGGED_OUT = { cookies: [], origins: [] }

/** The widgets, in reading order: a text card for everyone, two that need a login. */
const WIDGETS = [
	{ widgetId: 'text', gridX: 0, gridY: 0, gridWidth: 8, gridHeight: 4, content: { text: `Hallo kantine ${STAMP}`, contentMode: 'markdown' } },
	{ widgetId: 'activity', gridX: 8, gridY: 0, gridWidth: 4, gridHeight: 5 },
	{ widgetId: 'user_status', gridX: 0, gridY: 4, gridWidth: 6, gridHeight: 4 },
]

type Box = { x: number; y: number; width: number; height: number }

let admin: APIRequestContext
let dashboardId = 0
let slug = ''
let name = ''
let playlistId = 0
let token = ''
const placementIds: string[] = []

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)

test.beforeAll(async () => {
	admin = await adminContext()
	name = `E2E Scherm ${STAMP}`
	const created = await admin.post(`${API}/dashboard`, { data: { name, slug: `e2e-scherm-${STAMP}` } })
	expect(created.status(), await created.text()).toBeLessThan(300)
	const body = await created.json()
	const dash = body.dashboard ?? body.data?.dashboard ?? body
	dashboardId = Number(dash.id)
	slug = String(dash.slug ?? `e2e-scherm-${STAMP}`)
	for (const widget of WIDGETS) {
		const res = await admin.post(`${API}/dashboard/${dashboardId}/widgets`, { data: widget })
		expect(res.status(), await res.text()).toBeLessThan(300)
		const placement = await res.json()
		placementIds.push(String(placement.id ?? placement.data?.id ?? placement.placement?.id))
	}
	const playlist = await admin.post(`${API}/kiosk/playlists`, {
		data: { name: `E2E Scherm ${STAMP}`, entries: [{ dashboardUuid: String(dash.uuid), dwellSeconds: 60 }], refreshSeconds: 300 },
	})
	expect(playlist.status(), await playlist.text()).toBe(201)
	const made = await playlist.json()
	playlistId = Number(made.id)
	token = String(made.token)
})

test.afterAll(async () => {
	if (playlistId) {
		await admin.delete(`${API}/kiosk/playlists/${playlistId}`)
	}
	if (dashboardId) {
		await admin.delete(`${API}/dashboard/${dashboardId}`)
	}
	await admin.dispose()
})

/**
 * Every widget's box relative to its grid, in DOM order, keyed by placement id.
 *
 * @param page The page.
 * @param grid The grid's selector.
 * @param cell The widget cells' selector (carrying `data-placement-id`).
 * @return The placement ids in DOM order, their boxes and card headings.
 */
async function relativeBoxes(page: Page, grid: string, cell: string): Promise<Array<{ id: string; box: Box; title: string }>> {
	return page.evaluate(([gridSel, cellSel]) => {
		const root = document.querySelector(gridSel)!.getBoundingClientRect()
		return Array.from(document.querySelectorAll(cellSel)).map((el) => {
			const r = el.getBoundingClientRect()
			return {
				id: (el as HTMLElement).dataset.placementId ?? el.querySelector('[data-placement-id]')?.getAttribute('data-placement-id') ?? '',
				box: { x: r.left - root.left, y: r.top - root.top, width: r.width, height: r.height },
				title: (el.querySelector('.cn-widget-wrapper__title, .public-share-view__widget-title')?.textContent ?? '').trim(),
			}
		})
	}, [grid, cell] as const)
}

// @e2e dashboard-kiosk-mode::the-screen-link-renders-the-dashboard-page-without-the-top-bar
// @e2e dashboard-kiosk-mode::every-entry-of-the-rotation-is-the-dashboard-page-without-a-bar
// @e2e dashboard-kiosk-mode::the-layout-does-not-shift
test('the screen shows the same widgets at the same place as the dashboard page, without a bar', async ({ browser }) => {
	const signedIn = await browser.newContext({ viewport: SCREEN })
	const screen = await browser.newContext({ viewport: SCREEN, storageState: LOGGED_OUT })
	try {
		const pagePage = await signedIn.newPage()
		await pagePage.goto(`${APP}/${slug}`)
		await expect(pagePage.getByText(`Hallo kantine ${STAMP}`).first()).toBeVisible({ timeout: 30_000 })
		const pageTitle = (await pagePage.getByTestId('dashboard-page-header').getByRole('heading', { level: 1 }).textContent())?.trim()
		const onPage = await relativeBoxes(pagePage, '.grid-stack', '.grid-stack > .grid-stack-item')

		const screenPage = await screen.newPage()
		await screenPage.goto(`${APP}/kiosk/${token}`)
		await expect(screenPage.getByText(`Hallo kantine ${STAMP}`).first()).toBeVisible({ timeout: 30_000 })
		const onScreen = await relativeBoxes(screenPage, '[data-testid="public-dashboard-grid"]', '[data-testid="public-dashboard-cell"]')

		// The same title in the dashboard's own header, and nothing of the player's own.
		await expect(screenPage.getByTestId('dashboard-page-header').getByRole('heading', { level: 1 })).toHaveText(pageTitle ?? name)
		await expect(screenPage.locator('#header')).toHaveCount(0)
		await expect(screenPage.locator('.kiosk-player__band, [data-testid="kiosk-clock"], [data-testid="kiosk-position"]')).toHaveCount(0)
		await expect(screenPage.getByTestId('kiosk-dots'), 'a one-dashboard screen shows no dots').toHaveCount(0)

		// The same widgets in the same order, each within 1 px of its place.
		expect(onScreen.map((c) => c.id)).toEqual(onPage.map((c) => c.id))
		// A new dashboard may hold the starter widgets too; ours are among them.
		for (const id of placementIds) {
			expect(onScreen.map((c) => c.id), `placement ${id} on the screen`).toContain(id)
		}
		for (const [i, cell] of onScreen.entries()) {
			const expected = onPage[i].box
			for (const side of ['x', 'y', 'width', 'height'] as const) {
				expect(Math.abs(cell.box[side] - expected[side]), `placement ${cell.id} ${side}`).toBeLessThanOrEqual(1)
			}
			// Every card headed on the page is headed on the screen too.
			if (onPage[i].title !== '') {
				expect(cell.title, `placement ${cell.id} heading`).not.toBe('')
			}
		}
	} finally {
		await signedIn.close()
		await screen.close()
	}
})

// @e2e dashboard-kiosk-mode::mail-and-my-cases-on-the-canteen-screen
// @e2e dashboard-kiosk-mode::a-widget-for-everyone-keeps-its-content
test('a widget that needs a login keeps its card and heading and shows its sign-in state', async ({ browser }) => {
	const screen = await browser.newContext({ viewport: SCREEN, storageState: LOGGED_OUT })
	try {
		const page = await screen.newPage()
		await page.goto(`${APP}/kiosk/${token}`)
		const cell = (index: number) => page.locator(`[data-testid="public-dashboard-cell"][data-placement-id="${placementIds[index]}"]`)
		await expect(cell(0)).toContainText(`Hallo kantine ${STAMP}`, { timeout: 30_000 })
		await expect(cell(0).getByTestId('public-widget-signin')).toHaveCount(0)
		for (const index of [1, 2]) {
			await expect(cell(index).locator('.public-share-view__widget-title')).toHaveText(/\S/)
			const state = cell(index).getByTestId('public-widget-signin')
			await expect(state).toBeVisible()
			await expect(state).toContainText(/Meld je aan om dit te zien|Sign in to see this/)
			await expect(cell(index).locator('button, form, input')).toHaveCount(0)
		}
	} finally {
		await screen.close()
	}
})
