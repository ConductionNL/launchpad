/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The token table as drawn (openspec/specs/admin-settings/spec.md): an active
 * token with no expiry reads its name, what it shows, its site, "Never" and
 * "Active" and offers Edit and Revoke; a revoked token offers Restore.
 *
 * The admin issues two tokens over the API, revokes one, and opens the
 * embeds tab of the admin settings.
 *
 * Gate-19 @e2e traceability:
 *   @e2e admin-settings::the-token-table-as-drawn
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { BASE_URL } from './support/baseUrl.ts'
import { adminContext, API, publishForRecipients } from './support/principals.ts'

const STAMP = Date.now().toString(36)
const ACTIVE = `Website Zuiddrecht ${STAMP}`
const REVOKED = `Oude website ${STAMP}`
const SETTINGS_PAGE = `${BASE_URL}/index.php/settings/admin/launchpad`

let admin: APIRequestContext
let dashboard: { id: number; uuid: string } | null = null
const issued: string[] = []

/**
 * Issue a token for the dashboard, framed by the Zuiddrecht site.
 *
 * @param name the token's name.
 * @return the token id.
 */
async function issue(name: string): Promise<string> {
	const res = await admin.post(`${API}/embed-tokens`, {
		data: {
			name,
			subject: { type: 'dashboard', id: dashboard?.uuid },
			scope: { mode: 'read', allowedFilters: [], allowedActions: [] },
			hostOrigins: ['https://www.zuiddrecht.nl'],
		},
	})
	expect(res.status(), await res.text()).toBe(201)
	const id = String((await res.json()).id)
	issued.push(id)
	return id
}

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)

test.beforeAll(async () => {
	admin = await adminContext()
	const created = await admin.post(`${API}/dashboard`, {
		data: { name: `Token rows e2e ${STAMP}` },
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	const dash = (await created.json()).dashboard
	dashboard = { id: Number(dash.id), uuid: String(dash.uuid) }
	await publishForRecipients(admin, dashboard.id)
	await issue(ACTIVE)
	const old = await issue(REVOKED)
	const revoked = await admin.post(`${API}/embed-tokens/${old}/revoke`, {
		data: { reason: 'no_longer_needed' },
	})
	expect(revoked.status(), await revoked.text()).toBeLessThan(300)
})

test.afterAll(async () => {
	for (const id of issued) {
		await admin.post(`${API}/embed-tokens/${id}/revoke`, {
			data: { reason: 'no_longer_needed' },
		})
	}
	if (dashboard) {
		await admin.delete(`${API}/dashboard/${dashboard.id}`)
	}
	await admin?.dispose()
})

// @e2e admin-settings::the-token-table-as-drawn
test('an active token row reads name, site, Never and Active with Edit and Revoke; a revoked row offers Restore', async ({
	page,
}) => {
	await page.goto('about:blank')
	await page.goto(`${SETTINGS_PAGE}?tab=embeds#embeds`)
	const table = page.locator('[data-test="embed-token-table"]')
	await expect(table).toBeVisible({ timeout: 30_000 })

	const active = table.getByRole('row').filter({ hasText: ACTIVE })
	await expect(active).toHaveCount(1)
	await expect(active).toContainText('www.zuiddrecht.nl')
	await expect(active).toContainText('Never')
	await expect(active).toContainText('Active')
	await expect(active.getByRole('button', { name: /Edit/ })).toBeVisible()
	await expect(active.getByRole('button', { name: /Revoke/ })).toBeVisible()
	await expect(active.getByRole('button', { name: /Restore/ })).toHaveCount(0)

	const revoked = table.getByRole('row').filter({ hasText: REVOKED })
	await expect(revoked).toHaveCount(1)
	await expect(revoked).toContainText('Revoked')
	await expect(revoked.getByRole('button', { name: /Restore/ })).toBeVisible()
	await expect(revoked.getByRole('button', { name: /Revoke/ })).toHaveCount(0)
})
