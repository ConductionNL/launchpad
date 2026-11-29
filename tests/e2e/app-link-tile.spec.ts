/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e for app-link-tile-widget (boards LpWidgetKiezen,
 * LpTegelToevoegen, LpTegelBewerken): one "App or link tile" in Add widget
 * whose form starts with An app or A link; an app tile for Files with its
 * count; a link tile with a title and web address; black text on a dark tile
 * warns below WCAG AA and still saves; the tile then draws in that colour.
 *
 * Every tile is placed in the edit-mode draft and the first one stored with
 * Save (edit-mode-draft-and-save), on a seeded dashboard, which the
 * spec removes afterwards.
 *
 * Gate-19 @e2e traceability:
 *   @e2e app-tile-widget::files-in-the-picker
 *   @e2e app-tile-widget::add-a-link-tile
 *   @e2e app-tile-widget::black-on-a-dark-tile-warns
 *   @e2e app-tile-widget::the-text-colour-is-used-on-the-tile
 *
 * @spec openspec/changes/archive/2026-11-27-app-link-tile-widget/specs/app-tile-widget/spec.md
 */
import type { APIRequestContext, Page } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, request, test } from '@playwright/test'
import { gotoLaunchPad } from './fixtures/widget-flow.ts'
import { BASE_URL } from './support/baseUrl.ts'
import {
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import { enterEditMode } from './support/dashboardSwitcher.ts'

const ADMIN = {
	user: process.env.NEXTCLOUD_USER || 'admin',
	pass: process.env.NEXTCLOUD_PASS || 'admin',
}

let api: APIRequestContext
let seeded: SeededDashboard | null = null

test.describe.configure({ mode: 'serial' })

test.beforeAll(async () => {
	api = await request.newContext({
		baseURL: BASE_URL,
		httpCredentials: { username: ADMIN.user, password: ADMIN.pass },
		extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
	})
	seeded = await seedActiveDashboard(api, `E2E App or link tile ${Date.now()}`)
})

test.afterAll(async () => {
	await removeSeededDashboard(api, seeded)
	await api?.dispose()
})

/**
 * Open Add widget in edit mode and choose the App or link tile.
 *
 * @param page The page.
 */
async function openTileForm(page: Page): Promise<void> {
	await gotoLaunchPad(page)
	await enterEditMode(page)
	await page.getByTestId('launchpad-edit-bar-add-widget').click()
	const card = page.getByTestId('widget-picker-type-tile')
	await expect(card).toContainText('App or link tile')
	await card.click()
	await page.getByTestId('widget-picker-add').click()
	await expect(page.getByTestId('tile-mode')).toBeVisible()
}

test('Files in the picker: an app tile for Files is placed and marked On this dashboard', async ({ page }) => {
	await openTileForm(page)
	await page.getByTestId('tile-mode').getByText('An app', { exact: true }).click()
	const chooser = page.getByTestId('tile-app-chooser')
	await expect(chooser).toContainText('Choose the app')
	await chooser.getByTestId('tile-app-tick-app:files').check()
	await page.getByTestId('tile-editor-save').click()

	const grid = page.getByTestId('launchpad-dashboard-region')
	const tile = grid.locator('[data-testid="cn-app-tile"][href*="/apps/files"]')
	await expect(tile).toBeVisible()
	await expect(tile).toHaveAttribute('aria-label', /Files/)

	// edit-mode-draft-and-save REQ-EDIT-002: the tile sits in the draft until
	// Save; only a saved tile is "On this dashboard" after the page reloads.
	const saved = page.waitForResponse((res) =>
		res.request().method() === 'PUT'
		&& /\/apps\/launchpad\/api\/dashboard\/\d+$/.test(new URL(res.url()).pathname)
		&& res.request().postDataJSON()?.draft === true,
	)
	await page.getByTestId('launchpad-edit-bar-save').click()
	const response = await saved
	expect(response.status(), await response.text()).toBeLessThan(300)

	await openTileForm(page)
	await page.getByTestId('tile-mode').getByText('An app', { exact: true }).click()
	await expect(page.getByTestId('tile-app-tick-app:files')).toBeDisabled()
	await expect(page.getByTestId('tile-app-chooser')).toContainText('On this dashboard')
})

test('Add a link tile: a link tile with the title and web address is placed', async ({ page }) => {
	await openTileForm(page)
	await page.getByRole('textbox', { name: 'Name', exact: true }).fill('Intranet')
	await page.getByRole('textbox', { name: 'Web address', exact: true }).fill('https://intranet.zuiddrecht.nl')
	await page.getByTestId('tile-editor-save').click()

	const link = page.getByTestId('launchpad-dashboard-region').locator('a[href="https://intranet.zuiddrecht.nl"]')
	await expect(link).toBeVisible()
	await expect(link).toContainText('Intranet')
})

test('Black on a dark tile warns, Save stays available, and the tile draws in black', async ({ page }) => {
	await openTileForm(page)
	await page.getByRole('textbox', { name: 'Name', exact: true }).fill('Donker')
	await page.getByRole('textbox', { name: 'Web address', exact: true }).fill('https://donker.example.org')
	await page.locator('[data-test="tile-editor-swatch--sc-work-text"]').check()
	await page.getByTestId('tile-editor-text-black').check()

	const contrast = page.getByTestId('tile-editor-contrast')
	await expect(contrast).toContainText('below WCAG AA (4.5:1)')
	await expect(contrast).toHaveAttribute('role', 'alert')
	await expect(page.getByTestId('tile-editor-save')).toBeEnabled()
	await page.getByTestId('tile-editor-save').click()

	const title = page.getByTestId('launchpad-dashboard-region')
		.locator('a[href="https://donker.example.org"] .tile-widget__title')
	await expect(title).toBeVisible()
	await expect(title).toHaveCSS('color', 'rgb(0, 0, 0)')
})

// Review 29 Nov item 46: the text swatches are real text colours, and the tile takes the one chosen.
test('White text: the preview draws white, and the saved tile draws white', async ({ page }) => {
	await openTileForm(page)
	await page.getByRole('textbox', { name: 'Name', exact: true }).fill('Wit')
	await page.getByRole('textbox', { name: 'Web address', exact: true }).fill('https://wit.example.org')
	await page.locator('[data-test="tile-editor-swatch--sc-primary-deep"]').check()

	// One preview only, in Appearance.
	await expect(page.locator('.tile-preview')).toHaveCount(1)
	const preview = page.getByTestId('tile-editor-preview')

	await page.getByTestId('tile-editor-text-black').check()
	await expect(preview).toHaveCSS('color', 'rgb(0, 0, 0)')
	await page.getByTestId('tile-editor-text-white').check()
	await expect(preview).toHaveCSS('color', 'rgb(255, 255, 255)')
	await expect(page.getByTestId('tile-editor-contrast')).toContainText('meets WCAG AA (4.5:1)')

	await page.getByTestId('tile-editor-save').click()
	const title = page.getByTestId('launchpad-dashboard-region')
		.locator('a[href="https://wit.example.org"] .tile-widget__title')
	await expect(title).toBeVisible()
	await expect(title).toHaveCSS('color', 'rgb(255, 255, 255)')
})

// Review 29 Nov item 46 (b): every text swatch renders in its own text colour on the current
// tile colour, and 'Own colour' puts a colour picker beside its field on one row; the
// colour typed there is the one the saved tile draws.
test('Text colour: the swatches differ, Own colour has a picker beside its field, the tile takes it', async ({ page }) => {
	await openTileForm(page)
	await page.getByRole('textbox', { name: 'Name', exact: true }).fill('Eigen kleur')
	await page.getByRole('textbox', { name: 'Web address', exact: true }).fill('https://eigen.example.org')
	await page.locator('[data-test="tile-editor-swatch--sc-primary-deep"]').check()

	const swatches = page.getByTestId('tile-editor-text-colours').locator('.tile-editor__swatch--text')
	await expect(swatches).toHaveCount(10)
	const drawn = await swatches.evaluateAll((labels) => labels.map((label) => ({
		text: getComputedStyle(label).color,
		ground: getComputedStyle(label).backgroundColor,
	})))
	// Ten real text colours (white, black and the palette), all on the one tile colour.
	expect(new Set(drawn.map((swatch) => swatch.text)).size).toBe(drawn.length)
	expect(new Set(drawn.map((swatch) => swatch.ground)).size).toBe(1)
	expect(drawn[0].text).toBe('rgb(255, 255, 255)')
	expect(drawn[1].text).toBe('rgb(0, 0, 0)')

	await expect(page.getByTestId('tile-editor-text-picker')).toHaveCount(0)
	await page.getByTestId('tile-editor-text-own-radio').check()
	const picker = page.getByTestId('tile-editor-text-picker')
	const field = page.getByTestId('tile-editor-text-own').getByRole('textbox', { name: 'Own text colour' })
	await expect(picker).toBeVisible()
	await expect(field).toBeVisible()
	const pickerBox = await picker.boundingBox()
	const fieldBox = await field.boundingBox()
	// Beside, not under: the two overlap vertically and the picker sits before the field.
	expect(pickerBox!.y).toBeLessThan(fieldBox!.y + fieldBox!.height)
	expect(fieldBox!.y).toBeLessThan(pickerBox!.y + pickerBox!.height)
	expect(pickerBox!.x + pickerBox!.width).toBeLessThanOrEqual(fieldBox!.x + 1)

	await field.fill('#ffcc00')
	await expect(page.getByTestId('tile-editor-preview')).toHaveCSS('color', 'rgb(255, 204, 0)')
	await expect(page.getByTestId('tile-editor-contrast')).toBeVisible()

	await page.getByTestId('tile-editor-save').click()
	const title = page.getByTestId('launchpad-dashboard-region')
		.locator('a[href="https://eigen.example.org"] .tile-widget__title')
	await expect(title).toBeVisible()
	await expect(title).toHaveCSS('color', 'rgb(255, 204, 0)')
})
