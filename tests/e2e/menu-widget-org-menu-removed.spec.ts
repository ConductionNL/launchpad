// SPDX-License-Identifier: EUPL-1.2
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * The organisation menu is a Menu widget on a dashboard (menu-widget task 6):
 * the former read answers 410 Gone with that dashboard, no rail renders
 * beside a dashboard, and `#org-navigation` opens General with the Footer
 * card and, after a migration, the line naming the dashboard.
 *
 * @spec openspec/changes/archive/2026-11-30-menu-widget/tasks.md#task-6
 */

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from './support/baseUrl.ts'

const API = `${BASE}/index.php/apps/launchpad/api`
const HEADERS = { 'OCS-APIREQUEST': 'true' }

test.describe('menu-widget: the organisation menu tab and rail are gone', () => {
	test('the former read answers 410 Gone and names the dashboard the menu went to', async ({
		page,
	}) => {
		const res = await page.request.get(`${API}/admin/org-navigation`, {
			headers: HEADERS,
		})
		expect(res.status(), await res.text()).toBe(410)
		const body = await res.json()
		expect(typeof body.dashboardUuid).toBe('string')
		expect(typeof body.dashboardName).toBe('string')
	})

	test('the position and editor reads are no longer routed', async ({ page }) => {
		for (const path of [
			'admin/org-navigation/position',
			'admin/org-navigation/editor',
		]) {
			const res = await page.request.get(`${API}/${path}`, {
				headers: HEADERS,
			})
			expect(res.status(), path).not.toBe(200)
		}
	})

	test('no rail renders beside a dashboard', async ({ page }) => {
		await page.goto(`${BASE}/index.php/apps/launchpad/`)
		await expect(page.locator('.workspace-shell')).toBeVisible({
			timeout: 60_000,
		})
		await expect(
			page.locator(
				'.org-navigation-panel, [data-testid="org-navigation-panel"]',
			),
		).toHaveCount(0)
		await expect(page.locator('.workspace-shell')).not.toHaveClass(
			/workspace-shell--org-nav-/,
		)
	})

	test('#org-navigation opens General with the Footer card and where the menu went', async ({
		page,
	}) => {
		const gone = await (
			await page.request.get(`${API}/admin/org-navigation`, {
				headers: HEADERS,
			})
		).json()

		await page.goto(`${BASE}/index.php/settings/admin/launchpad#org-navigation`)
		await expect(page.getByTestId('admin-footer-settings')).toBeVisible({
			timeout: 60_000,
		})
		const strip = page.getByTestId('cn-admin-settings-tabs')
		await expect(strip.getByRole('tab', { selected: true })).toHaveCount(1)
		await expect(
			strip.getByRole('tab', { name: /organisation menu/i }),
		).toHaveCount(0)

		const line = page.getByTestId('admin-org-menu-moved')
		if (gone.dashboardUuid === '') {
			await expect(line).toHaveCount(0)
		} else {
			await expect(line).toContainText(
				gone.dashboardName || gone.dashboardUuid,
			)
		}
	})
})
