/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Sharing tab of the admin settings page draws its blocks as the same
 * settings cards as the other tabs (board LpBeheerDelen, REVIEW-LAUNCHPAD 53):
 * "Who may share, and with whom", "Order of groups", "Dashboard register" and
 * "Public start page" are each a CnSettingsSection with the title in its card
 * header, not bare h3 blocks with spacers between them, and a card looks the
 * same as a card on General. Runs as the admin (the project's storage state).
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { adminTab } from './support/adminTab.ts'

const ADMIN_PAGE = '/index.php/settings/admin/launchpad'

const SHARING_CARDS = [
	['[data-test="dashboard-sharing-policy"]', 'Who may share, and with whom'],
	['[data-test="sharing-group-priority"]', 'Order of groups'],
	['[data-test="dashboard-registry-settings"]', 'Dashboard register'],
	['[data-test="public-start-settings"]', 'Public start page'],
] as const

/** The card frame of a settings card: what makes two cards look alike. */
async function cardLook(card: Locator): Promise<Record<string, string>> {
	return card.evaluate((el) => {
		const s = getComputedStyle(el)
		return {
			background: s.backgroundColor,
			border: `${s.borderTopWidth} ${s.borderTopStyle} ${s.borderTopColor}`,
			radius: s.borderTopLeftRadius,
			padding: s.paddingTop,
		}
	})
}

async function openTab(page: Page, id: string): Promise<void> {
	await page.goto(`${ADMIN_PAGE}#${id}`)
	await expect(adminTab(page, id)).toHaveAttribute('aria-selected', 'true', { timeout: 60_000 })
}

test.describe('REVIEW-LAUNCHPAD 53 the Sharing tab is drawn like the other admin tabs', () => {
	test('every Sharing block is a settings card with its title in the card header', async ({ page }) => {
		await page.setViewportSize({ width: 1440, height: 900 })
		await openTab(page, 'sharing')

		for (const [selector, title] of SHARING_CARDS) {
			const card = page.locator(selector)
			await expect(card, title).toBeVisible({ timeout: 60_000 })
			await expect(card, `${title} is a settings card`).toHaveAttribute('data-testid', 'cn-settings-section')
			await expect(card.getByRole('heading', { name: title, exact: true }), title).toHaveCount(1)
			await expect(card.locator('h3'), `${title} draws no bare h3 title`).toHaveCount(0)
		}
	})

	test('a Sharing card looks the same as a General card', async ({ page }) => {
		await page.setViewportSize({ width: 1440, height: 900 })
		await openTab(page, 'general')
		const general = page.getByTestId('admin-default-settings')
		await expect(general).toBeVisible({ timeout: 60_000 })
		const expected = await cardLook(general)

		await openTab(page, 'sharing')
		for (const [selector, title] of SHARING_CARDS) {
			const card = page.locator(selector)
			await expect(card, title).toBeVisible({ timeout: 60_000 })
			expect(await cardLook(card), title).toEqual(expected)
		}
	})
})
