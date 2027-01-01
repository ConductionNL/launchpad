/*!
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * End-to-end coverage for the `runtime-shell` capability.
 *
 * Covers how the dashboards are reached (More, REQ-SHELL-004) and the
 * empty-state CTA branches. The backdrop (REQ-SHELL-006) is covered in
 * runtime-shell.spec.ts. The in-page edit toolbar was removed — editing
 * actions now live in the per-dashboard cog menu (DashboardRowActions) — so
 * the former toolbar / Save-Layout scenarios no longer apply. These tests
 * run against a live Nextcloud instance with the launchpad app enabled.
 *
 * Gate-19 @e2e traceability:
 *   @e2e runtime-shell::no-route-renders-the-panel
 *   @e2e runtime-shell::the-full-list-marks-the-open-dashboard
 *   @e2e action-authorization::an-ordinary-user-may-use-dashboards-but-not-the-admin-surfaces
 *
 * @spec openspec/changes/runtime-shell/tasks.md#task-9
 * @spec openspec/changes/runtime-shell/tasks.md#task-10
 * @spec openspec/architecture/adr-023-action-authorization.md
 */

import { expect, request as pwRequest, test } from '@playwright/test'
import {
	deprovisionUser,
	loginAs,
	provisionThrowawayUser,
} from './fixtures/secondary-user.ts'
import { BASE_URL as BASE } from './support/baseUrl.ts'
import { basicAuth } from './support/basicAuth.ts'
import { MORE_MENU, openDashboardSwitcher } from './support/dashboardSwitcher.ts'
import { contextFor } from './support/principals.ts'

const ADMIN = {
	user: process.env.NC_ADMIN_USER ?? 'admin',
	pass: process.env.NC_ADMIN_PASS ?? 'admin',
}
const APP_URL = '/index.php/apps/launchpad'
const SETTINGS_URL = `${BASE}/index.php/apps/launchpad/api/admin/settings`

/**
 * Toggle the allow_user_dashboards admin flag (mirrors the helper in
 * allow-personal-dashboards-flag.spec.ts).
 *
 * MUST use its own Basic-Auth + `OCS-APIRequest` context, NOT the built-in
 * cookie-authenticated `request` fixture: a cookie-carrying request without
 * a CSRF `requesttoken` gets rejected outright by Nextcloud's CSRF check on
 * this state-changing route (measured: `PUT` returns 412). That failure was
 * previously swallowed by a `console.warn` instead of failing the test, so
 * both empty-state scenarios below ran against whatever the flag happened
 * to already be, not the value each scenario asked for — throws now so a
 * write failure can never again look like a passing test.
 *
 * @param {boolean} enabled The value to set.
 * @return {Promise<void>}
 */
async function setAllowUserDashboards(enabled: boolean): Promise<void> {
	const api = await pwRequest.newContext({
		baseURL: BASE,
		...basicAuth(ADMIN.user, ADMIN.pass),
		extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
	})
	try {
		const res = await api.put(SETTINGS_URL, { data: { allowUserDash: enabled } })
		if (!res.ok()) {
			throw new Error(
				`setAllowUserDashboards(${enabled}): PUT ${SETTINGS_URL} returned ${res.status()}`,
			)
		}
	} finally {
		await api.dispose()
	}
}

/**
 * Wait for the Vue shell to hydrate past initial bootstrap: the More menu
 * renders once the workspace has mounted.
 */
async function waitForShell(page: ReturnType<typeof test.extend>['page']) {
	await page.goto(APP_URL)
	await expect(page.locator(MORE_MENU)).toBeVisible({ timeout: 30_000 })
}

/**
 * A fresh member without favourites, with a dashboard of their own beside the
 * shipped default one, and that one open.
 *
 * @param prefix The account name's prefix.
 * @return The account and the id of the open dashboard; the caller deprovisions it.
 */
async function memberWithASecondDashboard(
	prefix: string,
): Promise<{ username: string; password: string; openId: number }> {
	const { username, password } = await provisionThrowawayUser(prefix)
	await setAllowUserDashboards(true)
	const api = await contextFor(username, password)
	try {
		const created = await api.post('/index.php/apps/launchpad/api/dashboard', {
			data: { name: `E2E ${prefix} ${Date.now()}` },
		})
		expect(created.status(), await created.text()).toBeLessThan(300)
		const body = await created.json()
		const dash = body.dashboard ?? body.data?.dashboard ?? body
		const active = await api.post(
			'/index.php/apps/launchpad/api/dashboards/default',
			{
				data: { uuid: dash.uuid },
			},
		)
		expect(active.status(), await active.text()).toBeLessThan(300)
		return { username, password, openId: Number(dash.id) }
	} finally {
		await api.dispose()
	}
}

