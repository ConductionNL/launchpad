/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The dashboard tree in the interface: nesting in the switcher, the
 * breadcrumb above a child dashboard, and the parent field of the dashboard
 * settings refusing a cycle (openspec/specs/dashboards/spec.md,
 * REQ-TREEUI-001..003).
 *
 * Sanne is a throwaway account whose dashboards are seeded through the API
 * (HR with the children Onboarding and Vacation rules); everything she does
 * after that goes through the switcher, the breadcrumb and the settings
 * dialog. Pieter is a second account without any parent relation.
 *
 * The scenario names HR a GROUP dashboard. No endpoint can give a group
 * dashboard a parent or put a dashboard under one in the same section:
 * createGroup() and updateGroup() take no parentUuid
 * (lib/Controller/DashboardApiController.php:1123,1215), the personal PUT
 * refuses a row its caller does not own (DashboardService::updateDashboard),
 * and the switcher nests only within one section
 * (moreMenuItems.js treeRows). So the tree is Sanne's own.
 *
 * Gate-19 @e2e traceability:
 *   @e2e dashboards::nested-onboarding-pages
 *   @e2e runtime-shell::children-under-their-parent
 *   @e2e dashboards::no-parents
 *   @e2e dashboards::breadcrumb
 *   @e2e dashboards::cycle-refused
 *   @e2e dashboards::the-hint-names-where-the-tree-appears
 *   @e2e dashboards::two-child-pages-made-in-one-go
 *
 * @spec openspec/specs/dashboards/spec.md
 */

import type { APIRequestContext, Browser, Locator, Page } from '@playwright/test'
import type { DashboardRow } from './support/dashboardHierarchy.ts'
import type { Principal } from './support/principals.ts'

import { expect, test } from '@playwright/test'
import { loginAs } from './fixtures/secondary-user.ts'
import {
	allowManyPersonalDashboards,
	createDashboard,
	readDashboard,
	removeTree,
} from './support/dashboardHierarchy.ts'
import {
	MORE_MENU,
	openDashboardSettings,
	openDashboardSwitcher,
} from './support/dashboardSwitcher.ts'
import {
	adminContext,
	API,
	createPrincipal,
	removePrincipal,
} from './support/principals.ts'

const T = Date.now()
const HR = `HR ${T}`
// A row of More's full Dashboards list (REQ-SHELL-019): the container holds
// the expand control, the indent and `data-depth`.
const ROW = '[data-testid="launchpad-more-menu-dashboard-list"] .lp-more-menu__row'
const LABEL = '.lp-more-menu__label'

let admin: APIRequestContext
let restoreSettings: (() => Promise<void>) | null = null
let sanne: Principal | null = null
let pieter: Principal | null = null
let hr: DashboardRow
let onboarding: DashboardRow
let vacation: DashboardRow
let pieterA: DashboardRow
let pieterB: DashboardRow

/**
 * Make a dashboard the principal's active one, as the switcher does.
 *
 * @param who the principal.
 * @param dash the dashboard.
 * @return nothing.
 */
async function activate(who: Principal, dash: DashboardRow): Promise<void> {
	const legacy = await who.api.post(`${API}/dashboard/${dash.id}/activate`)
	expect(legacy.status(), await legacy.text()).toBeLessThan(300)
	const preference = await who.api.post(`${API}/dashboards/default`, {
		data: { uuid: dash.uuid },
	})
	expect(preference.status(), await preference.text()).toBeLessThan(300)
}

/**
 * Log a principal in on the start page with a dashboard active.
 *
 * @param browser the browser.
 * @param who the principal.
 * @param dash the dashboard to open.
 * @return the context and page.
 */
async function openAs(browser: Browser, who: Principal, dash: DashboardRow) {
	await activate(who, dash)
	const session = await loginAs(browser, who.username, who.password)
	await session.page.goto('/index.php/apps/launchpad')
	await expect(
		session.page.getByTestId('launchpad-dashboard-region'),
	).toHaveAttribute('data-dashboard-uuid', dash.uuid, { timeout: 30_000 })
	return session
}

/**
 * A switcher row by its dashboard name.
 *
 * @param page the page.
 * @param name the name.
 * @return the row.
 */
function row(page: Page, name: string): Locator {
	return page.locator(ROW).filter({
		has: page.locator(LABEL, { hasText: new RegExp(`^${name}$`) }),
	})
}

