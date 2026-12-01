/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The start page (REQ-DWB-008): the dashboard everyone starts on is board
 * LpToday, provisioned by the SeedDefaultDashboard repair step.
 *
 *   @e2e default-widget-bundle::a-fresh-install-starts-on-vandaag
 *   @e2e default-widget-bundle::my-apps-is-one-row-of-single-app-tiles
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
 * @spec openspec/changes/archive/2026-11-27-start-page-stays-vandaag/specs/dashboards/spec.md
 */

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

/**
 * The board's widgets before the My apps tiles, in reading order (row, then column): the title widget, the
 * banner row (banner, the three brand tiles, the weather), the attention widget and the three headings.
 */
const BOARD = [
	'title', 'header', 'tile', 'tile', 'tile', 'weather', 'attention',
	'section-heading', 'nc-widget', 'calendar', 'recent-work',
	'section-heading', 'announcements', 'people', 'section-heading',
]

/** A start page placement as `GET /api/dashboard/{id}` returns it. */
type StartPlacement = { id: number, widgetId: string, sortOrder: number, gridX: number, gridY: number, gridWidth: number, gridHeight: number, tileTitle?: string | null, content?: any }

/**
 * The start page's placements, in reading order (row, then column), read as admin. The title widget and the banner
 * share sortOrder 0, so the grid position is the order a reader sees.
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
		const placements = [...((await shown.json()).placements ?? [])].sort((a: any, b: any) => a.gridY - b.gridY || a.gridX - b.gridX)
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
		expect(sorted.slice(0, BOARD.length).map((p) => p.widgetId)).toEqual(BOARD)
		expect(sorted.slice(BOARD.length).every((p) => p.widgetId === 'tile'), 'after the My apps heading only tiles follow').toBe(true)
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

test.describe('My apps on the start page (REQ-DWB-008, board LpToday)', () => {
	// @e2e default-widget-bundle::my-apps-is-one-row-of-single-app-tiles
	test('the My apps tiles are separate square App or link tile widgets in one row, no well', async ({ browser }) => {
		const { placements } = await readStartPage()
		const heading = placements.filter((p) => p.widgetId === 'section-heading' && p.gridX === 0).at(-1)
		expect(heading, 'the My apps heading').toBeTruthy()
		const apps = placements.filter((p) => p.widgetId === 'tile' && p.content?.mode === 'app')

		expect(placements.some((p) => p.widgetId === 'container'), 'the start page holds no well').toBe(false)
		expect(apps.length, 'My apps holds at least one app tile').toBeGreaterThan(0)
		for (const tile of apps) {
			expect(tile.gridY, 'each app tile sits on the row under My apps').toBe(heading!.gridY + heading!.gridHeight)
			expect(tile.gridX + tile.gridWidth, 'each app tile sits under My apps').toBeLessThanOrEqual(heading!.gridX + heading!.gridWidth)
		}
		expect(new Set(apps.map((t) => t.gridX)).size, 'one tile per column, side by side').toBe(apps.length)

		const { context, page } = await loginAs(browser, ADMIN.user, ADMIN.pass)
		try {
			await page.goto('/index.php/apps/launchpad/start')
			const first = page.locator(`.launchpad-grid-item[data-placement-id="${apps[0].id}"]`)
			await expect(first).toBeVisible({ timeout: 30_000 })
			await expect(page.locator('.container-widget')).toHaveCount(0)
			for (const tile of apps) {
				const cell = page.locator(`.launchpad-grid-item[data-placement-id="${tile.id}"]`)
				await expect(cell, `app tile ${tile.content.appId} is its own widget`).toHaveCount(1)
				const box = await cell.boundingBox()
				expect(box, `app tile ${tile.content.appId} is drawn`).not.toBeNull()
				expect(Math.abs(box!.y - (await first.boundingBox())!.y), 'the app tiles share one row').toBeLessThan(1)
			}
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
