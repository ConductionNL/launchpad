// SPDX-License-Identifier: EUPL-1.2
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * The Roles and permissions admin tab as board LpAdminRoles draws it, with
 * Dashboard admins added second (#3461): five cards in order, and the 'Allowed widgets per group' card that
 * names the widgets, finds one by search, and stores the change on Save.
 * 'Who may do what' shows the drawn action labels, with every action id
 * behind a fold (REQ-ACT-003).
 *
 * @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-007-admin-crud-for-role-feature-permissions
 * @spec openspec/specs/action-authorization/spec.md
 *   @e2e action-authorization::a-drawn-label-grants-its-actions-together
 *   @e2e action-authorization::the-admin-column-cannot-be-unticked
 */

import { expect, test } from '@playwright/test'
import { adminTab } from './support/adminTab.ts'
import { BASE_URL as BASE } from './support/baseUrl.ts'

const ADMIN_URL = `${BASE}/index.php/settings/admin/launchpad`
const PERMS = `${BASE}/index.php/apps/launchpad/api/role-feature-permissions`
const MATRIX = `${BASE}/index.php/apps/launchpad/api/admin/action-matrix`
const SEARCH =
	'input[data-testid="admin-role-widgets-search"], [data-testid="admin-role-widgets-search"] input'

test.describe('Roles and permissions follows board LpAdminRoles', () => {
	test.beforeEach(async ({ page }) => {
		await page.goto(ADMIN_URL, { waitUntil: 'domcontentloaded' })
		const tab = adminTab(page, 'roles-permissions')
		await expect(tab).toBeVisible({ timeout: 15_000 })
		await tab.click()
	})

	// Dashboard admins, second, shows who holds the Dashboard Admin role and
	// takes it away again (#3461).
	test('the tab shows its five cards in the drawn order', async ({ page }) => {
		const cards = page.locator(
			'[data-testid="admin-roles-section"] > .launchpad-admin__section',
		)
		await expect(cards).toHaveCount(5)
		await expect(cards.nth(0)).toHaveAttribute(
			'data-testid',
			'admin-action-auth-section',
		)
		await expect(cards.nth(1)).toHaveAttribute(
			'data-testid',
			'admin-dashboard-admins',
		)
		await expect(cards.nth(2)).toHaveAttribute(
			'data-testid',
			'admin-layout-defaults-section',
		)
		await expect(cards.nth(3)).toHaveAttribute(
			'data-testid',
			'admin-role-widgets-section',
		)
		await expect(cards.nth(4)).toHaveAttribute(
			'data-testid',
			'admin-announcement-managers',
		)
		await expect(
			page.locator('[data-testid="admin-layout-role"]').first(),
		).toBeVisible()
	})

	test('a widget found by search is disallowed for the group on Save, and allowed again', async ({
		page,
	}) => {
		const card = page.locator('[data-testid="admin-role-widgets-section"]')
		const allowed = card.locator('[data-testid="admin-role-widgets-allowed"]')
		await expect(allowed).toContainText(/Allowed|Toegestaan/)
		await expect(allowed).toContainText('Clock')

		const search = card.locator(SEARCH).first()
		await search.fill('Clock')
		const check = card
			.locator('[data-testid="admin-role-widgets-matches"] li', {
				hasText: 'Clock',
			})
			.first()
		await check.getByText('Clock', { exact: true }).click()
		await card.locator('[data-testid="admin-role-widgets-save"]').click()
		await expect(
			card.locator('[data-testid="admin-role-widgets-denied"]'),
		).toContainText('Clock')

		// Stored: a fresh read lists it as not allowed.
		await page.reload({ waitUntil: 'domcontentloaded' })
		await adminTab(page, 'roles-permissions').click()
		await expect(
			page.locator('[data-testid="admin-role-widgets-denied"]'),
		).toContainText('Clock')

		// Allow it again so the instance is left as found.
		await page.locator(SEARCH).first().fill('Clock')
		await page
			.locator('[data-testid="admin-role-widgets-matches"] li', {
				hasText: 'Clock',
			})
			.first()
			.getByText('Clock', { exact: true })
			.click()
		await page.locator('[data-testid="admin-role-widgets-save"]').click()
		await expect(
			page.locator('[data-testid="admin-role-widgets-allowed"]'),
		).toContainText('Clock')
		const rows = await page.request.get(PERMS, {
			headers: { 'OCS-APIREQUEST': 'true' },
		})
		expect(rows.ok()).toBeTruthy()
	})

	// @e2e action-authorization::a-drawn-label-grants-its-actions-together
	test('Who may do what shows the drawn labels; a label grants its ids together on Save', async ({
		page,
	}) => {
		const card = page.locator('[data-testid="admin-action-auth-section"]')
		const labels = card.locator('[data-testid="admin-action-matrix-labels"] tr')
		await expect(labels).toHaveCount(7)
		await expect(
			card.locator('[data-testid="admin-action-label-share-dashboard"]'),
		).toContainText(/Sharing|Delen/)
		await expect(
			card.locator('[data-testid="admin-action-matrix-every"]'),
		).toHaveCount(0)

		// Column 2 is "All logged-in users" (@all); its cell sits after the label and the admin cell.
		const row = card.locator('[data-testid="admin-action-label-add-widgets"]')
		const allCell = row.locator('td').nth(1).locator('input[type="checkbox"]')
		const before = await allCell.isChecked()

		const setAndSave = async (checked: boolean) => {
			await allCell.setChecked(checked, { force: true })
			const put = page.waitForRequest(
				(r) =>
					r.method() === 'PUT'
					&& r.url().includes('/api/admin/action-matrix'),
			)
			await card.locator('[data-testid="admin-action-matrix-save"]').click()
			const body = (await put).postDataJSON()
			await expect(
				card.locator('[data-testid="admin-action-matrix-save"]'),
			).toBeEnabled()
			return body.matrix
		}
		try {
			const sent = await setAndSave(!before)
			for (const id of ['widget.add-widget', 'widget.add-tile']) {
				expect(sent[id].includes('@all'), id).toBe(!before)
			}
			// Put the instance back as found.
			const restored = await setAndSave(before)
			for (const id of ['widget.add-widget', 'widget.add-tile']) {
				expect(restored[id].includes('@all'), id).toBe(before)
			}
		} finally {
			// Whatever happened above, leave both ids as they were: a run that
			// stops half-way must not take Add widgets away from every user.
			const res = await page.request.get(MATRIX, {
				headers: { 'OCS-APIREQUEST': 'true' },
			})
			const body = await res.json()
			const matrix = body.matrix ?? body.data?.matrix ?? body
			for (const id of ['widget.add-widget', 'widget.add-tile']) {
				const groups = (matrix[id] ?? ['admin']).filter(
					(g: string) => g !== '@all',
				)
				matrix[id] = before ? [...groups, '@all'] : groups
			}
			await page.request.put(MATRIX, {
				headers: {
					'OCS-APIREQUEST': 'true',
					'Content-Type': 'application/json',
				},
				data: { matrix },
			})
		}

		await card.locator('[data-testid="admin-action-matrix-fold"]').click()
		await expect(
			card.locator('[data-testid="admin-action-matrix-every"]'),
		).toContainText('dashboard.list')
	})

	// @e2e action-authorization::the-admin-column-cannot-be-unticked
	test('the admin column is ticked and disabled in both tables', async ({
		page,
	}) => {
		const card = page.locator('[data-testid="admin-action-auth-section"]')
		await card.locator('[data-testid="admin-action-matrix-fold"]').click()
		const adminCells = card.locator(
			'table tbody tr td:first-of-type input[type="checkbox"]',
		)
		const count = await adminCells.count()
		expect(count).toBeGreaterThan(7)
		for (let i = 0; i < count; i++) {
			await expect(adminCells.nth(i)).toBeChecked()
			await expect(adminCells.nth(i)).toBeDisabled()
		}
	})
})