test.describe('REQ-SHELL-014: the dashboards are reached through More', () => {
	test.beforeEach(async ({ page }) => {
		await waitForShell(page)
	})

	// @e2e runtime-shell::no-route-renders-the-panel
	test('the page has no sidebar toggle, and More is its one menu', async ({
		page,
	}) => {
		await expect(page.locator(MORE_MENU)).toHaveCount(1)
		await expect(page.locator(MORE_MENU)).toBeVisible()
		await expect(page.locator('.launchpad-sidebar-toggle')).toHaveCount(0)
		await expect(page.locator('.dashboard-switcher-sidebar')).toHaveCount(0)
	})

	// @e2e runtime-shell::expand-and-collapse
	test('More in the Dashboards column unfolds it in place, and Less folds it, without a sidebar', async ({
		browser,
	}) => {
		// More shows only when the folded column leaves dashboards out (#3442):
		// a member without favourites and two dashboards has one left out.
		const { username, password } =
			await memberWithASecondDashboard('e2e-more-unfold')
		const { context, page } = await loginAs(browser, username, password)
		try {
			await waitForShell(page)
			await openDashboardSwitcher(page)
			await expect(page.locator('.dashboard-switcher-sidebar')).toHaveCount(0)
			const unfold = page.locator(
				'[data-testid="launchpad-more-menu-item-all-dashboards"]',
			)
			await expect(unfold).toHaveAttribute('aria-expanded', 'true')
			await unfold.click()
			await expect(unfold).toHaveAttribute('aria-expanded', 'false')
			await expect(
				page.locator('[data-testid="launchpad-more-menu-panel"]'),
			).toBeVisible()
		} finally {
			await context.close()
			await deprovisionUser(username)
		}
	})

	// @e2e runtime-shell::the-full-list-marks-the-open-dashboard
	test('More marks the open dashboard and the page has no dashboard select', async ({
		browser,
	}) => {
		// A fresh member without favourites: More's expanded list holds every
		// dashboard they can open (REQ-SHELL-015). The second dashboard is the
		// open one, so "the open dashboard is the marked one" is checked by id
		// with more than one entry listed, not as "some row is checked".
		const { username, password, openId } =
			await memberWithASecondDashboard('e2e-more-mark')
		const { context, page } = await loginAs(browser, username, password)
		try {
			await waitForShell(page)
			await expect(page.locator('select[name="activeDashboard"]')).toHaveCount(
				0,
			)
			await openDashboardSwitcher(page)
			const rows = page.locator(
				'[data-testid^="launchpad-more-menu-item-dashboard-"]',
			)
			await expect(rows.first()).toBeVisible()
			expect(
				await rows.count(),
				'more than one dashboard is listed',
			).toBeGreaterThan(1)
			const marked = rows.and(page.locator('[aria-checked="true"]'))
			await expect(marked).toHaveCount(1)
			await expect(marked).toHaveAttribute(
				'data-testid',
				`launchpad-more-menu-item-dashboard-${openId}`,
			)
		} finally {
			await context.close()
			await deprovisionUser(username)
		}
	})
})

