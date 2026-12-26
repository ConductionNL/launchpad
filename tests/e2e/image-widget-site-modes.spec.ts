/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright end-to-end test for the two outer modes of the allowed-websites
 * setting as an Image widget meets them: "Allow all" admits any https image
 * (the page's img-src carries `https:`), "Allow none" adds no source and the
 * cell says why.
 *
 * Gate-19 @e2e traceability:
 *   @e2e image-widget::allow-all-loads-any-https-image
 *   @e2e image-widget::a-blocked-image-says-why
 *
 * @spec openspec/specs/image-widget/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, test } from '@playwright/test'
import {
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import { apiAs } from './support/filesWidget.ts'

const APP = '/index.php/apps/launchpad'
const API = `${APP}/api`
const SITES = `${API}/admin/allowed-sites`

let api: APIRequestContext
let dashboard: SeededDashboard | null = null
let before: { sites?: unknown[]; mode?: string } = {}
let placementId = 0

test.beforeAll(async () => {
	api = await apiAs()
	before = await (await api.get(SITES)).json()
})

test.afterEach(async () => {
	await api.put(SITES, {
		data: { sites: before.sites ?? [], mode: before.mode ?? 'all' },
	})
	await removeSeededDashboard(api, dashboard)
	dashboard = null
})

test.afterAll(async () => {
	await api.dispose()
})

/**
 * Put the allowed-websites mode, seed an image cell on an external host and
 * open the workspace, answering with the page's img-src directive.
 *
 * @param page the page.
 * @param mode the mode to set.
 * @return the img-src directive of the page.
 */
async function openWithMode(page: Page, mode: 'all' | 'none'): Promise<string> {
	const set = await api.put(SITES, { data: { sites: [], mode } })
	expect(set.status(), await set.text()).toBe(200)
	dashboard = await seedActiveDashboard(api, `E2E image site mode ${Date.now()}`)
	const res = await api.post(`${API}/dashboard/${dashboard.id}/widgets`, {
		data: {
			widgetId: 'image',
			gridX: 0,
			gridY: 0,
			gridWidth: 4,
			gridHeight: 4,
			content: {
				url: 'https://cdn.example.net/banner.png',
				alt: 'Banner',
				fit: 'cover',
			},
		},
	})
	expect(res.status(), await res.text()).toBeLessThan(300)
	const body = await res.json()
	placementId = Number(body.id ?? body.data?.id)
	const shown = page.waitForResponse(
		(r) =>
			new URL(r.url()).pathname.replace(/\/$/, '').endsWith('/apps/launchpad')
			&& r.request().resourceType() === 'document',
	)
	await page.goto(APP)
	const csp = (await shown).headers()['content-security-policy'] ?? ''
	return (
		csp
			.split(';')
			.map((d) => d.trim())
			.find((d) => d.startsWith('img-src')) ?? ''
	)
}

test.describe('Image widget: allowed-websites modes', () => {
	test.describe.configure({ timeout: 90_000 })

	test('Allow all lets the page load any https image', async ({ page }) => {
		const imgSrc = await openWithMode(page, 'all')
		expect(imgSrc.split(/\s+/)).toContain('https:')

		const cell = page.locator(`[data-placement-id="${placementId}"]`)
		await expect(cell.locator('.cn-image-widget')).toBeAttached({
			timeout: 30_000,
		})
		await expect(cell.getByTestId('blocked-site-notice')).toHaveCount(0)
	})

	test('Allow none adds no source and the cell says why', async ({ page }) => {
		const imgSrc = await openWithMode(page, 'none')
		expect(imgSrc.split(/\s+/)).not.toContain('https:')
		expect(imgSrc).not.toContain('example.net')

		const notice = page
			.locator(`[data-placement-id="${placementId}"]`)
			.getByTestId('blocked-site-notice')
		await expect(notice).toBeVisible({ timeout: 30_000 })
		await expect(notice).toContainText(
			'Your organisation allows no websites in widgets',
		)
		await expect(notice).toContainText('Security')
	})
})
