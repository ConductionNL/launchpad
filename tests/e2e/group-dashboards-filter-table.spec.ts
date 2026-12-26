/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Group dashboards is a filtered table of names (openspec/specs/admin-settings
 * /spec.md): with several groups on the instance, typing a name into the
 * filter leaves that group's row, with its display name, how many group
 * dashboards it has and the actions View and Manage, and no group id anywhere
 * on the tab.
 *
 * Gate-19 @e2e traceability:
 *   @e2e admin-settings::group-dashboards-is-a-filtered-table-of-names
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { adminTab } from './support/adminTab.ts'
import { BASE_URL } from './support/baseUrl.ts'
import { adminContext, API, removeGroup } from './support/principals.ts'

const STAMP = Date.now().toString(36)
const SETTINGS_URL = `${BASE_URL}/index.php/settings/admin/launchpad`
const GROUPS = [
	{ id: `e2e-gd-a-${STAMP}`, displayName: `KCC Balie ${STAMP}` },
	{ id: `e2e-gd-b-${STAMP}`, displayName: `Bouw en toezicht ${STAMP}` },
	{ id: `e2e-gd-c-${STAMP}`, displayName: `Zorgloket ${STAMP}` },
]
const DASHBOARD = `Wachtrij ${STAMP}`

let admin: APIRequestContext
let dashboardUuid = ''

test.setTimeout(120_000)

test.beforeAll(async () => {
	admin = await adminContext()
	for (const group of GROUPS) {
		const res = await admin.post('/ocs/v1.php/cloud/groups', {
			form: { groupid: group.id, displayname: group.displayName },
		})
		expect(res.ok(), `group ${group.id}: ${await res.text()}`).toBe(true)
	}
	const made = await admin.post(`${API}/dashboards/group/${GROUPS[0].id}`, {
		data: { name: DASHBOARD },
	})
	expect(made.status(), await made.text()).toBe(201)
	dashboardUuid = String((await made.json()).dashboard.uuid)
})

test.afterAll(async () => {
	await admin.delete(`${API}/dashboards/group/${GROUPS[0].id}/${dashboardUuid}`)
	for (const group of GROUPS) {
		await removeGroup(admin, group.id)
	}
	await admin?.dispose()
})

// @e2e admin-settings::group-dashboards-is-a-filtered-table-of-names
test('typing a group name in the filter leaves its row with display name, count, View and Manage and no group id', async ({
	page,
}) => {
	await page.goto(SETTINGS_URL)
	await adminTab(page, 'group-dashboards').click()
	const list = page.locator('[data-test="group-dashboards-list"]')
	await expect(list).toBeVisible({ timeout: 30_000 })
	for (const group of GROUPS) {
		await expect(
			page.locator(`[data-test="group-dashboards-row-${group.id}"]`),
		).toHaveCount(1)
	}

	await page
		.locator('[data-test="group-dashboards-filter"]')
		.getByRole('textbox')
		.or(page.locator('input[data-test="group-dashboards-filter"]'))
		.first()
		.fill(`KCC Balie ${STAMP}`)

	const row = page.locator(`[data-test="group-dashboards-row-${GROUPS[0].id}"]`)
	await expect(row).toBeVisible()
	await expect(row).toContainText(GROUPS[0].displayName)
	await expect(
		page.locator(`[data-test="group-dashboards-count-${GROUPS[0].id}"]`),
	).toHaveText('1')
	await expect(
		page.locator(`[data-test="group-dashboards-view-${GROUPS[0].id}"]`),
	).toBeVisible()
	await expect(
		page.locator(`[data-test="group-dashboards-manage-${GROUPS[0].id}"]`),
	).toBeVisible()
	await expect(
		page.locator(`[data-test="group-dashboards-row-${GROUPS[1].id}"]`),
	).toHaveCount(0)
	await expect(
		page.locator(`[data-test="group-dashboards-row-${GROUPS[2].id}"]`),
	).toHaveCount(0)
	await expect(
		page.locator('[data-test="tab-group-dashboards"]'),
	).not.toContainText(GROUPS[0].id)
})