test.describe('REQ-SHELL-005: empty state', () => {
	// The empty-state branch (WorkspaceApp.vue `v-else` on `hasActiveDashboard`)
	// is driven ENTIRELY by the server-rendered initial-state key
	// `activeDashboardId`, NOT by any /api fetch — so route-mocking the
	// dashboard list cannot trigger it. Reaching it requires a Nextcloud
	// account that resolves to zero dashboards (no personal, no group, no
	// default). The shared admin fixture always has dashboards, so each
	// scenario provisions its own throwaway account via the OCS
	// provisioning API (`fixtures/secondary-user.ts`) and logs in as it in
	// a fresh browser context, then tears it down afterwards.
	let throwawayUser: string | undefined

	test.afterEach(async () => {
		if (throwawayUser) {
			await deprovisionUser(throwawayUser)
			throwawayUser = undefined
		}
	})

	// Cites no scenario: "Empty state with creation enabled", the scenario this
	// exercises, carries a reasoned exclusion in the spec (unreachable since #361),
	// and the slug it used to cite matches no heading in the spec.
	test('empty state renders with Create CTA when allowUserDashboards is true', async ({
		browser,
	}) => {
		test.fixme(
			true,
			'the empty state this asserts is unreachable since #361 (c9e58089): SeedDefaultDashboard provisions an instance-wide, group-shared dashboard on install and after every upgrade, so no account resolves to zero dashboards. The underlying rule (REQ-ASET-003 — allowUserDashboards gates whether a user may create one) is still worth covering, but it needs an assertion that does not route through the empty state.',
		)
		await setAllowUserDashboards(true)
		const { username, password } = await provisionThrowawayUser()
		throwawayUser = username

		const { context, page } = await loginAs(browser, username, password)
		try {
			await page.goto(APP_URL)
			const empty = page.locator('.workspace-shell__empty')
			await expect(empty).toBeVisible({ timeout: 15_000 })
			await expect(empty.locator('.workspace-shell__empty-title')).toHaveText(
				/no dashboards available/i,
			)
			await expect(empty.locator('.workspace-shell__empty-cta')).toBeVisible()
			await expect(empty.locator('.workspace-shell__empty-cta')).toHaveText(
				/create your first dashboard/i,
			)
		} finally {
			await context.close()
		}
	})

	// Cites no scenario: "Empty state with creation disabled", the scenario this
	// exercises, carries a reasoned exclusion in the spec (unreachable since #361),
	// and the slug it used to cite matches no heading in the spec.
	test('empty state renders without Create CTA when allowUserDashboards is false', async ({
		browser,
	}) => {
		test.fixme(
			true,
			'same as the sibling above: the empty state is unreachable since #361 (c9e58089), so this cannot assert the absence of a CTA inside it. REQ-ASET-003 needs covering without the empty state.',
		)
		await setAllowUserDashboards(false)
		const { username, password } = await provisionThrowawayUser()
		throwawayUser = username

		const { context, page } = await loginAs(browser, username, password)
		try {
			await page.goto(APP_URL)
			const empty = page.locator('.workspace-shell__empty')
			await expect(empty).toBeVisible({ timeout: 15_000 })
			await expect(empty.locator('.workspace-shell__empty-title')).toHaveText(
				/no dashboards available/i,
			)
			await expect(empty.locator('.workspace-shell__empty-hint')).toHaveText(
				/contact your administrator/i,
			)
			await expect(empty.locator('.workspace-shell__empty-cta')).toHaveCount(0)
		} finally {
			await context.close()
			// Restore the default so later specs in the run see the flag on.
			await setAllowUserDashboards(true)
		}
	})
})

/*
 * ADR-023 — a fresh install must be usable by ordinary, non-admin users.
 *
 * These are the only scenarios in the whole suite that make an authenticated
 * request as a genuinely non-admin, non-elevated account (every other spec
 * runs as admin via the shared global-setup.ts storageState), which is why
 * the all-admin action matrix survived this long unnoticed.
 *
 * Before the non-admin baseline shipped, the seeded matrix mapped EVERY
 * declared action to ["admin"], so a brand-new account got
 * `OCSForbiddenException: Action 'dashboard.list' requires admin rights`
 * on the very first AJAX call the app makes — while the empty state
 * cheerfully offered it a "Create your first dashboard" button that could
 * only ever 403.
 */
