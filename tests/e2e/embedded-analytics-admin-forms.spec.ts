/*!
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Embedded analytics, the admin forms in a browser: the token form refuses a
 * malformed or wildcard site, a read-with-interactions token offers its
 * actions and shows its scope in the detail view, the token table shows each
 * token's state with the actions that fit it, a token's rate limit can be
 * changed after it was issued, and the theme form only saves :root CSS.
 *
 * Each test drives Admin settings > Embeds and asserts what the page shows;
 * the API record is read back only to prove the page saved what it showed.
 *
 * Gate-19 @e2e traceability:
 *   @e2e embedded-analytics::13-token-creation-rejects-malformed-hostorigins
 *   @e2e embedded-analytics::34-wildcard-hostorigins-rejected-at-token-creation
 *   @e2e embedded-analytics::48-scope-metadata-visible-in-token-detail-view
 *   @e2e embedded-analytics::99-token-state-visibility
 *   @e2e embedded-analytics::77-rate-limit-policy-updateable-after-token-creation
 *   @e2e embedded-analytics::52-custom-css-restricted-to-root-only
 *   @e2e embedded-analytics::53-custom-css-with-non-root-selector-rejected
 *
 * @spec openspec/specs/embedded-analytics/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL } from './support/baseUrl.ts'
import { adminContext, API, publishForRecipients } from './support/principals.ts'

const SETTINGS_PAGE = `${BASE_URL}/index.php/settings/admin/launchpad`
const STAMP = Date.now().toString(36)
const SITE = 'https://intranet.example.org'

test.describe.configure({ mode: 'serial' })
test.setTimeout(150_000)

/** A token's record as the admin API lists it. */
interface TokenRecord {
	id: string
	name: string
	revokedAt?: string | null
	scope?: { mode: string; allowedActions?: string[]; allowedFilters?: string[] }
	rateLimitPolicy?: { requestsPerMinute: number; burstSize: number } | null
}

let admin: APIRequestContext
let dashboard: { id: number; uuid: string; name: string } | null = null
const issuedIds: string[] = []
const themeIds: string[] = []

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
 * Issue a read token for the seeded dashboard over the admin API.
 *
 * @param name the token's name.
 * @param extra extra fields for the request body.
 * @return the token's id.
 */
async function issueToken(
	name: string,
	extra: Record<string, unknown> = {},
): Promise<string> {
	const res = await admin.post(`${API}/embed-tokens`, {
		data: {
			name,
			subject: { type: 'dashboard', id: dashboard?.uuid },
			scope: { mode: 'read', allowedFilters: [], allowedActions: [] },
			hostOrigins: [SITE],
			...extra,
		},
	})
	const text = await res.text()
	expect(res.status(), `POST /api/embed-tokens: ${text}`).toBe(201)
	const id = String(JSON.parse(text).id)
	issuedIds.push(id)
	return id
}

/**
 * Open Admin settings > Embeds on a fresh load.
 *
 * @param page an admin page.
 * @param query extra query parameters.
 * @return nothing.
 */
async function openEmbeds(
	page: Page,
	query: Record<string, string> = {},
): Promise<void> {
	await page.goto('about:blank')
	await page.goto(
		`${SETTINGS_PAGE}?${new URLSearchParams({ tab: 'embeds', ...query })}#embeds`,
	)
}

/**
 * Open the new-token form preset to the seeded dashboard.
 *
 * @param page an admin page.
 * @return the form.
 */
async function openNewTokenForm(page: Page): Promise<Locator> {
	await openEmbeds(page, {
		embedType: 'dashboard',
		embedId: String(dashboard?.uuid),
		embedDashboard: String(dashboard?.id),
	})
	const form = page.locator('[data-test="embed-token-form"]')
	await expect(form).toBeVisible({ timeout: 30_000 })
	return form
}

/**
 * Open a token's detail view from the token table.
 *
 * @param page an admin page.
 * @param name the token's name.
 * @return the detail view.
 */
async function openTokenDetail(page: Page, name: string): Promise<Locator> {
	await openEmbeds(page)
	const table = page.locator('[data-test="embed-token-table"]')
	await expect(table).toBeVisible({ timeout: 30_000 })
	await table.getByRole('button', { name: `Open ${name}`, exact: true }).click()
	const detail = page.locator('[data-test="embed-token-detail"]')
	await expect(detail.getByRole('heading', { name, exact: true })).toBeVisible()
	return detail
}

/**
 * The value shown beside a term in the detail view's fact list.
 *
 * @param detail the detail view.
 * @param term the term.
 * @return the definition.
 */
