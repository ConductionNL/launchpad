/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The start page (REQ-DWB-008): the dashboard everyone starts on is board
 * LpToday, provisioned by the SeedDefaultDashboard repair step.
 *
 *   @e2e default-widget-bundle::a-fresh-install-starts-on-vandaag
 *   @e2e default-widget-bundle::the-brand-tiles-are-two-columns-wide-and-no-apps-bar-closes-the-page
 *
 * The start page stays Vandaag (REQ-DASH-018): the dashboard a person looked
 * at last does not decide where `/apps/launchpad/` opens; only Set as default
 * (the chosen start dashboard) does.
 *
 *   @e2e dashboards::the-start-page-wins-over-the-last-used-dashboard
 *   @e2e dashboards::honoured-user-preference
 *   @e2e dashboards::a-link-still-opens-its-dashboard
 *
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 * @spec openspec/changes/archive/2026-12-01-start-page-wide-brand-tiles/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 * @spec openspec/changes/archive/2026-11-27-start-page-stays-vandaag/specs/dashboards/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import {
	deprovisionUser,
	loginAs,
	provisionThrowawayUser,
} from './fixtures/secondary-user.ts'
import { BASE_URL } from './support/baseUrl.ts'

const ADMIN = {
	user: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	pass: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}

/** The board's widgets other than the title and the tiles, in sort order; no apps bar at the bottom. */
const BOARD = [
	'header', 'weather', 'attention', 'section-heading', 'nc-widget', 'calendar', 'recent-work',
	'section-heading', 'announcements', 'people',
]

/**
 * The board's widgets as this instance seeds them: Unread mail (the
 * `nc-widget`) only when the Mail app is enabled, otherwise the calendar and
 * recent work share its row (#3842, #3439).
 *
 * @param api An admin request context.
 * @return the expected widget ids in sort order.
 */
async function boardHere(api: APIRequestContext): Promise<string[]> {
	const apps = await api.get('/ocs/v1.php/cloud/apps?filter=enabled&format=json')
	expect(apps.ok(), `enabled apps: ${apps.status()}`).toBe(true)
	const mail = ((await apps.json()).ocs.data.apps as string[]).includes('mail')
	return mail ? BOARD : BOARD.filter((id) => id !== 'nc-widget')
}

/** A start page placement as `GET /api/dashboard/{id}` returns it. */
type StartPlacement = { id: number, widgetId: string, sortOrder: number, gridX: number, gridY: number, gridWidth: number, gridHeight: number, tileTitle?: string | null, content?: any }

/**
 * The start page's placements, in sort order, read as admin.
 *
 * @return the start page and its placements.
 */
async function readStartPage(): Promise<{ start: { id: number, uuid: string, name: string, icon: string, isDefault: number }, placements: StartPlacement[] }> {
	const api = await request.newContext({
		baseURL: BASE_URL,
		httpCredentials: { username: ADMIN.user, password: ADMIN.pass },
		extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
	})
	try {
		const list = await api.get('/index.php/apps/launchpad/api/dashboards/visible')
		expect(list.ok(), `visible dashboards: ${list.status()}`).toBe(true)
		const start = ((await list.json()).items ?? []).find((row: any) => row.slug === 'start' && row.groupId === 'default')
		expect(start, 'the default group carries the start page (slug start)').toBeTruthy()
		const shown = await api.get(`/index.php/apps/launchpad/api/dashboard/${start.id}`)
		expect(shown.ok(), `dashboard: ${shown.status()}`).toBe(true)
		const placements = [...((await shown.json()).placements ?? [])].sort((a: any, b: any) => a.sortOrder - b.sortOrder)
		return { start, placements }
	} finally {
		await api.dispose()
	}
}

