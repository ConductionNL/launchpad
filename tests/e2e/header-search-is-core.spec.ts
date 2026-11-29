/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e for header-search-is-core: LaunchPad leaves the top bar's
 * search field to Nextcloud, so the field on /apps/launchpad/start has the
 * same box, icon and label as on /apps/deck/upcoming, typing opens
 * Nextcloud's own search dialog on both pages, and a dashboard is found and
 * opened from Deck through LaunchPad's unified search provider.
 *
 * Nothing is stubbed: the dashboard is seeded through the real API (named
 * "Permits team <run>" so the query is unique on a shared instance) and
 * removed afterwards. Deck is enabled through the provisioning API when it is
 * installed but off; an instance without Deck skips the Deck comparisons.
 *
 * Gate-19 @e2e traceability:
 *   @e2e nc-unified-search-integration::the-same-field-on-launchpad-and-on-deck
 *   @e2e nc-unified-search-integration::typing-opens-nextclouds-search-dialog-on-launchpad
 *   @e2e nc-unified-search-integration::a-dashboard-found-from-deck
 *   @e2e nc-unified-search-integration::the-same-results-on-launchpad
 *
 * @spec openspec/changes/header-search-is-core/specs/nc-unified-search-integration/spec.md#requirement-req-srch-014-launchpad-leaves-the-top-bars-search-field-to-nextcloud
 * @spec openspec/changes/header-search-is-core/specs/nc-unified-search-integration/spec.md#requirement-req-srch-015-dashboards-and-widgets-are-found-from-every-page-through-nextclouds-search
 */
