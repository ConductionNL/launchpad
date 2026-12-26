/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The image widget's "Pick from Files" picker (image-widget, REQ-IMP-002):
 * the button opens the Nextcloud file picker on the user's Files, the picker
 * lists only image files (a folder of 3 images and 7 documents shows 3 rows),
 * and it never holds more than one selection: ctrl-click and shift-click
 * move the selection to the file last clicked.
 *
 * Gate-19 @e2e traceability:
 *   @e2e image-widget::file-picker-opens-on-button-click
 *   @e2e image-widget::file-picker-filters-to-image-mime-types
 *   @e2e image-widget::single-file-selection-only
 *
 * @spec openspec/specs/image-widget/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, test } from '@playwright/test'
import * as fs from 'node:fs'
import * as path from 'node:path'
import { ensureDefaultWidgetRestriction } from './fixtures/role-feature-permissions.ts'
import {
	clearSeededWidgets,
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import {
	ADMIN,
	apiAs,
	davRemove,
	mkdirs,
	openAddWidgetDialog,
	putFile,
} from './support/filesWidget.ts'

const FOLDER = `e2e-image-pick-${Date.now()}`
const IMAGES = ['image-1', 'image-2', 'image-3']
const PNG = fs.readFileSync(path.join(__dirname, 'fixtures', 'tiny.png'))

let api: APIRequestContext
let dashboard: SeededDashboard | null = null
let restoreWidgetRestriction: (() => Promise<void>) | null = null

test.describe.configure({ timeout: 120_000 })

test.beforeAll(async () => {
	restoreWidgetRestriction = await ensureDefaultWidgetRestriction()
	api = await apiAs()
	dashboard = await seedActiveDashboard(api, `E2E Image file picker ${Date.now()}`)
	await clearSeededWidgets(api, dashboard.id)
	// GIVEN a folder of 3 images and 7 documents.
	await mkdirs(api, ADMIN.user, FOLDER)
	for (const name of IMAGES) {
		await putFile(api, ADMIN.user, `${FOLDER}/${name}.png`, PNG)
	}
	for (let i = 1; i <= 7; i++) {
		await putFile(
			api,
			ADMIN.user,
			`${FOLDER}/document-${i}.txt`,
			`document ${i}`,
		)
	}
})

test.afterAll(async () => {
	await davRemove(api, ADMIN.user, FOLDER)
	await removeSeededDashboard(api, dashboard)
	await api.dispose()
	await restoreWidgetRestriction?.()
})

/**
 * Open the Image form on its Upload source and click "Pick from Files".
 *
 * @param page the page.
 * @return the file picker dialog.
 */
async function openPicker(page: Page): Promise<Locator> {
	const dialog = await openAddWidgetDialog(page, 'image')
	await dialog
		.locator('[data-testid="image-source-upload"]')
		.check({ force: true })
	await dialog.getByRole('button', { name: 'Pick from Files' }).click()
	const picker = page.getByRole('dialog', { name: 'Pick from Files' })
	await expect(picker).toBeVisible({ timeout: 15_000 })
	return picker
}

/**
 * The picker's file rows, once the listing has loaded.
 *
 * @param picker the file picker dialog.
 * @return the rows.
 */
function rows(picker: Locator): Locator {
	return picker.locator('tr[data-testid="file-list-row"]')
}

/**
 * Descend into the seeded folder.
 *
 * @param picker the file picker dialog.
 * @return nothing.
 */
async function enterFolder(picker: Locator): Promise<void> {
	await rows(picker).filter({ hasText: FOLDER }).first().click()
	await expect(rows(picker).first()).toContainText('image-1', { timeout: 15_000 })
}

// @e2e image-widget::file-picker-opens-on-button-click
test('Pick from Files opens the file picker on the user Files, offering the Choose button', async ({
	page,
}) => {
	const picker = await openPicker(page)
	await expect(
		rows(picker).filter({ hasText: FOLDER }),
		'the seeded folder of the user Files is not listed',
	).toBeVisible({ timeout: 15_000 })
	// The seeded folder sits at the root of the user Files, so seeing it proves
	// the picker opened there. Skeleton folders such as Documents are not
	// asserted: an instance without skeleton files (as in CI) has none.
	await expect(picker.getByRole('button', { name: 'Choose' })).toBeVisible()
})

// @e2e image-widget::file-picker-filters-to-image-mime-types
test('in a folder of 3 images and 7 documents the picker lists the 3 images and no document', async ({
	page,
}) => {
	const picker = await openPicker(page)
	await enterFolder(picker)
	await expect(rows(picker)).toHaveCount(3)
	for (const name of IMAGES) {
		await expect(rows(picker).filter({ hasText: name })).toHaveCount(1)
	}
	await expect(picker.getByText('document-1', { exact: false })).toHaveCount(0)
})

// @e2e image-widget::single-file-selection-only
test('ctrl-click and shift-click leave only the file last clicked selected', async ({
	page,
}) => {
	const picker = await openPicker(page)
	await enterFolder(picker)
	const row = (name: string): Locator => rows(picker).filter({ hasText: name })

	await row('image-1').click()
	await expect(row('image-1')).toHaveAttribute('aria-selected', 'true')

	await row('image-2').click({ modifiers: ['Control'] })
	await expect(row('image-2')).toHaveAttribute('aria-selected', 'true')
	await expect(row('image-1')).toHaveAttribute('aria-selected', 'false')

	await row('image-3').click({ modifiers: ['Shift'] })
	await expect(row('image-3')).toHaveAttribute('aria-selected', 'true')
	await expect(row('image-1')).toHaveAttribute('aria-selected', 'false')
	await expect(row('image-2')).toHaveAttribute('aria-selected', 'false')
	await expect(picker.locator('tr[aria-selected="true"]')).toHaveCount(1)
})
