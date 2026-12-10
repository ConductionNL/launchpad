/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Dashboard settings → Details keeps its fields apart and in line (launchpad
 * #3492, recheck of 9 Dec): the Display heading has room above AND below it,
 * so it never touches the Theme label. Measured at 1440 and 1024 px.
 *
 * @e2e openspec/specs/dashboards/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, test } from '@playwright/test'
import { removeSeededDashboard, seedActiveDashboard } from './support/dashboardFixture.ts'
import { MORE_MENU, openDashboardSettings } from './support/dashboardSwitcher.ts'
import { adminContext } from './support/principals.ts'

let admin: APIRequestContext
let dashboard: SeededDashboard | null = null

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)

test.beforeAll(async () => {
	admin = await adminContext()
	dashboard = await seedActiveDashboard(admin, `Details spacing ${Date.now().toString(36)}`)
})

test.afterAll(async () => {
	await removeSeededDashboard(admin, dashboard)
	await admin?.dispose()
})

/**
 * Open the seeded dashboard's settings on Details.
 *
 * @param page the page.
 * @return the Details panel.
 */
async function openDetails(page: Page): Promise<Locator> {
	await page.goto('/index.php/apps/launchpad', { waitUntil: 'domcontentloaded' })
	await expect(page.locator(`[data-testid="launchpad-dashboard-region"][data-dashboard-uuid="${dashboard!.uuid}"]`)).toBeVisible({ timeout: 30_000 })
	await expect(page.locator(MORE_MENU)).toBeVisible({ timeout: 30_000 })
	await openDashboardSettings(page)
	await page.locator('[data-test="config-tab-general"]').click()
	const panel = page.locator('[data-test="config-panel-general"]')
	await expect(panel).toBeVisible()
	return panel
}

for (const width of [1440, 1024]) {
	test(`#3492 at ${width} px: the Display heading has room below it`, async ({ page }) => {
		await page.setViewportSize({ width, height: 900 })
		const panel = await openDetails(page)

		const heading = panel.locator('[data-test="config-display"] h3')
		await expect(heading).toHaveText('Display')
		const headingBox = (await heading.boundingBox())!
		const theme = (await panel.locator('[data-test="config-display"] .dashboard-config__field').boundingBox())!
		expect(theme.y - (headingBox.y + headingBox.height), 'room under Display').toBeGreaterThanOrEqual(4)
	})
}