test.describe('start page (REQ-DWB-008)', () => {
	// @e2e default-widget-bundle::a-fresh-install-starts-on-vandaag
	test('the default-group start page is the Vandaag layout, and a new account opens on it', async ({ browser }) => {
		const { start, placements: sorted } = await readStartPage()
		expect(start.isDefault).toBe(1)
		expect(start.icon).toBe('Home')
		const admin = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: { username: ADMIN.user, password: ADMIN.pass },
			extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
		})
		try {
			expect(sorted.filter((p) => p.widgetId !== 'tile' && p.widgetId !== 'title').map((p) => p.widgetId))
				.toEqual(await boardHere(admin))
		} finally {
			await admin.dispose()
		}
		expect(sorted.filter((p) => p.widgetId === 'tile' && p.tileTitle).map((p) => p.tileTitle))
			.toEqual(['Conduction', 'Sendent', 'Nextcloud'])

		// A brand-new account owns nothing and has chosen nothing: it opens on the start page.
		const { username, password } = await provisionThrowawayUser()
		try {
			const { context, page } = await loginAs(browser, username, password)
			try {
				await page.goto('/index.php/apps/launchpad')
				await expect(page).toHaveURL(/\/apps\/launchpad\/start/, { timeout: 20_000 })
				await expect(page.getByRole('heading', { level: 1, name: start!.name })).toBeVisible({ timeout: 20_000 })
				await expect(page.getByText(new RegExp(`(Good (morning|afternoon|evening)|Goed(emorgen|emiddag|enavond)), ${username}`)))
					.toBeVisible({ timeout: 20_000 })
			} finally {
				await context.close()
			}
		} finally {
			await deprovisionUser(username)
		}
	})
})

test.describe('the top row of the start page (REQ-DWB-008, board LpToday)', () => {
	// @e2e default-widget-bundle::the-brand-tiles-are-two-columns-wide-and-no-apps-bar-closes-the-page
	test('the banner, two-column brand tiles and the weather share one row, and no app tiles close the page', async ({ browser }) => {
		const { placements } = await readStartPage()
		const banner = placements.find((p) => p.widgetId === 'header')
		const brands = placements.filter((p) => p.widgetId === 'tile' && ['Conduction', 'Sendent', 'Nextcloud'].includes(p.tileTitle ?? ''))
		const weather = placements.find((p) => p.widgetId === 'weather')
		expect(banner, 'the welcome banner').toBeTruthy()
		expect([banner!.gridX, banner!.gridWidth], 'the banner takes four columns').toEqual([0, 4])
		expect(brands.map((t) => [t.gridX, t.gridWidth]), 'the brand tiles are two columns each').toEqual([[4, 2], [6, 2], [8, 2]])
		expect([weather!.gridX, weather!.gridWidth]).toEqual([10, 2])
		for (const widget of [...brands, weather!]) {
			expect([widget.gridY, widget.gridHeight], 'one row of equal height').toEqual([banner!.gridY, banner!.gridHeight])
		}
		expect(placements.some((p) => p.widgetId === 'tile' && p.content?.mode === 'app'), 'no apps bar').toBe(false)

		const { context, page } = await loginAs(browser, ADMIN.user, ADMIN.pass)
		try {
			await page.goto('/index.php/apps/launchpad/start')
			const cell = page.locator(`.launchpad-grid-item[data-placement-id="${brands[0].id}"]`)
			await expect(cell).toBeVisible({ timeout: 30_000 })
			const top = (await page.locator(`.launchpad-grid-item[data-placement-id="${banner!.id}"]`).boundingBox())!.y
			for (const widget of [...brands, weather!]) {
				const box = await page.locator(`.launchpad-grid-item[data-placement-id="${widget.id}"]`).boundingBox()
				expect(Math.abs(box!.y - top), 'the row is one row').toBeLessThan(1)
			}
		} finally {
			await context.close()
		}
	})

	// @e2e grid-layout::start-page-top-row-at-1024-px-3436
	test('at 1024 px the top row stays one row with no empty column (#3436)', async ({ browser }) => {
		const { placements } = await readStartPage()
		const row = placements
			.filter((p) => ['header', 'tile', 'weather'].includes(p.widgetId) && p.gridY === placements.find((b) => b.widgetId === 'header')!.gridY)
			.sort((a, b) => a.gridX - b.gridX)
		expect(row.map((p) => p.widgetId)).toEqual(['header', 'tile', 'tile', 'tile', 'weather'])

		const { context, page } = await loginAs(browser, ADMIN.user, ADMIN.pass)
		try {
			await page.setViewportSize({ width: 1024, height: 900 })
			await page.goto('/index.php/apps/launchpad/start')
			const cells = row.map((p) => page.locator(`.launchpad-grid-item[data-placement-id="${p.id}"]`))
			await expect(cells[4]).toBeVisible({ timeout: 30_000 })
			const boxes = await Promise.all(cells.map(async (cell) => (await cell.boundingBox())!))
			const grid = (await page.locator('.grid-stack').first().boundingBox())!
			const column = grid.width / 8
			for (const box of boxes) {
				expect(Math.abs(box.y - boxes[0].y), 'the row is one row').toBeLessThan(1)
			}
			// Greeting 3 columns, the tiles 1 each, the weather 2: the row ends at the grid's right edge.
			expect(boxes.map((box) => Math.round(box.width / column))).toEqual([3, 1, 1, 1, 2])
			const last = boxes[4]
			expect(Math.abs(last.x + last.width - (grid.x + grid.width)), 'no empty column').toBeLessThan(column / 2)
		} finally {
			await context.close()
		}
	})
})

