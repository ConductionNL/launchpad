/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Removing a tab that holds widgets (tabs-widget, REQ-TABS-004): the form asks
 * before removing it and names the widget count, Cancel keeps the tab, and
 * confirming removes it. A tab without widgets goes without asking. The
 * dialog reads "Remove this tab?" with "The tab Samenwerken holds 1 widget. It
 * is removed with it." (the spec's sentence "Remove the tab and its 1 widget?"
 * was reworded in the form).
 *
 * Gate-19 @e2e traceability:
 *   @e2e tabs-widget::remove-a-tab-with-widgets
 *
 * @spec openspec/specs/tabs-widget/spec.md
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
import { enterEditMode } from './support/dashboardSwitcher.ts'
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
	dashboard = await seedActiveDashboard(api, `E2E Tabs remove ${Date.now()}`)
	await clearSeededWidgets(api, dashboard.id)
	// GIVEN the tab "Samenwerken" holds one link tile, and "Leeg" holds nothing.
	const res = await api.post(`${API}/dashboard/${dashboard.id}/widgets`, {
		data: {
			widgetId: 'tabs',
			gridX: 0,
			gridY: 0,
			gridWidth: 6,
			gridHeight: 5,
			content: {
				title: 'Werk',
				tabs: [
					{
						id: 'samenwerken',
						title: 'Samenwerken',
						placements: [
							{
								type: 'text',
								gridX: 0,
								gridY: 0,
								gridWidth: 2,
								gridHeight: 2,
								content: {
									text: 'een tegel',
									contentMode: 'markdown',
								},
							},
						],
					},
					{ id: 'leeg', title: 'Leeg', placements: [] },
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

// @e2e tabs-widget::remove-a-tab-with-widgets
test('removing a tab with a widget asks first, Cancel keeps it, Remove takes it out', async ({
	page,
}) => {
	await page.goto('/index.php/apps/launchpad/')
	await enterEditMode(page)
	const item = page.locator(`[data-placement-id="${placementId}"]`)
	await expect(item).toBeVisible({ timeout: 30_000 })
	await item.getByRole('button', { name: 'Widget menu' }).last().click()
	await page.getByRole('menuitem', { name: 'Edit widget' }).click()
	const dialog = page.getByRole('dialog', { name: /widget settings/i })
	const form = dialog.locator('[data-testid="tabs-widget-form"]')
	await expect(form).toBeVisible({ timeout: 10_000 })
	await expect(
		form.locator('[data-testid^="tabs-widget-form-name-"]'),
	).toHaveCount(2)

	// The tab with a widget asks before it goes.
	await form.locator('[data-testid="tabs-widget-form-remove-0"]').click()
	const ask = page.getByRole('dialog', { name: 'Remove this tab?' })
	await expect(ask).toBeVisible()
	await expect(ask).toContainText('The tab Samenwerken holds 1 widget.')
	await expect(
		form.locator('[data-testid^="tabs-widget-form-name-"]'),
	).toHaveCount(2)

	// Cancel keeps both tabs.
	await ask.getByRole('button', { name: /cancel/i }).click()
	await expect(ask).toBeHidden()
	await expect(
		form.locator('[data-testid^="tabs-widget-form-name-"]'),
	).toHaveCount(2)

	// Remove takes it out, leaving the empty tab.
	await form.locator('[data-testid="tabs-widget-form-remove-0"]').click()
	await page
		.getByRole('dialog', { name: 'Remove this tab?' })
		.getByRole('button', { name: 'Remove', exact: true })
		.click()
	await expect(
		form.locator('[data-testid^="tabs-widget-form-name-"]'),
	).toHaveCount(1)
	await expect(
		form.locator('[data-testid="tabs-widget-form-name-0"]'),
	).toHaveValue('Leeg')

	// The tab that holds nothing goes without asking.
	await form.locator('[data-testid="tabs-widget-form-remove-0"]').click()
	await expect(page.getByRole('dialog', { name: 'Remove this tab?' })).toHaveCount(
		0,
	)
})
