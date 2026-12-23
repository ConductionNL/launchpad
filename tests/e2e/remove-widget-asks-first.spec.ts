/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Removing a widget or a container asks first (board LpRemoveWidget,
 * REVIEW-LAUNCHPAD 37): the question sits in the dialog shell with the
 * dashboard as kicker, Cancel keeps the widget, Remove takes it off the
 * draft, and a container names the tiles that go with it. Nothing is saved:
 * the run ends with Cancel in the edit bar, and the seeded dashboard is
 * removed afterwards.
 *
 * @spec openspec/specs/dashboards/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, test } from '@playwright/test'
import { installBundleOverride } from './support/bundleOverride.ts'
import {
	clearSeededWidgets,
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import { enterEditMode } from './support/dashboardSwitcher.ts'
import { adminContext } from './support/principals.ts'

const STAMP = Date.now().toString(36)
const API = '/index.php/apps/launchpad/api'
const NAME = `E2E Remove asks ${STAMP}`
const DIALOG = '[data-testid="cn-remove-widget-dialog"]'

let admin: APIRequestContext
let dashboard: SeededDashboard | null = null

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)

/**
 * Open the seeded dashboard in edit mode.
 *
 * @param page the page.
 */
async function openInEditMode(page: Page): Promise<void> {
	await installBundleOverride(page.context())
	await page.goto('/index.php/apps/launchpad', { waitUntil: 'domcontentloaded' })
	await expect(
		page.locator(
			`[data-testid="launchpad-dashboard-region"][data-dashboard-uuid="${dashboard!.uuid}"]`,
		),
	).toBeVisible({ timeout: 30_000 })
	await enterEditMode(page)
}

/**
 * Open an edit menu and press its Delete item.
 *
 * @param page the page.
 * @param menu the edit menu.
 */
async function pressDelete(page: Page, menu: Locator): Promise<void> {
	await menu.locator('button').first().click()
	await page
		.getByTestId('cn-widget-edit-cog-delete')
		.filter({ visible: true })
		.click()
}

test.beforeAll(async () => {
	admin = await adminContext()
	dashboard = await seedActiveDashboard(admin, NAME)
	await clearSeededWidgets(admin, dashboard.id)
	const seeds = [
		{
			widgetId: 'text',
			gridX: 0,
			gridY: 0,
			gridWidth: 4,
			gridHeight: 2,
			content: { text: 'Light rain', contentMode: 'markdown' },
		},
		{
			widgetId: 'container',
			gridX: 4,
			gridY: 0,
			gridWidth: 6,
			gridHeight: 3,
			customTitle: 'Work apps',
			content: {
				title: 'Work apps',
				placements: [
					{
						type: 'tile',
						gridX: 0,
						gridY: 0,
						gridWidth: 2,
						gridHeight: 2,
						content: {
							title: 'Case system',
							linkType: 'url',
							linkValue: 'https://cases.example.org',
						},
					},
					{
						type: 'tile',
						gridX: 2,
						gridY: 0,
						gridWidth: 2,
						gridHeight: 2,
						content: {
							title: 'Service desk',
							linkType: 'url',
							linkValue: 'https://desk.example.org',
						},
					},
				],
			},
		},
	]
	for (const data of seeds) {
		const res = await admin.post(`${API}/dashboard/${dashboard.id}/widgets`, {
			data,
		})
		expect(res.status(), await res.text()).toBeLessThan(300)
	}
})

test.afterAll(async () => {
	if (admin) {
		await removeSeededDashboard(admin, dashboard).catch(() => undefined)
		await admin.dispose()
	}
})

test('Remove widget asks first: Cancel keeps it, Remove takes it off the draft', async ({
	page,
}) => {
	await openInEditMode(page)
	const widget = page.locator('.grid-stack-item').filter({ hasText: 'Light rain' })
	await expect(widget).toHaveCount(1)

	await pressDelete(page, widget.getByTestId('cn-widget-edit-cog').first())
	const dialog = page.locator(DIALOG).first()
	await expect(dialog.getByTestId('cn-dialog-title')).toHaveText('Remove widget?')
	await expect(dialog.getByTestId('cn-dialog-eyebrow')).toHaveText(NAME)
	// The widget is named as its header names it, never by its type id.
	await expect(page.getByTestId('cn-remove-widget-what')).toHaveText(
		new RegExp(
			`^The widget (?!text )\\S.* leaves ${NAME}, with its own settings\\.$`,
		),
	)
	await page.getByTestId('cn-remove-widget-cancel').click()
	await expect(page.getByTestId('cn-remove-widget-what')).toHaveCount(0)
	await expect(widget).toHaveCount(1)

	await pressDelete(page, widget.getByTestId('cn-widget-edit-cog').first())
	await page.getByTestId('cn-remove-widget-confirm').click()
	await expect(widget).toHaveCount(0)
	await expect(page.getByTestId('cn-page-edit-bar-draft')).toHaveText(
		'Draft · 1 change',
	)
})

test('Delete on a tile in a container asks for the tile, Delete on the container names its tiles', async ({
	page,
}) => {
	await openInEditMode(page)
	const container = page
		.locator('.grid-stack-item')
		.filter({ hasText: 'Case system' })
		.filter({ hasText: 'Service desk' })
		.last()
	await expect(container).toBeVisible()
	const menus = container.getByTestId('cn-widget-edit-cog')

	// The first menu in the container is its first tile's.
	await pressDelete(page, menus.first())
	await expect(
		page.locator(DIALOG).first().getByTestId('cn-dialog-title'),
	).toHaveText('Remove tile?')
	await expect(page.getByTestId('cn-remove-widget-what')).toContainText(
		'The tile Case system leaves',
	)
	await page.getByTestId('cn-remove-widget-cancel').click()
	await expect(page.getByTestId('cn-remove-widget-what')).toHaveCount(0)

	// The container's own menu is the last one.
	await pressDelete(page, menus.last())
	await expect(
		page.locator(DIALOG).first().getByTestId('cn-dialog-title'),
	).toHaveText('Remove container?')
	await expect(page.getByTestId('cn-remove-widget-what')).toHaveText(
		'The container Work apps holds 2 tiles. They go with it.',
	)
	await expect(
		page.locator('[data-testid="cn-remove-widget-children"] li'),
	).toHaveText(['Case system', 'Service desk'])
	await expect(page.getByTestId('cn-remove-widget-confirm')).toHaveText(
		'Remove with 2 tiles',
	)
	await page.keyboard.press('Escape')
	await expect(page.getByTestId('cn-remove-widget-what')).toHaveCount(0)
	await expect(container).toBeVisible()
	await expect(container).toContainText('Case system')
})
