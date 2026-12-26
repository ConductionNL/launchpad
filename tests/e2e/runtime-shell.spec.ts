/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright end-to-end tests for the workspace shell
 * (openspec/specs/runtime-shell), written for e2e-coverage-programme.
 *
 * Every test seeds what it reads: its own dashboard, its own group and its own
 * throwaway accounts, stamped per run and removed in afterAll. The edit-gate
 * and first-visit scenarios need an account that is NOT the suite's admin, or
 * an administrator who has never opened LaunchPad, so they provision one over
 * basic auth (support/principals.ts) and log it in in a fresh browser context
 * (fixtures/secondary-user.ts).
 *
 * Where the surfaces live (read from the source, not guessed):
 *  - the "action menu" of a dashboard is This dashboard in the "More" menu
 *    (DashboardMoreMenu.vue); the per-row cog of the old dashboards sidebar
 *    is gone (more-menu-favourites);
 *  - the widget context menu is WidgetContextMenu.vue
 *    (`data-testid="widget-context-menu"`), opened from
 *    `useGridManager.onWidgetRightClick`, which calls `preventDefault()` only
 *    when it opens;
 *  - the support note is nextcloud-vue's CnSupportDialog
 *    (`data-testid-modal="cn-support-dialog"`, title "Support {appName}"),
 *    mounted by CnAppRoot unless App.vue passes `:supportDialog="false"`;
 *  - both tours are nextcloud-vue's CnWalkthrough (`.cn-walkthrough`), from
 *    src/manifest.json `walkthrough`; the admin page mounts its own in
 *    src/components/admin/AdminSettings.vue.
 *
 * Gate-19 @e2e traceability:
 *   @e2e runtime-shell::mount-point-present
 *   @e2e runtime-shell::non-edit-user-has-no-edit-affordances-visible
 *   @e2e runtime-shell::canedit-user-sees-full-edit-menu
 *   @e2e runtime-shell::a-members-first-visit-shows-no-support-note
 *   @e2e runtime-shell::an-administrators-first-visit-keeps-the-note
 *   @e2e runtime-shell::a-first-visit-starts-the-tour
 *   @e2e runtime-shell::the-tour-points-at-more
 *   @e2e runtime-shell::the-tour-walks-switch-star-create-and-edit
 *   @e2e runtime-shell::choosing-edit-ends-the-tour
 *   @e2e runtime-shell::a-finished-tour-stays-closed
 *   @e2e runtime-shell::an-administrators-first-visit-to-the-admin-page
 *   @e2e runtime-shell::the-tour-visits-the-six-tabs-in-order
 *   @e2e runtime-shell::a-finished-admin-tour-stays-closed
 *   @e2e initial-state-contract::the-walkthrough-state-comes-with-the-page
 *
 * The admin tour's six stops ("Step 1 of 6": General, Templates, Roles and
 * rights, Sharing, Kiosk, Demo data) are written from the scenarios of the
 * change setup-five-steps-and-admin-tour and run in the nightly against a
 * live instance. The stops carry the English tab names of src/manifest.json
 * (`launchpad:admin-getting-started`): "Roles and rights" is the tab
 * "Roles and permissions".
 *
 * @spec openspec/specs/runtime-shell/spec.md
 */

import type { APIRequestContext, Browser, Locator, Page } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'
import type { Principal } from './support/principals.ts'

