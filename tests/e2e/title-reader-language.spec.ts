/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The title widget speaks the reader's language
 * (openspec/specs/dashboard-title-widget/spec.md): the h1 is the dashboard's
 * Dutch name for a Dutch reader and nothing above the grid repeats it.
 *
 * Jan owns an English (primary) dashboard with a Dutch version and reads Dutch.
 *
 * Gate-19 @e2e traceability:
 *   @e2e dashboard-title-widget::a-dashboard-in-the-readers-language-has-one-heading
 *
 * @spec openspec/specs/dashboard-title-widget/spec.md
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

const T = Date.now()
const NAME_EN = `My Dashboard ${T}`
const NAME_NL = `Mijn dashboard ${T}`

let admin: APIRequestContext
let jan: Principal | null = null
let dashboard: { id: number; uuid: string } | null = null
let titleId = 0

/**
 * Set a user's Nextcloud language through the provisioning API.
 *
 * @param username the account.
 * @param language the language code.
 * @return nothing.
 */
async function setLanguage(username: string, language: string): Promise<void> {
	const res = await admin.put(
		`/ocs/v2.php/cloud/users/${encodeURIComponent(username)}?format=json`,
		{
			form: { key: 'language', value: language },
		},
	)
	expect(res.status(), `language=${language}: ${await res.text()}`).toBe(200)
}

test.describe("title widget in the reader's language", () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(120_000)

	test.beforeAll(async () => {
		admin = await adminContext()
		jan = await createPrincipal(admin, 'e2e-ttlang-jan')
		await setLanguage(jan.username, 'en')
		const seen = await jan.api.put(`${API}/preferences/support-dialog-seen`, {
			data: { value: '1' },
		})
		expect(seen.status(), await seen.text()).toBeLessThan(300)

		const created = await jan.api.post(`${API}/dashboard`, {
			data: { name: NAME_EN },
		})
		expect(created.status(), await created.text()).toBeLessThan(300)
		const dash = (await created.json()).dashboard
		dashboard = { id: Number(dash.id), uuid: String(dash.uuid) }
		expect(
			(
				await jan.api.post(`${API}/dashboard/${dashboard.id}/activate`)
			).status(),
		).toBeLessThan(300)
		expect(
			(
				await jan.api.post(`${API}/dashboards/default`, {
					data: { uuid: dashboard.uuid },
				})
			).status(),
		).toBeLessThan(300)
		const nl = await jan.api.post(
			`${API}/dashboards/${dashboard.uuid}/translations`,
			{
				data: { languageCode: 'nl', name: NAME_NL },
			},
		)
		expect(nl.status(), await nl.text()).toBe(201)

		const detail = await (
			await jan.api.get(`${API}/dashboard/${dashboard.id}`)
		).json()
		const title = (
			detail.placements as Array<{ id: number; widgetId: string }>
		).find((p) => p.widgetId === 'title')
		expect(title, 'the dashboard has its title widget').toBeDefined()
		titleId = Number(title!.id)
		// The dashboard is English (primary); only now does Jan read Dutch.
		await setLanguage(jan.username, 'nl')
	})

	test.afterAll(async () => {
		if (dashboard !== null) {
			await jan?.api.delete(`${API}/dashboard/${dashboard.id}`)
		}
		await removePrincipal(admin, jan)
		await admin?.dispose()
	})

	// @e2e dashboard-title-widget::a-dashboard-in-the-readers-language-has-one-heading
	test('a Dutch reader gets the Dutch name as the one heading', async ({
		browser,
	}) => {
		const { context, page } = await loginAs(
			browser,
			jan!.username,
			jan!.password,
		)
		try {
			await page.goto('/index.php/apps/launchpad')
			await expect(
				page.getByTestId(`widget-placement-${titleId}`),
			).toBeVisible({ timeout: 60_000 })
			await expect(
				page.getByTestId(`widget-placement-${titleId}`).locator('h1'),
			).toHaveText(NAME_NL)
			await expect(page.locator('h1:not(.hidden-visually)')).toHaveCount(1)
			await expect(page.locator('h2', { hasText: NAME_NL })).toHaveCount(0)
			await expect(page.locator('h2', { hasText: NAME_EN })).toHaveCount(0)
			await expect(page.getByText(NAME_EN)).toHaveCount(0)
		} finally {
			await context.close()
		}
	})
})
