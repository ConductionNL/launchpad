// SPDX-License-Identifier: EUPL-1.2
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * The Retention card of board LpAdminAnalytics (REQ-ANLT-009): the admin sets
 * how many days of view counts are kept; the server clamps the value to
 * [30, 3650] and the card shows what is in force.
 *
 * @spec openspec/specs/dashboard-view-analytics/spec.md#requirement-req-anlt-009-analytics-data-retention-and-purge
 */

import { expect, test } from '@playwright/test'
import { adminTab } from './support/adminTab.ts'
import { BASE_URL as BASE } from './support/baseUrl.ts'

const ADMIN_URL = `${BASE}/index.php/settings/admin/launchpad`
const RETENTION = `${BASE}/index.php/apps/launchpad/api/admin/analytics/retention`
const HEADERS = { 'OCS-APIREQUEST': 'true', 'Content-Type': 'application/json' }

test.describe('analytics retention (REQ-ANLT-009, board LpAdminAnalytics)', () => {
	let before = 365

	test.beforeAll(async ({ request }) => {
		const res = await request.get(RETENTION, { headers: HEADERS })
		expect(res.ok()).toBeTruthy()
		before = (await res.json()).days ?? (await res.json()).data?.days ?? 365
	})

	test.afterAll(async ({ request }) => {
		await request.put(RETENTION, { headers: HEADERS, data: { days: before } })
	})

	test('a value under the minimum is stored as 30 and the card shows it', async ({
		page,
		request,
	}) => {
		await page.goto(ADMIN_URL, { waitUntil: 'domcontentloaded' })
		await adminTab(page, 'versions-analytics').click()
		const card = page.getByTestId('admin-analytics-retention')
		await expect(card).toBeVisible({ timeout: 15_000 })

		const field = card
			.locator(
				'input[data-testid="admin-analytics-retention-days"], [data-testid="admin-analytics-retention-days"] input',
			)
			.first()
		await field.fill('10')
		const put = page.waitForResponse(
			(res) =>
				res.url().includes('/api/admin/analytics/retention')
				&& res.request().method() === 'PUT',
		)
		await card.getByTestId('admin-analytics-retention-save').click()
		expect((await put).status()).toBe(200)
		await expect(field).toHaveValue('30')

		const stored = await (
			await request.get(RETENTION, { headers: HEADERS })
		).json()
		expect(stored.days ?? stored.data?.days).toBe(30)
	})
})
