/*!
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Embedded analytics, the admin side in a browser: the CSP preview while an
 * admin lists the sites, one token framed by two sites, revoking a token in
 * its dialog, re-issuing one, the usage report and the telemetry switch.
 *
 * embedded-analytics.spec.ts covers issuing a token in the UI and the render
 * route's refusals; this file covers what an admin does with a token after
 * that, each test driving the settings page and asserting what the page or
 * the embedding site then shows.
 *
 * Gate-19 @e2e traceability:
 *   @e2e embedded-analytics::38-admin-ui-displays-csp-header-preview
 *   @e2e embedded-analytics::33-multiple-allowed-origins
 *   @e2e embedded-analytics::91-revocation-via-admin-ui
 *   @e2e embedded-analytics::92-revocation-persisted-in-token-record
 *   @e2e embedded-analytics::14-re-issue-token-revoke-create-new
 *   @e2e embedded-analytics::97-re-issue-new-token-revoke-old
 *   @e2e embedded-analytics::88-usage-report-in-admin-ui
 *   @e2e embedded-analytics::89-no-individual-user-identifiers-in-report
 *   @e2e embedded-analytics::810-org-level-telemetry-kill-switch
 *
 * @spec openspec/specs/embedded-analytics/spec.md
 */

import type { APIRequestContext, Browser, Page } from '@playwright/test'
import type { Server } from 'node:http'
import type { AddressInfo } from 'node:net'

import { expect, request, test } from '@playwright/test'
import { createServer } from 'node:http'
import { BASE_URL } from './support/baseUrl.ts'
import { adminContext, API, publishForRecipients } from './support/principals.ts'

const APP = '/index.php/apps/launchpad'
const SETTINGS_PAGE = `${BASE_URL}/index.php/settings/admin/launchpad`
const STAMP = Date.now().toString(36)
const TEXT_MARKER = `Embed admin marker ${STAMP}`

test.describe.configure({ mode: 'serial' })
test.setTimeout(150_000)

/** A host page server on 127.0.0.1. */
interface HostPage {
	origin: string
	server: Server
}

/** A token's record as the admin API lists it. */
interface TokenRecord {
	id: string
	name: string
	revokedAt?: string | null
	revocationReason?: string | null
	revocationNotes?: string | null
	subject?: { type: string; id: string }
	hostOrigins?: string[]
	scope?: { mode: string }
}

let admin: APIRequestContext
let anon: APIRequestContext
let dashboard: { id: number; uuid: string } | null = null
let siteA: HostPage
let siteB: HostPage
const issuedIds: string[] = []

/**
 * Escape a value for a double-quoted HTML attribute.
 *
 * @param value the raw value.
 * @return the escaped value.
 */
function attr(value: string): string {
	return value.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;')
}

/**
 * Start a host page on 127.0.0.1 at a random port: `GET /?src=<url>` answers
 * a page holding one iframe on that url, as a website embedding LaunchPad
 * would.
 *
 * @return the server and the origin it serves.
 */
async function startHostPage(): Promise<HostPage> {
	const server = createServer((req, res) => {
		const url = new URL(req.url ?? '/', 'http://127.0.0.1')
		res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' })
		res.end(
			'<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Host page</title></head>'
				+ `<body><iframe id="embed" title="Embedded dashboard" width="900" height="700" src="${attr(url.searchParams.get('src') ?? '')}"></iframe></body></html>`,
		)
	})
	await new Promise<void>((resolve) => server.listen(0, '127.0.0.1', resolve))
	const { port } = server.address() as AddressInfo
	return { origin: `http://127.0.0.1:${port}`, server }
}

/**
 * The render route path of the seeded dashboard.
 *
 * @return the path below the instance root.
 */
function embedPath(): string {
	return `${APP}/embed/dashboard/${dashboard?.uuid}`
}

/**
 * The absolute render URL of the seeded dashboard with a query token.
 *
 * @param jwt the token.
 * @return the URL an iframe loads.
 */
function renderUrl(jwt: string): string {
	return `${BASE_URL}${embedPath()}?token=${encodeURIComponent(jwt)}`
}

/**
 * Issue a token for the seeded dashboard over the admin API, framed by site A.
 *
 * @param name the token's name.
 * @return the token's id and JWT.
 */
