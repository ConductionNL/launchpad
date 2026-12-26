/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright end-to-end test for which fields the Image widget form shows per
 * source: "Web address" shows the address, preview-free URL field and no file
 * controls; "Upload file" shows "Pick from Files" and "Upload" and no address
 * field. Shipped design: ImageWidgetForm.vue (REQ-IMG-020), two sources.
 *
 * Gate-19 @e2e traceability:
 *   @e2e image-widget::url-form-fields-shown-only-for-url-source
 *   @e2e image-widget::file-picker-button-visible-for-files-source
 *   @e2e image-widget::upload-form-fields-shown-only-for-upload-source
 *
 * @spec openspec/specs/image-widget/spec.md
 */

import type { APIRequestContext, Locator } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, test } from '@playwright/test'
import { ensureDefaultWidgetRestriction } from './fixtures/role-feature-permissions.ts'
import {
	clearSeededWidgets,
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import { apiAs, openAddWidgetDialog } from './support/filesWidget.ts'

let api: APIRequestContext
let dashboard: SeededDashboard | null = null
let restoreWidgetRestriction: (() => Promise<void>) | null = null

test.beforeAll(async () => {
	restoreWidgetRestriction = await ensureDefaultWidgetRestriction()
	api = await apiAs()
	dashboard = await seedActiveDashboard(api, `E2E Image source form ${Date.now()}`)
	await clearSeededWidgets(api, dashboard.id)
})

test.afterAll(async () => {
	await removeSeededDashboard(api, dashboard)
	await api.dispose()
	await restoreWidgetRestriction?.()
})

/**
 * Choose a source card of the open Image form.
 *
 * @param dialog the dialog.
 * @param source the source card's value.
 * @return the radio.
 */
async function chooseSource(
	dialog: Locator,
	source: 'url' | 'upload',
): Promise<void> {
	await dialog
		.locator(`[data-testid="image-source-${source}"]`)
		.check({ force: true })
}

test.describe('Image widget form: fields per source', () => {
	test('the Web address source shows the address and link fields and no file controls', async ({
		page,
	}) => {
		const dialog = await openAddWidgetDialog(page, 'image')
		await chooseSource(dialog, 'url')

		await expect(dialog.getByLabel('Image URL')).toBeVisible()
		await expect(dialog.getByLabel('Link (optional)')).toBeVisible()
		await expect(
			dialog.getByRole('button', { name: 'Pick from Files' }),
		).toHaveCount(0)
		await expect(
			dialog.locator('[data-testid="image-upload-button"]'),
		).toHaveCount(0)
		await expect(dialog.locator('[data-testid="image-file-input"]')).toHaveCount(
			0,
		)
	})

	test('the Upload source shows the file controls and no address field', async ({
		page,
	}) => {
		const dialog = await openAddWidgetDialog(page, 'image')
		await chooseSource(dialog, 'url')
		await expect(dialog.getByLabel('Image URL')).toBeVisible()
		await chooseSource(dialog, 'upload')

		await expect(
			dialog.getByRole('button', { name: 'Pick from Files' }),
		).toBeVisible()
		await expect(
			dialog.locator('[data-testid="image-upload-button"]'),
		).toBeVisible()
		await expect(
			dialog.locator('[data-testid="image-file-input"]'),
		).toBeAttached()
		await expect(dialog.getByLabel('Image URL')).toHaveCount(0)
		// The link stays: it belongs to the widget, not to the source.
		await expect(dialog.getByLabel('Link (optional)')).toBeVisible()
	})

	test('the file input only accepts images', async ({ page }) => {
		const dialog = await openAddWidgetDialog(page, 'image')
		await chooseSource(dialog, 'upload')
		await expect(
			dialog.locator('[data-testid="image-file-input"]'),
		).toHaveAttribute('accept', 'image/*')
	})
})
