// SPDX-License-Identifier: EUPL-1.2
/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * The Roles and permissions admin tab as board LpBeheerRollen draws it: four
 * cards in the drawn order, and the 'Allowed widgets per group' card that
 * names the widgets, finds one by search, and stores the change on Save.
 *
 * @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-007-admin-crud-for-role-feature-permissions
 */

import { expect, test } from '@playwright/test'
import { adminTab } from './support/adminTab.ts'
import { BASE_URL as BASE } from './support/baseUrl.ts'

const ADMIN_URL = `${BASE}/index.php/settings/admin/launchpad`
const PERMS = `${BASE}/index.php/apps/launchpad/api/role-feature-permissions`
const SEARCH = 'input[data-testid="admin-role-widgets-search"], [data-testid="admin-role-widgets-search"] input'

test.describe('Roles and permissions follows board LpBeheerRollen', () => {
	test.beforeEach(async ({ page }) => {
		await page.goto(ADMIN_URL, { waitUntil: 'domcontentloaded' })
		const tab = adminTab(page, 'roles-permissions')
		await expect(tab).toBeVisible({ timeout: 15_000 })
		await tab.click()
	})

	test('the tab shows its four cards in the drawn order', async ({ page }) => {
		const cards = page.locator('[data-testid="admin-roles-section"] > .launchpad-admin__section')
		await expect(cards).toHaveCount(4)
		await expect(cards.nth(0)).toHaveAttribute('data-testid', 'admin-action-auth-section')
		await expect(cards.nth(1)).toHaveAttribute('data-testid', 'admin-layout-defaults-section')
		await expect(cards.nth(2)).toHaveAttribute('data-testid', 'admin-role-widgets-section')
		await expect(cards.nth(3)).toHaveAttribute('data-testid', 'admin-announcement-managers')
		await expect(page.locator('[data-testid="admin-layout-role"]').first()).toBeVisible()
	})

	test('a widget found by search is disallowed for the group on Save, and allowed again', async ({ page }) => {
		const card = page.locator('[data-testid="admin-role-widgets-section"]')
		const allowed = card.locator('[data-testid="admin-role-widgets-allowed"]')
		await expect(allowed).toContainText(/Allowed|Toegestaan/)
		await expect(allowed).toContainText('Clock')

		const search = card.locator(SEARCH).first()
		await search.fill('Clock')
		const check = card.locator('[data-testid="admin-role-widgets-matches"] li', { hasText: 'Clock' }).first()
		await check.getByText('Clock', { exact: true }).click()
		await card.locator('[data-testid="admin-role-widgets-save"]').click()
		await expect(card.locator('[data-testid="admin-role-widgets-denied"]')).toContainText('Clock')

		// Stored: a fresh read lists it as not allowed.
		await page.reload({ waitUntil: 'domcontentloaded' })
		await adminTab(page, 'roles-permissions').click()
		await expect(page.locator('[data-testid="admin-role-widgets-denied"]')).toContainText('Clock')

		// Allow it again so the instance is left as found.
		await page.locator(SEARCH).first().fill('Clock')
		await page.locator('[data-testid="admin-role-widgets-matches"] li', { hasText: 'Clock' }).first()
			.getByText('Clock', { exact: true }).click()
		await page.locator('[data-testid="admin-role-widgets-save"]').click()
		await expect(page.locator('[data-testid="admin-role-widgets-allowed"]')).toContainText('Clock')
		const rows = await page.request.get(PERMS, { headers: { 'OCS-APIREQUEST': 'true' } })
		expect(rows.ok()).toBeTruthy()
	})
})
