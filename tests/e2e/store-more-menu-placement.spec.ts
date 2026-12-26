/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Marketplace page header (runtime-shell REQ-SHELL-009, REQ-SHELL-020):
 * Publish is the last button of the header's action row and no More button is
 * rendered on the page; the app navigation marks Marketplace active.
 *
 * @e2e openspec/changes/archive/2026-12-04-standard-navigation-on-app-pages/specs/runtime-shell/spec.md
 */

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from './support/baseUrl.ts'

const STORE_URL = `${BASE}/index.php/apps/launchpad/store`

test.describe('The Marketplace page header', () => {
	/*
	 * @e2e runtime-shell::more-is-the-last-button-of-the-store-page-header
	 */
	test("Publish is the header's last button and no More is rendered", async ({
		page,
	}) => {
		await page.goto(STORE_URL, { waitUntil: 'domcontentloaded' })
		const publish = page.locator('[data-testid="store-publish"]').first()
		await expect(publish).toBeVisible({ timeout: 60_000 })

		const row = page.locator('.cn-page-header > .cn-store-page__header-actions')
		const last = await row.evaluate((el) => {
			const buttons = Array.from(
				el.querySelectorAll('button, a[role="button"]'),
			).filter((b) => (b as HTMLElement).offsetParent !== null)
			return buttons.length > 0
				? (buttons[buttons.length - 1]
						.closest('[data-testid]')
						?.getAttribute('data-testid') ?? null)
				: null
		})
		expect(last).toBe('store-publish')
		await expect(
			page.locator('[data-testid="launchpad-page-menu"]'),
		).toHaveCount(0)
		await expect(
			page.locator(
				'#app-content-vue [data-testid="launchpad-more-menu-trigger"]',
			),
		).toHaveCount(0)
		await expect(
			page.locator(
				'[data-testid="cn-nav"] [data-testid="cn-nav-entry-StoreMenu"]',
			),
		).toBeVisible({ timeout: 30_000 })
	})
})
