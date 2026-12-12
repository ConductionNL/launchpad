/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * End-to-end coverage for the allow_user_dashboards runtime flag
 * (REQ-ASET-003 extended, REQ-ASET-015).
 *
 * Scenarios covered:
 *   @e2e allow-personal-dashboards-flag::sidebar-add-button-hidden-when-flag-off
 *   @e2e allow-personal-dashboards-flag::sidebar-add-button-visible-when-flag-on
 *   @e2e allow-personal-dashboards-flag::direct-create-post-returns-403
 *   @e2e allow-personal-dashboards-flag::direct-fork-post-returns-403
 *
 * @spec openspec/changes/allow-personal-dashboards-flag/tasks.md#task-3.4
 * @spec openspec/changes/allow-personal-dashboards-flag/tasks.md#task-3.5
 */

import type { request } from '@playwright/test'
import type { APIRequestContext } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from './support/baseUrl.ts'
import { basicAuth } from './support/basicAuth.ts'
import {
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import { MORE_MENU, openDashboardSwitcher } from './support/dashboardSwitcher.ts'
import { openOwnDashboard, setUpOwnDashboard, tearDownOwnDashboard } from './support/ownDashboard.ts'

const ADMIN = {
	user: process.env.NC_ADMIN_USER ?? 'admin',
	pass: process.env.NC_ADMIN_PASS ?? 'admin',
}

const SETTINGS_URL = `${BASE}/index.php/apps/launchpad/api/admin/settings`
const APP_URL = '/index.php/apps/launchpad'

/** Make an authenticated request context using HTTP Basic auth. */
async function adminApi(playwright: {
	request: { newContext: typeof request.newContext }
}): Promise<APIRequestContext> {
	return playwright.request.newContext({
		baseURL: BASE,
		...basicAuth(ADMIN.user, ADMIN.pass),
		extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
	})
}

/** Toggle the allow_user_dashboards admin flag. */
async function setAllowUserDashboards(
	api: APIRequestContext,
	enabled: boolean,
): Promise<void> {
	const res = await api.put(SETTINGS_URL, { data: { allowUserDash: enabled } })
	// Non-200 is not fatal for test setup — the flag may be unchanged if
	// the environment already matches.  We log rather than throw so the
	// test still runs and produces a meaningful failure message.
	if (!res.ok()) {
		console.warn(
			`setAllowUserDashboards(${enabled}): PUT returned ${res.status()}`,
		)
	}
}

/** Wait for the workspace Vue shell to hydrate past initial bootstrap. */
async function waitForShell(
	page: ReturnType<typeof test.extend>['page'],
): Promise<void> {
	await page.goto(APP_URL)
	await page.waitForSelector('.launchpad-floating-controls, .workspace-shell', {
		timeout: 20_000,
	})
}

/** Open the dashboard-switcher sidebar through More, All dashboards. */
async function openSidebar(
	page: ReturnType<typeof test.extend>['page'],
): Promise<void> {
	await expect(page.locator(MORE_MENU)).toBeVisible({ timeout: 10_000 })
	// Idempotent: More with every dashboard listed (the sidebar is gone).
	await openDashboardSwitcher(page)
}

// ─────────────────────────────────────────────────────────────────────────────
// Task 3.4 — Button visibility matches the flag state (REQ-ASET-015 frontend)
// ─────────────────────────────────────────────────────────────────────────────

test.describe('allow-personal-dashboards-flag — sidebar button visibility', () => {
	let api: APIRequestContext
	let seeded: SeededDashboard | null = null

	test.beforeAll(async ({ playwright }) => {
		api = await adminApi({ request: playwright.request })
		/*
		 * SEED A DASHBOARD. Both tests below reach for the More menu, which
		 * only renders once a dashboard is ACTIVE. `tests/e2e/seed.sh` creates only the `e2e-grantee` user, so on
		 * a fresh instance LaunchPad renders its empty state instead and the
		 * toggle is simply absent — measured in CI run 32308042394:
		 *
		 *     Locator: locator('.launchpad-sidebar-toggle').first()
		 *     Error: element(s) not found
		 *
		 * Without this the spec silently depended on a dashboard some earlier
		 * spec happened to leave behind, which is why it passed on a warm rig
		 * and failed on a cold one.
		 */
		seeded = await seedActiveDashboard(api, `E2E AllowFlag ${Date.now()}`)
	})

	test.afterAll(async () => {
		await removeSeededDashboard(api, seeded)
		// Always restore to enabled so the shared fixture stays usable.
		await setAllowUserDashboards(api, true)
		await api.dispose()
	})

	// @e2e allow-personal-dashboards-flag::sidebar-add-button-hidden-when-flag-off
	// @e2e runtime-shell::no-new-dashboard-without-personal-dashboards
	// REQ-ASET-003 "Frontend hides create affordance when disabled" is about a
	// plain user (alice); "Admins can always create dashboards" keeps the entry
	// for a Nextcloud admin (#3481, #3812). So the hidden case is checked as a
	// throwaway non-admin with a personal dashboard of their own, and the admin
	// session of this spec must still see the entry.
	test('Add-Dashboard button is hidden in sidebar when allowUserDashboards is false', async ({
		browser,
		page,
	}) => {
		const own = await setUpOwnDashboard('e2e-allowflag', `E2E AllowFlag own ${Date.now()}`)
		try {
			await setAllowUserDashboards(api, false)

			// A fresh login, so the server pushes the flag in the initial state.
			const { context, page: userPage } = await openOwnDashboard(browser, own, 0)
			try {
				await openSidebar(userPage)
				// New dashboard at the foot of More's full list (REQ-SHELL-015).
				// The button MUST be absent from the DOM (v-if removes it entirely).
				await expect(
					userPage.locator('[data-testid="launchpad-more-menu-item-new-dashboard"]'),
				).toHaveCount(0)
			} finally {
				await context.close()
			}

			// The switch never restricts an administrator.
			await waitForShell(page)
			await openSidebar(page)
			await expect(
				page.locator('[data-testid="launchpad-more-menu-item-new-dashboard"]'),
			).toBeVisible({ timeout: 8_000 })
		} finally {
			await tearDownOwnDashboard(own)
		}
	})

	// @e2e allow-personal-dashboards-flag::sidebar-add-button-visible-when-flag-on
	test('Add-Dashboard button is visible in sidebar when allowUserDashboards is true', async ({
		page,
	}) => {
		await setAllowUserDashboards(api, true)

		// Reload to pick up the new initial state.
		await waitForShell(page)

		await openSidebar(page)
		// New dashboard at the foot of More's full list (REQ-SHELL-015).
		const addBtn = page.locator('[data-testid="launchpad-more-menu-item-new-dashboard"]')

		await expect(addBtn).toBeVisible({ timeout: 8_000 })
	})
})

// NOTE: The defense-in-depth "API-level 403 enforcement" scenarios
// (direct-create-post-returns-403 / direct-fork-post-returns-403) assert
// raw /api responses, not the UI. Per the gate-19 program they have been
// relocated to tests/e2e/api-direct/allow-personal-dashboards-flag.api.spec.ts
// and their contract coverage lives in Newman.
