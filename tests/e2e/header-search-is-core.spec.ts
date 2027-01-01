/*!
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
 *   @e2e nc-unified-search-integration::a-dashboard-someone-may-not-see-stays-out
 *
 * @spec openspec/changes/archive/2026-11-29-header-search-is-core/specs/nc-unified-search-integration/spec.md#requirement-req-srch-014-launchpad-leaves-the-top-bars-search-field-to-nextcloud
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'
import type { OwnDashboard } from './support/ownDashboard.ts'

import { expect, request, test } from '@playwright/test'
import { loginAs } from './fixtures/secondary-user.ts'
import { BASE_URL } from './support/baseUrl.ts'
import { basicAuth } from './support/basicAuth.ts'
import { installBundleOverride } from './support/bundleOverride.ts'
import {
	headerSearchControl,
	searchFromHeader,
	searchResultRow,
} from './support/headerSearch.ts'
import { setUpOwnDashboard, tearDownOwnDashboard } from './support/ownDashboard.ts'

const ADMIN = {
	user: process.env.NEXTCLOUD_USER || 'admin',
	pass: process.env.NEXTCLOUD_PASS || 'admin',
}

const LAUNCHPAD = '/index.php/apps/launchpad/start'
const DECK = '/index.php/apps/deck/upcoming'
const FILES = '/index.php/apps/files/'
const DASHBOARDS = '/index.php/apps/launchpad/api/dashboard'
const NAME = `Permits team ${Date.now()}`

let api: APIRequestContext
let dashboard: { id: number; uuid: string } | null = null

test.describe.configure({ mode: 'serial' })

test.beforeAll(async () => {
	api = await request.newContext({
		baseURL: BASE_URL,
		...basicAuth(ADMIN.user, ADMIN.pass),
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
 * The search control's box, fill, icon and label, as the browser draws them.
 *
 * @param page A page with the top bar loaded.
 * @return The measured look of core's search field (or, on Nextcloud 34, button).
 */
async function fieldLook(page: Page): Promise<Record<string, unknown>> {
	const control = headerSearchControl(page)
	await expect(control).toBeVisible({ timeout: 20_000 })
	return control.evaluate((el) => {
		const style = getComputedStyle(el)
		const box = el.getBoundingClientRect()
		const icon = el.querySelector('svg, .material-design-icon, [class*="icon"]')
		const iconBox = icon ? icon.getBoundingClientRect() : null
		const label = [...el.querySelectorAll('span, p')].find((node) =>
			node.textContent?.trim(),
		)
		const labelStyle = label ? getComputedStyle(label) : null
		return {
			width: Math.round(box.width),
			height: Math.round(box.height),
			radius: style.borderTopLeftRadius,
			border: `${style.borderTopWidth} ${style.borderTopStyle} ${style.borderTopColor}`,
			fill: style.backgroundColor,
			display: style.display,
			icon: iconBox
				? `${Math.round(iconBox.width)}x${Math.round(iconBox.height)}`
				: null,
			labelFont: labelStyle
				? `${labelStyle.fontSize} ${labelStyle.fontWeight}`
				: null,
			labelColour: labelStyle ? labelStyle.color : null,
		}
	})
}

/**
 * The links in the dialog's Dashboards group that point at the seeded dashboard.
 *
 * @param dialog The search dialog.
 * @return The matching result links.
 */
function seededResult(dialog: Locator): Locator {
	return searchResultRow(
		dialog.locator('.result').filter({
			has: dialog
				.page()
				.locator('.result-title', { hasText: /^\s*Dashboards\s*$/ }),
		}),
		String(dashboard?.uuid),
		NAME,
	)
}

