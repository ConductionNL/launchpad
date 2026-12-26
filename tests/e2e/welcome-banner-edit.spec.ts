/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Editing the welcome banner keeps it a banner (REVIEW-LAUNCHPAD 68). The
 * header form (nextcloud-vue CnHeaderWidgetForm) used to rebuild the content
 * from its own fields and drop `banner` and `showWeek`, so after one edit the
 * start page's banner was a plain header without its week line. The form now
 * keeps the stored keys it has no field for (nextcloud-vue#2496).
 *
 * The banner is placed through the API with the start seed's content
 * (StartPageWidgetSeeds::welcomeBanner) on a fresh dashboard; the title is
 * changed through Edit widget, saved, and read back from the API and the page.
 *
 *   @e2e default-widget-bundle::the-start-page-opens-on-the-welcome-banner-row
 *
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 */

import { expect, test } from '@playwright/test'
import { installBundleOverride } from './support/bundleOverride.ts'
import { enterEditMode, saveEditDraft } from './support/dashboardSwitcher.ts'
import {
	headerPlacements,
	headerSuite,
	openWorkspace,
} from './support/headerWidget.ts'

test.setTimeout(120_000)

const suite = headerSuite()

/** The start seed's welcome banner, as StartPageWidgetSeeds writes it. */
const WELCOME = {
	title: 'Today',
	banner: true,
	greeting: true,
	showDate: true,
	showWeek: true,
}

test('an edited banner title is saved and the placement is still a banner with its week line', async ({
	page,
}) => {
	const id = await suite.place(WELCOME, 0, 2)
	await installBundleOverride(page.context())
	await openWorkspace(page)
	await expect(
		page.locator(`[data-placement-id="${id}"] .launchpad-widget--banner`),
	).toBeVisible({ timeout: 30_000 })

	await enterEditMode(page)
	const cell = page.locator(`[data-placement-id="${id}"]`)
	await cell.locator('[data-testid="cn-widget-edit-cog"] button').first().click()
	await page.locator('[data-testid="cn-widget-edit-cog-edit"]').first().click()
	// Edit opens the kit's Widget settings window since #3902.
	const dialog = page.getByRole('dialog', { name: /widget settings/i })
	await expect(dialog).toBeVisible({ timeout: 10_000 })

	// The banner's own Title is in the window's Content section, which comes
	// before Appearance (whose custom title is a different field).
	const title = dialog.getByRole('textbox', { name: 'Title', exact: true }).first()
	await expect(title).toHaveValue('Today')
	await title.fill('Welcome to the office')
	const save = dialog.locator('[data-testid="cn-widget-style-save"]')
	await expect(save).toBeEnabled({ timeout: 5_000 })
	await save.click()
	await expect(dialog).not.toBeVisible({ timeout: 10_000 })
	expect(await saveEditDraft(page)).toBeLessThan(300)

	await expect
		.poll(
			async () => {
				const headers = await headerPlacements(
					suite.api(),
					suite.dashboard().id,
				)
				return headers.map(
					(h) => (h.content as Record<string, unknown>)?.title,
				)
			},
			{ message: 'the edited title was not stored', timeout: 10_000 },
		)
		.toContain('Welcome to the office')

	const stored = (await headerPlacements(suite.api(), suite.dashboard().id)).find(
		(h) =>
			(h.content as Record<string, unknown>)?.title
			=== 'Welcome to the office',
	)!
	const content = stored.content as Record<string, unknown>
	expect(content.banner, 'the edit keeps banner').toBe(true)
	expect(content.showWeek, 'the edit keeps showWeek').toBe(true)
	expect(content.greeting).toBe(true)
	expect(content.showDate).toBe(true)

	await page.reload()
	const banner = page.locator(
		`[data-placement-id="${stored.id}"] .launchpad-widget--banner`,
	)
	await expect(
		banner,
		'the placement still renders as the welcome banner',
	).toBeVisible({ timeout: 30_000 })
	await expect(
		page.locator(
			`[data-placement-id="${stored.id}"] .cn-header-widget__subtitle`,
		),
	).toContainText(/week \d+/)
})
