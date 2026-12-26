/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright end-to-end tests for manifest routing
 * (openspec/specs/manifest-routing): a page the manifest declares is a page
 * the router serves, under both URL forms; a dashboard has an address by id,
 * by uuid and by slug chain; the server hands the addressed dashboard to the
 * first paint; and a dashboard opened by its address publishes its name as
 * `data-page-name` on the root element, while the start page names nothing.
 *
 * A throwaway non-admin account gets three personal dashboards: "Today"
 * (pinned as its start dashboard), "Project Havenpark" (slug, under a parent
 * with its own slug) and the parent itself. The administrator keeps one
 * personal dashboard the account cannot see.
 *
 * Gate-19 @e2e traceability:
 *   @e2e manifest-routing::a-declared-page-resolves
 *   @e2e manifest-routing::indexphp-form
 *   @e2e manifest-routing::cold-deep-link
 *   @e2e manifest-routing::deep-link-by-uuid
 *   @e2e manifest-routing::unknown-id
 *   @e2e manifest-routing::a-bookmarked-board
 *   @e2e manifest-routing::an-address-the-reader-cannot-see
 *   @e2e manifest-routing::both-are-present-on-the-dashboard-route
 *   @e2e manifest-routing::the-admin-menu-entry-is-not-a-dead-link
 *   @e2e manifest-routing::a-dashboard-opened-by-its-slug-address
 *   @e2e manifest-routing::a-slug-chain-names-its-last-dashboard
 *   @e2e manifest-routing::a-slug-address-that-is-not-the-open-dashboards
 *   @e2e manifest-routing::a-dashboard-opened-by-its-uuid
 *   @e2e manifest-routing::the-kcc-dashboard
 *   @e2e manifest-routing::the-start-page
 *
 * @spec openspec/specs/manifest-routing/spec.md
 */

import type {
	APIRequestContext,
	Browser,
	BrowserContext,
	Page,
	Request,
} from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	deprovisionUser,
	loginAs,
	provisionThrowawayUser,
} from './fixtures/secondary-user.ts'
import { allowManyPersonalDashboards } from './support/dashboardHierarchy.ts'
import { adminContext, contextFor } from './support/principals.ts'
import { holdsFor } from './support/quietWindow.ts'

const APP = '/index.php/apps/launchpad'
const PRETTY = '/apps/launchpad'
const API = `${APP}/api`
const RUN = Date.now()
const REGION = '[data-testid="launchpad-dashboard-region"]'

type Account = { username: string; password: string }
type Dashboard = { id: number; uuid: string; slug: string; name: string }

let account: Account | null = null
let restoreSettings: (() => Promise<void>) | null = null
let admin: APIRequestContext | null = null
let today: Dashboard
let havenpark: Dashboard
let parent: Dashboard
let hidden: Dashboard

/**
 * Create a personal dashboard as the given principal.
 *
 * @param api the principal's context.
 * @param body the dashboard's fields.
 * @return the dashboard.
 */
async function create(
	api: APIRequestContext,
	body: Record<string, unknown>,
): Promise<Dashboard> {
	const res = await api.post(`${API}/dashboard`, { data: body })
	expect(res.status(), await res.text()).toBeLessThan(300)
	const json = await res.json()
	const dash = json.dashboard ?? json
	return { id: Number(dash.id), uuid: dash.uuid, slug: dash.slug, name: dash.name }
}

/**
 * Log the throwaway account in and open an address.
 *
 * @param browser the browser.
 * @param path the address.
 * @return the context and the page.
 */
async function openAs(
	browser: Browser,
	path: string,
): Promise<{ context: BrowserContext; page: Page }> {
	const session = await loginAs(browser, account!.username, account!.password)
	await session.page.goto(path, { waitUntil: 'domcontentloaded' })
	return session
}

/**
 * The open dashboard's uuid, read off the workspace's dashboard region.
 *
 * @param page the page.
 * @return the uuid.
 */
async function openUuid(page: Page): Promise<string> {
	const region = page.locator(REGION).first()
	await expect(region).toBeVisible({ timeout: 45_000 })
	return (await region.getAttribute('data-dashboard-uuid')) ?? ''
}

/**
 * An initial-state value the server rendered into the page.
 *
 * @param page the page.
 * @param key the key, without the `launchpad-` prefix.
 * @return the decoded value.
 */
async function initialState(page: Page, key: string): Promise<unknown> {
	const input = page.locator(`#initial-state-launchpad-${key}`)
	await expect(input).toHaveCount(1, { timeout: 45_000 })
	const raw = (await input.getAttribute('value')) ?? ''
	return JSON.parse(Buffer.from(raw, 'base64').toString('utf8'))
}

/**
 * The root element's `data-page-name`, once the workspace has rendered.
 *
 * @param page the page.
 * @return the attribute, or null when absent.
 */
async function pageName(page: Page): Promise<string | null> {
	await openUuid(page)
	return page.locator('html').getAttribute('data-page-name')
}

