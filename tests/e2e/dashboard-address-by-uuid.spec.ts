/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A dashboard's address by uuid (REQ-ROUTE-003, change
 * dashboard-address-by-uuid).
 *
 * `/dashboards/:id` takes the dashboard's numeric id (app-chrome.spec.ts opens
 * one cold) or its uuid. The uuid resolves through the caller's own
 * dashboards and is never handed to the by-id API: that API casts the string
 * to an integer, so a uuid starting with digits used to open a different
 * dashboard. An address that names no dashboard leaves the resolved one
 * alone, so a bad link never empties the page.
 *
 * Two dashboards of the admin, the OTHER one the start dashboard, so opening
 * the address has something to change; the region's data-dashboard-uuid says
 * which one is open.
 *
 * @spec openspec/changes/dashboard-address-by-uuid/specs/manifest-routing/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'

// index.php keeps the routes working on a server without pretty URLs.
const APP = '/index.php/apps/launchpad'
const API = `${APP}/api`
const HEADERS = { 'OCS-APIREQUEST': 'true' }
const REGION = '[data-testid="launchpad-dashboard-region"]'

type Dashboard = { id: number; uuid: string; slug: string }

/**
 * Create a personal dashboard as the page's user.
 *
 * @param api the page's request context.
 * @param name the name.
 * @return its id, uuid and slug.
 */
async function create(api: APIRequestContext, name: string): Promise<Dashboard> {
	const res = await api.post(`${API}/dashboard`, {
		headers: HEADERS,
		data: { name },
	})
	expect(res.status(), await res.text()).toBeLessThan(300)
	return (await res.json()).dashboard as Dashboard
}

/**
 * Open an address and wait for the workspace shell.
 *
 * @param page the page.
 * @param path the address.
 */
async function open(page: Page, path: string): Promise<void> {
	await page.goto(path, { waitUntil: 'domcontentloaded' })
	await expect(page.locator('.workspace-shell')).toBeVisible({ timeout: 30_000 })
}

test.describe.serial('a dashboard address by uuid (REQ-ROUTE-003)', () => {
	let linked: Dashboard
	let other: Dashboard

	test.beforeEach(async ({ page }) => {
		const stamp = Date.now()
		linked = await create(page.request, `Uuid linked ${stamp}`)
		other = await create(page.request, `Uuid other ${stamp}`)
		const start = await page.request.post(`${API}/dashboards/default`, {
			headers: HEADERS,
			data: { uuid: other.uuid },
		})
		expect(start.status(), await start.text()).toBeLessThan(300)
	})

	test.afterEach(async ({ page }) => {
		for (const dash of [linked, other]) {
			if (dash) {
				await page.request.delete(`${API}/dashboard/${dash.id}`, {
					headers: HEADERS,
				})
			}
		}
	})

	test('/dashboards/<uuid> opens that dashboard', async ({ page }) => {
		await open(page, `${APP}/dashboards/${linked.uuid}`)
		// The shell writes the opened dashboard's own address back.
		await expect(page).toHaveURL(new RegExp(`/${linked.slug}(\\?|$)`), {
			timeout: 15_000,
		})
		await expect(
			page.locator(`${REGION}[data-dashboard-uuid="${linked.uuid}"]`),
		).toBeVisible({
			timeout: 15_000,
		})
		await expect(
			page.locator(`${REGION}[data-dashboard-uuid="${other.uuid}"]`),
		).toHaveCount(0)
	})

	test('an address that names no dashboard keeps the resolved one', async ({
		page,
	}) => {
		await open(page, `${APP}/dashboards/does-not-exist-${Date.now()}`)
		// The store's own resolver picks the start dashboard; the bad link
		// neither empties the page nor opens some other dashboard.
		await expect(
			page.locator(`${REGION}[data-dashboard-uuid="${other.uuid}"]`),
		).toBeVisible({
			timeout: 15_000,
		})
		await expect(
			page.locator(`${REGION}[data-dashboard-uuid="${linked.uuid}"]`),
		).toHaveCount(0)
	})
})