import { expect, test } from '@playwright/test'
import { loginAs } from './fixtures/secondary-user.ts'
import { adminTab } from './support/adminTab.ts'
import {
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import {
	enterEditMode,
	MORE_MENU,
	openSettingsGroup,
} from './support/dashboardSwitcher.ts'
import {
	ADMIN_TOUR_KEY,
	quietFirstVisit,
	readPreference,
	SUPPORT_NOTE_KEY,
	WORKSPACE_TOUR_KEY,
	writePreference,
} from './support/firstVisit.ts'
import {
	addToGroup,
	adminContext,
	API,
	assertActingAs,
	createGroup,
	createPrincipal,
	removeGroup,
	removePrincipal,
} from './support/principals.ts'

const APP_URL = '/index.php/apps/launchpad'
const ADMIN_PAGE_URL = '/index.php/settings/admin/launchpad'
const RUN = Date.now()

const CONTEXT_MENU = '[data-testid="widget-context-menu"]'
const TOUR = '.cn-walkthrough'
const TOUR_CARD = '.cn-walkthrough__card'

/** The title of the tour's first step, which rings the More button. */
const FIRST_STEP_TITLE = 'Your dashboards are under More'

/** The steps after More opens: title and the control each one rings (src/manifest.json). */
const MORE_STEPS: Array<[string, string]> = [
	['Switch dashboards', '[data-testid="launchpad-more-menu-dashboard-list"]'],
	['Star your favourites', '[data-walkthrough-id="launchpad-more-menu-star"]'],
	['Create a dashboard', '[data-testid="launchpad-more-menu-item-new-dashboard"]'],
	['Edit a dashboard', '[data-testid="launchpad-more-menu-item-edit"]'],
]

/** The Workspace tour's saved place, beside its completion key. */
const WORKSPACE_TOUR_PROGRESS_KEY = `${WORKSPACE_TOUR_KEY}-progress`

/** The admin tour's six stops, in order (src/manifest.json, board LpAdminGeneral). */
const ADMIN_TOUR_STOPS = [
	'General',
	'Templates',
	'Roles and permissions',
	'Sharing',
	'Kiosk',
	'Demo data',
]

/** The support note, by its accessible name or by the library's test id. */
function supportNote(page: Page): Locator {
	return page
		.getByRole('dialog', { name: /support launchpad/i })
		.or(page.locator('[data-testid-modal="cn-support-dialog"]'))
}

/**
 * Add one text widget to a dashboard, as the admin.
 *
 * @param api an admin context.
 * @param dashboardId the dashboard.
 * @return the placement id.
 */
async function addTextWidget(
	api: APIRequestContext,
	dashboardId: number,
): Promise<number> {
	const res = await api.post(`${API}/dashboard/${dashboardId}/widgets`, {
		data: {
			widgetId: 'text',
			gridX: 0,
			gridY: 0,
			gridWidth: 4,
			gridHeight: 2,
			content: { text: `seeded ${RUN}`, contentMode: 'markdown' },
		},
	})
	expect(res.status(), await res.text()).toBeLessThan(300)
	const body = await res.json()
	const id = Number(body.id ?? body.data?.id ?? body.placement?.id)
	expect(id, `no placement id in ${JSON.stringify(body)}`).toBeTruthy()
	return id
}

/**
 * Open LaunchPad and wait until the dashboard view has rendered its controls.
 *
 * @param page the page.
 * @return nothing.
 */
async function openLaunchPad(page: Page): Promise<void> {
	await page.goto(APP_URL)
	await expect(page.locator(MORE_MENU)).toBeVisible({ timeout: 30_000 })
}

/**
 * Record, for every right-click from now on, whether the page suppressed the
 * browser's own menu. A bubble-phase listener on `window` runs after every
 * handler on the widget, so it sees the final `defaultPrevented`.
 *
 * @param page the page.
 * @return nothing.
 */
async function recordContextMenus(page: Page): Promise<void> {
	await page.evaluate(() => {
		const w = window as unknown as { lpContextMenus: boolean[] }
		w.lpContextMenus = []
		window.addEventListener('contextmenu', (event) => {
			w.lpContextMenus.push(event.defaultPrevented)
		})
	})
}

/**
 * The `defaultPrevented` of every right-click recorded so far.
 *
 * @param page the page.
 * @return one boolean per right-click.
 */
async function recordedContextMenus(page: Page): Promise<boolean[]> {
	return page.evaluate(
		() => (window as unknown as { lpContextMenus: boolean[] }).lpContextMenus,
	)
}

/**
 * Log an account in, in its own browser context.
 *
 * @param browser the browser.
 * @param who the account.
 * @return the context and page.
 */
async function sessionOf(browser: Browser, who: Principal) {
	return loginAs(browser, who.username, who.password, { tour: true })
}

/**
 * Provision a throwaway administrator: an ordinary account in Nextcloud's
 * `admin` group, which is what makes `isAdmin` true for LaunchPad.
 *
 * @param admin an admin context.
 * @param prefix the account name prefix.
 * @return the principal.
 */
async function createAdministrator(
	admin: APIRequestContext,
	prefix: string,
): Promise<Principal> {
	const who = await createPrincipal(admin, prefix)
	await addToGroup(admin, who.username, 'admin')
	return who
}

/**
 * Open a page and wait until a first-visit preference (a tour's completion
 * key, or the support note's flag) has been read from the server, which is
 * the moment the library decides whether to open it, plus a beat for that
 * decision to render.
 *
 * @param page the page.
 * @param url where to go.
 * @param key the preference key.
 * @return nothing.
 */
async function gotoAndSettle(page: Page, url: string, key: string): Promise<void> {
	const read = page.waitForResponse(
		(res) =>
			res.request().method() === 'GET'
			&& res.url().includes(`/api/preferences/${key}`),
		{ timeout: 30_000 },
	)
	await page.goto(url)
	expect((await read).status()).toBe(200)
	// The overlay mounts on the next render after the read resolves.
	await page.waitForTimeout(1_500)
}

/**
 * Open the Workspace and let the tour decide. The Workspace carries the
 * tour's completion in its initial state (`walkthrough_preferences`,
 * REQ-INIT-010), so the shell reads no preference from the server: wait for
 * the shell, check the key came with the page and no read went out, then
 * give the decision a beat to render.
 *
 * @param page the page.
 * @param key the tour's completion key.
 * @return nothing.
 */
async function gotoWorkspaceAndSettle(page: Page, key: string): Promise<void> {
	const reads: string[] = []
	page.on('request', (req) => {
		if (
			req.method() === 'GET'
			&& req.url().includes(`/api/preferences/${key}`)
		) {
			reads.push(req.url())
		}
	})
	await page.goto(APP_URL)
	await expect(page.locator(MORE_MENU)).toBeVisible({ timeout: 30_000 })
	await expect(
		page.locator('#initial-state-launchpad-walkthrough_preferences'),
	).toHaveCount(1)
	await page.waitForTimeout(1_500)
	expect(
		reads,
		'the Workspace read the tour preference instead of taking it from the page',
	).toEqual([])
}

/**
 * Open the admin page and let the tour decide. The admin page carries the
 * tour's preferences in its initial state (`adminApiReads`, REQ-ADM-040), so
 * it reads none from the server: wait for the tabs, check the key came with
 * the page and no read went out, then give the decision a beat to render.
 *
 * @param page the page.
 * @param key the tour's preference key.
 * @return nothing.
 */
async function gotoAdminAndSettle(page: Page, key: string): Promise<void> {
	const reads: string[] = []
	page.on('request', (req) => {
		if (
			req.method() === 'GET'
			&& req.url().includes(`/api/preferences/${key}`)
		) {
			reads.push(req.url())
		}
	})
	await page.goto(ADMIN_PAGE_URL)
	await expect(page.getByTestId('cn-admin-settings-tabs')).toBeVisible({
		timeout: 30_000,
	})
	const carried = await page
		.locator('#initial-state-launchpad-adminApiReads')
		.getAttribute('value')
	const paths = (JSON.parse(atob(carried ?? '')) as Array<{ path: string }>).map(
		(read) => read.path,
	)
	expect(paths, 'the admin page did not carry the tour preference').toContain(
		`/api/preferences/${key}`,
	)
	await page.waitForTimeout(1_500)
	expect(
		reads,
		'the admin page read the tour preference instead of taking it from the page',
	).toEqual([])
}

// ─────────────────────────────────────────────────────────────────────────────
// REQ-SHELL-001 Single mount point
// ─────────────────────────────────────────────────────────────────────────────

test.describe('REQ-SHELL-001: a single mount point', () => {
	// @e2e runtime-shell::mount-point-present
	test('the served HTML holds one mount point inside #app-workspace, and no navigation panel renders', async ({
		page,
	}) => {
		// The HTML as served, before Vue touches it: the scenario is about
		// "the rendered HTML", so read the response body, not the live DOM.
		const res = await page.request.get(APP_URL)
		expect(res.status()).toBe(200)
		const html = await res.text()
		expect(
			html.match(/<div id="app-workspace" class="launchpad-workspace">/g)
				?? [],
		).toHaveLength(1)
		// templates/index.php: the mount element is empty and sits in the
		// wrapper; first-paint-skeleton D4 prints the server's shell beside it
		// (`#launchpad-first-paint`, a sibling, never inside the mount point),
		// so the wrapper holds the shell and then the mount point.
		expect(html).toMatch(/<div id="workspace-vue"><\/div>\s*<\/div>/)
		expect(html).toMatch(
			/<div id="app-workspace" class="launchpad-workspace">\s*<div id="(?:launchpad-first-paint|workspace-vue)"/,
		)
		expect(
			html.match(/id="launchpad-first-paint"/g)?.length ?? 0,
		).toBeLessThanOrEqual(1)
		expect(html.match(/id="workspace-vue"/g) ?? []).toHaveLength(1)

		// And in the live page: Vue mounted into that one element, which is
		// still a direct child of the wrapper, and there is no panel.
		await page.goto(APP_URL)
		await expect(page.locator(MORE_MENU)).toBeVisible({ timeout: 30_000 })
		await expect(page.locator('#app-workspace')).toHaveCount(1)
		await expect(page.locator('#app-workspace > #workspace-vue')).toHaveCount(1)
		await expect(page.locator('#workspace-vue')).toHaveCount(1)
		await expect(page.locator(`#workspace-vue ${MORE_MENU}`)).toHaveCount(1)
		await expect(page.locator('[data-testid="cn-nav"]')).toHaveCount(0)
		await expect(page.locator('#app-navigation-vue')).toHaveCount(0)
	})
})

// ─────────────────────────────────────────────────────────────────────────────
// REQ-SHELL-002 Edit affordances gated by canEdit
// ─────────────────────────────────────────────────────────────────────────────

test.describe('REQ-SHELL-002: edit affordances gated by canEdit', () => {
	let admin: APIRequestContext
	let member: Principal | null = null
	let group: string | null = null
	let groupDashboard: { id: number; uuid: string } | null = null
	let groupPlacement = 0
	let adminDashboard: SeededDashboard | null = null
	let adminPlacement = 0
	const GROUP_DASH = `E2E Shell group ${RUN}`
	const ADMIN_DASH = `E2E Shell admin ${RUN}`

	test.beforeAll(async () => {
		admin = await adminContext()

		// A member of a fresh group, viewing that group's shared dashboard.
		// `createGroupShared` stores `view_only` (DashboardService), so the
		// member's dashboardSource is `group` and nothing grants them edit.
		group = await createGroup(admin, `e2e-shell-${RUN}`)
		member = await createPrincipal(admin, 'e2e-shell-member')
		await assertActingAs(member.api, member.username)
		await addToGroup(admin, member.username, group)
		const created = await admin.post(`${API}/dashboards/group/${group}`, {
			data: { name: GROUP_DASH },
		})
		expect(created.status(), await created.text()).toBe(201)
		const dash = (await created.json()).dashboard
		groupDashboard = { id: Number(dash.id), uuid: String(dash.uuid) }
		groupPlacement = await addTextWidget(admin, groupDashboard.id)
		// A new dashboard starts as a draft, which only its author sees
		// (REQ-DASH-031): publish it so the member can open it.
		const published = await admin.post(
			`${API}/dashboards/${groupDashboard.uuid}/publish`,
		)
		expect(published.status(), await published.text()).toBe(200)
		await quietFirstVisit(member.api)
		const active = await member.api.post(`${API}/dashboards/default`, {
			data: { uuid: groupDashboard.uuid },
		})
		expect(active.status(), await active.text()).toBeLessThan(300)

		// The admin's own dashboard, active for the admin session.
		adminDashboard = await seedActiveDashboard(admin, ADMIN_DASH)
		adminPlacement = await addTextWidget(admin, adminDashboard.id)
	})

	test.afterAll(async () => {
		if (groupDashboard && group) {
			await admin.delete(
				`${API}/dashboards/group/${group}/${groupDashboard.uuid}`,
			)
		}
		await removeSeededDashboard(admin, adminDashboard)
		await removePrincipal(admin, member)
		await removeGroup(admin, group)
		await admin.dispose()
	})

	// @e2e runtime-shell::non-edit-user-has-no-edit-affordances-visible
	test('a member viewing a group dashboard gets no edit entries and the native context menu', async ({
		browser,
	}) => {
		const { context, page } = await sessionOf(browser, member!)
		try {
			await openLaunchPad(page)
			// CONTROL: the member really is on the seeded group dashboard.
			const placement = page.locator(`[data-placement-id="${groupPlacement}"]`)
			await expect(placement).toBeVisible({ timeout: 15_000 })

			// The More menu: its "This dashboard" group renders with the
			// read-only notice and Copy link (REQ-SHELL-021); Edit, Add widget,
			// Settings and Set as default do not.
			await page
				.locator(`${MORE_MENU} [data-testid="launchpad-more-menu-trigger"]`)
				.click()
			const panel = page.locator('[data-testid="launchpad-more-menu-panel"]')
			await expect(
				panel.locator(
					'[data-testid="launchpad-more-menu-read-only-notice"]',
				),
			).toBeVisible()
			await expect(
				panel.locator('[data-testid="launchpad-more-menu-item-copy-link"]'),
			).toBeVisible()
			for (const id of ['edit', 'add-widget', 'config', 'set-default']) {
				await expect(
					panel.locator(`[data-testid="launchpad-more-menu-item-${id}"]`),
				).toHaveCount(0)
			}
			await expect(panel).not.toContainText(
				/Add widget|Save dashboard|Dashboard configuration/,
			)
			await page.keyboard.press('Escape')

			// Right-click falls through to the browser: nothing suppresses the
			// native menu and LaunchPad's own popover does not open.
			await recordContextMenus(page)
			await placement.click({ button: 'right' })
			expect(await recordedContextMenus(page)).toEqual([false])
			await expect(page.locator(CONTEXT_MENU)).toHaveCount(0)
		} finally {
			await context.close()
		}
	})

	// @e2e runtime-shell::canedit-user-sees-full-edit-menu
	test('an admin sees every edit entry and the widget context menu', async ({
		page,
	}) => {
		// expect.soft throughout: each clause is its own finding, and one
		// missing entry must not hide whether the others are there.
		await openLaunchPad(page)
		const placement = page.locator(`[data-placement-id="${adminPlacement}"]`)
		await expect(placement).toBeVisible({ timeout: 15_000 })

		// The action menu the scenario names is More (REQ-SHELL-013): Edit and
		// Add widget under This dashboard, Documentation under Settings.
		await page
			.locator(`${MORE_MENU} [data-testid="launchpad-more-menu-trigger"]`)
			.click()
		const panel = page.locator('[data-testid="launchpad-more-menu-panel"]')
		await expect(panel).toBeVisible()
		for (const id of ['edit', 'add-widget']) {
			await expect
				.soft(
					panel.locator(`[data-testid="launchpad-more-menu-item-${id}"]`),
					`More entry ${id}`,
				)
				.toBeVisible()
		}
		await openSettingsGroup(page)
		await expect
			.soft(
				panel.locator(
					'[data-testid="launchpad-more-menu-item-Documentation"]',
				),
				'Documentation under Settings',
			)
			.toBeVisible()
		await page.keyboard.press('Escape')
		await expect(panel).toBeHidden()

		// The widget context menu belongs to edit mode (REQ-WDG-015).
		await enterEditMode(page)
		await recordContextMenus(page)
		await placement.click({ button: 'right' })
		expect
			.soft(
				await recordedContextMenus(page),
				'the right-click must be taken over by LaunchPad (preventDefault)',
			)
			.toEqual([true])
		await expect.soft(page.locator(CONTEXT_MENU)).toBeVisible()
	})
})

// ─────────────────────────────────────────────────────────────────────────────
// REQ-SHELL-008 The first-open support note is for administrators
// ─────────────────────────────────────────────────────────────────────────────

test.describe('REQ-SHELL-008: the support note is for administrators', () => {
	let admin: APIRequestContext
	const people: Principal[] = []

	test.beforeAll(async () => {
		admin = await adminContext()
	})

	test.afterAll(async () => {
		for (const who of people) {
			await removePrincipal(admin, who)
		}
		await admin.dispose()
	})

	// @e2e runtime-shell::a-members-first-visit-shows-no-support-note
	test("a member's first visit opens no support note", async ({ browser }) => {
		const pieter = await createPrincipal(admin, 'e2e-shell-pieter')
		people.push(pieter)
		await assertActingAs(pieter.api, pieter.username)
		// Never opened LaunchPad: nothing recorded for the note.
		expect(await readPreference(pieter.api, SUPPORT_NOTE_KEY)).toBeNull()

		const { context, page } = await sessionOf(browser, pieter)
		try {
			await page.goto(APP_URL)
			// CONTROL, and the readiness check: the first-visit tour opens.
			// CnAppRoot withholds it while the note is open, so by the time
			// it shows, the note has had its chance.
			await expect(
				page.locator(`${TOUR_CARD} .cn-walkthrough__title`),
			).toHaveText(FIRST_STEP_TITLE, { timeout: 30_000 })
			// The overlay layer renders the note on its own schedule; give a
			// late note the time to arrive before asserting it never did.
			await page.waitForTimeout(1_500)
			await expect(supportNote(page)).toHaveCount(0)
			// The note records itself as seen the moment it shows, so a note
			// that flashed and closed would have left this behind.
			expect(await readPreference(pieter.api, SUPPORT_NOTE_KEY)).toBeNull()
		} finally {
			await context.close()
		}
	})

	// @e2e runtime-shell::an-administrators-first-visit-keeps-the-note
	test("an administrator's first visit opens the note, once", async ({
		browser,
	}) => {
		const ruben = await createAdministrator(admin, 'e2e-shell-ruben')
		people.push(ruben)
		expect(await readPreference(ruben.api, SUPPORT_NOTE_KEY)).toBeNull()

		const { context, page } = await sessionOf(browser, ruben)
		try {
			await page.goto(APP_URL)
			const note = supportNote(page)
			await expect(note.first()).toBeVisible({ timeout: 30_000 })
			await expect(
				page.locator('[data-testid-modal="cn-support-dialog"]').first(),
			).toContainText(/Support Launchpad/i)
			await page.keyboard.press('Escape')
			await expect(note).toHaveCount(0)
			await expect
				.poll(() => readPreference(ruben.api, SUPPORT_NOTE_KEY))
				.toBe('1')
		} finally {
			await context.close()
		}

		// Once: a new browser (no local mirror) on the same account does not
		// get it again. The library reads the server flag before deciding,
		// so wait for that read rather than for the page alone.
		const again = await sessionOf(browser, ruben)
		try {
			await gotoAndSettle(again.page, APP_URL, SUPPORT_NOTE_KEY)
			await expect(again.page.locator(MORE_MENU)).toBeVisible()
			await expect(supportNote(again.page)).toHaveCount(0)
		} finally {
			await again.context.close()
		}
	})
})

// ─────────────────────────────────────────────────────────────────────────────
// REQ-SHELL-010 First-visit tour
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Walk the Workspace tour to its end the way a person does: Next on the
 * dashboards step, Finish on the Flows step.
 *
 * @param page the page, with the first step open.
 * @return nothing.
 */
async function finishWorkspaceTour(page: Page): Promise<void> {
	await page
		.locator(`${MORE_MENU} [data-testid="launchpad-more-menu-trigger"]`)
		.click()
	const next = page
		.locator(TOUR_CARD)
		.getByRole('button', { name: /next|finish/i })
	for (
		let step = 0;
		step < MORE_STEPS.length && (await page.locator(TOUR).count()) > 0;
		step++
	) {
		await next.click()
	}
	await expect(page.locator(TOUR)).toHaveCount(0)
}

/**
 * Check that the tour's ring is drawn around a control: the ring's box holds
 * the control's centre.
 *
 * @param page the page.
 * @param selector the control.
 * @return nothing.
 */
async function expectRingAround(page: Page, selector: string): Promise<void> {
	const control = page.locator(selector).first()
	await expect(control).toBeVisible()
	await expect
		.poll(
			async () => {
				const ring = await page
					.locator('.cn-walkthrough__ring')
					.boundingBox()
				const box = await control.boundingBox()
				if (!ring || !box) {
					return false
				}
				const x = box.x + box.width / 2
				const y = box.y + box.height / 2
				return (
					x >= ring.x
					&& x <= ring.x + ring.width
					&& y >= ring.y
					&& y <= ring.y + ring.height
				)
			},
			{ timeout: 10_000 },
		)
		.toBe(true)
}

test.describe('REQ-SHELL-010: the Workspace first-visit tour', () => {
	let admin: APIRequestContext
	const people: Principal[] = []

	test.beforeAll(async () => {
		admin = await adminContext()
	})

	test.afterAll(async () => {
		for (const who of people) {
			await removePrincipal(admin, who)
		}
		await admin.dispose()
	})

	/**
	 * A member who has never opened LaunchPad.
	 *
	 * @return the principal.
	 */
	async function freshMember(): Promise<Principal> {
		const who = await createPrincipal(admin, 'e2e-shell-tour')
		people.push(who)
		await assertActingAs(who.api, who.username)
		expect(await readPreference(who.api, WORKSPACE_TOUR_KEY)).toBeNull()
		return who
	}

	// @e2e runtime-shell::a-first-visit-starts-the-tour
	// @e2e runtime-shell::the-tour-points-at-more
	test('a first visit opens the tour on the More menu, which holds the dashboards', async ({
		browser,
	}) => {
		const pieter = await freshMember()
		const { context, page } = await sessionOf(browser, pieter)
		try {
			await page.goto(APP_URL)
			const card = page.locator(TOUR_CARD)
			await expect(card.locator('.cn-walkthrough__title')).toHaveText(
				FIRST_STEP_TITLE,
				{ timeout: 30_000 },
			)
			await expect(card).toContainText('dashboards are under More')
			// On the Workspace page, whose view is WorkspaceApp. The address
			// may carry the active dashboard's slug (dashboard deep links
			// replace `/` with it), so the view is what identifies the page.
			expect(new URL(page.url()).pathname).toMatch(/\/apps\/launchpad(\/|$)/)
			await expect(page.locator('.workspace-shell')).toBeAttached()

			// Anchored to More, not centred: the card sits below the button
			// and overlaps it horizontally.
			await expect(card).not.toHaveClass(/cn-walkthrough__card--centered/)
			const more = page
				.locator(
					'[data-walkthrough-id="launchpad-more-menu"], [data-testid="launchpad-more-menu"]',
				)
				.first()
			await expect(more).toBeVisible()
			const cardBox = (await card.boundingBox())!
			const moreBox = (await more.boundingBox())!
			expect(cardBox.y).toBeGreaterThanOrEqual(moreBox.y + moreBox.height - 4)
			expect(cardBox.x).toBeLessThan(moreBox.x + moreBox.width)
			expect(cardBox.x + cardBox.width).toBeGreaterThan(moreBox.x)
		} finally {
			await context.close()
		}
	})

	// @e2e runtime-shell::the-tour-walks-switch-star-create-and-edit
	// @e2e runtime-shell::choosing-edit-ends-the-tour
	test('the tour walks open More, switch, star, create and edit on the real controls', async ({
		browser,
	}) => {
		// The administrator may create dashboards and edit their own, so every
		// step shows. Only the admin's own tour preferences are reset, and
		// put back afterwards.
		const saved = {
			done: await readPreference(admin, WORKSPACE_TOUR_KEY),
			progress: await readPreference(admin, WORKSPACE_TOUR_PROGRESS_KEY),
		}
		const adminUser = process.env.NC_ADMIN_USER ?? 'admin'
		await writePreference(admin, WORKSPACE_TOUR_KEY, '')
		await writePreference(admin, WORKSPACE_TOUR_PROGRESS_KEY, '')
		const { context, page } = await loginAs(
			browser,
			adminUser,
			process.env.NC_ADMIN_PASS ?? 'admin',
			{ tour: true },
		)
		try {
			await page.goto(APP_URL)
			const card = page.locator(TOUR_CARD)
			const title = card.locator('.cn-walkthrough__title')
			await expect(title).toHaveText(FIRST_STEP_TITLE, { timeout: 30_000 })
			await expectRingAround(
				page,
				`${MORE_MENU} [data-testid="launchpad-more-menu-trigger"]`,
			)
			// Step 1 waits for More to open: no Next yet.
			await expect(card.getByRole('button', { name: /next/i })).toHaveCount(0)
			await page
				.locator(`${MORE_MENU} [data-testid="launchpad-more-menu-trigger"]`)
				.click()

			const panel = page.getByTestId('launchpad-more-menu-panel')
			await expect(panel).toBeVisible()
			// The star, create and edit steps show only when the person has that
			// control here; the list and every control present must be walked.
			const steps: Array<[string, string]> = []
			for (const [stepTitle, control] of MORE_STEPS) {
				if (
					stepTitle === 'Switch dashboards'
					|| (await page.locator(control).count()) > 0
				) {
					steps.push([stepTitle, control])
				}
			}
			for (const [index, [stepTitle, control]] of steps.entries()) {
				await expect(title).toHaveText(stepTitle)
				// The tour's Next did not close More.
				await expect(panel).toBeVisible()
				await expectRingAround(page, control)
				if (index < steps.length - 1) {
					await card.getByRole('button', { name: /next/i }).click()
				}
			}

			if (steps[steps.length - 1][0] === 'Edit a dashboard') {
				await page.getByTestId('launchpad-more-menu-item-edit').click()
				await expect(page.locator('.launchpad-edit-mode')).toBeVisible({
					timeout: 10_000,
				})
				await expect(page.locator(TOUR)).toHaveCount(0)
				// Leave edit mode without saving anything.
				await page.getByTestId('cn-page-edit-bar-cancel').click()
				await expect(page.locator('.launchpad-edit-mode')).toHaveCount(0)
			} else {
				// Edit is not here (a dashboard this person may not change): its
				// step is skipped, so leaving the last control present ends the tour.
				await card.getByRole('button', { name: /next|finish/i }).click()
				await expect(page.locator(TOUR)).toHaveCount(0)
				await expect
					.poll(() => readPreference(admin, WORKSPACE_TOUR_KEY))
					.toBeTruthy()
			}
		} finally {
			await context.close()
			await writePreference(admin, WORKSPACE_TOUR_KEY, saved.done ?? '')
			await writePreference(
				admin,
				WORKSPACE_TOUR_PROGRESS_KEY,
				saved.progress ?? '',
			)
		}
	})

	// @e2e runtime-shell::a-finished-tour-stays-closed
	// @e2e initial-state-contract::the-walkthrough-state-comes-with-the-page
	test('a finished tour does not start again, in this browser or another', async ({
		browser,
	}) => {
		const pieter = await freshMember()
		const first = await sessionOf(browser, pieter)
		try {
			await first.page.goto(APP_URL)
			// CONTROL: the tour does start for this account before it is done.
			await expect(first.page.locator(TOUR)).toBeVisible({ timeout: 30_000 })
			await finishWorkspaceTour(first.page)
			// Completion is stored per user, against a version.
			await expect
				.poll(() => readPreference(pieter.api, WORKSPACE_TOUR_KEY))
				.toBeTruthy()

			await gotoWorkspaceAndSettle(first.page, WORKSPACE_TOUR_KEY)
			await expect(first.page.locator(MORE_MENU)).toBeVisible()
			await expect(first.page.locator(TOUR)).toHaveCount(0)
		} finally {
			await first.context.close()
		}

		const second = await sessionOf(browser, pieter)
		try {
			await gotoWorkspaceAndSettle(second.page, WORKSPACE_TOUR_KEY)
			await expect(second.page.locator(MORE_MENU)).toBeVisible()
			await expect(second.page.locator(TOUR)).toHaveCount(0)
		} finally {
			await second.context.close()
		}
	})
})

// ─────────────────────────────────────────────────────────────────────────────
// REQ-SHELL-011 The admin area has its own first-visit tour
// ─────────────────────────────────────────────────────────────────────────────

test.describe('REQ-SHELL-011: the admin page tour', () => {
	let admin: APIRequestContext
	const people: Principal[] = []

	// A fresh administrator's first sign-in sets up their account first,
	// which takes most of the default minute on a busy instance.
	test.setTimeout(180_000)

	test.beforeAll(async () => {
		admin = await adminContext()
	})

	test.afterAll(async () => {
		for (const who of people) {
			await removePrincipal(admin, who)
		}
		await admin.dispose()
	})

	/**
	 * An administrator who has never opened the LaunchPad admin page.
	 *
	 * @return the principal.
	 */
	async function freshAdministrator(): Promise<Principal> {
		const noor = await createAdministrator(admin, 'e2e-shell-noor')
		people.push(noor)
		expect(await readPreference(noor.api, ADMIN_TOUR_KEY)).toBeNull()
		return noor
	}

	// @e2e runtime-shell::an-administrators-first-visit-to-the-admin-page
	// @e2e runtime-shell::on-the-administration-page-the-admin-tour-comes-first
	test("an administrator's first visit starts the admin tour on the general settings", async ({
		browser,
	}) => {
		const noor = await freshAdministrator()
		const { context, page } = await sessionOf(browser, noor)
		try {
			await page.goto(ADMIN_PAGE_URL)
			const card = page.locator(TOUR_CARD)
			await expect(card.locator('.cn-walkthrough__title')).toHaveText(
				'General',
				{ timeout: 30_000 },
			)
			await expect(card.locator('.cn-walkthrough__counter')).toHaveText(
				'Step 1 of 6',
			)
			// The first stop says the tour is shown once.
			await expect(card.locator('.cn-walkthrough__body')).toContainText(
				'This tour is shown once.',
			)
			// On the general settings tab, spotlighting its settings card.
			await expect(adminTab(page, 'general')).toHaveAttribute(
				'aria-selected',
				'true',
			)
			const section = page.locator('[data-testid="admin-default-settings"]')
			await expect(section).toBeVisible()
			const ring = (await page.locator('.cn-walkthrough__ring').boundingBox())!
			const target = (await section.boundingBox())!
			expect(ring.x).toBeLessThan(target.x + target.width)
			expect(ring.x + ring.width).toBeGreaterThan(target.x)
			expect(ring.y).toBeLessThan(target.y + target.height)
			expect(ring.y + ring.height).toBeGreaterThan(target.y)
			// The tour comes first: no support note over it on this page load.
			await expect(supportNote(page)).toHaveCount(0)
			expect(await readPreference(noor.api, SUPPORT_NOTE_KEY)).toBeNull()
		} finally {
			await context.close()
		}
		// The note waits for the next page load elsewhere.
		const next = await sessionOf(browser, noor)
		try {
			await next.page.goto(APP_URL)
			await expect(supportNote(next.page).first()).toBeVisible({
				timeout: 30_000,
			})
		} finally {
			await next.context.close()
		}
	})

	// @e2e runtime-shell::the-tour-visits-the-six-tabs-in-order
	test('Next five times walks General, Templates, Roles, Sharing, Kiosk and Demo data', async ({
		browser,
	}) => {
		const noor = await freshAdministrator()
		const { context, page } = await sessionOf(browser, noor)
		try {
			await page.goto(ADMIN_PAGE_URL)
			const card = page.locator(TOUR_CARD)
			const title = card.locator('.cn-walkthrough__title')
			const counter = card.locator('.cn-walkthrough__counter')
			await expect(title).toHaveText(ADMIN_TOUR_STOPS[0], { timeout: 30_000 })
			await expect(counter).toHaveText('Step 1 of 6')

			const visited = [(await title.innerText()).trim()]
			for (let stop = 2; stop <= ADMIN_TOUR_STOPS.length; stop++) {
				await card.getByRole('button', { name: /next/i }).click()
				await expect(counter).toHaveText(`Step ${stop} of 6`)
				await expect(title).toHaveText(ADMIN_TOUR_STOPS[stop - 1])
				// Each stop says in one line what is set on its tab.
				await expect(card.locator('.cn-walkthrough__body')).not.toBeEmpty()
				visited.push((await title.innerText()).trim())
			}
			expect(visited).toEqual(ADMIN_TOUR_STOPS)
			// The sixth stop is the last: it finishes instead of going on.
			await expect(card.getByRole('button', { name: /finish/i })).toBeVisible()
		} finally {
			await context.close()
		}
	})

	// @e2e runtime-shell::a-finished-admin-tour-stays-closed
	test('a finished admin tour does not start again', async ({ browser }) => {
		const noor = await freshAdministrator()
		const first = await sessionOf(browser, noor)
		try {
			await first.page.goto(ADMIN_PAGE_URL)
			const card = first.page.locator(TOUR_CARD)
			const title = card.locator('.cn-walkthrough__title')
			// CONTROL: the tour starts for her before she finishes it.
			await expect(title).toHaveText(ADMIN_TOUR_STOPS[0], { timeout: 30_000 })
			for (const next of ADMIN_TOUR_STOPS.slice(1)) {
				await card.getByRole('button', { name: /next/i }).click()
				await expect(title).toHaveText(next)
			}
			await card.getByRole('button', { name: /finish/i }).click()
			await expect(first.page.locator(TOUR)).toHaveCount(0)
			await expect
				.poll(() => readPreference(noor.api, ADMIN_TOUR_KEY))
				.toBeTruthy()

			await gotoAdminAndSettle(first.page, ADMIN_TOUR_KEY)
			await expect(
				first.page.locator('[data-testid="admin-default-settings"]'),
			).toBeVisible()
			await expect(first.page.locator(TOUR)).toHaveCount(0)
		} finally {
			await first.context.close()
		}

		// Stored per user, not per browser.
		const second = await sessionOf(browser, noor)
		try {
			await gotoAdminAndSettle(second.page, ADMIN_TOUR_KEY)
			await expect(
				second.page.locator('[data-testid="admin-default-settings"]'),
			).toBeVisible()
			await expect(second.page.locator(TOUR)).toHaveCount(0)
		} finally {
			await second.context.close()
		}
	})
})
