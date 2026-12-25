/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The dashboard settings window scrolls once (REVIEW-LAUNCHPAD 64): the tab
 * strip sits in the dialog's head with the title, only the body scrolls, the
 * icon grid wraps instead of scrolling sideways, and the Details tab's labels
 * and hints follow board LpDashboardSettings (every select labelled, one
 * hint size, the Default dashboard switch with its hint under its label).
 *
 * The admin owns a dashboard seeded for the run, removed afterwards.
 *
 *   @e2e dashboards::the-settings-window-scrolls-in-one-area-under-a-fixed-head
 *   @e2e dashboards::every-details-field-is-labelled-and-its-hint-sits-with-it
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, test } from '@playwright/test'
import { installBundleOverride } from './support/bundleOverride.ts'
import {
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import { MORE_MENU, openDashboardSettings } from './support/dashboardSwitcher.ts'
import { adminContext } from './support/principals.ts'

const STAMP = Date.now().toString(36)

let admin: APIRequestContext
let dashboard: SeededDashboard | null = null

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)

/**
 * Open the seeded dashboard's settings on the Details tab.
 *
 * @param page the page.
 * @return the dialog.
 */
async function openDetails(page: Page): Promise<Locator> {
	await installBundleOverride(page.context())
	await page.setViewportSize({ width: 1280, height: 720 })
	await page.goto('/index.php/apps/launchpad', { waitUntil: 'domcontentloaded' })
	await expect(
		page.locator(
			`[data-testid="launchpad-dashboard-region"][data-dashboard-uuid="${dashboard!.uuid}"]`,
		),
	).toBeVisible({ timeout: 30_000 })
	await expect(page.locator(MORE_MENU)).toBeVisible({ timeout: 30_000 })
	await openDashboardSettings(page)
	await page.locator('[data-test="config-tab-general"]').click()
	await expect(page.locator('[data-test="config-panel-general"]')).toBeVisible()
	return page.locator('[data-testid="dashboard-config-dialog"]').first()
}

test.beforeAll(async () => {
	admin = await adminContext()
	dashboard = await seedActiveDashboard(admin, `E2E One scroll ${STAMP}`)
})

test.afterAll(async () => {
	if (admin) {
		await removeSeededDashboard(admin, dashboard).catch(() => undefined)
		await admin.dispose()
	}
})

// @e2e dashboards::the-settings-window-scrolls-in-one-area-under-a-fixed-head
test('the settings window has one scrolling element and the tabs stay in its head', async ({
	page,
}) => {
	const dialog = await openDetails(page)

	// The strip is part of the sticky head, not of the scrolling body.
	await expect(
		page.locator('[data-testid="cn-dialog-head"] [data-test="config-tabs"]'),
	).toBeVisible()

	const scrollers = await page.evaluate(() => {
		const root = document.querySelector('.modal-container') ?? document.body
		return [...root.querySelectorAll('*')]
			.filter((el) => {
				const style = getComputedStyle(el)
				const scrollsY =
					/(auto|scroll)/.test(style.overflowY)
					&& el.scrollHeight > el.clientHeight + 1
				const scrollsX =
					/(auto|scroll)/.test(style.overflowX)
					&& el.scrollWidth > el.clientWidth + 1
				return scrollsY || scrollsX
			})
			.map((el) => el.className.toString())
	})
	expect(scrollers, `scrolling elements: ${scrollers.join(' | ')}`).toHaveLength(1)

	// Scrolling the body leaves the tab strip where it was.
	const strip = page.locator('[data-test="config-tabs"]')
	const before = await strip.boundingBox()
	await dialog.locator('[data-test="config-panel-general"]').hover()
	await page.mouse.wheel(0, 600)
	await page.waitForTimeout(300)
	const after = await strip.boundingBox()
	expect(after?.y).toBeCloseTo(before?.y ?? 0, 0)

	// The head covers the top of the scroller: nothing scrolls by above the title.
	const gap = await page.evaluate(() => {
		const head = document.querySelector('.cn-dialog__head')
		return (
			head!.getBoundingClientRect().top
			- head!.parentElement!.getBoundingClientRect().top
		)
	})
	expect(gap).toBeLessThanOrEqual(1)
})

// @e2e dashboards::every-details-field-is-labelled-and-its-hint-sits-with-it
test('the Details tab labels every field and stacks the switch hint under its label', async ({
	page,
}) => {
	await openDetails(page)
	const panel = page.locator('[data-test="config-panel-general"]')

	// The drill-down select shows its label, not covered by its input.
	const label = panel
		.locator(
			'[data-testid="dashboard-hierarchies-select"] .select__label, [data-testid="dashboard-hierarchies-select"] label',
		)
		.first()
	await expect(label).toHaveText('Drill-down levels')
	await label.scrollIntoViewIfNeeded()
	await page.screenshot({ path: 'test-results/dashboard-settings-details.png' })
	const box = await label.boundingBox()
	expect(box).not.toBeNull()
	const onTop = await page.evaluate(
		({ x, y }) => {
			const el = document.elementFromPoint(x, y)
			return (
				el?.closest('.select__label, label')?.textContent?.trim()
				?? el?.className?.toString()
			)
		},
		{ x: box!.x + 8, y: box!.y + box!.height / 2 },
	)
	expect(onTop).toBe('Drill-down levels')

	// One hint style: the web address hint matches the parent hint. Since
	// #3753 (board LpDashboardSettings) Parent dashboard sits beside Title, so
	// the two hints are in different columns; each starts where its own field
	// starts.
	const slugHint = panel.getByTestId('dashboard-slug-hint')
	const parentHint = panel.getByTestId('dashboard-parent-hint')
	const fontOf = (el: Locator) =>
		el.evaluate((node) => getComputedStyle(node).fontSize)
	const leftOf = async (el: Locator) => (await el.boundingBox())!.x
	const fieldOf = (el: Locator) =>
		el.locator(
			'xpath=ancestor::div[contains(@class, "dashboard-config__field")][1]',
		)
	expect(await fontOf(slugHint)).toBe(await fontOf(parentHint))
	expect(await leftOf(slugHint)).toBeCloseTo(await leftOf(fieldOf(slugHint)), 0)
	expect(await leftOf(parentHint)).toBeCloseTo(
		await leftOf(fieldOf(parentHint)),
		0,
	)

	// The switch's hint sits under its label.
	const switchText = panel.locator('.dashboard-config__switch-text')
	const strong = await switchText.locator('strong').boundingBox()
	const hint = await switchText.locator('.dashboard-config__hint').boundingBox()
	expect(hint!.y).toBeGreaterThanOrEqual(strong!.y + strong!.height - 1)
})
