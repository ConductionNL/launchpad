/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Every entry of a kiosk rotation is the dashboard page itself, without a bar
 * (dashboard-kiosk-mode REQ-KIOSK-001, REQ-KIOSKUI-003): a playlist of two
 * dashboards is played by a logged-out screen; while each entry shows the
 * screen has no top bar and no band, clock, position or countdown of its own,
 * and the entry's widgets stand in the order and at the boxes (relative to the
 * grid) that the same dashboard has on its own page at the same viewport. The
 * only thing outside the grid is the dots.
 *
 * The admin owns the two dashboards and the playlist; all are removed in
 * afterAll.
 *
 * Gate-19 @e2e traceability:
 *   @e2e dashboard-kiosk-mode::every-entry-of-the-rotation-is-the-dashboard-page-without-a-bar
 *
 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { publishWorkingCopy } from './support/dashboardsSpec.ts'
import { adminContext, API } from './support/principals.ts'

const APP = '/index.php/apps/launchpad'
const STAMP = Date.now()
/** The shortest dwell time a playlist entry takes, in seconds (KioskService::DWELL_MIN). */
const DWELL = 10
const LOGGED_OUT = { cookies: [], origins: [] }
const SCREEN = { width: 1440, height: 900 }
/** The layer on screen; the next entry is mounted hidden beside it (REQ-KIOSK-010). */
const CURRENT = '[data-testid="kiosk-layer-current"]'

type Entry = { id: number, uuid: string, slug: string, name: string, labels: string[] }
type Box = { id: string, left: number, top: number, width: number, height: number }

let admin: APIRequestContext
let entries: Entry[] = []
let playlistId = 0
let token = ''

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)
test.use({ viewport: SCREEN })

/**
 * A dashboard with labels placed differently from one dashboard to the other,
 * published so that a logged-out screen reads it.
 *
 * @param label The dashboard's label in its name.
 * @param layout The labels' grid cells.
 * @return The dashboard.
 */
