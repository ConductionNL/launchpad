/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * A placement's own menu actions (`content.menuActions`) in the reader's ⋯
 * menu, on a dashboard seeded through the API.
 *
 * @spec openspec/changes/widget-menu-actions/specs/widgets/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, request, test } from '@playwright/test'
import { gotoLaunchPad } from './fixtures/widget-flow.ts'
import { BASE_URL } from './support/baseUrl.ts'
import { basicAuth } from './support/basicAuth.ts'
import { removeSeededDashboard, seedActiveDashboard } from './support/dashboardFixture.ts'

const API = '/index.php/apps/launchpad/api'
const ADMIN = {
	user: process.env.NC_ADMIN_USER ?? process.env.NEXTCLOUD_USER ?? 'admin',
	pass: process.env.NC_ADMIN_PASS ?? process.env.NEXTCLOUD_PASS ?? 'admin',
}
const STAMP = Date.now()

let admin: APIRequestContext
let dashboard: SeededDashboard | null = null
let withActions = 0
let withoutActions = 0

/**
 * Place a text widget with the given content on the seeded dashboard.
 *
 * @param gridY The row to place it on.
 * @param content The placement content.
 * @return The placement id.
 */
async function placeText(gridY: number, content: Record<string, unknown>): Promise<number> {
	const res = await admin.post(`${API}/dashboard/${dashboard?.id}/widgets`, {
		data: { widgetId: 'text', gridX: 0, gridY, gridWidth: 4, gridHeight: 3, content },
	})
	expect(res.status(), await res.text()).toBeLessThan(300)
	const body = await res.json()
	const id = Number(body.widget?.id ?? body.placement?.id ?? body.data?.id ?? body.id)
	expect(id, `no placement id in ${JSON.stringify(body)}`).toBeTruthy()
	return id
}

/**
 * Open the reader's ⋯ menu of one placement and return the open menu.
 *
 * @param page The page.
 * @param placementId The placement.
 * @return The menu's items, in order.
 */
async function openMenu(page: Page, placementId: number): Promise<Locator> {
	const card = page.getByTestId(`widget-placement-${placementId}`)
	await expect(card).toBeVisible({ timeout: 20_000 })
	await card.getByTestId('widget-reader-actions').locator('button').first().click()
	const refresh = page.getByTestId('widget-reader-action-refresh')
	await expect(refresh).toBeVisible()
	return page.locator('[data-testid^="widget-reader-placement-action-"], [data-testid="widget-reader-action-refresh"]')
}

test.beforeAll(async () => {
	admin = await request.newContext({
		baseURL: BASE_URL,
		...basicAuth(ADMIN.user, ADMIN.pass),
		extraHTTPHeaders: { 'OCS-APIRequest': 'true', Accept: 'application/json' },
	})
	dashboard = await seedActiveDashboard(admin, `Menu actions ${STAMP}`)
	withActions = await placeText(0, {
		text: 'With actions',
		contentMode: 'markdown',
		menuActions: [
			{ label: 'Open Files', icon: 'AccountPlusOutline', href: '/apps/files/' },
			{ label: 'Missing app', href: '/apps/notinstalledapp/x' },
			{ label: 'Script', href: 'javascript:alert(1)' },
			{ label: { nl: 'Vandaag', en: 'Today' }, event: 'cn-calendar-widget:today' },
		],
	})
	withoutActions = await placeText(4, { text: 'Without actions', contentMode: 'markdown' })
})

test.afterAll(async () => {
	await removeSeededDashboard(admin, dashboard)
	await admin?.dispose()
})

test('widget-menu-actions: the placement actions come before Refresh, in the reader\'s language, without a missing app or an unsafe link', async ({ page }) => {
	await gotoLaunchPad(page)
	const items = await openMenu(page, withActions)
	await expect(items).toHaveText(['Open Files', 'Today', 'Refresh'])
})

test('widget-menu-actions: an event action is dispatched naming its placement', async ({ page }) => {
	await gotoLaunchPad(page)
	await page.evaluate(() => {
		;(window as unknown as { heard: unknown[] }).heard = []
		window.addEventListener('cn-calendar-widget:today', (e) => {
			;(window as unknown as { heard: unknown[] }).heard.push((e as CustomEvent).detail)
		})
	})
	await openMenu(page, withActions)
	await page.getByTestId('widget-reader-placement-action-menu-3').click()
	const heard = await page.evaluate(() => (window as unknown as { heard: unknown[] }).heard)
	expect(heard).toEqual([{ placementId: withActions, event: 'cn-calendar-widget:today', payload: null }])
})

test('widget-menu-actions: a link action opens its page', async ({ page }) => {
	await gotoLaunchPad(page)
	await openMenu(page, withActions)
	await page.getByTestId('widget-reader-placement-action-menu-0').click()
	await expect(page).toHaveURL(/\/apps\/files\//)
})

test('widget-menu-actions: a placement without menu actions keeps the menu as it was', async ({ page }) => {
	await gotoLaunchPad(page)
	const items = await openMenu(page, withoutActions)
	await expect(items).toHaveText(['Refresh'])
})
