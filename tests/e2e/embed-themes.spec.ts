/*
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Embed themes as a shared resource, in a browser: two tokens on one theme
 * show the same brand on the embedding site, an admin's edit of that theme
 * in Admin settings reaches both, and a token without a theme renders with
 * the platform's own colours.
 *
 * Gate-19 @e2e traceability:
 *   @e2e embedded-analytics::57-multiple-tokens-can-share-a-theme
 *   @e2e embedded-analytics::54-no-theme-uses-platform-default
 *   @e2e embedded-analytics::55-theme-logo-displayed-in-embed-header
 *   @e2e embedded-analytics::56-theme-inheritance-in-admin-ui
 *
 * @spec openspec/specs/embedded-analytics/spec.md
 */

import type { APIRequestContext, Browser } from '@playwright/test'
import type { Server } from 'node:http'
import type { AddressInfo } from 'node:net'

import { expect, request, test } from '@playwright/test'
import { createServer } from 'node:http'
import { BASE_URL } from './support/baseUrl.ts'
import { adminContext, API, publishForRecipients } from './support/principals.ts'

const APP = '/index.php/apps/launchpad'
const SETTINGS_PAGE = `${BASE_URL}/index.php/settings/admin/launchpad`
const STAMP = Date.now().toString(36)
const TEXT_MARKER = `Embed theme marker ${STAMP}`
const THEME_NAME = `e2e shared theme ${STAMP}`

/** The first brand; text and primary pass 4.5:1 on the surface. */
const BRAND = {
	'--c-primary': '#0b3d91',
	'--c-surface': '#fdf6e3',
	'--c-text': '#1a1a1a',
	'--c-border': '#8a8a8a',
}
/** The primary colour the admin changes the theme to. */
const NEW_PRIMARY = '#7a1f5c'

test.describe.configure({ mode: 'serial' })
test.setTimeout(150_000)

let admin: APIRequestContext
let dashboard: { id: number; uuid: string } | null = null
let themeId: string | null = null
let logoThemeId: string | null = null
let server: Server
let site = ''
const issuedIds: string[] = []

/**
 * Issue a token for the seeded dashboard, framed by the test site.
 *
 * @param tenantThemeId the theme, or null for none.
 * @return the JWT.
 */
async function issueToken(tenantThemeId: string | null): Promise<string> {
	const res = await admin.post(`${API}/embed-tokens`, {
		data: {
			name: `e2e theme token ${STAMP} ${issuedIds.length}`,
			subject: { type: 'dashboard', id: dashboard?.uuid },
			scope: { mode: 'read', allowedFilters: [], allowedActions: [] },
			hostOrigins: [site],
			tenantThemeId,
		},
	})
	const text = await res.text()
	expect(res.status(), `POST /api/embed-tokens: ${text}`).toBe(201)
	const body = JSON.parse(text)
	issuedIds.push(String(body.id))
	return String(body.jwt)
}

/**
 * Open the test site framing the dashboard with a token, and read the
 * colours the embed paints with.
 *
 * @param browser the browser.
 * @param jwt the token.
 * @return the :root primary and surface, and the widget's colours.
 */
async function brandOnSite(
	browser: Browser,
	jwt: string,
): Promise<Record<string, string>> {
	const context = await browser.newContext({
		storageState: { cookies: [], origins: [] },
	})
	try {
		const page = await context.newPage()
		const src = `${BASE_URL}${APP}/embed/dashboard/${dashboard?.uuid}?token=${encodeURIComponent(jwt)}`
		await page.goto(`${site}/?src=${encodeURIComponent(src)}`)
		const frame = page.frameLocator('#embed')
		const widget = frame.locator('.public-share-view__widget', {
			hasText: TEXT_MARKER,
		})
		await expect(widget).toBeVisible({ timeout: 30_000 })
		const root = await frame.locator('html').evaluate((el) => {
			const style = getComputedStyle(el)
			return {
				primary: style.getPropertyValue('--c-primary').trim(),
				surface: style.getPropertyValue('--c-surface').trim(),
			}
		})
		const painted = await widget.evaluate((el) => {
			const style = getComputedStyle(el)
			return { color: style.color, background: style.backgroundColor }
		})
		return { ...root, ...painted }
	} finally {
		await context.close()
	}
}