test.beforeAll(async () => {
	// Kept open until afterAll: the restore function puts the settings back through it.
	admin = await adminContext()
	restoreSettings = await allowManyPersonalDashboards(admin)
	hidden = await create(admin, {
		name: `E2E Routing hidden ${RUN}`,
		slug: `e2e-routing-hidden-${RUN}`,
	})
	account = await provisionThrowawayUser('e2e-routing')
	const api = await contextFor(account.username, account.password)
	try {
		today = await create(api, { name: `Today ${RUN}`, slug: `today-${RUN}` })
		parent = await create(api, {
			name: `Afdeling ${RUN}`,
			slug: `afdeling-${RUN}`,
		})
		havenpark = await create(api, {
			name: `Project Havenpark ${RUN}`,
			slug: `havenpark-${RUN}`,
			parentUuid: parent.uuid,
		})
		const pin = await api.post(`${API}/dashboards/default`, {
			data: { uuid: today.uuid },
		})
		expect(pin.status(), await pin.text()).toBeLessThan(300)
	} finally {
		await api.dispose()
	}
})

test.afterAll(async () => {
	if (account) {
		await deprovisionUser(account.username)
	}
	if (!admin) {
		return
	}
	try {
		if (hidden) {
			await admin.delete(`${API}/dashboard/${hidden.id}`)
		}
		if (restoreSettings) {
			await restoreSettings()
		}
	} finally {
		await admin.dispose()
	}
})