function fact(detail: Locator, term: string): Locator {
	return detail
		.locator('dt', { hasText: new RegExp(`^\\s*${term}\\s*$`) })
		.locator('xpath=following-sibling::dd[1]')
}

test.beforeAll(async () => {
	admin = await adminContext()
	const name = `Embed forms e2e ${STAMP}`
	const created = await admin.post(`${API}/dashboard`, { data: { name } })
	expect(created.status(), await created.text()).toBeLessThan(300)
	const dash = (await created.json()).dashboard
	dashboard = { id: Number(dash.id), uuid: String(dash.uuid), name }
	const widget = await admin.post(`${API}/dashboard/${dashboard.id}/widgets`, {
		data: {
			widgetId: 'text',
			gridX: 0,
			gridY: 0,
			gridWidth: 6,
			gridHeight: 2,
			content: { text: `Embed forms ${STAMP}` },
		},
	})
	expect(widget.status(), await widget.text()).toBe(201)
	await publishForRecipients(admin, dashboard.id)
})

test.afterAll(async () => {
	for (const id of issuedIds) {
		await admin.post(`${API}/embed-tokens/${id}/revoke`, {
			data: { reason: 'no_longer_needed' },
		})
	}
	for (const id of themeIds) {
		await admin.delete(`${API}/tenant-themes/${id}?force=true`)
	}
	if (dashboard) {
		await admin.delete(`${API}/dashboard/${dashboard.id}`)
	}
	await admin?.dispose()
})

// @e2e embedded-analytics::13-token-creation-rejects-malformed-hostorigins
// @e2e embedded-analytics::34-wildcard-hostorigins-rejected-at-token-creation
test('the token form refuses a malformed site and a wildcard, and creates no token without a valid site', async ({
	page,
}) => {
	const name = `e2e bad origins ${STAMP}`
	const form = await openNewTokenForm(page)
	await form.getByLabel('Name', { exact: true }).fill(name)
	const origin = form.getByLabel('Origin, e.g. https://www.example.com')
	const add = form.getByRole('button', { name: 'Add', exact: true })
	const origins = form.locator('[data-test="embed-token-origins"] li')

	// 1.3: an origin without a scheme is refused with the reason, and not listed.
	await origin.fill('invalid-origin-missing-scheme')
	await add.click()
	await expect(
		form.getByText(
			'An origin is a scheme and a host, e.g. https://www.example.com, without a path.',
		),
	).toBeVisible()
	await expect(origins).toHaveCount(0)

	// A path is not an origin either.
	await origin.fill('https://www.example.com/dashboards')
	await add.click()
	await expect(
		form.getByText(
			'An origin is a scheme and a host, e.g. https://www.example.com, without a path.',
		),
	).toBeVisible()
	await expect(origins).toHaveCount(0)

	// 3.4: a wildcard is refused with its own reason.
	await origin.fill('*')
	await add.click()
	await expect(
		form.getByText('Wildcards are not allowed; list each site.'),
	).toBeVisible()
	await expect(origins).toHaveCount(0)

	// Without a valid site the form does not submit, and no token exists.
	await form.getByRole('button', { name: 'Create token' }).click()
	await expect(
		form.getByText('Add at least one site that may embed it.'),
	).toBeVisible()
	await expect(page.locator('[data-test="embed-token-jwt"]')).toHaveCount(0)
	expect(
		(await listTokens()).some((token) => token.name === name),
		'no token was created',
	).toBe(false)

	// A valid origin clears the message and joins the list.
	await origin.fill('https://www.example.com')
	await add.click()
	await expect(origins).toHaveCount(1)
	await expect(origins.first().locator('code')).toHaveText(
		'https://www.example.com',
	)
	await expect(
		form.getByText('Wildcards are not allowed; list each site.'),
	).toHaveCount(0)
})

