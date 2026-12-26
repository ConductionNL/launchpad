/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The title widget's figures speak the reader's language
 * (openspec/specs/dashboard-title-widget/spec.md, REQ-TTL-012): a figure
 * whose caption is stored as a language map shows the caption in the
 * reader's language, and the other language for the other reader.
 *
 * Gate-19 @e2e traceability:
 *   @e2e dashboard-title-widget::a-caption-stored-as-a-language-map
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

let admin: APIRequestContext
let reader: Principal | null = null
let dashboard: { id: number } | null = null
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
		{ form: { key: 'language', value: language } },
	)
	expect(res.status(), `language=${language}: ${await res.text()}`).toBe(200)
}

test.describe("title figure captions in the reader's language", () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(120_000)

	test.beforeAll(async () => {
		admin = await adminContext()
		reader = await createPrincipal(admin, 'e2e-ttcap')
		await setLanguage(reader.username, 'nl')
		const seen = await reader.api.put(`${API}/preferences/support-dialog-seen`, {
			data: { value: '1' },
		})
		expect(seen.status(), await seen.text()).toBeLessThan(300)

		const created = await reader.api.post(`${API}/dashboard`, {
			data: { name: `Cijfers ${T}` },
		})
		expect(created.status(), await created.text()).toBeLessThan(300)
		const dash = (await created.json()).dashboard
		dashboard = { id: Number(dash.id) }
		expect(
			(
				await reader.api.post(`${API}/dashboard/${dashboard.id}/activate`)
			).status(),
		).toBeLessThan(300)
		expect(
			(
				await reader.api.post(`${API}/dashboards/default`, {
					data: { uuid: String(dash.uuid) },
				})
			).status(),
		).toBeLessThan(300)

		const detail = await (
			await reader.api.get(`${API}/dashboard/${dashboard.id}`)
		).json()
		const title = (
			detail.placements as Array<{ id: number; widgetId: string }>
		).find((p) => p.widgetId === 'title')
		expect(title, 'the dashboard has its title widget').toBeDefined()
		titleId = Number(title!.id)

		const put = await reader.api.put(`${API}/widgets/${titleId}`, {
			data: {
				content: {
					subline: 'none',
					figures: [
						{
							caption: { nl: 'open zaken', en: 'open cases' },
							// A fixed value: a figure whose source cannot be read draws no caption.
							staticValue: 12,
							format: { style: 'decimal', decimals: 0 },
						},
					],
				},
			},
		})
		expect(put.status(), await put.text()).toBeLessThan(300)
	})

	test.afterAll(async () => {
		if (dashboard !== null) {
			await reader?.api.delete(`${API}/dashboard/${dashboard.id}`)
		}
		await removePrincipal(admin, reader)
		await admin?.dispose()
	})

	// @e2e dashboard-title-widget::a-caption-stored-as-a-language-map
	test('a Dutch reader sees the Dutch caption under the figure, an English reader the English one', async ({
		browser,
	}) => {
		for (const [language, caption, other] of [
			['nl', 'open zaken', 'open cases'],
			['en', 'open cases', 'open zaken'],
		] as const) {
			await setLanguage(reader!.username, language)
			const { context, page } = await loginAs(
				browser,
				reader!.username,
				reader!.password,
			)
			try {
				await page.goto('/index.php/apps/launchpad')
				const figures = page
					.getByTestId(`widget-placement-${titleId}`)
					.getByTestId('title-widget-figures')
				await expect(figures).toBeVisible({ timeout: 60_000 })
				await expect(
					figures.getByText(caption, { exact: true }),
				).toBeVisible()
				await expect(figures.getByText(other, { exact: true })).toHaveCount(
					0,
				)
				await expect(figures).not.toContainText('[object Object]')
			} finally {
				await context.close()
			}
		}
	})
})
