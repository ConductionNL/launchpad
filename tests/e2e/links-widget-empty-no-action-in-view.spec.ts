/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The links widget's empty state offers no action in view mode (links-widget,
 * REQ-LNKS-009): "No links yet" is shown without an "Add links" button, and the
 * button appears only once the dashboard is in edit mode, which is the control
 * that proves the view-mode check can fail.
 *
 * Gate-19 @e2e traceability:
 *   @e2e links-widget::no-action-in-view-mode
 *
 * @spec openspec/specs/links-widget/spec.md
 */

import type { APIRequestContext } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, test } from '@playwright/test'
import { enterEditMode } from './support/dashboardSwitcher.ts'
import {
	adminApi,
	gotoDashboard,
	linksWidget,
	removeLinksDashboard,
	seedLinksDashboard,
	seedLinksPlacement,
} from './support/linksWidget.ts'

let api: APIRequestContext
let dashboard: SeededDashboard | null = null

test.describe.configure({ timeout: 120_000 })

test.beforeEach(async () => {
	api = await adminApi()
	dashboard = await seedLinksDashboard(api, 'no-action-view')
})

test.afterEach(async () => {
	await removeLinksDashboard(api, dashboard)
	dashboard = null
	await api.dispose()
})

// @e2e links-widget::no-action-in-view-mode
test('the empty state shows no Add links action until the dashboard is in edit mode', async ({
	page,
}) => {
	const id = await seedLinksPlacement(api, dashboard!.id, { sections: [] })
	await gotoDashboard(page)
	const widget = linksWidget(page, id)
	const empty = widget.locator('.cn-links-widget__empty')
	await expect(empty).toHaveText('No links yet', { timeout: 20_000 })

	// View mode: no action in the empty state.
	await expect(widget.getByTestId('cn-links-widget-empty-add')).toHaveCount(0)
	await expect(widget.getByRole('button', { name: 'Add links' })).toHaveCount(0)

	// Edit mode: the same empty state now offers it.
	await enterEditMode(page)
	await expect(widget.getByTestId('cn-links-widget-empty-add')).toBeVisible({
		timeout: 15_000,
	})
})