test.describe('dashboards — tree in the interface (REQ-TREEUI-001..003)', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(120_000)

	test.beforeAll(async () => {
		admin = await adminContext()
		restoreSettings = await allowManyPersonalDashboards(admin)
		sanne = await createPrincipal(admin, 'e2e-treeui-sanne')
		pieter = await createPrincipal(admin, 'e2e-treeui-pieter')

		hr = await createDashboard(sanne.api, { name: HR })
		onboarding = await createDashboard(sanne.api, {
			name: 'Onboarding',
			parentUuid: hr.uuid,
		})
		vacation = await createDashboard(sanne.api, {
			name: 'Vacation rules',
			parentUuid: hr.uuid,
		})

		pieterA = await createDashboard(pieter.api, { name: `Pieter A ${T}` })
		pieterB = await createDashboard(pieter.api, { name: `Pieter B ${T}` })
	})

	test.afterAll(async () => {
		await removeTree(sanne?.api as APIRequestContext, hr?.id)
		await removeTree(pieter?.api as APIRequestContext, pieterA?.id)
		await removeTree(pieter?.api as APIRequestContext, pieterB?.id)
		await removePrincipal(admin, sanne)
		await removePrincipal(admin, pieter)
		await restoreSettings?.()
		await admin?.dispose()
	})

	// @e2e dashboards::nested-onboarding-pages
	// @e2e runtime-shell::children-under-their-parent
	test('a parent shows an expand control and, expanded, lists its children indented under it', async ({
		browser,
	}) => {
		const { context, page } = await openAs(browser, sanne!, hr)
		try {
			await openDashboardSwitcher(page)
			const parent = row(page, HR)
			await expect(parent).toHaveAttribute('data-depth', '0')
			const expander = parent.getByTestId(`tree-expand-${hr.uuid}`)
			await expect(expander).toBeVisible()
			await expect(expander).toHaveAttribute('aria-expanded', 'false')
			await expect(expander).toHaveAttribute('aria-label', `Expand ${HR}`)
			await expect(row(page, 'Onboarding')).toHaveCount(0)
			await expect(row(page, 'Vacation rules')).toHaveCount(0)

			await expander.click()
			await expect(expander).toHaveAttribute('aria-expanded', 'true')

			for (const name of [onboarding.name, vacation.name]) {
				const kid = row(page, name)
				await expect(kid).toBeVisible()
				await expect(kid).toHaveAttribute('data-depth', '1')
				await expect(kid).toHaveCSS('padding-inline-start', '20px')
			}

			// Listed right under HR, in order.
			const names = (
				await page.locator(`${ROW} ${LABEL}`).allTextContents()
			).map((n) => n.trim())
			const at = names.indexOf(HR)
			expect(names.slice(at, at + 3)).toEqual([
				HR,
				'Onboarding',
				'Vacation rules',
			])
			expect(names.filter((name) => name === 'Onboarding')).toHaveLength(1)

			// The same control hides them again.
			await expander.click()
			await expect(expander).toHaveAttribute('aria-expanded', 'false')
			await expect(row(page, 'Onboarding')).toHaveCount(0)
			await expect(row(page, 'Vacation rules')).toHaveCount(0)
		} finally {
			await context.close()
		}
	})

	// @e2e dashboards::two-child-pages-made-in-one-go
	test('two children made back to back keep their creation order on every load', async ({
		browser,
	}) => {
		// beforeAll creates Onboarding and Vacation rules one call after the
		// other, within the same second on this stack (created timestamps have
		// second precision), so only the tie-break decides their order.
		expect(onboarding.id).toBeLessThan(vacation.id)
		const { context, page } = await openAs(browser, sanne!, hr)
		try {
			for (let load = 1; load <= 3; load++) {
				if (load > 1) {
					await page.reload()
				}
				await openDashboardSwitcher(page)
				const expander = row(page, HR).getByTestId(`tree-expand-${hr.uuid}`)
				if ((await expander.getAttribute('aria-expanded')) !== 'true') {
					await expander.click()
				}
				await expect(row(page, 'Vacation rules')).toBeVisible()
				const names = (
					await page.locator(`${ROW} ${LABEL}`).allTextContents()
				).map((n) => n.trim())
				const at = names.indexOf(HR)
				expect(names.slice(at + 1, at + 3), `load ${load}`).toEqual([
					'Onboarding',
					'Vacation rules',
				])
			}
		} finally {
			await context.close()
		}
	})

	// @e2e dashboards::no-parents
	test('without any parent the full list in More is flat', async ({ browser }) => {
		const { context, page } = await openAs(browser, pieter!, pieterA)
		try {
			await openDashboardSwitcher(page)
			const sidebar = page.locator(
				'[data-testid="launchpad-more-menu-dashboard-list"]',
			)
			await expect(row(page, pieterA.name)).toBeVisible()
			await expect(row(page, pieterB.name)).toBeVisible()

			await expect(
				sidebar.locator('[data-testid^="tree-expand-"]'),
			).toHaveCount(0)
			const depths = await page
				.locator(ROW)
				.evaluateAll((rows) =>
					rows.map((el) => el.getAttribute('data-depth') ?? '0'),
				)
			expect(depths.length).toBeGreaterThanOrEqual(2)
			expect(new Set(depths)).toEqual(new Set(['0']))
			for (const name of [pieterA.name, pieterB.name]) {
				expect(
					await row(page, name).evaluate(
						(el) => (el as HTMLElement).style.paddingInlineStart,
					),
				).toBe('')
			}
		} finally {
			await context.close()
		}
	})

	// @e2e dashboards::breadcrumb
	test('a child dashboard shows "HR / Onboarding", with HR leading back to HR', async ({
		browser,
	}) => {
		const { context, page } = await openAs(browser, sanne!, onboarding)
		try {
			const nav = page.getByRole('navigation', { name: 'Dashboard location' })
			await expect(nav).toBeVisible({ timeout: 30_000 })
			await expect(nav).toHaveText(
				new RegExp(`^\\s*${HR}\\s*/\\s*Onboarding\\s*$`),
			)
			await expect(nav.locator('[aria-current="page"]')).toHaveText(
				'Onboarding',
			)

			const back = nav.getByRole('button', { name: HR })
			await expect(back).toBeVisible()
			await back.click()
			await expect(
				page.getByTestId('launchpad-dashboard-region'),
			).toHaveAttribute('data-dashboard-uuid', hr.uuid)
			// HR is a top-level dashboard: no trail of its own.
			await expect(nav).toHaveCount(0)
		} finally {
			await context.close()
		}
	})

	// @e2e dashboards::the-hint-names-where-the-tree-appears
	test('the hint under the parent select says the tree appears under Dashboards in More', async ({
		browser,
	}) => {
		const { context, page } = await openAs(browser, sanne!, onboarding)
		try {
			await expect(page.locator(MORE_MENU)).toBeVisible({ timeout: 30_000 })
			await openDashboardSettings(page)

			await expect(page.getByTestId('dashboard-parent-hint')).toHaveText(
				'This builds a tree of dashboards under Dashboards in the More menu',
				{ timeout: 10_000 },
			)
			await expect(
				page.locator('[data-test="config-panel-general"]'),
			).not.toContainText(/side ?bar/i)
		} finally {
			await context.close()
		}
	})

	// @e2e dashboards::cycle-refused
	test('setting a child as the parent of its own parent shows the cycle message and saves nothing', async ({
		browser,
	}) => {
		const { context, page } = await openAs(browser, sanne!, hr)
		try {
			await expect(page.locator(MORE_MENU)).toBeVisible({ timeout: 30_000 })
			await openDashboardSettings(page)

			const select = page
				.getByTestId('dashboard-parent-select')
				.or(page.getByLabel('Parent dashboard'))
				.first()
			await expect(select).toBeVisible({ timeout: 10_000 })
			await select.click()
			// NcSelect splits a long option label over two spans, so the
			// option's accessible name is not the plain dashboard name.
			await page
				.getByRole('option')
				.filter({ has: page.locator('[title="Onboarding"]') })
				.click()

			const saved = page.waitForResponse(
				(res) =>
					res.request().method() === 'PUT'
					&& res.url().endsWith(`/api/dashboard/${hr.id}`),
			)
			await page.getByTestId('dashboard-save-button').click()
			expect((await saved).status()).toBe(400)

			await expect(page.getByTestId('dashboard-config-error')).toHaveText(
				'That dashboard sits under this one, so it cannot be its parent.',
			)
			await expect(page.getByTestId('dashboard-save-button')).toBeVisible()
		} finally {
			await context.close()
		}

		expect(
			(await readDashboard(sanne!.api, hr.id)).dashboard?.parentUuid,
		).toBeNull()
		expect(
			(await readDashboard(sanne!.api, onboarding.id)).dashboard?.parentUuid,
		).toBe(hr.uuid)
	})
})
