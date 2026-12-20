/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Configure in edit mode keeps launchpad's own windows: on a link tile it
 * opens the tile form (board LpEditTile), on a text widget the widget settings
 * window (CnWidgetSettingsModal), never the other way round.
 *
 * The admin's seeded dashboard carries the default bundle (three link tiles
 * and a Files widget); a text widget is added through the API.
 *
 * Gate-19 @e2e traceability:
 *   @e2e dashboards::configure-keeps-launchpads-windows
 *
 * @spec openspec/specs/dashboards/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, test } from '@playwright/test'
import {
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import { enterEditMode } from './support/dashboardSwitcher.ts'
import { adminContext } from './support/principals.ts'

const DASHBOARDS = '/index.php/apps/launchpad/api/dashboard'
const STAMP = Date.now().toString(36)

let admin: APIRequestContext
let dashboard: SeededDashboard | null = null
let tileId = 0
let textId = 0

test.setTimeout(120_000)

test.beforeAll(async () => {
	admin = await adminContext()
	dashboard = await seedActiveDashboard(admin, `E2E Configure ${STAMP}`)
	const added = await admin.post(`${DASHBOARDS}/${dashboard.id}/widgets`, {
		data: {
			widgetId: 'text',
			gridX: 0,
			gridY: 20,
			gridWidth: 4,
			gridHeight: 2,
			content: { text: `Tekst ${STAMP}`, contentMode: 'markdown' },
		},
	})
	expect(added.status(), await added.text()).toBeLessThan(300)
	const addedBody = await added.json()
	textId = Number(addedBody.id ?? addedBody.data?.id)

	const res = await admin.get(`${DASHBOARDS}/${dashboard.id}`)
	const body = await res.json()
	const data = body.data ?? body
	const placements = (data.placements ?? []) as Array<{
		id: number
		widgetId: string
	}>
	tileId = Number(placements.find((p) => p.widgetId === 'tile')?.id ?? 0)
	expect(tileId, `no link tile in ${JSON.stringify(placements)}`).toBeGreaterThan(
		0,
	)
	expect(textId).toBeGreaterThan(0)
})

test.afterAll(async () => {
	if (admin) {
		await removeSeededDashboard(admin, dashboard).catch(() => undefined)
		await admin.dispose()
	}
})

/**
 * Choose Configure in a placement's widget menu.
 *
 * @param page The page, in edit mode.
 * @param placementId The placement.
 */
async function configure(page: Page, placementId: number): Promise<void> {
	const cog = page.locator(
		`[data-testid="widget-placement-${placementId}"] [data-testid="cn-widget-edit-cog"]`,
	)
	await expect(cog).toBeVisible({ timeout: 30_000 })
	await cog.getByRole('button').first().click()
	await page
		.getByTestId('cn-widget-edit-cog-edit')
		.filter({ visible: true })
		.click()
}

// @e2e dashboards::configure-keeps-launchpads-windows
test('Configure opens the tile form on a link tile and the widget settings window on a text widget', async ({
	page,
}) => {
	await page.goto('/index.php/apps/launchpad/')
	await expect(
		page.locator(
			`[data-testid="launchpad-dashboard-region"][data-dashboard-uuid="${dashboard!.uuid}"]`,
		),
	).toBeVisible({ timeout: 30_000 })
	await enterEditMode(page)

	// A link tile: the tile form, not the generic widget window.
	await configure(page, tileId)
	const tileForm = page
		.getByRole('dialog')
		.filter({ has: page.getByTestId('tile-mode') })
	await expect(tileForm).toBeVisible({ timeout: 15_000 })
	await expect(tileForm.getByTestId('tile-editor-name')).toBeVisible()
	await expect(page.getByTestId('cn-widget-settings')).toHaveCount(0)
	await tileForm.getByRole('button', { name: 'Cancel' }).click()
	await expect(page.getByTestId('tile-mode')).toHaveCount(0)

	// A text widget: the widget settings window, not the tile form.
	await configure(page, textId)
	await expect(page.getByTestId('cn-widget-settings')).toBeVisible({
		timeout: 15_000,
	})
	await expect(page.getByTestId('tile-mode')).toHaveCount(0)
})