test.describe('ADR-023: fresh install is usable by non-admins', () => {
	let throwawayUser: string | undefined

	test.afterEach(async () => {
		if (throwawayUser) {
			await deprovisionUser(throwawayUser)
			throwawayUser = undefined
		}
	})

	/**
	 * Build an API context authenticated as an ordinary (non-admin) user.
	 *
	 * `storageState: undefined` is passed EXPLICITLY and is load-bearing —
	 * the same trap `loginAs()` documents for `browser.newContext()`. Without
	 * it this context inherits playwright.config's top-level
	 * `use.storageState`, which is the shared ADMIN session cookie from
	 * global-setup. Nextcloud then authenticates the request by cookie as
	 * admin and never looks at `httpCredentials` at all.
	 *
	 * Measured, not assumed: with the cookie inherited, the instance-analytics
	 * endpoint returned 200 (admin). A genuine non-admin gets 403, and an
	 * unauthenticated request gets 401. So every "must not be forbidden"
	 * assertion below was passing as ADMIN — proving nothing about ordinary
	 * users, which is precisely what this spec exists to prove.
	 *
	 * `send: 'always'` because Nextcloud answers with a bare 401 carrying no
	 * `WWW-Authenticate` header, so Playwright's default challenge-response
	 * mode has nothing to respond to and would never send the credentials.
	 *
	 * @param {string} username The account.
	 * @param {string} password Its password.
	 * @return {Promise<import('@playwright/test').APIRequestContext>} the context.
	 */
	async function userApi(username: string, password: string) {
		return pwRequest.newContext({
			baseURL: BASE,
			storageState: undefined,
			httpCredentials: { username, password, send: 'always' },
			extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
		})
	}

	// @e2e action-authorization::an-ordinary-user-may-use-dashboards-but-not-the-admin-surfaces
	test('an ordinary user may list and read dashboards, but not touch admin surfaces', async () => {
		test.setTimeout(90_000)

		const { username, password } = await provisionThrowawayUser('e2e-nonadmin')
		throwawayUser = username

		const api = await userApi(username, password)
		try {
			// The ordinary end-user surface must be USABLE. Asserted as
			// `toBe(200)`, deliberately not `not.toBe(403)` — the weaker
			// form also passes on 401 (never authenticated) and 404 (wrong
			// URL), so it cannot tell "an ordinary user may do this" from
			// "the request never reached the endpoint". Both of those false
			// greens actually occurred while writing this spec.
			for (const path of [
				'/index.php/apps/launchpad/api/dashboards',
				'/index.php/apps/launchpad/api/dashboards/visible',
				'/index.php/apps/launchpad/api/widgets',
			]) {
				const res = await api.get(path)
				expect(
					res.status(),
					`${path} must be usable by an ordinary user`,
				).toBe(200)
			}

			// The other half of the decision: administrative surfaces stay
			// admin-only. If this ever returns 200 the baseline has been
			// over-broadened into a privilege escalation.
			// NOTE: this MUST be the real route (`appinfo/routes.php`:
			// `analytics#instanceSummary` -> `/api/admin/analytics/summary`).
			// An earlier draft of this test used a made-up path and got 404,
			// which would have sailed through a `not.toBe(403)` style check —
			// a 404 proves nothing about authorization.
			const analytics = await api.get(
				'/index.php/apps/launchpad/api/admin/analytics/summary',
			)
			expect(
				analytics.status(),
				'instance-wide analytics must stay admin-only',
			).toBe(403)
		} finally {
			await api.dispose()
		}
	})

	// @e2e action-authorization::an-ordinary-user-may-use-dashboards-but-not-the-admin-surfaces
	test('an ordinary user may create a dashboard (REQ-ASET-003)', async () => {
		test.setTimeout(90_000)

		// This used to drive the empty-state Create CTA. That CTA is
		// unreachable since #361 (c9e58089): SeedDefaultDashboard provisions an
		// instance-wide, group-shared dashboard on install and after every
		// upgrade, so no account resolves to zero dashboards. The two sibling
		// tests above were fixme'd for exactly that reason in #362; this third
		// one was missed and kept failing on `.workspace-shell__empty-cta`.
		//
		// The CTA was never the claim. The claim is REQ-ASET-003 — an ordinary
		// user may create a dashboard when allowUserDashboards is on — and it
		// is what regressed before: `dashboard.create` 403'd and the user was
		// stranded. Asserting it against the endpoint keeps that coverage and
		// stops routing it through a UI state that no longer occurs.
		await setAllowUserDashboards(true)
		const { username, password } =
			await provisionThrowawayUser('e2e-nonadmin-create')
		throwawayUser = username

		// Basic-Auth + OCS-APIRequest, like every other write in this file: a
		// cookie-authenticated POST with no `requesttoken` is rejected by
		// Nextcloud's CSRF check before it reaches the controller, which would
		// fail this test for a reason that has nothing to do with authorization.
		const api = await userApi(username, password)
		try {
			const res = await api.post('/index.php/apps/launchpad/api/dashboard', {
				data: { name: `e2e create ${Date.now()}` },
			})
			// `toContain([200, 201])`, deliberately not `not.toBe(403)`: the
			// weaker form also passes on 401 (never authenticated) and 404
			// (wrong URL), neither of which proves an ordinary user may create.
			// The route is dashboardApi#create, POST /api/dashboard, verified
			// against appinfo/routes.php — a made-up path would 404 and sail
			// through a weaker assertion.
			expect(
				[200, 201],
				'an ordinary user must be able to create a dashboard when allowUserDashboards is on',
			).toContain(res.status())
		} finally {
			await api.dispose()
		}
	})
})
