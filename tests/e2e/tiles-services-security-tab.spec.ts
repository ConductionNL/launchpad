/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Services to discover list sits on the admin Security tab (tiles,
 * REQ-TILE-044): the card shows its list, the add form and Save there, and the
 * General tab has no such card. Runs as the admin (the project's storage state).
 *
 * Gate-19 @e2e traceability:
 *   @e2e tiles::the-list-lives-on-the-security-tab
 *
 * @spec openspec/specs/tiles/spec.md
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { adminTab } from './support/adminTab.ts'

const ADMIN_PAGE = '/index.php/settings/admin/launchpad'
const CARD = '[data-testid="admin-discoverable-services"]'

/**
 * Open an admin tab by its fragment and hand back its tabpanel.
 *
 * @param page the page.
 * @param id the tab id.
 * @return the tabpanel.
 */
async function openTab(page: Page, id: string): Promise<Locator> {
	await page.goto(`${ADMIN_PAGE}#${id}`)
	const tab = adminTab(page, id)
	await expect(tab).toHaveAttribute('aria-selected', 'true', { timeout: 60_000 })
	const panelId = await tab.getAttribute('aria-controls')
	return page.locator(`[id="${panelId}"]`)
}

test.describe('REQ-TILE-044 the Services to discover list lives on the Security tab', () => {
	// @e2e tiles::the-list-lives-on-the-security-tab
	test('Security shows the card with its list, add form and Save, and General has none', async ({
		page,
	}) => {
		const security = await openTab(page, 'security')
		const card = security.locator(CARD)
		await expect(
			card.getByRole('heading', {
				level: 2,
				name: 'Services to discover',
				exact: true,
			}),
		).toBeVisible({ timeout: 60_000 })
		// The list (or its empty message once loaded), the add form and Save.
		await expect(
			card.locator(
				'[data-testid="admin-discoverable-services-list"], [data-testid="admin-discoverable-services-empty"]',
			),
		).toBeVisible()
		await expect(
			card.locator('[data-testid="admin-discoverable-service-name"]'),
		).toBeVisible()
		await expect(
			card.locator('[data-testid="admin-discoverable-service-url"]'),
		).toBeVisible()
		await expect(
			card.locator('[data-testid="admin-discoverable-service-add"]'),
		).toBeVisible()
		await expect(
			card.locator('[data-testid="admin-discoverable-services-save"]'),
		).toBeVisible()

		const general = await openTab(page, 'general')
		await expect(
			general.getByRole('heading', {
				level: 2,
				name: 'Default settings',
				exact: true,
			}),
		).toBeVisible({ timeout: 60_000 })
		await expect(general.locator(CARD)).toHaveCount(0)
		await expect(
			general.getByRole('heading', {
				level: 2,
				name: 'Services to discover',
				exact: true,
			}),
		).toHaveCount(0)
	})
})