import type { APIRequestContext, Locator, Page } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, request, test } from '@playwright/test'
import { BASE_URL } from './support/baseUrl.ts'
import {
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'

const ADMIN = {
	user: process.env.NEXTCLOUD_USER || 'admin',
	pass: process.env.NEXTCLOUD_PASS || 'admin',
}

const RUN = Date.now()
const LAUNCHPAD = '/index.php/apps/launchpad/start'
const DECK = '/index.php/apps/deck/upcoming'
const PROVIDER_SEARCH = '/ocs/v2.php/search/providers/launchpad/search'
/** Core's search button in the top bar (Nextcloud 31+), with older fallbacks. */
const CORE_FIELD = '.unified-search-menu .unified-search-input__button, .unified-search-input__button, #unified-search button'
const QUERY = `team ${RUN}`

let api: APIRequestContext
let seeded: SeededDashboard | null = null
let deckAvailable = false

test.describe.configure({ mode: 'serial' })
test.use({ viewport: { width: 1440, height: 900 } })

test.beforeAll(async () => {
	api = await request.newContext({
		baseURL: BASE_URL,
		httpCredentials: { username: ADMIN.user, password: ADMIN.pass },
		extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
	})
	seeded = await seedActiveDashboard(api, `Permits team ${RUN}`)
	// Deck is the "any other app" page of the board; enable it when it is installed but off.
	await api.post('/ocs/v1.php/cloud/apps/deck')
	const deck = await api.get(DECK)
	deckAvailable = deck.status() === 200
})

test.afterAll(async () => {
	await removeSeededDashboard(api, seeded)
	await api?.dispose()
})

type FieldLook = {
	width: number
	height: number
	radius: string
	borderWidth: string
	borderStyle: string
	borderColor: string
	fill: string
	hasIcon: boolean
	labelSize: string
	labelColor: string
}

/**
 * Open a page and read the top bar's search field as it is drawn.
 *
 * @param page the logged-in page.
 * @param url the page to open.
 * @return the field's box, border, fill, icon and label type.
 */
async function fieldOn(page: Page, url: string): Promise<FieldLook> {
	await page.goto(url)
	const field = page.locator(CORE_FIELD).first()
	await expect(field).toBeVisible({ timeout: 20_000 })
	// REQ-SRCH-014: LaunchPad adds nothing to the header.
	await expect(page.locator('.lp-header-search-field')).toHaveCount(0)
	await expect(page.locator('.lp-header-search-host')).toHaveCount(0)
	return field.evaluate((el) => {
		const style = getComputedStyle(el)
		const rect = el.getBoundingClientRect()
		const label = Array.from(el.querySelectorAll('span, div')).find((node) => (node.textContent ?? '').trim() !== '' && node.children.length === 0)
		const labelStyle = getComputedStyle(label ?? el)
		return {
			width: Math.round(rect.width),
			height: Math.round(rect.height),
			radius: style.borderTopLeftRadius,
			borderWidth: style.borderTopWidth,
			borderStyle: style.borderTopStyle,
			borderColor: style.borderTopColor,
			fill: style.backgroundColor,
			hasIcon: el.querySelector('svg') !== null,
			labelSize: labelStyle.fontSize,
			labelColor: labelStyle.color,
		}
	})
}

/**
 * Activate the top bar's field, type a query and return Nextcloud's dialog.
 *
 * @param page the page, already on the app.
 * @param term the query.
 * @return the search dialog.
 */
async function searchFromTopBar(page: Page, term: string): Promise<Locator> {
	await page.locator(CORE_FIELD).first().click()
	const dialog = page
		.locator('.unified-search-modal')
		.or(page.getByRole('dialog', { name: /search/i }))
		.first()
	await expect(dialog).toBeVisible({ timeout: 15_000 })
	const input = dialog.getByRole('textbox').first()
	await input.fill(term)
	await expect(input).toHaveValue(term)
	return dialog
}

/**
 * The Dashboards group in Nextcloud's dialog.
 *
 * @param dialog the dialog.
 * @return the group.
 */
function dashboardsGroup(dialog: Locator): Locator {
	return dialog.locator('.result').filter({
		has: dialog.page().locator('.result-title', { hasText: /^\s*Dashboards\s*$/ }),
	})
}

/**
 * The provider's own answer for the query: the detail line each dashboard carries.
 *
 * @param term the query.
 * @return title to detail line.
 */
async function providerLines(term: string): Promise<Record<string, string>> {
	const res = await api.get(`${PROVIDER_SEARCH}?term=${encodeURIComponent(term)}&format=json`)
	expect(res.status(), await res.text()).toBe(200)
	const entries = (await res.json()).ocs.data.entries as Array<{ title: string, subline: string }>
	return Object.fromEntries(entries.map((entry) => [entry.title, entry.subline]))
}

/**
 * The titles and detail lines the Dashboards group shows.
 *
 * @param dialog the dialog.
 * @return title to detail line, as drawn.
 */
async function shownLines(dialog: Locator): Promise<Record<string, string>> {
	const group = dashboardsGroup(dialog)
	await expect(group).toBeVisible({ timeout: 15_000 })
	await expect(group).toContainText(`Permits team ${RUN}`, { timeout: 15_000 })
	const items = group.locator('li, [role="option"], .list-item')
	const out: Record<string, string> = {}
	for (const text of await items.allInnerTexts()) {
		const lines = text.split('\n').map((line) => line.trim()).filter(Boolean)
		if (lines.length > 0) {
			out[lines[0]] = lines.slice(1).join(' ')
		}
	}
	return out
}

// @e2e nc-unified-search-integration::the-same-field-on-launchpad-and-on-deck
test('the top bar field on LaunchPad has the same box, icon and label as on Deck', async ({ page }) => {
	test.skip(!deckAvailable, 'Deck is not installed on this instance')
	const onLaunchPad = await fieldOn(page, LAUNCHPAD)
	const onDeck = await fieldOn(page, DECK)
	expect(onLaunchPad.hasIcon).toBe(true)
	expect(Math.abs(onLaunchPad.width - onDeck.width)).toBeLessThanOrEqual(1)
	expect(Math.abs(onLaunchPad.height - onDeck.height)).toBeLessThanOrEqual(1)
	expect({ ...onLaunchPad, width: 0, height: 0 }).toEqual({ ...onDeck, width: 0, height: 0 })
})

// @e2e nc-unified-search-integration::typing-opens-nextclouds-search-dialog-on-launchpad
// @e2e nc-unified-search-integration::the-same-results-on-launchpad
test('typing in the field on LaunchPad opens Nextcloud\'s dialog with the provider\'s Dashboards group', async ({ page }) => {
	await page.goto(LAUNCHPAD)
	const dialog = await searchFromTopBar(page, QUERY)
	// No LaunchPad list opens under the field.
	await expect(page.locator('[data-testid="header-search-dropdown"]')).toHaveCount(0)
	const expected = await providerLines(QUERY)
	const shown = await shownLines(dialog)
	expect(shown[`Permits team ${RUN}`]).toBe(expected[`Permits team ${RUN}`])

	if (deckAvailable) {
		await page.goto(DECK)
		const onDeck = await shownLines(await searchFromTopBar(page, QUERY))
		expect(onDeck).toEqual(shown)
	}
})

// @e2e nc-unified-search-integration::a-dashboard-found-from-deck
test('a dashboard found from Deck opens in LaunchPad', async ({ page }) => {
	test.skip(!deckAvailable, 'Deck is not installed on this instance')
	await page.goto(DECK)
	const dialog = await searchFromTopBar(page, QUERY)
	const expected = await providerLines(QUERY)
	const shown = await shownLines(dialog)
	expect(shown[`Permits team ${RUN}`]).toBe(expected[`Permits team ${RUN}`])
	await dashboardsGroup(dialog).getByText(`Permits team ${RUN}`, { exact: true }).first().click()
	await expect(page).toHaveURL(/\/apps\/launchpad/, { timeout: 20_000 })
	await expect(page).toHaveURL(new RegExp(seeded?.uuid ?? 'no-uuid'))
})
