/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * #3439: a Nextcloud widget whose app is not installed (Unread mail without
 * the Mail app) is left out outside edit mode, and its row closes up; in edit
 * mode it stays so it can be removed. Needs an instance without the Mail app.
 *
 * Gate-19 @e2e traceability:
 *   @e2e widgets::the-start-page-without-mail
 *   @e2e widgets::edit-mode-keeps-the-missing-widget
 *
 * @spec openspec/specs/widgets/spec.md#requirement-a-nextcloud-widget-whose-app-is-missing-is-left-out-outside-edit-mode-req-wdg-074
 */

import type { APIRequestContext, Page } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, test } from '@playwright/test'
import { gotoLaunchPad } from './fixtures/widget-flow.ts'
import { API } from './support/calendarFixture.ts'
import { removeSeededDashboard, seedActiveDashboard } from './support/dashboardFixture.ts'
import { enterEditMode } from './support/dashboardSwitcher.ts'
import { adminContext } from './support/principals.ts'

const STAMP = Date.now().toString(36)
// The card's unavailable text; which one depends on whether the catalogue is complete (nextcloud-vue#2803).
const UNAVAILABLE = /This widget is not available|can only be shown on the Nextcloud dashboard/

let admin: APIRequestContext
const dashboards: SeededDashboard[] = []

test.use({ locale: 'en-US', viewport: { width: 1440, height: 1000 } })
test.setTimeout(120_000)

test.beforeAll(async () => {
	admin = await adminContext()
	const widgets = await admin.get(`${API}/widgets`)
	const ids = ((await widgets.json()) as Array<{ id: string }>).map((w) => w.id)
	test.skip(ids.includes('mail-unread'), 'the Mail app is installed here')
})

test.afterEach(async () => {
	for (const dashboard of dashboards.splice(0)) {
		await removeSeededDashboard(admin, dashboard)
	}
})

test.afterAll(async () => {
	await admin?.dispose()
})

/**
 * Place a widget in one row of 4 + 4 + 4 columns.
 *
 * @param dashboardId the dashboard.
 * @param widgetId the widget type.
 * @param gridX the column.
 * @param content the content.
 * @return the placement id.
 */
async function place(dashboardId: number, widgetId: string, gridX: number, content: Record<string, unknown>): Promise<number> {
	const res = await admin.post(`${API}/dashboard/${dashboardId}/widgets`, {
		data: { widgetId, gridX, gridY: 0, gridWidth: 4, gridHeight: 4, content },
	})
	expect(res.status(), await res.text()).toBeLessThan(300)
	const body = await res.json()
	return Number(body.id ?? body.data?.id ?? body.placement?.id)
}

/**
 * A dashboard whose row holds Unread mail, a clock and a label, then LaunchPad.
 *
 * @param page the admin's page.
 * @return the three placement ids.
 */
async function rowWithUnreadMail(page: Page): Promise<{ mail: number, clock: number, label: number }> {
	const dashboard = await seedActiveDashboard(admin, `E2E Missing app ${STAMP}`)
	dashboards.push(dashboard)
	const mail = await place(dashboard.id, 'nc-widget', 0, { widgetId: 'mail-unread' })
	const clock = await place(dashboard.id, 'clock', 4, {})
	const label = await place(dashboard.id, 'label', 8, { text: 'Label' })
	await gotoLaunchPad(page)
	await expect(page.getByTestId(`widget-placement-${clock}`)).toBeVisible({ timeout: 20_000 })
	return { mail, clock, label }
}

test('the start page without Mail leaves Unread mail out and closes the row (#3439)', async ({ page }) => {
	const { mail, clock, label } = await rowWithUnreadMail(page)
	await expect(page.getByTestId(`widget-placement-${mail}`)).toHaveCount(0)
	await expect(page.getByText(UNAVAILABLE)).toHaveCount(0)

	const clockBox = await page.getByTestId(`widget-placement-${clock}`).boundingBox()
	const labelBox = await page.getByTestId(`widget-placement-${label}`).boundingBox()
	const grid = await page.locator('.grid-stack').first().boundingBox()
	expect(clockBox && labelBox && grid).toBeTruthy()
	// Each takes half the row: 6 of 12 columns.
	expect(Math.abs(clockBox!.width - grid!.width / 2)).toBeLessThan(24)
	expect(Math.abs(labelBox!.width - grid!.width / 2)).toBeLessThan(24)
})

test('edit mode keeps the missing widget, saying it is not available', async ({ page }) => {
	const { mail } = await rowWithUnreadMail(page)
	await enterEditMode(page)
	const card = page.getByTestId(`widget-placement-${mail}`)
	await expect(card).toBeVisible({ timeout: 10_000 })
	await expect(card).toContainText(UNAVAILABLE)
})