// @e2e embedded-analytics::48-scope-metadata-visible-in-token-detail-view
test('a read-with-interactions token offers its actions in the form and shows its scope in the detail view', async ({
	page,
}) => {
	const name = `e2e scope ${STAMP}`
	const form = await openNewTokenForm(page)
	await form.getByLabel('Name', { exact: true }).fill(name)

	// Read only shows no action choices.
	await expect(form.getByRole('radio', { name: 'Read only' })).toBeChecked()
	for (const label of ['Change filters', 'Drill down', 'Export data']) {
		await expect(form.getByRole('checkbox', { name: label })).toHaveCount(0)
	}
	await form.getByText('Read with interactions', { exact: true }).click()
	await expect(
		form.getByRole('radio', { name: 'Read with interactions' }),
	).toBeChecked()
	// One checkbox per available action.
	await expect(
		form.getByRole('checkbox', { name: 'Change filters' }),
	).toBeVisible()
	await expect(form.getByRole('checkbox', { name: 'Drill down' })).toBeVisible()
	await expect(form.getByRole('checkbox', { name: 'Export data' })).toBeVisible()
	await form.getByText('Export data', { exact: true }).click()
	await expect(form.getByRole('checkbox', { name: 'Export data' })).toBeChecked()
	await form
		.getByLabel('Filters viewers may change, comma-separated')
		.fill('status, periode')

	await form.getByLabel('Origin, e.g. https://www.example.com').fill(SITE)
	await form.getByRole('button', { name: 'Add', exact: true }).click()
	await form.getByRole('button', { name: 'Create token' }).click()
	await expect(page.locator('[data-test="embed-token-jwt"]')).toBeVisible({
		timeout: 30_000,
	})

	const record = (await listTokens()).find((token) => token.name === name)
	expect(record, 'the token is saved').toBeTruthy()
	issuedIds.push(String(record?.id))
	expect(record?.scope?.mode).toBe('read-with-interactions')
	expect(record?.scope?.allowedActions).toEqual(['export'])
	expect(record?.scope?.allowedFilters).toEqual(['status', 'periode'])

	const detail = await openTokenDetail(page, name)
	await expect(fact(detail, 'Scope')).toHaveText('Read with interactions: export')
	await expect(fact(detail, 'Sites')).toHaveText('intranet.example.org')

	// A read-only token's scope reads as such.
	const readName = `e2e scope read ${STAMP}`
	await issueToken(readName)
	const readDetail = await openTokenDetail(page, readName)
	await expect(fact(readDetail, 'Scope')).toHaveText('Read only')
})

// @e2e embedded-analytics::99-token-state-visibility
test('the token table shows each token with its state and the actions that fit it', async ({
	page,
}) => {
	const activeName = `e2e state active ${STAMP}`
	const revokedName = `e2e state revoked ${STAMP}`
	const activeId = await issueToken(activeName)
	const revokedId = await issueToken(revokedName)
	const revoked = await admin.post(`${API}/embed-tokens/${revokedId}/revoke`, {
		data: { reason: 'no_longer_needed' },
	})
	expect(revoked.status(), await revoked.text()).toBeLessThan(300)

	await openEmbeds(page)
	const table = page.locator('[data-test="embed-token-table"]')
	await expect(table).toBeVisible({ timeout: 30_000 })
	await expect(table.locator('thead th')).toHaveText([
		'Name',
		'Shows',
		'Website',
		'Expires',
		'Status',
		'Actions',
	])

	const active = table.locator(`[data-test="embed-token-row-${activeId}"]`)
	const activeCells = active.locator('td')
	await expect(activeCells.nth(0)).toHaveText(activeName)
	await expect(activeCells.nth(1)).toHaveText(`Dashboard ${dashboard?.name}`)
	await expect(activeCells.nth(2)).toHaveText('intranet.example.org')
	await expect(activeCells.nth(3)).toHaveText('Never')
	await expect(activeCells.nth(4)).toHaveText('Active')
	await expect(
		active.getByRole('button', { name: 'Edit', exact: true }),
	).toBeVisible()
	await expect(
		active.getByRole('button', { name: 'Revoke', exact: true }),
	).toBeVisible()
	await expect(
		active.getByRole('button', { name: 'Restore', exact: true }),
	).toHaveCount(0)

	// A revoked token says so and offers only Restore (soft revoke).
	const gone = table.locator(`[data-test="embed-token-row-${revokedId}"]`)
	await expect(gone.locator('td').nth(0)).toHaveText(revokedName)
	await expect(gone.locator('td').nth(4)).toHaveText('Revoked')
	await expect(
		gone.getByRole('button', { name: 'Restore', exact: true }),
	).toBeVisible()
	await expect(
		gone.getByRole('button', { name: 'Edit', exact: true }),
	).toHaveCount(0)
	await expect(
		gone.getByRole('button', { name: 'Revoke', exact: true }),
	).toHaveCount(0)

	// Its detail view names when it was revoked, and the active one has no such line.
	await gone
		.getByRole('button', { name: `Open ${revokedName}`, exact: true })
		.click()
	const detail = page.locator('[data-test="embed-token-detail"]')
	await expect(fact(detail, 'Status')).toHaveText('Revoked')
	await expect(fact(detail, 'Revoked')).toContainText(/\d{4}-\d{2}-\d{2}/)
	await expect(fact(detail, 'Created')).toContainText(/\d{4}-\d{2}-\d{2}/)
	const activeDetail = await openTokenDetail(page, activeName)
	await expect(fact(activeDetail, 'Status')).toHaveText('Active')
	await expect(
		activeDetail.locator('dt', { hasText: /^\s*Revoked\s*$/ }),
	).toHaveCount(0)
})

