/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e for header-search-is-core: the top bar's search field on
 * LaunchPad is Nextcloud's own, with the same box, icon and label as on Deck,
 * and typing opens Nextcloud's search dialog, where LaunchPad's dashboards
 * are one group on every page.
 *
 * The spec creates one dashboard through the real API and removes it
 * afterwards. It changes nothing else on the instance.
 *
 * Gate-19 @e2e traceability:
 *   @e2e nc-unified-search-integration::the-same-field-on-launchpad-and-on-deck
 *   @e2e nc-unified-search-integration::typing-opens-nextclouds-search-dialog-on-launchpad
 *   @e2e nc-unified-search-integration::a-dashboard-found-from-deck
 *   @e2e nc-unified-search-integration::the-same-results-on-launchpad
 *
 * @spec openspec/changes/archive/2026-11-29-header-search-is-core/specs/nc-unified-search-integration/spec.md#requirement-req-srch-014-launchpad-leaves-the-top-bars-search-field-to-nextcloud
 */
import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { BASE_URL } from './support/baseUrl.ts'
import { installBundleOverride } from './support/bundleOverride.ts'

const ADMIN = {
	user: process.env.NEXTCLOUD_USER || 'admin',
	pass: process.env.NEXTCLOUD_PASS || 'admin',
}

const LAUNCHPAD = '/index.php/apps/launchpad/start'
const DECK = '/index.php/apps/deck/upcoming'
const DASHBOARDS = '/index.php/apps/launchpad/api/dashboard'
const BUTTON = '#header .unified-search-input__button'
const NAME = `Permits team ${Date.now()}`

let api: APIRequestContext
let dashboard: { id: number, uuid: string } | null = null

test.describe.configure({ mode: 'serial' })

test.beforeAll(async () => {
	api = await request.newContext({
		baseURL: BASE_URL,
		storageState: { cookies: [], origins: [] },
		httpCredentials: { username: ADMIN.user, password: ADMIN.pass, send: 'always' },
		extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
	})
	const created = await api.post(DASHBOARDS, { data: { name: NAME } })
	expect(created.status(), await created.text()).toBeLessThan(300)
	const body = await created.json()
	const dash = body.dashboard ?? body.data?.dashboard ?? body
	dashboard = { id: Number(dash.id), uuid: String(dash.uuid) }
	expect(dashboard.id, JSON.stringify(body)).toBeTruthy()
})

test.afterAll(async () => {
	if (dashboard?.id) {
		await api.delete(`${DASHBOARDS}/${dashboard.id}`)
	}
	await api?.dispose()
})

test.beforeEach(async ({ page }) => {
	await page.setViewportSize({ width: 1440, height: 900 })
	await installBundleOverride(page.context())
})

/**
 * The search button's box, fill, icon and label, as the browser draws them.
 *
 * @param page A page with the top bar loaded.
 * @return The measured look of core's search button.
 */
async function fieldLook(page: Page): Promise<Record<string, unknown>> {
	const button = page.locator(BUTTON).first()
	await expect(button).toBeVisible({ timeout: 20_000 })
	return button.evaluate((el) => {
		const style = getComputedStyle(el)
		const box = el.getBoundingClientRect()
		const icon = el.querySelector('svg, .material-design-icon, [class*="icon"]')
		const iconBox = icon ? icon.getBoundingClientRect() : null
		const label = [...el.querySelectorAll('span, p')].find((node) => node.textContent?.trim())
		const labelStyle = label ? getComputedStyle(label) : null
		return {
			width: Math.round(box.width),
			height: Math.round(box.height),
			radius: style.borderTopLeftRadius,
			border: `${style.borderTopWidth} ${style.borderTopStyle} ${style.borderTopColor}`,
			fill: style.backgroundColor,
			display: style.display,
			icon: iconBox ? `${Math.round(iconBox.width)}x${Math.round(iconBox.height)}` : null,
			labelFont: labelStyle ? `${labelStyle.fontSize} ${labelStyle.fontWeight}` : null,
			labelColour: labelStyle ? labelStyle.color : null,
		}
	})
}

