/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Nextcloud tile defaults to the white logo (app-tile-widget,
 * REQ-APPTILE-004, REQ-DWB-007): on the App or link tile form, "A link" with
 * `https://nextcloud.com` previews the white Nextcloud logo on #0082C9 with
 * white text, and an address of another site leaves the brand note and colour
 * off, which is the control that makes the first check able to fail.
 *
 * Gate-19 @e2e traceability:
 *   @e2e app-tile-widget::the-nextcloud-tile-defaults-to-the-white-logo
 *
 * @spec openspec/specs/app-tile-widget/spec.md
 */

import type { Locator, Page } from '@playwright/test'
import type { OwnDashboard } from './support/ownDashboard.ts'

import { expect, test } from '@playwright/test'
import { enterEditMode } from './support/dashboardSwitcher.ts'
import { setLanguage } from './support/orWidget.ts'
import {
	openOwnDashboard,
	placedWidgetCount,
	setUpOwnDashboard,
	tearDownOwnDashboard,
} from './support/ownDashboard.ts'

let own: OwnDashboard

test.setTimeout(120_000)

test.beforeAll(async () => {
	own = await setUpOwnDashboard('e2e-nc-brand', `My workspace ${Date.now()}`)
	await setLanguage(own.owner, 'en')
})

test.afterAll(async () => {
	await tearDownOwnDashboard(own)
})

/**
 * Open the App or link tile form on "A link".
 *
 * @param page The page, already on the dashboard.
 * @return The tile preview.
 */
async function openLinkForm(page: Page): Promise<Locator> {
	await enterEditMode(page)
	await page.getByTestId('cn-page-edit-bar-add-widget').click()
	const card = page.getByTestId('widget-picker-type-tile')
	await expect(card).toContainText('App or link tile')
	await card.click()
	await page.getByTestId('tile-mode').getByText('A link', { exact: true }).click()
	const preview = page.getByTestId('tile-editor-preview')
	await expect(preview).toBeVisible({ timeout: 10_000 })
	return preview
}

// @e2e app-tile-widget::the-nextcloud-tile-defaults-to-the-white-logo
test('a link to https://nextcloud.com previews the white Nextcloud logo on #0082C9 with white text', async ({
	browser,
}) => {
	const count = await placedWidgetCount(own.owner.api, own.id)
	const { context, page } = await openOwnDashboard(browser, own, count)
	try {
		const preview = await openLinkForm(page)
		const address = page.getByLabel('Web address', { exact: true })

		// Another site: no brand.
		await address.fill('https://example.org')
		await expect(page.getByTestId('tile-editor-brand')).toHaveCount(0)
		const plain = await preview.evaluate(
			(el) => getComputedStyle(el).backgroundColor,
		)
		expect(plain, 'an unknown site must not take the Nextcloud blue').not.toBe(
			'rgb(0, 130, 201)',
		)

		// The Nextcloud site: its logo, colour and white text.
		await address.fill('https://nextcloud.com')
		await expect(page.getByTestId('tile-editor-brand')).toBeVisible()
		await expect(preview).toHaveCSS('background-color', 'rgb(0, 130, 201)')
		await expect(preview).toHaveCSS('color', 'rgb(255, 255, 255)')
		const icon = preview.getByTestId('tile-editor-preview-icon')
		await expect(icon).toBeVisible()
		await expect(icon).toHaveAttribute('src', /nextcloud/i)
	} finally {
		await context.close()
	}
})
