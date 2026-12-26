// SPDX-License-Identifier: EUPL-1.2
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * The Footer card of board LpBeheerNavigatie: the admin fills contact,
 * e-mail, links and a disclaimer, saves, and the footer settings hold the
 * structured config with the footer switched on (REQ-FTR-001, REQ-FTR-003).
 *
 * @spec openspec/specs/footer-customization/spec.md#requirement-req-ftr-003-structured-mode-form-based-configuration
 */

import { expect, test } from '@playwright/test'
import { adminTab } from './support/adminTab.ts'
import { BASE_URL as BASE } from './support/baseUrl.ts'

const ADMIN_URL = `${BASE}/index.php/settings/admin/launchpad`
const FOOTER = `${BASE}/index.php/apps/launchpad/api/admin/footer-settings`
const HEADERS = { 'OCS-APIREQUEST': 'true', 'Content-Type': 'application/json' }

test.describe('Footer card (board LpBeheerNavigatie)', () => {
	let before: Record<string, unknown> = {}

	test.beforeEach(async ({ page }) => {
		const res = await page.request.get(FOOTER, { headers: HEADERS })
		const body = await res.json()
		before = body.data ?? body
	})

	test.afterEach(async ({ page }) => {
		await page.request.put(FOOTER, {
			headers: HEADERS,
			data: {
				footerEnabled: before.footerEnabled ?? false,
				footerConfig: before.footerConfig ?? null,
			},
		})
	})

	test('the filled card is stored as the structured footer, switched on', async ({
		page,
	}) => {
		await page.goto(ADMIN_URL, { waitUntil: 'domcontentloaded' })
		await adminTab(page, 'general').click()
		const card = page.getByTestId('admin-footer-settings')
		await expect(card).toBeVisible({ timeout: 15_000 })

		const field = (id: string) =>
			card
				.locator(`input[data-testid="${id}"], [data-testid="${id}"] input`)
				.first()
		await field('admin-footer-contact').fill('Servicedesk 0180 123 456')
		await field('admin-footer-email').fill('servicedesk@example.nl')
		await card
			.getByTestId('admin-footer-links')
			.fill('Privacy | https://example.nl/privacy')
		await field('admin-footer-disclaimer').fill('Internal use')
		await expect(card.getByTestId('admin-footer-preview')).toContainText(
			'Servicedesk 0180 123 456 · Privacy · Internal use',
		)

		const put = page.waitForResponse(
			(res) =>
				res.url().includes('/api/admin/footer-settings')
				&& res.request().method() === 'PUT',
		)
		await card.getByTestId('admin-footer-save').click()
		expect((await put).status()).toBe(200)

		const stored = await (
			await page.request.get(FOOTER, { headers: HEADERS })
		).json()
		const settings = stored.data ?? stored
		expect(settings.footerEnabled).toBe(true)
		expect(settings.footerConfig).toMatchObject({
			organisation: 'Servicedesk 0180 123 456',
			address: 'servicedesk@example.nl',
			links: [{ label: 'Privacy', url: 'https://example.nl/privacy' }],
			legal: 'Internal use',
			layoutMode: 'inline',
		})
	})
})
