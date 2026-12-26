/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The rows of a status list are written in the widget settings (status-list-widget,
 * REQ-STL-002): a status list with two rows, the owner adds a row, leaves it
 * empty and removes the first row, and the stored content holds the second row
 * only. An empty row is not stored.
 *
 * Gate-19 @e2e traceability:
 *   @e2e status-list-widget::add-and-remove-rows
 *
 * @spec openspec/specs/status-list-widget/spec.md
 */

import type { APIRequestContext } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, test } from '@playwright/test'
import { ensureDefaultWidgetRestriction } from './fixtures/role-feature-permissions.ts'
import {
	clearSeededWidgets,
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import { enterEditMode, saveEditDraft } from './support/dashboardSwitcher.ts'
import { apiAs } from './support/filesWidget.ts'

const API = '/index.php/apps/launchpad/api'

let api: APIRequestContext
let dashboard: SeededDashboard | null = null
let restoreWidgetRestriction: (() => Promise<void>) | null = null
let placementId = 0

test.describe.configure({ timeout: 120_000 })

test.beforeAll(async () => {
	restoreWidgetRestriction = await ensureDefaultWidgetRestriction()
	api = await apiAs()
	dashboard = await seedActiveDashboard(api, `E2E Status rows ${Date.now()}`)
	await clearSeededWidgets(api, dashboard.id)
	const res = await api.post(`${API}/dashboard/${dashboard.id}/widgets`, {
		data: {
			widgetId: 'status-list',
			gridX: 0,
			gridY: 0,
			gridWidth: 4,
			gridHeight: 6,
			showTitle: 1,
			customTitle: 'Security and access',
			content: {
				rows: [
					{
						label: 'MFA switched on',
						note: '412 of 431',
						value: '96%',
						tone: 'ok',
					},
					{
						label: 'Accounts without MFA',
						note: 'four with admin rights',
						value: '19',
						tone: 'bad',
					},
				],
			},
		},
	})
	expect(res.status(), await res.text()).toBeLessThan(300)
	const body = await res.json()
	placementId = Number(
		body.widget?.id ?? body.placement?.id ?? body.data?.id ?? body.id,
	)
	expect(placementId).toBeGreaterThan(0)
})

test.afterAll(async () => {
	await removeSeededDashboard(api, dashboard)
	await api.dispose()
	await restoreWidgetRestriction?.()
})

// @e2e status-list-widget::add-and-remove-rows
test('adding a row, leaving it empty and removing the first row stores the second row only', async ({
	page,
}) => {
	await page.goto('/index.php/apps/launchpad/')
	await enterEditMode(page)
	const item = page.locator(`[data-placement-id="${placementId}"]`)
	await expect(item).toBeVisible({ timeout: 30_000 })
	await item.getByRole('button', { name: 'Widget menu' }).last().click()
	await page.getByRole('menuitem', { name: 'Edit widget' }).click()
	const dialog = page.getByRole('dialog', { name: /widget settings/i })
	const form = dialog.locator('[data-testid="status-list-form"]')
	await expect(form).toBeVisible({ timeout: 10_000 })
	const rows = form.locator('[data-testid="status-list-form-row"]')
	await expect(rows).toHaveCount(2)

	// Add a row and leave it empty.
	await form.locator('[data-testid="status-list-form-add"]').click()
	await expect(rows).toHaveCount(3)
	// Remove the first row.
	await rows.first().locator('[data-testid="status-list-form-remove"]').click()
	await expect(rows).toHaveCount(2)
	await expect(rows.first().getByLabel('Label', { exact: true })).toHaveValue(
		'Accounts without MFA',
	)

	await dialog.getByRole('button', { name: 'Save', exact: true }).click()
	await expect(dialog).toBeHidden({ timeout: 10_000 })
	expect(await saveEditDraft(page)).toBe(200)

	const stored = await (await api.get(`${API}/dashboard/${dashboard!.id}`)).json()
	const placement = (stored.placements ?? []).find(
		(row: { id: number }) => Number(row.id) === placementId,
	)
	expect(
		placement?.content?.rows,
		JSON.stringify(placement?.content),
	).toHaveLength(1)
	expect(placement.content.rows[0]).toMatchObject({
		label: 'Accounts without MFA',
		value: '19',
		tone: 'bad',
	})
})
