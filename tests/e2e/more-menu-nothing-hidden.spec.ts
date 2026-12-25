/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * #3442: a person who can open only the start page gets no "More · 0 more
 * dashboards" toggle; New dashboard stands in the folded column instead.
 *
 * Gate-19 @e2e traceability:
 *   @e2e runtime-shell::nothing-hidden-offers-new-dashboard-without-more
 *
 * @spec openspec/specs/runtime-shell/spec.md#requirement-more-turns-the-column-into-the-list-of-every-dashboard-req-shell-015
 */

import type { APIRequestContext } from '@playwright/test'
import type { DashboardSettings } from './support/dashboardsSpec.ts'
import type { Principal } from './support/principals.ts'

import { expect, request, test } from '@playwright/test'
import { loginAs } from './fixtures/secondary-user.ts'
import { BASE_URL } from './support/baseUrl.ts'
import { readSettings, writeSettings } from './support/dashboardsSpec.ts'
import { MORE_MENU } from './support/dashboardSwitcher.ts'
import {
	allowPersonalDashboards,
	createPrincipal,
	removePrincipal,
} from './support/principals.ts'

const ADMIN = {
	user: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	pass: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const TRIGGER = `${MORE_MENU} [data-testid="launchpad-more-menu-trigger"]`
const LIST = '[data-testid="launchpad-more-menu-dashboard-list"]'
const UNFOLD = '[data-testid="launchpad-more-menu-item-all-dashboards"]'
const NEW = '[data-testid="launchpad-more-menu-item-new-dashboard"]'

let api: APIRequestContext
let reader: Principal | null = null
let settingsBefore: DashboardSettings | null = null

test.beforeAll(async () => {
	api = await request.newContext({
		baseURL: BASE_URL,
		httpCredentials: { username: ADMIN.user, password: ADMIN.pass },
		extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
	})
	settingsBefore = await readSettings(api)
	await allowPersonalDashboards(api, true)
	reader = await createPrincipal(api, 'e2e-nothing-hidden')
})

test.afterAll(async () => {
	await removePrincipal(api, reader)
	if (settingsBefore) {
		await writeSettings(api, settingsBefore)
	}
	await api?.dispose()
})

test('nothing hidden: New dashboard in the folded column, no "0 more dashboards" (#3442)', async ({
	browser,
}) => {
	expect(reader, 'the reader was not provisioned').not.toBeNull()
	const { context, page } = await loginAs(
		browser,
		(reader as Principal).username,
		(reader as Principal).password,
	)
	try {
		await page.goto('/index.php/apps/launchpad/')
		await expect(page.locator(MORE_MENU)).toBeVisible({ timeout: 30_000 })
		await page.locator(TRIGGER).click()
		await expect(page.locator(LIST)).toBeVisible()
		await expect(page.locator(NEW)).toBeVisible()
		await expect(page.locator(UNFOLD)).toHaveCount(0)
		await expect(page.getByText(/0 more dashboards/)).toHaveCount(0)
	} finally {
		await context.close()
	}
})
