/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The public start page (sharing-public-start-page): a signed-out visitor of
 * the plain address lands on the chosen public dashboard with a "Sign in"
 * link, and a deep link still gets the login form and its target.
 *
 * The admin picks a fresh public link of a fresh dashboard; the setting is put
 * back to what it was afterwards. Visitors run in contexts with an empty jar.
 *
 * The start-page dashboard also carries an "Opening hours" text widget whose
 * content is a Markdown list, so the same visitor proves REQ-PSHR-012: the
 * public start page renders the list as list items, not as raw text.
 *
 * @e2e openspec/specs/dashboard-public-share/spec.md
 */

import type { APIRequestContext, Browser, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { BASE_URL, LOGIN_FORM } from './support/baseUrl.ts'
import { publishWorkingCopy } from './support/dashboardsSpec.ts'

const ADMIN = {
	user: process.env.NC_ADMIN_USER ?? 'admin',
	pass: process.env.NC_ADMIN_PASS ?? 'admin',
}
const STAFF = {
	user: process.env.LAUNCHPAD_E2E_SHAREE ?? 'recipient',
	pass: process.env.LAUNCHPAD_E2E_SHAREE_PASS ?? 'Recipient-e2e-A1!',
}
const API = '/index.php/apps/launchpad/api'
const NAME = `Bibliotheek Noord ${Date.now()}`
const OPENING_HOURS = '- Monday 9:00 to 17:00\n- Tuesday *closed*'

let admin: APIRequestContext
let dashboardId = 0
let before: { enabled: boolean; token: string } | null = null

async function visitor(browser: Browser): Promise<Page> {
	const context = await browser.newContext({
		baseURL: BASE_URL,
		storageState: { cookies: [], origins: [] },
	})
	return context.newPage()
}

async function signIn(page: Page): Promise<void> {
	await page.locator('input[name="user"]').fill(STAFF.user)
	await page.locator('input[name="password"]').fill(STAFF.pass)
	await page.locator('button[type="submit"]').click({ noWaitAfter: true })
}

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)

test.beforeAll(async () => {
	admin = await request.newContext({
		baseURL: BASE_URL,
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {
			'OCS-APIRequest': 'true',
			Authorization: `Basic ${Buffer.from(`${ADMIN.user}:${ADMIN.pass}`).toString('base64')}`,
		},
	})
	const current = await admin.get(`${API}/admin/public-start`)
	expect(current.status(), await current.text()).toBe(200)
	const body = await current.json()
	before = { enabled: body.enabled === true, token: String(body.token ?? '') }

	const enable = await admin.put(`${API}/admin/settings`, {
		data: { allowUserDash: true },
	})
	expect(enable.status(), await enable.text()).toBeLessThan(300)
	const created = await admin.post(`${API}/dashboard`, { data: { name: NAME } })
	expect(created.status(), await created.text()).toBeLessThan(300)
	const dash = (await created.json()).dashboard
	dashboardId = Number(dash.id)
	const text = await admin.post(`${API}/dashboard/${dashboardId}/widgets`, {
		data: {
			widgetId: 'text',
			gridX: 0,
			gridY: 0,
			gridWidth: 4,
			gridHeight: 3,
			customTitle: 'Opening hours',
			content: {
				title: 'Opening hours',
				text: OPENING_HOURS,
				contentMode: 'markdown',
			},
		},
	})
	expect(text.status(), await text.text()).toBeLessThan(300)
	// Viewers without a login see the published version, so publish what was placed (publication-is-a-version).
	await publishWorkingCopy(admin, dash.uuid)
	const share = await admin.post(`${API}/dashboards/${dash.uuid}/public-share`, {
		data: { expiresAt: '2099-12-31T23:59:59Z' },
	})
	expect(share.status(), await share.text()).toBe(201)
	const token = (await share.json()).token as string

	const on = await admin.put(`${API}/admin/public-start`, {
		data: { enabled: true, token },
	})
	expect(on.status(), await on.text()).toBe(200)
})