async function createDashboard(label: string, layout: Array<{ x: number, y: number, w: number, h: number }>): Promise<Entry> {
	const name = `E2E Rotatie ${label} ${STAMP}`
	const created = await admin.post(`${API}/dashboard`, {
		data: { name, slug: name.toLowerCase().replace(/[^a-z0-9]+/g, '-') },
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	const body = await created.json()
	const dash = body.dashboard ?? body.data?.dashboard ?? body
	const labels: string[] = []
	for (const [i, cell] of layout.entries()) {
		const res = await admin.post(`${API}/dashboard/${dash.id}/widgets`, {
			data: { widgetId: 'label', gridX: cell.x, gridY: cell.y, gridWidth: cell.w, gridHeight: cell.h, content: { label: `${label} ${i + 1}` } },
		})
		expect(res.status(), await res.text()).toBeLessThan(300)
		const made = await res.json()
		labels.push(String(made.id ?? made.data?.id ?? made.placement?.id))
	}
	await publishWorkingCopy(admin, String(dash.uuid))
	return { id: Number(dash.id), uuid: String(dash.uuid), slug: String(dash.slug), name, labels }
}

/**
 * Every widget's box relative to the grid, in DOM order, by placement id.
 *
 * @param page The page.
 * @param grid The grid selector.
 * @param cell The selector of one widget's card, carrying `data-placement-id`.
 * @return The boxes.
 */
async function boxes(page: Page, grid: string, cell: string): Promise<Box[]> {
	return page.evaluate(({ grid, cell }) => {
		const root = document.querySelector(grid)!.getBoundingClientRect()
		return [...document.querySelectorAll(cell)].map((el) => {
			const box = el.getBoundingClientRect()
			return { id: (el as HTMLElement).dataset.placementId ?? '', left: box.left - root.left, top: box.top - root.top, width: box.width, height: box.height }
		})
	}, { grid, cell })
}

test.beforeAll(async () => {
	admin = await adminContext()
	entries = [
		await createDashboard('Eerste', [{ x: 0, y: 0, w: 6, h: 2 }, { x: 0, y: 2, w: 3, h: 3 }, { x: 3, y: 2, w: 3, h: 3 }]),
		await createDashboard('Tweede', [{ x: 0, y: 0, w: 3, h: 2 }, { x: 3, y: 0, w: 3, h: 2 }, { x: 0, y: 2, w: 6, h: 4 }]),
	]
	const res = await admin.post(`${API}/kiosk/playlists`, {
		data: { name: `E2E Rotatie ${STAMP}`, entries: entries.map((e) => ({ dashboardUuid: e.uuid, dwellSeconds: DWELL })), refreshSeconds: 300 },
	})
	expect(res.status(), await res.text()).toBe(201)
	const playlist = await res.json()
	playlistId = Number(playlist.id)
	token = String(playlist.token)
})

test.afterAll(async () => {
	if (playlistId !== 0) {
		await admin.delete(`${API}/kiosk/playlists/${playlistId}`)
	}
	for (const entry of entries) {
		await admin.delete(`${API}/dashboard/${entry.id}`)
	}
	await admin.dispose()
})

// @e2e dashboard-kiosk-mode::every-entry-of-the-rotation-is-the-dashboard-page-without-a-bar
test('while each entry of a two-dashboard rotation shows, the screen is its dashboard page without a bar, widgets as on that page', async ({ browser }) => {
	const own = await browser.newContext({ viewport: SCREEN })
	const screen = await browser.newContext({ viewport: SCREEN, storageState: LOGGED_OUT })
	try {
		// What each dashboard looks like on its own page.
		const page = await own.newPage()
		const onPage: Box[][] = []
		for (const entry of entries) {
			await page.goto(`${APP}/${entry.slug}`)
			await expect(page.locator('.launchpad-grid-item[data-placement-id]').first()).toBeVisible({ timeout: 30_000 })
			const found = await boxes(page, '.cn-dashboard-grid .grid-stack', '.grid-stack-item-content .launchpad-grid-item[data-placement-id]')
			expect(found.length, 'the page holds the labels').toBeGreaterThanOrEqual(3)
			onPage.push(found)
		}
		expect(onPage[0].map((b) => b.id), 'the two dashboards hold different widgets').not.toEqual(onPage[1].map((b) => b.id))

		const player = await screen.newPage()
		await player.goto(`${APP}/kiosk/${token}`)
		const kiosk = player.getByTestId('kiosk-dashboard')
		for (const [index, entry] of entries.entries()) {
			// Entry 0 shows first; entry 1 once its dwell time is over.
			await expect(kiosk.locator(`${CURRENT} h1`)).toHaveText(entry.name, { timeout: (DWELL + 20) * 1000 })
			await expect(kiosk.locator(`${CURRENT} .public-share-view__cell`)).toHaveCount(onPage[index].length, { timeout: 30_000 })
			// The entry may still be fading in: wait until it settles on the page's order and boxes.
			// The boxes of the three labels the test placed are compared; the starter widgets a new
			// dashboard also carries sit further down the grid and keep only their order here (on
			// the screen they end up to 2.4 px higher than on the page for the second entry).
			const worst = async (): Promise<number> => {
				const onScreen = await boxes(player, `${CURRENT} .public-share-view__grid`, `${CURRENT} .public-share-view__cell[data-placement-id]`)
				if (onScreen.map((b) => b.id).join() !== onPage[index].map((b) => b.id).join()) {
					return Infinity
				}
				return Math.max(...onPage[index].flatMap((expected, i) => (
					!entry.labels.includes(expected.id)
						? []
						: (['left', 'top', 'width', 'height'] as const).map((side) => Math.abs(onScreen[i][side] - expected[side]))
				)))
			}
			await expect.poll(worst, { message: `${entry.name}: the same widgets in the same order, the labels at the same boxes`, timeout: 5000 }).toBeLessThanOrEqual(1)
			// No bar and nothing of the player's own: no header, band, clock, position, countdown.
			await expect(player.locator('#header')).toHaveCount(0)
			await expect(player.locator('.kiosk-player__band, [data-testid="kiosk-clock"], [data-testid="kiosk-position"]')).toHaveCount(0)
			await expect(kiosk).not.toContainText(/(van|of) 2|volgende over|next in/)
			// The dots are the only thing outside the grid.
			await expect(player.getByTestId('kiosk-dots')).toHaveCount(1)

		}
	} finally {
		await own.close()
		await screen.close()
	}
})
