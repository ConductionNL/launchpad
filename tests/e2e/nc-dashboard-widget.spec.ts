/*!
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright end-to-end tests for the `nc-widget` placement type covering
 * Task 8 of the `nc-dashboard-widget-proxy` OpenSpec change.
 *
 * Drives the real runtime-shell add-widget flow: sidebar → personal-row cog
 * → "Add widget" → "Custom widget" → Add Widget modal → pick "Nextcloud Widget" →
 * choose a widget in the grid picker → save.
 *
 * Scenarios (REQ-WDG-018, REQ-WDG-019, REQ-WDG-021):
 *  - an nc-widget renders (native bridge OR API-list fallback) once placed
 *  - the renderer falls back to the API list when no native bundle registers
 *  - the empty-list response shows the translated "No items available" string
 *
 * Gate traceability:
 *   @e2e widgets::empty-list-state
 *
 * @spec openspec/changes/nc-dashboard-widget-proxy/tasks.md#task-8
 */

import type { APIRequestContext, Page } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, test } from '@playwright/test'
import { ensureDefaultWidgetRestriction } from './fixtures/role-feature-permissions.ts'
import {
	closeSidebar,
	gotoLaunchPad,
	openAddWidgetModal,
} from './fixtures/widget-flow.ts'
import {
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import { adminContext } from './support/principals.ts'

let restoreWidgetRestriction: (() => Promise<void>) | null = null
let api: APIRequestContext | null = null
let seeded: SeededDashboard | null = null

test.beforeAll(async () => {
	restoreWidgetRestriction = await ensureDefaultWidgetRestriction()
	// openAddWidgetModal drives the cog of a PERSONAL dashboard row. Since a
	// read no longer mints 'My Dashboard' (REQ-SHELL-005 first-visit choice),
	// the admin may have none, so the file brings its own active one.
	api = await adminContext()
	seeded = await seedActiveDashboard(api, `E2E nc-widget ${Date.now()}`)
})

test.afterAll(async () => {
	if (api) {
		await removeSeededDashboard(api, seeded)
		await api.dispose()
	}
	await restoreWidgetRestriction?.()
})

/**
 * Add an nc-widget placement by picking the first widget in the grid picker.
 *
 * @param {Page} page Playwright page.
 * @return {Promise<boolean>} true if a widget was placed, false if the picker
 *   had no widgets (NC instance without dashboard widgets).
 */
async function addNcWidget(page: Page): Promise<boolean> {
	await openAddWidgetModal(page, 'nc-widget')
	const dialog = page.getByRole('dialog', { name: /set up widget/i })

	// The grid picker lists discovered Nextcloud dashboard widgets.
	const cards = dialog.locator('.cn-nc-widget-grid-picker__card')
	const empty = dialog.locator('.cn-nc-widget-grid-picker__empty')
	await expect(cards.first().or(empty)).toBeVisible({ timeout: 8_000 })
	if (await empty.isVisible().catch(() => false)) {
		return false
	}
	await cards.first().click()

	const addBtn = dialog.getByRole('button', { name: /^save$/i })
	await expect(addBtn).toBeEnabled({ timeout: 5_000 })
	await addBtn.click()
	await expect(dialog).not.toBeVisible({ timeout: 8_000 })
	await closeSidebar(page)
	return true
}

test.describe('nc-widget — Nextcloud Dashboard widget placement', () => {
	test.beforeEach(async ({ page }) => {
		await gotoLaunchPad(page)
	})

	// @e2e widgets::an-added-nextcloud-widget-settles-in-a-final-state
	test('REQ-WDG-019: an added nc-widget renders its proxy cell', async ({
		page,
	}) => {
		const placed = await addNcWidget(page)
		test.skip(
			!placed,
			'No Nextcloud dashboard widgets installed in this instance',
		)

		// The nc-widget renderer mounts a cell that resolves to a final state.
		// Without an injected native bundle the renderer settles on the API
		// list body (`__body`, rendered with `v-if` in non-native mode); when a
		// native bundle registers it instead reveals `__native` (v-show) and
		// drops `__body`. Assert a visible final state via a poll so either
		// branch satisfies REQ-WDG-019.
		const cell = page.locator('.cn-nc-widget-widget').first()
		await expect(cell).toBeVisible({ timeout: 8_000 })
		await expect
			.poll(
				async () => {
					const bodyVisible = await cell
						.locator('.cn-nc-widget-widget__body')
						.isVisible()
						.catch(() => false)
					const nativeVisible = await cell
						.locator('.cn-nc-widget-widget__native')
						.isVisible()
						.catch(() => false)
					return bodyVisible || nativeVisible
				},
				{ timeout: 10_000 },
			)
			.toBe(true)
	})

	// @e2e widgets::callback-never-registers-full-api-fallback
	test('REQ-WDG-019: widget falls back to the API list when no native bundle registers', async ({
		page,
	}) => {
		// Force the API path: stub the items endpoint with two recommendations
		// and ensure no native callback registers (default — we inject none).
		await page.route('**/api/widgets/items**', async (route) => {
			await route.fulfill({
				status: 200,
				contentType: 'application/json',
				body: JSON.stringify({
					items: {
						recommendations: [
							{
								title: 'Rec A',
								subtitle: 'Sub A',
								link: '/a',
								iconUrl: '',
								sinceId: '1',
							},
							{
								title: 'Rec B',
								subtitle: 'Sub B',
								link: '/b',
								iconUrl: '',
								sinceId: '2',
							},
						],
					},
					meta: { recommendations: { iconUrl: '' } },
				}),
			})
		})

		const placed = await addNcWidget(page)
		test.skip(
			!placed,
			'No Nextcloud dashboard widgets installed in this instance',
		)

		const cell = page.locator('.cn-nc-widget-widget').first()
		await expect(cell).toBeVisible({ timeout: 8_000 })
		// After the native-poll window elapses the API body becomes the final
		// state. Accept the body OR a rendered item (either proves fallback).
		const apiState = cell.locator(
			'.cn-nc-widget-widget__body, .cn-nc-widget-widget__item',
		)
		await expect(apiState.first()).toBeVisible({ timeout: 10_000 })
	})

	// @e2e widgets::empty-list-state
	test('REQ-WDG-021: empty-list state shows the translated string', async ({
		page,
	}) => {
		// The renderer reads Launchpad's own /api/widgets/items since #4486
		// (before that Nextcloud's OCS widget-items endpoint, v1 or v2); both
		// take the same widget ids and are answered with the same OCS body.
		// Every requested widget answers an empty list WITHOUT its own
		// emptyContentMessage, so the library's translated fallback shows
		// (nc-widget spec: a widget's own words win when it has them).
		await page.route(
			(url) =>
				/\/apps\/dashboard\/api\/v[12]\/widget-items$/.test(url.pathname)
				|| url.pathname.endsWith('/apps/launchpad/api/widgets/items'),
			async (route) => {
				const url = new URL(route.request().url())
				const ids = [...url.searchParams.entries()]
					.filter(([key]) => key.startsWith('widgets'))
					.map(([, value]) => value)
				const data = Object.fromEntries(
					ids.map((id) => [
						id,
						{
							items: [],
							emptyContentMessage: '',
							halfEmptyContentMessage: '',
						},
					]),
				)
				await route.fulfill({
					status: 200,
					contentType: 'application/json',
					body: JSON.stringify({
						ocs: {
							meta: { status: 'ok', statuscode: 200, message: 'OK' },
							data,
						},
					}),
				})
			},
		)

		const placed = await addNcWidget(page)
		test.skip(
			!placed,
			'No Nextcloud dashboard widgets installed in this instance',
		)

		const cell = page.locator('.cn-nc-widget-widget').first()
		await expect(cell).toBeVisible({ timeout: 8_000 })
		// Empty-list final state: the empty placeholder must appear and no
		// item links must be rendered.
		// The renderer has no dedicated `__empty` element — loading, no-widget
		// and empty-list all render through `__state`; assert on the translated
		// empty-list string so this still pins REQ-WDG-021 specifically.
		const empty = cell.locator('.cn-nc-widget-widget__state', {
			hasText: /no items available/i,
		})
		await expect(empty).toBeVisible({ timeout: 10_000 })
		await expect(cell.locator('.cn-nc-widget-widget__item')).toHaveCount(0)
	})
})