/**
 * Open Nextcloud's search dialog from the top bar and type a term.
 *
 * @param page A page with the top bar loaded.
 * @param term The term to type.
 * @return The search dialog.
 */
async function search(page: Page, term: string): Promise<Locator> {
	await page.locator(BUTTON).first().click()
	const dialog = page.locator('.unified-search-modal').or(page.getByRole('dialog', { name: /search/i })).first()
	// An app with its own filter (Deck) first offers "Search in current app"; "Search everywhere" opens the dialog.
	const everywhere = page.locator('#header').getByRole('button', { name: /search everywhere/i })
	await expect(dialog.or(everywhere).first()).toBeVisible({ timeout: 15_000 })
	if (await everywhere.isVisible()) {
		// thematiq's field label lies over the button while the local search is open.
		await everywhere.dispatchEvent('click')
	}
	await expect(dialog).toBeVisible({ timeout: 15_000 })
	await dialog.getByRole('textbox').first().fill(term)
	return dialog
}

/**
 * The links in the dialog's Dashboards group that point at the seeded dashboard.
 *
 * @param dialog The search dialog.
 * @return The matching result links.
 */
function seededResult(dialog: Locator): Locator {
	return dialog.locator('.result')
		.filter({ has: dialog.page().locator('.result-title', { hasText: /^\s*Dashboards\s*$/ }) })
		.locator(`a[href*="${dashboard?.uuid}"]`)
}

test.describe('the top bar search field is Nextcloud\'s on every page (REQ-SRCH-014)', () => {
	// @e2e nc-unified-search-integration::the-same-field-on-launchpad-and-on-deck
	test('the field has the same box, icon and label on LaunchPad and on Deck', async ({ page }) => {
		await page.goto(LAUNCHPAD)
		const onLaunchPad = await fieldLook(page)
		await expect(page.locator('.lp-header-search-field')).toHaveCount(0)
		await expect(page.locator('.lp-header-search-host')).toHaveCount(0)

		await page.goto(DECK)
		const onDeck = await fieldLook(page)
		await expect(page.locator('.lp-header-search-field')).toHaveCount(0)
		await expect(page.locator('.lp-header-search-host')).toHaveCount(0)

		expect(onLaunchPad.display).not.toBe('none')
		expect(onLaunchPad.icon, 'the magnifier is drawn').not.toBeNull()
		expect(onLaunchPad).toEqual(onDeck)
	})

	// @e2e nc-unified-search-integration::typing-opens-nextclouds-search-dialog-on-launchpad
	test('typing on LaunchPad opens Nextcloud\'s search dialog', async ({ page }) => {
		await page.goto(LAUNCHPAD)
		const dialog = await search(page, 'team')
		await expect(dialog.getByRole('textbox').first()).toHaveValue('team')
		await expect(page.locator('[data-testid="header-search-dropdown"]')).toHaveCount(0)
	})
})

test.describe('dashboards are found through Nextcloud\'s search on every page (REQ-SRCH-015)', () => {
	// @e2e nc-unified-search-integration::a-dashboard-found-from-deck
	test('a dashboard found from Deck opens in LaunchPad', async ({ page }) => {
		await page.goto(DECK)
		const dialog = await search(page, NAME)
		const result = seededResult(dialog)
		await expect(result.first()).toBeVisible({ timeout: 20_000 })
		await expect(result.first()).toContainText(NAME)
		await result.first().click()
		await expect(page).toHaveURL(/\/apps\/launchpad\//, { timeout: 20_000 })
	})

	// @e2e nc-unified-search-integration::the-same-results-on-launchpad
	test('LaunchPad shows the same dashboard results as Deck', async ({ page }) => {
		const titles = async (from: string): Promise<string[]> => {
			await page.goto(from)
			const dialog = await search(page, NAME)
			await expect(seededResult(dialog).first()).toBeVisible({ timeout: 20_000 })
			return seededResult(dialog).allInnerTexts()
		}
		const fromDeck = await titles(DECK)
		const fromLaunchPad = await titles(LAUNCHPAD)
		expect(fromLaunchPad).toEqual(fromDeck)
	})
})