test.describe("the top bar search field is Nextcloud's on every page (REQ-SRCH-014)", () => {
	// @e2e nc-unified-search-integration::the-same-field-on-launchpad-and-on-deck
	test('the field has the same box, icon and label on LaunchPad and on Deck', async ({
		page,
	}) => {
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
	test("typing on LaunchPad opens Nextcloud's search dialog", async ({ page }) => {
		await page.goto(LAUNCHPAD)
		const dialog = await searchFromHeader(page, 'team')
		// Nextcloud 35 types into the top bar's own field; 34 into the dialog's text box.
		const typed = page
			.locator('#header input.unified-search-input__input')
			.or(dialog.getByRole('textbox'))
			.first()
		await expect(typed).toHaveValue('team')
		await expect(
			page.locator('[data-testid="header-search-dropdown"]'),
		).toHaveCount(0)
	})
})

test.describe("dashboards are found through Nextcloud's search on every page (REQ-SRCH-015)", () => {
	// @e2e nc-unified-search-integration::a-dashboard-found-from-deck
	test('a dashboard found from Deck opens in LaunchPad', async ({ page }) => {
		await page.goto(DECK)
		const dialog = await searchFromHeader(page, NAME)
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
			const dialog = await searchFromHeader(page, NAME)
			await expect(seededResult(dialog).first()).toBeVisible({
				timeout: 20_000,
			})
			return seededResult(dialog).allInnerTexts()
		}
		const fromDeck = await titles(DECK)
		const fromLaunchPad = await titles(LAUNCHPAD)
		expect(fromLaunchPad).toEqual(fromDeck)
	})
})

test.describe('a dashboard someone may not see stays out of the search (REQ-SRCH-015)', () => {
	const STAMP = Date.now()
	const HIDDEN = `Board minutes ${STAMP}`
	const OWN = `Pieter minutes ${STAMP}`
	let hidden: { id: number; uuid: string } | null = null
	let pieter: OwnDashboard | undefined

	test.beforeAll(async () => {
		// The admin's private dashboard: nobody else is given access to it.
		const created = await api.post(DASHBOARDS, { data: { name: HIDDEN } })
		expect(created.status(), await created.text()).toBeLessThan(300)
		const body = await created.json()
		const dash = body.dashboard ?? body.data?.dashboard ?? body
		hidden = { id: Number(dash.id), uuid: String(dash.uuid) }
		// Pieter has one dashboard of his own matching the same word, so his
		// results have something to show and the absence is read off a
		// finished search, not an empty dialog.
		pieter = await setUpOwnDashboard('pieter', OWN)
	})

	test.afterAll(async () => {
		if (hidden?.id) {
			await api.delete(`${DASHBOARDS}/${hidden.id}`)
		}
		await tearDownOwnDashboard(pieter)
	})

	/**
	 * The result links in the dialog's Dashboards group pointing at a dashboard.
	 *
	 * @param dialog The search dialog.
	 * @param uuid The dashboard's uuid.
	 * @param name The dashboard's name, for builds whose rows carry no link.
	 * @return The matching links.
	 */
	function dashboardResult(dialog: Locator, uuid: string, name: string): Locator {
		return searchResultRow(
			dialog.locator('.result').filter({
				has: dialog
					.page()
					.locator('.result-title', { hasText: /^\s*Dashboards\s*$/ }),
			}),
			uuid,
			name,
		)
	}

	// @e2e nc-unified-search-integration::a-dashboard-someone-may-not-see-stays-out
	test('Pieter searching "minutes" does not find the admin\'s Board minutes', async ({
		browser,
		page,
	}) => {
		expect(hidden && pieter).toBeTruthy()

		// The same search as the owner does find it: the term matches.
		await page.goto(LAUNCHPAD)
		const asOwner = await searchFromHeader(page, `minutes ${STAMP}`)
		await expect(
			dashboardResult(asOwner, hidden!.uuid, HIDDEN).first(),
		).toBeVisible({
			timeout: 20_000,
		})

		const { context, page: his } = await loginAs(
			browser,
			pieter!.owner.username,
			pieter!.owner.password,
		)
		try {
			// "From any page": LaunchPad and an app that is not LaunchPad.
			for (const from of [LAUNCHPAD, FILES]) {
				await his.goto(from)
				const dialog = await searchFromHeader(his, `minutes ${STAMP}`)
				await expect(
					dashboardResult(dialog, pieter!.uuid, OWN).first(),
					`his own dashboard is found on ${from}`,
				).toBeVisible({ timeout: 20_000 })
				await expect(
					dashboardResult(dialog, hidden!.uuid, HIDDEN),
					`Board minutes stays out on ${from}`,
				).toHaveCount(0)
				await expect(dialog).not.toContainText(HIDDEN)
			}
		} finally {
			await context.close()
		}
	})
})