test.describe('the start page stays Vandaag (REQ-DASH-018)', () => {
	// @e2e dashboards::the-start-page-wins-over-the-last-used-dashboard
	// @e2e dashboards::a-link-still-opens-its-dashboard
	// @e2e dashboards::honoured-user-preference
	test('a member who opened another dashboard lands on Vandaag again, until Set as default', async ({ browser }) => {
		const admin = await request.newContext({
			baseURL: BASE_URL,
			httpCredentials: { username: ADMIN.user, password: ADMIN.pass },
			extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
		})
		const API = '/index.php/apps/launchpad/api'
		const name = `E2E Team ${Date.now()}`
		let team: { uuid: string, slug: string } | undefined
		const { username, password } = await provisionThrowawayUser()
		try {
			const created = await admin.post(`${API}/dashboards/group/default`, { data: { name } })
			expect(created.status(), await created.text()).toBe(201)
			const body = (await created.json()).dashboard ?? {}
			team = { uuid: String(body.uuid), slug: String(body.slug ?? '') }
			const published = await admin.post(`${API}/dashboards/${team.uuid}/publish`)
			expect(published.status(), await published.text()).toBeLessThan(300)

			const { context, page } = await loginAs(browser, username, password)
			try {
				// A link opens its dashboard ...
				await page.goto(`/index.php/apps/launchpad/${team.slug}`)
				await expect(page.getByRole('heading', { level: 1, name })).toBeVisible({ timeout: 20_000 })

				// ... and the record of looking at it last does not move the start page.
				const switched = await page.request.post(`${API}/dashboards/active`, {
					data: { uuid: team.uuid },
					headers: { requesttoken: await page.evaluate(() => (window as any).OC?.requestToken ?? '') },
				})
				expect(switched.status(), await switched.text()).toBeLessThan(300)
				await page.goto('/index.php/apps/launchpad')
				await expect(page).toHaveURL(/\/apps\/launchpad\/start/, { timeout: 20_000 })

				// Set as default: from now on `/apps/launchpad/` opens the chosen dashboard.
				const chosen = await page.request.post(`${API}/dashboards/default`, {
					data: { uuid: team.uuid },
					headers: { requesttoken: await page.evaluate(() => (window as any).OC?.requestToken ?? '') },
				})
				expect(chosen.status(), await chosen.text()).toBeLessThan(300)
				await page.goto('/index.php/apps/launchpad')
				await expect(page.getByRole('heading', { level: 1, name })).toBeVisible({ timeout: 20_000 })
			} finally {
				await context.close()
			}
		} finally {
			await deprovisionUser(username)
			if (team !== undefined) {
				await admin.delete(`${API}/dashboards/group/default/${team.uuid}`)
			}
			await admin.dispose()
		}
	})
})
