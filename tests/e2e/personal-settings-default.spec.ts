/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * personal-settings REQ-PSET-002: a person who never opened their settings
 * gets no summary email. The dialog shows Off as the chosen frequency and the
 * stored choice reads off.
 *
 * Written for the nightly; it needs a live instance.
 */

import type { APIRequestContext } from '@playwright/test'
import type { Principal } from './support/principals.ts'

import { expect, test } from '@playwright/test'
import { loginAs } from './fixtures/secondary-user.ts'
import {
	adminContext,
	API,
	createPrincipal,
	removePrincipal,
} from './support/principals.ts'

let admin: APIRequestContext
let sanne: Principal | null = null

test.describe('summary mail default (REQ-PSET-002)', () => {
	test.setTimeout(120_000)

	test.beforeAll(async () => {
		admin = await adminContext()
		sanne = await createPrincipal(admin, 'e2e-pset-sanne')
	})

	test.afterAll(async () => {
		await removePrincipal(admin, sanne)
		await admin?.dispose()
	})

	// @e2e personal-settings::the-default
	test('Sanne never opened her settings: Off is chosen and nothing is stored as daily or weekly', async ({
		browser,
	}) => {
		const stored = await sanne!.api.get(`${API}/summary-mail/me`)
		expect((await stored.json()).frequency).toBe('off')

		const session = await loginAs(browser, sanne!.username, sanne!.password)
		try {
			const page = session.page
			await page.goto('/index.php/apps/launchpad')
			await page
				.locator(
					'[data-testid="launchpad-more-menu"] [data-testid="launchpad-more-menu-trigger"]',
				)
				.click()
			await page
				.locator('[data-testid="launchpad-more-menu-settings"]')
				.click()
			await page
				.locator(
					'[data-testid="launchpad-more-menu-item-personal-settings"]',
				)
				.click()

			await expect(page.getByTestId('launchpad-summary-mail')).toBeVisible({
				timeout: 30_000,
			})
			await expect(page.getByRole('radio', { name: /^Daily/ })).toBeEnabled({
				timeout: 15_000,
			})
			await expect(page.getByRole('radio', { name: /^Off/ })).toBeChecked()
			await expect(
				page.getByRole('radio', { name: /^Daily/ }),
			).not.toBeChecked()
			await expect(
				page.getByRole('radio', { name: /^Weekly/ }),
			).not.toBeChecked()
		} finally {
			await session.context.close()
		}
	})
})