async function issueToken(name: string): Promise<{ id: string; jwt: string }> {
	const res = await admin.post(`${API}/embed-tokens`, {
		data: {
			name,
			subject: { type: 'dashboard', id: dashboard?.uuid },
			scope: { mode: 'read', allowedFilters: [], allowedActions: [] },
			hostOrigins: [siteA.origin],
		},
	})
	const text = await res.text()
	expect(res.status(), `POST /api/embed-tokens: ${text}`).toBe(201)
	const body = JSON.parse(text)
	issuedIds.push(String(body.id))
	return { id: String(body.id), jwt: String(body.jwt) }
}

/**
 * Every token the admin API lists.
 *
 * @return the token records.
 */
async function listTokens(): Promise<TokenRecord[]> {
	const res = await admin.get(`${API}/embed-tokens`)
	expect(res.status(), await res.text()).toBe(200)
	return (await res.json()).results as TokenRecord[]
}

/**
 * Open a site's host page framing `src` in a browser with no session, and
 * wait until the embedded dashboard shows the seeded text.
 *
 * @param browser the browser.
 * @param site the site whose page frames the embed.
 * @param src the iframe's url.
 * @return nothing.
 */
async function viewOnSite(
	browser: Browser,
	site: HostPage,
	src: string,
): Promise<void> {
	const context = await browser.newContext({
		storageState: { cookies: [], origins: [] },
	})
	try {
		const page = await context.newPage()
		await page.goto(`${site.origin}/?src=${encodeURIComponent(src)}`)
		await expect(
			page
				.frameLocator('#embed')
				.locator('.public-share-view__widget', { hasText: TEXT_MARKER }),
			`${site.origin} shows the embedded dashboard`,
		).toBeVisible({ timeout: 30_000 })
	} finally {
		await context.close()
	}
}

/**
 * Open the token list in Admin settings and a token's detail view.
 *
 * @param page an admin page.
 * @param name the token's name.
 * @return the detail view.
 */
async function openTokenDetail(page: Page, name: string) {
	// A fresh load each time: the same address with a hash would not reload.
	await page.goto('about:blank')
	await page.goto(`${SETTINGS_PAGE}?tab=embeds#embeds`)
	const table = page.locator('[data-test="embed-token-table"]')
	await expect(table).toBeVisible({ timeout: 30_000 })
	await table.getByRole('button', { name: `Open ${name}`, exact: true }).click()
	const detail = page.locator('[data-test="embed-token-detail"]')
	await expect(detail.getByRole('heading', { name, exact: true })).toBeVisible()
	return detail
}

