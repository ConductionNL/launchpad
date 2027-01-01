/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The section heading widget, "Tussenkop" (widgets REQ-WDG-031): a
 * full-width heading with one line of explanation, on the page ground.
 *
 * The scenario's WHEN is an editor adding the heading in edit mode, so the
 * test does that: Edit, Add widget in the edit bar, Section heading chosen in
 * the picker and placed with its Add widget button (REQ-WDG-040), the form's
 * Heading and Explanation, Add. The API only seeds the
 * empty dashboard and reads the stored placement back. "Without a card" is
 * read from the widget wrapper's computed style: no border and a transparent
 * background, which is what a card placement does not have.
 *
 * Gate-19 @e2e traceability:
 *   @e2e widgets::a-section-heading-heads-a-group
 *
 * @spec openspec/specs/widgets/spec.md
 */

import type { APIRequestContext } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, request, test } from '@playwright/test'
import { BASE_URL } from './support/baseUrl.ts'
import { basicAuth } from './support/basicAuth.ts'
import {
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import {
	addAndSaveDraft,
	enterEditMode,
	MORE_MENU,
} from './support/dashboardSwitcher.ts'
import { entranceSettled } from './support/gridMotion.ts'
import { chooseAndAdd } from './support/widgetPicker.ts'

const ADMIN = {
	user: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	pass: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}

let api: APIRequestContext
let seeded: SeededDashboard | null = null

test.beforeAll(async () => {
	api = await request.newContext({
		baseURL: BASE_URL,
		...basicAuth(ADMIN.user, ADMIN.pass),
		extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
	})
	seeded = await seedActiveDashboard(api, `E2E Section heading ${Date.now()}`)
})

test.afterAll(async () => {
	await removeSeededDashboard(api, seeded)
	await api?.dispose()
})

test('a section heading heads a group', async ({ page }) => {
	// @e2e widgets::a-section-heading-heads-a-group
	await page.goto('/index.php/apps/launchpad/')
	await expect(page.locator(MORE_MENU)).toBeVisible({ timeout: 30_000 })

	// GIVEN an editor in edit mode.
	await enterEditMode(page)

	// WHEN they add a Section heading "Samenwerken" with the line
	// "De tegels van het team".
	await page.locator('[data-testid="cn-page-edit-bar-add-widget"]').click()
	await chooseAndAdd(
		page.locator('[data-testid="widget-picker-type-section-heading"]'),
	)
	const dialog = page.getByRole('dialog', { name: /set up widget/i })
	await expect(dialog).toBeVisible({ timeout: 10_000 })
	await dialog.getByLabel('Heading', { exact: true }).fill('Samenwerken')
	await dialog
		.getByLabel('Explanation', { exact: true })
		.fill('De tegels van het team')
	// REQ-EDIT-001/002: Save in the window puts it in the draft; the edit-mode Save stores it.
	await addAndSaveDraft(page, dialog)

	// The placement was stored with that content.
	const read = await api.get(
		`/index.php/apps/launchpad/api/dashboard/${seeded!.id}`,
	)
	expect(read.status()).toBe(200)
	const placements = ((await read.json()).placements ?? []) as Array<{
		widgetId: string
		content: Record<string, unknown> | null
	}>
	const stored = placements.filter((p) => p.widgetId === 'section-heading')
	expect(stored).toHaveLength(1)
	expect(stored[0].content).toMatchObject({
		title: 'Samenwerken',
		description: 'De tegels van het team',
	})

	// THEN a full-width heading "Samenwerken" with that line below it and a
	// rule under both, without a card.
	const heading = page.locator('[data-testid="section-heading-widget"]')
	await expect(heading).toHaveCount(1)
	await expect(heading).toBeVisible({ timeout: 15_000 })
	const title = heading.getByRole('heading', { level: 2 })
	const line = heading.locator('.lp-section-heading__description')
	await expect(title).toHaveText('Samenwerken')
	await expect(line).toHaveText('De tegels van het team')
	// The edit-mode Save leaves edit mode, and the grid enters again.
	await expect(
		page.locator('.launchpad-grid-item--motion', { has: heading }),
	).toHaveCount(1)
	await entranceSettled(page)
	const titleBox = await title.boundingBox()
	const lineBox = await line.boundingBox()
	expect(lineBox!.y, 'the line sits below the heading').toBeGreaterThanOrEqual(
		titleBox!.y + titleBox!.height - 1,
	)

	await expect(heading).toHaveCSS('border-bottom-width', '1px')
	await expect(heading).not.toHaveCSS('border-bottom-style', 'none')
	const headingBox = await heading.boundingBox()
	expect(
		headingBox!.y + headingBox!.height,
		'the rule is under both',
	).toBeGreaterThanOrEqual(lineBox!.y + lineBox!.height)

	const grid = await page
		.locator('[data-testid="launchpad-dashboard-region"]')
		.boundingBox()
	expect(headingBox!.width, 'full width').toBeGreaterThan(grid!.width * 0.9)

	const wrapper = page
		.locator(
			'.launchpad-widget[data-widget-id="section-heading"] .cn-widget-wrapper',
		)
		.first()
	await expect(wrapper).toHaveCSS('border-top-width', '0px')
	await expect(wrapper).toHaveCSS('background-color', 'rgba(0, 0, 0, 0)')
	await expect(wrapper.locator('.cn-widget-wrapper__title')).toHaveCount(0)

	// Review item 23: the title is not clipped. The wrapper hides what leaves
	// its one-row cell, so the heading's box must lie fully inside the cell
	// (the 25 + 18px line heights pushed it 4px out at the top).
	const cell = await page
		.locator('.launchpad-widget[data-widget-id="section-heading"]')
		.first()
		.locator('xpath=ancestor::*[contains(@class, "grid-stack-item-content")][1]')
		.boundingBox()
	const shown = await title.boundingBox()
	expect(shown!.y, 'the title starts inside its cell').toBeGreaterThanOrEqual(
		cell!.y - 0.5,
	)
	expect(shown!.x, 'the title starts inside its cell').toBeGreaterThanOrEqual(
		cell!.x - 0.5,
	)
	expect(
		shown!.y + shown!.height,
		'the title ends inside its cell',
	).toBeLessThanOrEqual(cell!.y + cell!.height + 0.5)
	expect(
		await title.evaluate((el) => {
			const clip = el.closest('.cn-widget-wrapper') as HTMLElement
			return (
				el.getBoundingClientRect().top
				>= clip.getBoundingClientRect().top - 0.5
			)
		}),
		'the wrapper does not cut the top of the title',
	).toBe(true)
})