test.afterAll(async () => {
	if (before !== null) {
		// The link chosen before can be gone (a run that stopped early deleted
		// its dashboard), and the API refuses it; then the page goes off, so it
		// is never left on for the rest of the suite.
		const restored = await admin.put(`${API}/admin/public-start`, {
			data: before,
		})
		if (restored.ok() === false) {
			await admin.put(`${API}/admin/public-start`, {
				data: { enabled: false, token: '' },
			})
		}
	}
	if (dashboardId !== 0) {
		await admin.delete(`${API}/dashboard/${dashboardId}`)
	}
	await admin.dispose()
})

// @e2e dashboard-public-share::visitor-opens-the-address
test('a signed-out visitor of the plain address lands on the start page', async ({
	browser,
}) => {
	const page = await visitor(browser)
	try {
		await page.goto('/')
		await expect(page.getByText(NAME).first()).toBeVisible({ timeout: 30_000 })
		const signInLink = page.getByRole('link', { name: 'Sign in' })
		await expect(signInLink).toBeVisible()
		expect(await signInLink.getAttribute('href')).toMatch(/\/login\?direct=1$/)
	} finally {
		await page.context().close()
	}
})

// @e2e dashboard-public-share::opening-hours-as-a-list
test('the public start page shows the Opening hours Markdown as a list', async ({
	browser,
}) => {
	const page = await visitor(browser)
	try {
		await page.goto('/')
		const widget = page.locator('.public-share-view__widget-text')
		await expect(widget).toBeVisible({ timeout: 30_000 })
		const items = widget.locator('li')
		await expect(items).toHaveCount(2)
		await expect(items.nth(0)).toHaveText('Monday 9:00 to 17:00')
		await expect(items.nth(1)).toHaveText('Tuesday closed')
		await expect(widget.locator('li em')).toHaveText('closed')
		// Raw Markdown would show the list markers and the asterisks as text.
		await expect(widget).not.toContainText('- Monday')
		await expect(widget).not.toContainText('*closed*')
	} finally {
		await page.context().close()
	}
})

// @e2e dashboard-public-share::staff-member-signs-in
test('"Sign in" opens the login form, which signs the staff member in', async ({
	browser,
}) => {
	const page = await visitor(browser)
	try {
		await page.goto('/')
		await page.getByRole('link', { name: 'Sign in' }).click()
		await expect(page).toHaveURL(/\/login\?direct=1/)
		await signIn(page)
		// Where a signed-in user lands is the instance's default app, never the
		// public start page. The URL cannot tell: the default-group start page
		// carries the slug `start` (REQ-DWB-008), so the page itself is checked.
		await expect(page).not.toHaveURL(/\/login/, { timeout: 60_000 })
		await expect(page.locator('#user-menu')).toBeVisible({ timeout: 30_000 })
		await expect(page.locator('.public-share-view')).toHaveCount(0)
		await expect(page.getByRole('link', { name: 'Sign in' })).toHaveCount(0)
	} finally {
		await page.context().close()
	}
})

// @e2e dashboard-public-share::deep-link-keeps-the-login-form
test('a deep link still gets the login form and lands where it pointed', async ({
	browser,
}) => {
	const page = await visitor(browser)
	try {
		await page.goto('/index.php/apps/files/')
		await expect(page.locator('input[name="user"]')).toBeVisible({
			timeout: 30_000,
		})
		expect(page.url()).toContain('redirect_url=')
		await signIn(page)
		await expect(page).toHaveURL(/\/apps\/files/, { timeout: 60_000 })
	} finally {
		await page.context().close()
	}
})

// @e2e dashboard-public-share::staff-member-signs-in
test('a signed-in staff member who reloads /apps/launchpad/start stays in the workspace', async ({
	browser,
}) => {
	// `/start` is also the address of the dashboard with the slug `start` (the
	// default group's start page), which the workspace writes into the address
	// bar; a reload there must not open the public page for somebody signed in.
	const page = await visitor(browser)
	try {
		await page.goto(LOGIN_FORM)
		await signIn(page)
		await expect(page.locator('#user-menu')).toBeVisible({ timeout: 60_000 })
		await page.goto('/index.php/apps/launchpad/start')
		await expect(page.locator('#user-menu')).toBeVisible({ timeout: 30_000 })
		await expect(page.locator('.public-share-view')).toHaveCount(0)
		await expect(page.getByRole('link', { name: 'Sign in' })).toHaveCount(0)
	} finally {
		await page.context().close()
	}
})