test.beforeAll(async () => {
	admin = await adminContext()
	server = createServer((req, res) => {
		const url = new URL(req.url ?? '/', 'http://127.0.0.1')
		const src = (url.searchParams.get('src') ?? '')
			.replace(/&/g, '&amp;')
			.replace(/"/g, '&quot;')
		res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' })
		res.end(
			`<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Site</title></head><body><iframe id="embed" title="Embedded dashboard" width="900" height="700" src="${src}"></iframe></body></html>`,
		)
	})
	await new Promise<void>((resolve) => server.listen(0, '127.0.0.1', resolve))
	site = `http://127.0.0.1:${(server.address() as AddressInfo).port}`

	const created = await admin.post(`${API}/dashboard`, {
		data: { name: `Embed theme e2e ${STAMP}` },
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

	const theme = await admin.post(`${API}/tenant-themes`, {
		data: { name: THEME_NAME, cssVariables: BRAND },
	})
	expect(theme.status(), await theme.text()).toBeLessThan(300)
	themeId = String((await theme.json()).id)
})

test.afterAll(async () => {
	for (const id of issuedIds) {
		await admin.post(`${API}/embed-tokens/${id}/revoke`, {
			data: { reason: 'no_longer_needed' },
		})
	}
	for (const id of [themeId, logoThemeId]) {
		if (id) {
			await admin.delete(`${API}/tenant-themes/${id}?force=true`)
		}
	}
	if (dashboard) {
		await admin.delete(`${API}/dashboard/${dashboard.id}`)
	}
	if (server) {
		await new Promise<void>((resolve) => server.close(() => resolve()))
	}
	await admin?.dispose()
})

// @e2e embedded-analytics::57-multiple-tokens-can-share-a-theme
test('two tokens on one theme show the same brand, and an edit of the theme reaches both', async ({
	page,
	browser,
}) => {
	const first = await issueToken(themeId)
	const second = await issueToken(themeId)

	const brand = {
		primary: BRAND['--c-primary'],
		surface: BRAND['--c-surface'],
		color: 'rgb(26, 26, 26)',
		background: 'rgb(253, 246, 227)',
	}
	expect(await brandOnSite(browser, first)).toEqual(brand)
	expect(await brandOnSite(browser, second)).toEqual(brand)

	// One theme, used by both: the theme list counts two tokens on it.
	await page.goto(`${SETTINGS_PAGE}?tab=embeds#embeds`)
	const row = page.locator(`[data-test="tenant-theme-row-${themeId}"]`)
	await expect(row).toBeVisible({ timeout: 30_000 })
	await expect(row.locator('td').nth(4)).toHaveText('2')

	// The admin changes the primary colour once, in the theme itself.
	await row.locator(`[data-test="tenant-theme-edit-${themeId}"]`).click()
	const form = page.locator('[data-test="tenant-theme-form"]')
	await expect(form).toBeVisible()
	const primary = form.getByLabel('Primary colour (--c-primary)')
	await primary.fill(NEW_PRIMARY)
	const saved = page.waitForResponse(
		(res) =>
			res.url().includes(`/tenant-themes/${themeId}`)
			&& res.request().method() !== 'GET',
	)
	await form.locator('[data-test="tenant-theme-save"]').click()
	expect((await saved).status()).toBeLessThan(300)
	await expect(row).toContainText(NEW_PRIMARY)

	// Both embeds show the new colour on their next load; nothing was copied per token.
	expect((await brandOnSite(browser, first)).primary).toBe(NEW_PRIMARY)
	expect((await brandOnSite(browser, second)).primary).toBe(NEW_PRIMARY)
	const themes = await admin.get(`${API}/tenant-themes`)
	const ours = ((await themes.json()).results as Array<{ name: string }>).filter(
		(theme) => theme.name === THEME_NAME,
	)
	expect(ours, 'the theme stays one record').toHaveLength(1)
})

// @e2e embedded-analytics::54-no-theme-uses-platform-default
test('a token without a theme renders with the platform colours, without a theme override', async ({
	browser,
}) => {
	const plain = await issueToken(null)
	const anon = await request.newContext({
		baseURL: BASE_URL,
		storageState: { cookies: [], origins: [] },
	})
	try {
		const html = await (
			await anon.get(
				`${APP}/embed/dashboard/${dashboard?.uuid}?token=${encodeURIComponent(plain)}`,
			)
		).text()
		expect(html, 'no tenant :root block is injected').not.toContain(
			'--c-primary:',
		)
	} finally {
		await anon.dispose()
	}

	const painted = await brandOnSite(browser, plain)
	expect(painted.primary).not.toBe(BRAND['--c-primary'])
	expect(painted.primary).not.toBe(NEW_PRIMARY)
	expect(painted.background, 'not the tenant surface').not.toBe(
		'rgb(253, 246, 227)',
	)
})

// @e2e embedded-analytics::55-theme-logo-displayed-in-embed-header
test('a theme with a logo heads the embed with it in a bare header; a token without one has no header', async ({
	browser,
}) => {
	const name = `Gemeente Zeist ${STAMP}`
	const logoUrl = 'https://www.zeist.nl/logo.svg'
	const theme = await admin.post(`${API}/tenant-themes`, {
		data: { name, cssVariables: BRAND, logoUrl },
	})
	expect(theme.status(), await theme.text()).toBeLessThan(300)
	logoThemeId = String((await theme.json()).id)

	/**
	 * Open the test site framing the dashboard and return the embed's frame.
	 *
	 * @param jwt the token.
	 * @return the context (the caller closes it) and the frame.
	 */
	const frameOnSite = async (jwt: string) => {
		const context = await browser.newContext({
			storageState: { cookies: [], origins: [] },
		})
		const page = await context.newPage()
		const src = `${BASE_URL}${APP}/embed/dashboard/${dashboard?.uuid}?token=${encodeURIComponent(jwt)}`
		await page.goto(`${site}/?src=${encodeURIComponent(src)}`)
		const frame = page.frameLocator('#embed')
		await expect(
			frame.locator('.public-share-view__widget', { hasText: TEXT_MARKER }),
		).toBeVisible({ timeout: 30_000 })
		return { context, frame }
	}

	const branded = await frameOnSite(await issueToken(logoThemeId))
	try {
		const header = branded.frame.locator('.embed-header')
		await expect(header).toHaveCount(1)
		const logo = header.locator('img.embed-logo')
		await expect(logo).toHaveAttribute('src', logoUrl)
		await expect(logo).toHaveAttribute('alt', name)
		// Minimal: the logo and nothing else, so no chrome, navigation or user menu.
		await expect(header.locator('*')).toHaveCount(1)
		await expect(
			branded.frame.locator('nav, #header, .header-menu, #user-menu'),
		).toHaveCount(0)
		// The header heads the page, above the subject.
		const order = await branded.frame
			.locator('#app-embed')
			.evaluate((el) =>
				Array.from(el.children).map((child) => child.className || child.id),
			)
		expect(order[0]).toBe('embed-header')
	} finally {
		await branded.context.close()
	}

	// The shared theme has no logo: its embed has no header.
	const plain = await frameOnSite(await issueToken(themeId))
	try {
		await expect(plain.frame.locator('.embed-header')).toHaveCount(0)
	} finally {
		await plain.context.close()
	}
})

// @e2e embedded-analytics::56-theme-inheritance-in-admin-ui
test('choosing a theme in the new-token form previews its name, colours, logo and CSS variables', async ({
	page,
}) => {
	const name = `Gemeente Zeist preview ${STAMP}`
	const logoUrl = 'https://www.zeist.nl/logo.svg'
	const theme = await admin.post(`${API}/tenant-themes`, {
		data: { name, cssVariables: BRAND, logoUrl },
	})
	expect(theme.status(), await theme.text()).toBeLessThan(300)
	const previewThemeId = String((await theme.json()).id)
	try {
		const query = new URLSearchParams({
			tab: 'embeds',
			embedType: 'dashboard',
			embedId: String(dashboard?.uuid),
			embedDashboard: String(dashboard?.id),
		})
		await page.goto(`${SETTINGS_PAGE}?${query}#embeds`)
		const form = page.locator('[data-test="embed-token-form"]')
		await expect(form).toBeVisible({ timeout: 30_000 })
		await expect(
			form.locator('[data-test="embed-token-theme-preview"]'),
		).toHaveCount(0)

		await form.locator('[data-test="embed-token-theme"]').click()
		await page
			.getByRole('option')
			.filter({ hasText: new RegExp(`^\\s*${name}\\s*$`) })
			.click()

		const preview = form.locator('[data-test="embed-token-theme-preview"]')
		await expect(
			preview.locator('[data-test="embed-token-theme-preview-name"]'),
		).toHaveText(name)
		for (const [variable, label] of [
			['--c-primary', 'Primary colour'],
			['--c-surface', 'Surface colour'],
			['--c-text', 'Text colour'],
		]) {
			const swatch = preview.locator(
				`[data-test="embed-token-theme-swatch-${variable}"]`,
			)
			await expect(swatch).toContainText(label)
			await expect(swatch).toContainText(BRAND[variable as keyof typeof BRAND])
			// The swatch paints the colour itself, not only its code.
			const painted = await swatch
				.locator('span')
				.first()
				.evaluate((el) => getComputedStyle(el).backgroundColor)
			const hex = BRAND[variable as keyof typeof BRAND]
			const rgb = `rgb(${parseInt(hex.slice(1, 3), 16)}, ${parseInt(hex.slice(3, 5), 16)}, ${parseInt(hex.slice(5, 7), 16)})`
			expect(painted).toBe(rgb)
		}
		await expect(
			preview.locator('[data-test="embed-token-theme-logo"]'),
		).toHaveAttribute('src', logoUrl)

		const toggle = preview.getByRole('button', { name: 'CSS variables' })
		await expect(toggle).toHaveAttribute('aria-expanded', 'false')
		await toggle.click()
		await expect(toggle).toHaveAttribute('aria-expanded', 'true')
		await expect(
			preview.locator('[data-test="embed-token-theme-css"]'),
		).toHaveText(
			Object.entries(BRAND)
				.map(([variable, value]) => `${variable}: ${value};`)
				.join('\n'),
		)
	} finally {
		await admin.delete(`${API}/tenant-themes/${previewThemeId}?force=true`)
	}
})
