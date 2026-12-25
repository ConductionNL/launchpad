/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Admin playlists are not affected by the screen-link switch
 * (openspec/specs/dashboard-kiosk-mode/spec.md, REQ-KIOSK-007): with
 * "Allow showing dashboards on a screen" off, the administrator still creates
 * the playlist "Lobby" on the Kiosk tab and it comes with its link.
 *
 * The switch is instance-wide; the test puts it back whatever happens.
 *
 * Gate-19 @e2e traceability:
 *   @e2e dashboard-kiosk-mode::admin-playlists-are-not-affected
 *
 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { adminTab } from './support/adminTab.ts'
import { BASE_URL } from './support/baseUrl.ts'
import { adminContext, API } from './support/principals.ts'

const STAMP = Date.now().toString(36)
const NAME = `Lobby ${STAMP}`
const SETTINGS_URL = `${BASE_URL}/index.php/settings/admin/launchpad`

let admin: APIRequestContext
let priorSwitch = true
let dashboard: { id: number; uuid: string; name: string } | null = null
let playlistId: number | null = null

test.setTimeout(120_000)

/**
 * Switch screen links on or off as the administrator.
 *
 * @param on the new state.
 * @return nothing.
 */
async function setSwitch(on: boolean): Promise<void> {
	const res = await admin.put(`${API}/admin/sharing-policy`, {
		data: { screenLinksAllowed: on },
	})
	expect(res.status(), await res.text()).toBe(200)
}

test.beforeAll(async () => {
	admin = await adminContext()
	const settings = await admin.get(`${API}/admin/settings`)
	expect(settings.status()).toBe(200)
	const body = await settings.json()
	priorSwitch = (body.data ?? body).screenLinksAllowed !== false
	const name = `Vandaag ${STAMP}`
	const created = await admin.post(`${API}/dashboard`, { data: { name } })
	expect(created.status(), await created.text()).toBeLessThan(300)
	const dash = (await created.json()).dashboard
	dashboard = { id: Number(dash.id), uuid: String(dash.uuid), name }
})

test.afterAll(async () => {
	await admin.put(`${API}/admin/sharing-policy`, {
		data: { screenLinksAllowed: priorSwitch },
	})
	if (playlistId !== null) {
		await admin.delete(`${API}/kiosk/playlists/${playlistId}`)
	}
	if (dashboard !== null) {
		await admin.delete(`${API}/dashboard/${dashboard.id}`)
	}
	await admin?.dispose()
})

// @e2e dashboard-kiosk-mode::admin-playlists-are-not-affected
test('with screen links switched off the administrator still creates a playlist with its link', async ({
	page,
}) => {
	await setSwitch(false)
	const state = await (await admin.get(`${API}/admin/settings`)).json()
	expect((state.data ?? state).screenLinksAllowed).toBe(false)

	await page.goto(SETTINGS_URL)
	const tab = adminTab(page, 'kiosk')
	await expect(tab).toBeVisible({ timeout: 30_000 })
	await tab.click()
	await expect(page.getByTestId('kiosk-tab')).toBeVisible()
	await page.getByTestId('kiosk-new').click()
	const dialog = page.getByRole('dialog', { name: 'New playlist' })
	await expect(dialog).toBeVisible()
	await dialog
		.locator('input[data-testid="kiosk-name"], [data-testid="kiosk-name"] input')
		.first()
		.fill(NAME)

	const entry = dialog.getByTestId('kiosk-entry').nth(0)
	const search = entry.locator('input.vs__search, .vs__search input').first()
	await search.click()
	await search.fill(dashboard!.name)
	const options = page.locator('.vs__dropdown-option')
	await expect(options).toHaveCount(1)
	await options.first().click()
	await expect(entry.locator('.vs__selected')).toContainText(dashboard!.name)

	const posted = page.waitForResponse(
		(r) =>
			r.url().endsWith('/api/kiosk/playlists')
			&& r.request().method() === 'POST',
	)
	await dialog.getByTestId('kiosk-save').click()
	const response = await posted
	expect(response.status()).toBe(201)
	const created = await response.json()
	playlistId = Number(created.id)
	expect(String(created.token).length).toBeGreaterThan(0)

	const row = page.getByTestId('kiosk-row').filter({ hasText: NAME })
	await expect(row).toHaveCount(1)
	await expect(row.getByTestId('kiosk-row-dashboards')).toHaveText(dashboard!.name)
	await expect(row.getByTestId('kiosk-copy')).toBeVisible()
})