test.describe('manifest routing: declared pages', () => {
	// @e2e manifest-routing::a-declared-page-resolves
	test('a page the manifest declares is served at its route', async ({ page }) => {
		await page.goto(`${PRETTY}/reports`, { waitUntil: 'domcontentloaded' })
		await expect(
			page.locator('[data-testid="cn-nav-entry-ReportsMenu"]'),
		).toBeVisible({ timeout: 45_000 })
		// The reports page, not the workspace a catch-all would fall back to.
		await expect(page.locator('.workspace-shell')).toHaveCount(0)
		await expect(page).toHaveURL(/\/apps\/launchpad\/reports(\?|$)/)
	})

	// @e2e manifest-routing::indexphp-form
	test('the same page is served under the index.php form', async ({ page }) => {
		await page.goto(`${APP}/reports`, { waitUntil: 'domcontentloaded' })
		await expect(
			page.locator('[data-testid="cn-nav-entry-ReportsMenu"]'),
		).toBeVisible({ timeout: 45_000 })
		await expect(page.locator('.workspace-shell')).toHaveCount(0)
	})

	// @e2e manifest-routing::both-are-present-on-the-dashboard-route
	test('the shared chrome renders with the workspace inside it', async ({
		page,
	}) => {
		await page.goto(`${APP}/`, { waitUntil: 'domcontentloaded' })
		const root = page.locator('[data-testid="cn-app-root"]')
		await expect(root).toBeVisible({ timeout: 45_000 })
		await expect(root.locator('.workspace-shell')).toBeVisible({
			timeout: 45_000,
		})
	})

	// @e2e manifest-routing::the-admin-menu-entry-is-not-a-dead-link
	test('the admin settings entry arrives at the administration', async ({
		page,
	}) => {
		await page.goto(`${APP}/admin/settings`, { waitUntil: 'domcontentloaded' })
		await expect(
			page.getByRole('heading', {
				level: 1,
				name: /Launchpad administration/,
			}),
		).toBeVisible({ timeout: 60_000 })
		const link = page.locator('a[href*="/settings/admin/launchpad"]').first()
		await expect(link, 'the redirect renders a real anchor').toBeAttached({
			timeout: 30_000,
		})
		await page.goto((await link.getAttribute('href'))!, {
			waitUntil: 'domcontentloaded',
		})
		await expect(page).toHaveURL(/\/settings\/admin\/launchpad(#.*)?$/)
		await expect(page.locator('#app-content, main').first()).toBeVisible({
			timeout: 30_000,
		})
	})
})

test.describe('manifest routing: a dashboard has an address', () => {
	// @e2e manifest-routing::cold-deep-link
	test('a cold deep link by id opens that dashboard', async ({ browser }) => {
		const { context, page } = await openAs(
			browser,
			`${APP}/dashboards/${havenpark.id}`,
		)
		try {
			expect(await openUuid(page)).toBe(havenpark.uuid)
		} finally {
			await context.close()
		}
	})

	// @e2e manifest-routing::deep-link-by-uuid
	test('a deep link by uuid opens that dashboard', async ({ browser }) => {
		const { context, page } = await openAs(
			browser,
			`${APP}/dashboards/${havenpark.uuid}`,
		)
		try {
			expect(await openUuid(page)).toBe(havenpark.uuid)
		} finally {
			await context.close()
		}
	})

	// @e2e manifest-routing::unknown-id
	test('an unknown id falls back to the resolved dashboard', async ({
		browser,
	}) => {
		const { context, page } = await openAs(
			browser,
			`${APP}/dashboards/does-not-exist`,
		)
		try {
			expect(await openUuid(page), 'the start dashboard still renders').toBe(
				today.uuid,
			)
		} finally {
			await context.close()
		}
	})

	// @e2e manifest-routing::a-bookmarked-board
	test('a bookmarked board is carried by the page, without reading the start dashboard', async ({
		browser,
	}) => {
		const session = await loginAs(browser, account!.username, account!.password)
		const { context, page } = session
		const seen: string[] = []
		page.on('request', (req: Request) => {
			const url = new URL(req.url())
			if (
				req.method() === 'POST'
				&& url.pathname.endsWith('/api/dashboards/active')
			) {
				seen.push(`switch ${url.pathname}`)
			}
			if (
				req.method() === 'GET'
				&& new RegExp(
					`/api/dashboards?/(${today.id}|${today.uuid})(/|$)`,
				).test(url.pathname)
			) {
				seen.push(`read ${url.pathname}`)
			}
		})
		try {
			await page.goto(`${APP}/dashboards/${havenpark.uuid}`, {
				waitUntil: 'domcontentloaded',
			})
			const active = String(await initialState(page, 'activeDashboardId'))
			expect(
				[String(havenpark.id), havenpark.uuid],
				'the page carries Project Havenpark',
			).toContain(active)
			expect(await openUuid(page)).toBe(havenpark.uuid)
			await holdsFor(page, () => {
				expect(seen, 'no read of Today and no switch request').toEqual([])
			})
		} finally {
			await context.close()
		}
	})

	// @e2e manifest-routing::an-address-the-reader-cannot-see
	test("an address the reader cannot see carries the resolver's dashboard", async ({
		browser,
	}) => {
		const { context, page } = await openAs(
			browser,
			`${APP}/dashboards/${hidden.uuid}`,
		)
		try {
			const active = String(await initialState(page, 'activeDashboardId'))
			expect(
				[String(today.id), today.uuid],
				'the default resolver picks Today',
			).toContain(active)
			expect(await openUuid(page)).toBe(today.uuid)
			await expect(page.getByText(hidden.name)).toHaveCount(0)
		} finally {
			await context.close()
		}
	})
})

test.describe('manifest routing: a dashboard opened by its address publishes its name', () => {
	// @e2e manifest-routing::a-dashboard-opened-by-its-slug-address
	test('a slug address names the dashboard', async ({ browser }) => {
		const { context, page } = await openAs(browser, `${APP}/${today.slug}`)
		try {
			expect(await openUuid(page)).toBe(today.uuid)
			await expect(page.locator('html')).toHaveAttribute(
				'data-page-name',
				today.name,
			)
		} finally {
			await context.close()
		}
	})

	// @e2e manifest-routing::a-slug-chain-names-its-last-dashboard
	test('a slug chain names its last dashboard', async ({ browser }) => {
		const { context, page } = await openAs(
			browser,
			`${APP}/${parent.slug}/${havenpark.slug}`,
		)
		try {
			expect(await openUuid(page)).toBe(havenpark.uuid)
			await expect(page.locator('html')).toHaveAttribute(
				'data-page-name',
				havenpark.name,
			)
		} finally {
			await context.close()
		}
	})

	// @e2e manifest-routing::a-slug-address-that-is-not-the-open-dashboards
	test("a slug that is not the open dashboard's names nothing", async ({
		browser,
	}) => {
		const { context, page } = await openAs(
			browser,
			`${APP}/${parent.slug}/no-such-board-${RUN}`,
		)
		try {
			const open = await openUuid(page)
			expect(open, 'some dashboard is open').not.toBe('')
			expect(await pageName(page)).toBeNull()
		} finally {
			await context.close()
		}
	})

	// @e2e manifest-routing::a-dashboard-opened-by-its-uuid
	test('a uuid address names the dashboard', async ({ browser }) => {
		const { context, page } = await openAs(
			browser,
			`${APP}/dashboards/${havenpark.uuid}`,
		)
		try {
			expect(await openUuid(page)).toBe(havenpark.uuid)
			await expect(page.locator('html')).toHaveAttribute(
				'data-page-name',
				havenpark.name,
			)
		} finally {
			await context.close()
		}
	})

	// @e2e manifest-routing::the-kcc-dashboard
	test('an id address names the dashboard', async ({ browser }) => {
		const { context, page } = await openAs(
			browser,
			`${APP}/dashboards/${today.id}`,
		)
		try {
			expect(await openUuid(page)).toBe(today.uuid)
			await expect(page.locator('html')).toHaveAttribute(
				'data-page-name',
				today.name,
			)
		} finally {
			await context.close()
		}
	})

	// @e2e manifest-routing::the-start-page
	test('the start page names nothing', async ({ browser }) => {
		const { context, page } = await openAs(browser, `${APP}/start`)
		try {
			expect(await pageName(page)).toBeNull()
		} finally {
			await context.close()
		}
	})
})