// @e2e embedded-analytics::77-rate-limit-policy-updateable-after-token-creation
test("an admin changes a token's rate limit after it was issued, and the form shows the new limit", async ({
	page,
}) => {
	const name = `e2e rate limit ${STAMP}`
	const id = await issueToken(name, {
		rateLimitPolicy: { requestsPerMinute: 60, burstSize: 10 },
	})

	const detail = await openTokenDetail(page, name)
	await detail.getByRole('button', { name: 'Edit', exact: true }).click()
	const form = page.locator('[data-test="embed-token-form"]')
	await expect(form).toBeVisible()
	const rpm = form.getByLabel('Requests per minute')
	const burst = form.getByLabel('Burst size')
	await expect(rpm).toHaveValue('60')
	await expect(burst).toHaveValue('10')
	await rpm.fill('120')
	await burst.fill('15')
	const saved = page.waitForResponse(
		(res) =>
			res.url().includes(`/embed-tokens/${id}`)
			&& res.request().method() === 'PUT',
	)
	await form.getByRole('button', { name: 'Save', exact: true }).click()
	expect((await saved).status()).toBe(200)

	const record = (await listTokens()).find(
		(token) => token.id === id || String(token.id) === id,
	)
	expect(record?.rateLimitPolicy).toEqual({
		requestsPerMinute: 120,
		burstSize: 15,
	})

	// A fresh load shows the new limit in the form.
	const again = await openTokenDetail(page, name)
	await again.getByRole('button', { name: 'Edit', exact: true }).click()
	await expect(
		page
			.locator('[data-test="embed-token-form"]')
			.getByLabel('Requests per minute'),
	).toHaveValue('120')
	await expect(
		page.locator('[data-test="embed-token-form"]').getByLabel('Burst size'),
	).toHaveValue('15')
})

// @e2e embedded-analytics::53-custom-css-with-non-root-selector-rejected
// @e2e embedded-analytics::52-custom-css-restricted-to-root-only
test('the theme form refuses CSS outside :root and saves :root rules', async ({
	page,
}) => {
	const name = `e2e css theme ${STAMP}`
	await openEmbeds(page)
	await page.locator('[data-test="tenant-theme-new"]').click()
	const form = page.locator('[data-test="tenant-theme-form"]')
	await expect(form).toBeVisible({ timeout: 30_000 })
	await form.getByLabel('Name', { exact: true }).fill(name)
	const css = form.getByLabel('Custom CSS, :root rules only')
	const save = form.locator('[data-test="tenant-theme-save"]')

	// 5.3: a selector outside :root is named as a problem and cannot be saved.
	await css.fill('.widget-title { color: red; }')
	await expect(
		form.getByText('Custom CSS may only set :root rules.'),
	).toBeVisible()
	await expect(save).toBeDisabled()
	// Mixing a :root rule with another selector is refused too.
	await css.fill(':root { --spacing: 8px; } .widget-title { color: red; }')
	await expect(
		form.getByText('Custom CSS may only set :root rules.'),
	).toBeVisible()
	await expect(save).toBeDisabled()

	// 5.2: :root rules only are accepted and saved.
	await css.fill(':root { --spacing: 8px; }')
	await expect(form.getByText('Custom CSS may only set :root rules.')).toHaveCount(
		0,
	)
	await expect(save).toBeEnabled()
	const saved = page.waitForResponse(
		(res) =>
			res.url().includes('/tenant-themes')
			&& res.request().method() === 'POST',
	)
	await save.click()
	const response = await saved
	expect(response.status(), await response.text()).toBe(201)
	await expect(page.getByText('Theme saved.', { exact: true })).toBeVisible()
	await expect(form).toHaveCount(0)

	const themes = await admin.get(`${API}/tenant-themes`)
	expect(themes.status()).toBe(200)
	const body = await themes.json()
	const list = (body.results ?? body) as Array<{
		id: string
		name: string
		customCss?: string
	}>
	const theme = list.find((item) => item.name === name)
	expect(theme, 'the theme is saved').toBeTruthy()
	themeIds.push(String(theme?.id))
	expect(theme?.customCss).toBe(':root { --spacing: 8px; }')
	await expect(
		page.locator(`[data-test="tenant-theme-row-${theme?.id}"]`),
	).toContainText(name)
})