test.beforeAll(async () => {
	admin = await adminContext()
	anon = await request.newContext({
		baseURL: BASE_URL,
		storageState: { cookies: [], origins: [] },
	})
	siteA = await startHostPage()
	siteB = await startHostPage()

	const created = await admin.post(`${API}/dashboard`, {
		data: { name: `Embed admin e2e ${STAMP}` },
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	const dash = (await created.json()).dashboard
	dashboard = { id: Number(dash.id), uuid: String(dash.uuid) }
	const widget = await admin.post(`${API}/dashboard/${dashboard.id}/widgets`, {
		data: {
			widgetId: 'text',
			gridX: 0,
			gridY: 0,
			gridWidth: 6,
			gridHeight: 2,
			content: { text: TEXT_MARKER },
		},
	})
	expect(widget.status(), await widget.text()).toBe(201)
	await publishForRecipients(admin, dashboard.id)
})

test.afterAll(async () => {
	// The telemetry switch is instance-wide: leave it on whatever happened.
	await admin
		?.put(`${API}/embed-settings/telemetry`, { data: { enabled: true } })
		.catch(() => undefined)
	for (const id of issuedIds) {
		await admin.post(`${API}/embed-tokens/${id}/revoke`, {
			data: { reason: 'no_longer_needed' },
		})
	}
	if (dashboard) {
		await admin.delete(`${API}/dashboard/${dashboard.id}`)
	}
	for (const site of [siteA, siteB]) {
		if (site) {
			await new Promise<void>((resolve) => site.server.close(() => resolve()))
		}
	}
	await anon?.dispose()
	await admin?.dispose()
})

// @e2e embedded-analytics::38-admin-ui-displays-csp-header-preview
// @e2e embedded-analytics::33-multiple-allowed-origins
test('the CSP preview follows the sites an admin lists, and both sites may frame the token', async ({
	page,
	context,
	browser,
}) => {
	await context.grantPermissions(['clipboard-read', 'clipboard-write'], {
		origin: BASE_URL,
	})
	const name = `e2e two sites ${STAMP}`
	const query = new URLSearchParams({
		tab: 'embeds',
		embedType: 'dashboard',
		embedId: String(dashboard?.uuid),
		embedDashboard: String(dashboard?.id),
	})
	await page.goto(`${SETTINGS_PAGE}?${query}#embeds`)
	const form = page.locator('[data-test="embed-token-form"]')
	await expect(form).toBeVisible({ timeout: 30_000 })
	await form.getByLabel('Name', { exact: true }).fill(name)

	const origin = form.getByLabel('Origin, e.g. https://www.example.com')
	const add = form.getByRole('button', { name: 'Add', exact: true })
	await origin.fill(siteA.origin)
	await add.click()

	await form.getByRole('button', { name: 'Preview CSP header' }).click()
	const csp = form.locator('[data-test="embed-token-csp"]')
	await expect(csp).toHaveText(
		`Content-Security-Policy: frame-ancestors ${siteA.origin}`,
	)

	// The preview is live: a second site joins the header as it is added.
	await origin.fill(siteB.origin)
	await add.click()
	const header = `Content-Security-Policy: frame-ancestors ${siteA.origin} ${siteB.origin}`
	await expect(csp).toHaveText(header)

	const copy = form.locator('[data-test="embed-token-csp-copy"]')
	await copy.click()
	await expect(copy).toHaveText('Copied')
	expect(
		await page.evaluate(() => navigator.clipboard.readText()),
		'the copied header is the preview',
	).toBe(header)

	// Removing a site takes it out of the preview again.
	await form.getByRole('button', { name: `Remove ${siteB.origin}` }).click()
	await expect(csp).toHaveText(
		`Content-Security-Policy: frame-ancestors ${siteA.origin}`,
	)
	await origin.fill(siteB.origin)
	await add.click()
	await expect(csp).toHaveText(header)

	await form.getByRole('button', { name: 'Create token' }).click()
	const jwtBox = page.locator('[data-test="embed-token-jwt"]')
	await expect(jwtBox).toBeVisible({ timeout: 30_000 })
	const jwt = (await jwtBox.textContent())?.trim() ?? ''
	expect(jwt).toMatch(/^[\w-]+\.[\w-]+\.[\w-]+$/)
	const record = (await listTokens()).find((token) => token.name === name)
	expect(record, 'the token is saved').toBeTruthy()
	issuedIds.push(String(record?.id))
	expect(record?.hostOrigins).toEqual([siteA.origin, siteB.origin])

	// 3.3: the render route names both sites, and each one may frame it.
	const rendered = await anon.get(
		`${embedPath()}?token=${encodeURIComponent(jwt)}`,
		{
			headers: { Referer: `${siteB.origin}/` },
		},
	)
	expect(rendered.status()).toBe(200)
	// Nextcloud keeps 'self' in front; both sites follow it.
	const ancestors =
		(rendered.headers()['content-security-policy'] ?? '')
			.match(/frame-ancestors ([^;]*)/)?.[1]
			.split(' ') ?? []
	expect(ancestors).toEqual(expect.arrayContaining([siteA.origin, siteB.origin]))
	await viewOnSite(browser, siteA, renderUrl(jwt))
	await viewOnSite(browser, siteB, renderUrl(jwt))
})

// @e2e embedded-analytics::91-revocation-via-admin-ui
// @e2e embedded-analytics::92-revocation-persisted-in-token-record
test('an admin revokes a token in its dialog with a reason and notes, and it stays revoked', async ({
	page,
}) => {
	const name = `e2e revoke ${STAMP}`
	const token = await issueToken(name)
	const notes = 'The site moved the dashboard in-house'

	const detail = await openTokenDetail(page, name)
	await expect(
		detail.locator('[data-test="embed-token-status-active"]'),
	).toBeVisible()
	await detail.locator('[data-test="embed-token-revoke"]').click()

	const dialog = page.getByRole('dialog', { name: 'Revoke embed token' })
	await expect(dialog).toBeVisible()
	await expect(dialog).toContainText(`Revoke ${name}?`)
	await expect(dialog.getByRole('button', { name: 'Cancel' })).toBeVisible()

	// The reasons the scenario lists, in the dialog's dropdown.
	await dialog.locator('.vs__dropdown-toggle').click()
	const options = page.locator('.vs__dropdown-menu [role="option"]')
	if ((await options.count()) === 0) {
		await dialog.getByRole('combobox', { name: 'Reason' }).press('ArrowDown')
	}
	await expect(options).toHaveText([
		'The token was exposed',
		'No longer needed',
		'The embedding site is gone',
		'Other',
	])
	await options.filter({ hasText: 'No longer needed' }).click()
	await dialog.getByLabel('Notes (optional)').fill(notes)

	const posted = page.waitForRequest(
		(req) =>
			req.method() === 'POST'
			&& req.url().endsWith(`/embed-tokens/${token.id}/revoke`),
	)
	await dialog.locator('[data-test="revoke-embed-token-confirm"]').click()
	expect((await posted).postDataJSON()).toEqual({
		reason: 'no_longer_needed',
		notes,
	})
	await expect(dialog).toBeHidden()

	await expect(
		detail.locator('[data-test="embed-token-status-revoked"]'),
	).toBeVisible()
	await expect(detail).toContainText('(No longer needed)')

	// 9.2: the row holds it, so a fresh page shows it revoked as well.
	const record = (await listTokens()).find((item) => item.id === token.id)
	expect(record?.revokedAt).toBeTruthy()
	expect(record?.revocationReason).toBe('no_longer_needed')
	const again = await openTokenDetail(page, name)
	await expect(
		again.locator('[data-test="embed-token-status-revoked"]'),
	).toBeVisible()
	await expect(again).toContainText('(No longer needed)')
	await expect(again.locator('[data-test="embed-token-unrevoke"]')).toBeVisible()
	const refused = await anon.get(
		`${embedPath()}?token=${encodeURIComponent(token.jwt)}`,
	)
	expect(refused.status()).toBe(401)
})

// @e2e embedded-analytics::14-re-issue-token-revoke-create-new
// @e2e embedded-analytics::97-re-issue-new-token-revoke-old
test('re-issuing a token shows a new JWT once, revokes the old one and keeps its settings', async ({
	page,
	browser,
}) => {
	const name = `e2e reissue ${STAMP}`
	const old = await issueToken(name)
	const before = (await listTokens()).find((item) => item.id === old.id)

	const detail = await openTokenDetail(page, name)
	await detail.locator('[data-test="embed-token-reissue"]').click()
	const jwtBox = page.locator('[data-test="embed-token-jwt"]')
	await expect(jwtBox).toBeVisible({ timeout: 30_000 })
	const fresh = (await jwtBox.textContent())?.trim() ?? ''
	expect(fresh).toMatch(/^[\w-]+\.[\w-]+\.[\w-]+$/)
	expect(fresh).not.toBe(old.jwt)
	await page.locator('[data-test="embed-token-issued-done"]').click()
	await expect(jwtBox, 'the new JWT is shown once').toHaveCount(0)

	const tokens = (await listTokens()).filter((item) => item.name === name)
	const oldRecord = tokens.find((item) => item.id === old.id)
	const newRecord = tokens.find((item) => item.id !== old.id)
	expect(newRecord, 'a new token row exists').toBeTruthy()
	issuedIds.push(String(newRecord?.id))
	expect(oldRecord?.revokedAt).toBeTruthy()
	expect(oldRecord?.revocationReason).toBe('re-issued')
	expect(newRecord?.revokedAt ?? null).toBeNull()
	expect(newRecord?.subject).toEqual(before?.subject)
	expect(newRecord?.hostOrigins).toEqual(before?.hostOrigins)
	expect(newRecord?.scope?.mode).toBe(before?.scope?.mode)

	// The list shows both: the old one revoked with Restore, the new one active.
	const table = page.locator('[data-test="embed-token-table"]')
	await expect(
		table.locator(`[data-test="embed-token-row-unrevoke-${old.id}"]`),
	).toBeVisible()
	await expect(
		table.locator(`[data-test="embed-token-row-revoke-${newRecord?.id}"]`),
	).toBeVisible()

	// The old JWT is refused at once; the new one is what the site now uses.
	const refused = await anon.get(
		`${embedPath()}?token=${encodeURIComponent(old.jwt)}`,
	)
	expect(refused.status()).toBe(401)
	await viewOnSite(browser, siteA, renderUrl(fresh))
})

// @e2e embedded-analytics::88-usage-report-in-admin-ui
// @e2e embedded-analytics::89-no-individual-user-identifiers-in-report
// @e2e embedded-analytics::810-org-level-telemetry-kill-switch
test('the usage report counts views per day, site, screen size and browser, and the telemetry switch stops and resumes it', async ({
	page,
	browser,
}) => {
	const name = `e2e usage ${STAMP}`
	const token = await issueToken(name)
	const today = new Date().toISOString().slice(0, 10)

	await viewOnSite(browser, siteA, renderUrl(token.jwt))
	await viewOnSite(browser, siteA, renderUrl(token.jwt))

	let detail = await openTokenDetail(page, name)
	let report = detail.locator('[data-test="embed-usage-report"]')
	await expect(report.locator('[data-test="embed-usage-pageviews"]')).toHaveText(
		'2',
		{ timeout: 30_000 },
	)
	await expect(report.locator('[data-test="embed-usage-by-date"]')).toContainText(
		today,
	)
	await expect(
		report
			.locator('[data-test="embed-usage-by-date"] tr', { hasText: today })
			.locator('.embed-usage-report__count'),
	).toHaveText('2')
	await expect(
		report
			.locator('[data-test="embed-usage-by-browser"] tr', {
				hasText: /Chrome \d+/,
			})
			.locator('.embed-usage-report__count'),
	).toHaveText('2')
	await expect(
		report.locator('[data-test="embed-usage-by-viewport"] th'),
	).toHaveText(['Small', 'Medium', 'Large', 'Unknown'])
	await expect(
		report.locator('[data-test="embed-usage-by-origin"] tr'),
	).toHaveText([
		new RegExp(`^\\s*${siteA.origin.replace(/\./g, '\\.')}\\s*2\\s*$`),
	])

	// 8.9: aggregates only. The rows are days, sites, screen sizes and
	// browsers; no viewer's name, account or address of their own appears.
	const text = (await report.textContent()) ?? ''
	expect(text).not.toMatch(/\b(admin|anonymous)\b/i)
	const days = await report
		.locator('[data-test="embed-usage-by-date"] th')
		.allTextContents()
	expect(days.length).toBeGreaterThan(0)
	for (const day of days) {
		expect(day.trim(), 'the report counts per day, not per view').toMatch(
			/^\d{4}-\d{2}-\d{2}$/,
		)
	}

	// 8.10: the admin switches telemetry off in the Security tab.
	const toggleSwitch = async (on: boolean): Promise<void> => {
		await page.goto('about:blank')
		await page.goto(`${SETTINGS_PAGE}#security`)
		const card = page.locator('[data-test="embed-telemetry-toggle"]')
		await expect(card).toBeVisible({ timeout: 30_000 })
		const input = card.locator('input[type="checkbox"]')
		await expect(input).toBeEnabled({ timeout: 30_000 })
		if ((await input.isChecked()) !== on) {
			await card.getByText('Collect embed usage telemetry').click()
		}
		await expect(input).toBeChecked({ checked: on })
		const saved = page.waitForResponse(
			(res) =>
				res.url().includes('/embed-settings/telemetry')
				&& res.request().method() !== 'GET',
		)
		await card.getByTestId('admin-embed-telemetry-save').click()
		expect((await saved).status()).toBeLessThan(300)
	}

	await toggleSwitch(false)
	await viewOnSite(browser, siteA, renderUrl(token.jwt))
	detail = await openTokenDetail(page, name)
	report = detail.locator('[data-test="embed-usage-report"]')
	await expect(report.locator('[data-test="embed-usage-disabled"]')).toBeVisible({
		timeout: 30_000,
	})
	await expect(
		report.locator('[data-test="embed-usage-pageviews"]'),
		'no view is recorded while off; earlier ones stay',
	).toHaveText('2')

	await toggleSwitch(true)
	await viewOnSite(browser, siteA, renderUrl(token.jwt))
	detail = await openTokenDetail(page, name)
	report = detail.locator('[data-test="embed-usage-report"]')
	await expect(report.locator('[data-test="embed-usage-disabled"]')).toHaveCount(0)
	await expect(
		report.locator('[data-test="embed-usage-pageviews"]'),
		'switching it back on resumes counting',
	).toHaveText('3', { timeout: 30_000 })
})
