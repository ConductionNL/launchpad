/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin tabs as boards LpAdminSharing, LpAdminMaintenance,
 * LpAdminSecurity and LpAdminAnalytics draw them (REVIEW-LAUNCHPAD 73):
 * the dashboard each group gets, the Health card's figures, the import drop
 * zones, add forms with two fields side by side, the App catalogue as a table
 * and the analytics period as radios. Read-only: it changes no settings.
 * Runs as the admin (the project's storage state).
 *
 * Gate-19 @e2e traceability:
 *   @e2e admin-settings::a-group-shows-its-dashboard
 *   @e2e admin-settings::a-group-without-a-dashboard
 *   @e2e admin-settings::the-figures-of-a-running-instance
 *   @e2e admin-settings::only-administrators-read-the-figures
 *   @e2e admin-settings::drop-an-export-file
 *   @e2e admin-settings::two-fields-in-one-row
 *   @e2e admin-settings::choose-7-days
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

import { expect, test } from '@playwright/test'
import { adminTab } from './support/adminTab.ts'

const ADMIN_PAGE = '/index.php/settings/admin/launchpad'
const API = '/index.php/apps/launchpad/api'

test.describe('admin tabs follow the Beheer boards', () => {
	// @e2e admin-settings::a-group-shows-its-dashboard
	// @e2e admin-settings::a-group-without-a-dashboard
	test('Order of groups names the dashboard of each active group that has one', async ({
		page,
	}) => {
		const res = await page.request.get(`${API}/admin/groups`, {
			headers: { 'OCS-APIRequest': 'true' },
		})
		expect(res.status()).toBe(200)
		const body = await res.json()
		const data = body.data ?? body
		expect(typeof data.dashboards).toBe('object')

		// The list needs active groups: one with a dashboard and one without.
		// A fresh instance has none, so the spec puts them there and restores
		// the stored order afterwards.
		const before: string[] = data.active
		const known: string[] = (data.allKnown as Array<{ id: string }>).map(
			(group) => group.id,
		)
		const withDashboard = known.find((id) => data.dashboards[id])
		const without = known.find((id) => !data.dashboards[id])
		const order = [
			...new Set(
				[...before, withDashboard, without].filter((id): id is string =>
					Boolean(id),
				),
			),
		]
		expect(order.length, 'the instance has a group to list').toBeGreaterThan(0)
		const setOrder = (groups: string[]) =>
			page.request.post(`${API}/admin/groups`, {
				headers: { 'OCS-APIRequest': 'true' },
				data: { groups },
			})
		expect((await setOrder(order)).status()).toBe(200)

		try {
			await page.goto(ADMIN_PAGE, { waitUntil: 'domcontentloaded' })
			await adminTab(page, 'sharing').click({ timeout: 30_000 })
			const rows = page.locator(
				'[data-test="group-priority-active"] li[data-test-id]',
			)
			await expect(rows.first()).toBeVisible({ timeout: 30_000 })
			for (const row of await rows.all()) {
				const id = await row.getAttribute('data-test-id')
				const line = row.locator('[data-test="group-priority-dashboard"]')
				if (id && data.dashboards[id]) {
					await expect(line).toHaveText(data.dashboards[id])
				} else {
					await expect(line).toHaveCount(0)
				}
			}
		} finally {
			await setOrder(before)
		}
	})

	// @e2e admin-settings::the-figures-of-a-running-instance
	test('the Health card shows when it checked and the four figures', async ({
		page,
	}) => {
		await page.goto(ADMIN_PAGE, { waitUntil: 'domcontentloaded' })
		await adminTab(page, 'controls').click({ timeout: 30_000 })
		const card = page.locator('[data-test="health-panel"]')
		await expect(card).toContainText(/Checked today at /, { timeout: 30_000 })
		await expect(card.locator('dt')).toHaveText([
			'Database',
			'Background jobs',
			'News feeds',
			'Widget file storage',
		])
		await expect(card.locator('[data-test="health-database"] dd')).toHaveText(
			'in order',
		)
		await expect(card.locator('[data-test="health-recheck"]')).toBeVisible()
	})

	// @e2e admin-settings::only-administrators-read-the-figures
	test('the figures need a login', async ({ playwright, baseURL }) => {
		const anonymous = await playwright.request.newContext({
			baseURL,
			storageState: { cookies: [], origins: [] },
		})
		const res = await anonymous.get(`${API}/admin/health`, {
			headers: { 'OCS-APIRequest': 'true' },
		})
		expect([401, 403]).toContain(res.status())
		await anonymous.dispose()
	})

	// @e2e admin-settings::drop-an-export-file
	test('a dropped export file is the file the import takes', async ({ page }) => {
		await page.goto(ADMIN_PAGE, { waitUntil: 'domcontentloaded' })
		await adminTab(page, 'controls').click({ timeout: 30_000 })
		const zone = page.locator(
			'.launchpad-export-import [data-test="file-drop-zone"]',
		)
		await expect(zone).toContainText('Drop an export file here', {
			timeout: 30_000,
		})
		const transfer = await page.evaluateHandle(() => {
			const dt = new DataTransfer()
			dt.items.add(
				new File(['zip'], 'export.zip', { type: 'application/zip' }),
			)
			return dt
		})
		await zone.dispatchEvent('drop', { dataTransfer: transfer })
		await expect(zone.locator('[data-test="file-drop-zone-name"]')).toHaveText(
			'export.zip',
		)
		await expect(page.locator('[data-test="import-submit"]')).toBeEnabled()
	})

	// @e2e admin-settings::two-fields-in-one-row
	test('Services to discover puts Name and Web address in one row, Add service under them', async ({
		page,
	}) => {
		await page.setViewportSize({ width: 1440, height: 900 })
		await page.goto(ADMIN_PAGE, { waitUntil: 'domcontentloaded' })
		await adminTab(page, 'security').click({ timeout: 30_000 })
		const name = page.locator('[data-testid="admin-discoverable-service-name"]')
		const url = page.locator('[data-testid="admin-discoverable-service-url"]')
		const add = page.locator('[data-testid="admin-discoverable-service-add"]')
		await expect(name).toBeVisible({ timeout: 30_000 })
		const [n, u, a] = await Promise.all([
			name.boundingBox(),
			url.boundingBox(),
			add.boundingBox(),
		])
		expect(Math.abs((n?.y ?? 0) - (u?.y ?? 1))).toBeLessThan(2)
		expect(u!.x).toBeGreaterThan(n!.x + n!.width - 1)
		expect(a!.y).toBeGreaterThan(n!.y + n!.height)
	})

	test('the App catalogue lists its apps as a table', async ({ page }) => {
		await page.goto(ADMIN_PAGE, { waitUntil: 'domcontentloaded' })
		await adminTab(page, 'security').click({ timeout: 30_000 })
		const entries = page.locator('[data-testid="app-catalogue-entries"]')
		await expect(entries).toBeVisible({ timeout: 30_000 })
		if (
			(await entries.locator('[data-testid="app-catalogue-entry"]').count())
			> 0
		) {
			await expect(entries.locator('thead th').first()).toHaveText('App')
			await expect(entries.locator('thead th').nth(2)).toHaveText('Visible to')
		}
	})

	// @e2e admin-settings::choose-7-days
	test('Views per dashboard picks its period with three radios', async ({
		page,
	}) => {
		await page.goto(ADMIN_PAGE, { waitUntil: 'domcontentloaded' })
		await adminTab(page, 'versions-analytics').click({ timeout: 30_000 })
		const period = page.locator('[data-testid="analytics-period"]')
		await expect(period).toContainText('Period', { timeout: 30_000 })
		await expect(period.locator('input[type="radio"]')).toHaveCount(3)
		await expect(period.locator('input[value="30d"]')).toBeChecked()
		const reload = page.waitForRequest((r) => r.url().includes('7d'))
		await period.locator('input[value="7d"]').check({ force: true })
		await reload
		await expect(period.locator('input[value="7d"]')).toBeChecked()
	})
})
