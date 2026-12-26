/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Searching Add widget for "tiles" after the multi-tile widget was retired
 * (layout-widgets-replace-multi-tile): the App or link tile, Container and
 * Tabs answer the search, and the old "Tiles for several apps at once" card
 * is gone from the catalogue.
 *
 * The owner is a throwaway account with one empty personal dashboard, in
 * English (the scenario's language), who opens the picker from the edit
 * bar's Add widget.
 *
 * Gate-19 @e2e traceability:
 *   @e2e app-tile-widget::the-catalogue-has-no-multi-tile-widget
 *
 * @spec openspec/specs/app-tile-widget/spec.md
 */

import type { OwnDashboard } from './support/ownDashboard.ts'

import { expect, test } from '@playwright/test'
import { enterEditMode } from './support/dashboardSwitcher.ts'
import { setLanguage } from './support/orWidget.ts'
import {
	openOwnDashboard,
	placedWidgetCount,
	setUpOwnDashboard,
	tearDownOwnDashboard,
} from './support/ownDashboard.ts'

const DASHBOARD = `Tiles search ${Date.now()}`

let own: OwnDashboard

test.setTimeout(120_000)

test.beforeAll(async () => {
	own = await setUpOwnDashboard('e2e-tiles-search', DASHBOARD)
	await setLanguage(own.owner, 'en')
})

test.afterAll(async () => {
	await tearDownOwnDashboard(own)
})

// @e2e app-tile-widget::the-catalogue-has-no-multi-tile-widget
test('searching Add widget for "tiles" lists the App or link tile, Container and Tabs, and no multi-tile widget', async ({
	browser,
}) => {
	const count = await placedWidgetCount(own.owner.api, own.id)
	const { context, page } = await openOwnDashboard(browser, own, count)
	try {
		await enterEditMode(page)
		await page
			.locator('.launchpad-edit-mode')
			.getByRole('button', { name: 'Add widget', exact: true })
			.first()
			.click()
		const picker = page
			.getByRole('dialog')
			.filter({ hasText: 'Add widget' })
			.last()
		await expect(picker).toBeVisible({ timeout: 10_000 })

		const search = picker
			.getByRole('textbox', { name: /search/i })
			.or(picker.getByRole('searchbox'))
			.first()
		await search.fill('tiles')

		const cards = picker.locator('.cn-widget-picker__card:visible')
		for (const name of ['App or link tile', 'Container', 'Tabs']) {
			await expect(
				cards.filter({ hasText: name }).first(),
				`"${name}" does not answer the search for tiles`,
			).toBeVisible()
		}
		await expect(picker.getByText('Tiles for several apps at once')).toHaveCount(
			0,
		)
	} finally {
		await context.close()
	}
})
