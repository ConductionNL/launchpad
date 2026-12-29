/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The widget action menu follows the mode (REQ-WDG-050, review 27 Nov 2026
 * item 21): in view mode no widget offers "Create embed token" and a tile
 * shows no "..." at all; in edit mode an administrator finds Create embed
 * token in the edit menu of a widget and of a tile, linking to the Embeds
 * section of launchpad's admin page with that widget chosen; a widget inside
 * a well has the same menu (Configure, Duplicate, Create embed token, Remove);
 * a member who edits their own dashboard but may not create embed tokens gets
 * Configure, Duplicate and Remove, and no Create embed token.
 *
 * Gate-19 @e2e traceability:
 *   @e2e widgets::view-mode-shows-no-embed-action
 *   @e2e widgets::edit-mode-offers-the-embed-action
 *   @e2e widgets::a-member-without-embed-rights
 *
 * Seeds its own dashboard: a new dashboard gets the default bundle, tiles
 * and a Files widget.
 *
 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/widgets/spec.md#requirement-the-widget-action-menu-follows-the-mode-req-wdg-050
 */

import type { APIRequestContext, Page } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, test } from '@playwright/test'
import {
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import { enterEditMode, MORE_MENU } from './support/dashboardSwitcher.ts'
import {
	openOwnDashboard,
	seedTextWidget,
	setUpOwnDashboard,
	tearDownOwnDashboard,
} from './support/ownDashboard.ts'
import { adminContext } from './support/principals.ts'

const STAMP = Date.now().toString(36)
const EMBED = '[data-testid="widget-create-embed-token"]'

let admin: APIRequestContext
let dashboard: SeededDashboard | null = null

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)

/**
 * Open the seeded dashboard in view mode.
 *
 * @param page the page.
 */
async function openDashboard(page: Page): Promise<void> {
	await page.goto('/index.php/apps/launchpad', { waitUntil: 'domcontentloaded' })
	await expect(
		page.locator(
			`[data-testid="launchpad-dashboard-region"][data-dashboard-uuid="${dashboard!.uuid}"]`,
		),
	).toBeVisible({ timeout: 30_000 })
	await expect(page.locator(MORE_MENU)).toBeVisible({ timeout: 30_000 })
}

test.beforeAll(async () => {
	admin = await adminContext()
	dashboard = await seedActiveDashboard(admin, `E2E Widgetmenu ${STAMP}`)
})

test.afterAll(async () => {
	if (admin) {
		await removeSeededDashboard(admin, dashboard).catch(() => undefined)
		await admin.dispose()
	}
})

// @e2e widgets::view-mode-shows-no-embed-action
test('view mode: no widget offers Create embed token and a tile shows no menu', async ({
	page,
}) => {
	await openDashboard(page)
	// The default bundle's Nextcloud tile (review item 21 saw the menu there).
	const tile = page
		.locator('.launchpad-widget, .tile-widget')
		.filter({ hasText: /^\s*Nextcloud\s*$/ })
		.first()
	await expect(tile).toBeVisible({ timeout: 30_000 })
	await tile.hover()
	await expect(page.locator(EMBED)).toHaveCount(0)
	await expect(page.getByTestId('cn-widget-edit-cog')).toHaveCount(0)
	// REQ-WDG-050: a tile has no menu; the other cards carry only the reader's menu.
	await expect(tile.locator('.launchpad-widget__cog')).toHaveCount(0)
	await expect(
		page.locator('.launchpad-widget__cog:not(.launchpad-widget__cog--reader)'),
	).toHaveCount(0)
})

// @e2e widgets::edit-mode-offers-the-embed-action
test('edit mode: a widget and a tile carry Create embed token, linking to Embeds with it chosen', async ({
	page,
}) => {
	await openDashboard(page)
	await enterEditMode(page)

	const placements = await (
		await admin.get(`/index.php/apps/launchpad/api/dashboard/${dashboard!.id}`)
	).json()
	// The dashboard's title has no embed entry (REQ-TTL-003): the other widgets do.
	const list = (
		((placements.data ?? placements).placements ?? []) as Array<{
			id: number
			widgetId: string
		}>
	).filter((placement) => placement.widgetId !== 'title')
	expect(list.length).toBeGreaterThan(0)

	const menus = page
		.locator('.launchpad-grid-item')
		.filter({ hasNot: page.locator('.lp-title-widget') })
		.getByTestId('cn-widget-edit-cog')
	await expect(menus.first()).toBeVisible({ timeout: 30_000 })
	const count = await menus.count()
	expect(count).toBe(list.length)

	for (const index of [0, count - 1]) {
		await menus.nth(index).locator('button').first().click()
		const entry = page.locator(EMBED).filter({ visible: true })
		await expect(entry).toHaveCount(1)
		await expect(entry).toContainText('Create embed token')
		// NcActionLink puts the test id on its list item or on the link.
		const href = await entry.evaluate(
			(el) =>
				(el.closest('a') ?? el.querySelector('a'))?.getAttribute('href')
				?? null,
		)
		expect(href ?? '').toContain('embedType=widget')
		const id = new URL(href!, 'http://x').searchParams.get('embedId')
		expect(list.map((p) => String(p.id))).toContain(id)
		await page.keyboard.press('Escape')
		await expect(entry).toHaveCount(0)
	}
})

// @e2e widgets::edit-mode-offers-the-embed-action
test('edit mode: a widget inside a well has Configure, Duplicate, Create embed token and Remove', async ({
	page,
}) => {
	// A well holding one label one row tall (its menu must not be clipped or
	// covered by the resize handle); the server keys the child as it stores it.
	const added = await admin.post(
		`/index.php/apps/launchpad/api/dashboard/${dashboard!.id}/widgets`,
		{
			data: {
				widgetId: 'container',
				gridX: 0,
				gridY: 40,
				gridWidth: 4,
				gridHeight: 3,
				content: {
					title: 'Werk',
					placements: [
						{
							type: 'label',
							gridX: 0,
							gridY: 0,
							gridWidth: 2,
							gridHeight: 1,
							content: { text: 'Kind' },
						},
					],
				},
			},
		},
	)
	expect(added.status(), await added.text()).toBeLessThan(300)
	const well = await added.json()
	const placement = (well.data ?? well) as {
		id: number
		content: { placements: Array<{ uuid?: string }> }
	}
	const key = placement.content.placements[0].uuid
	expect(key, 'the stored child has a key').toMatch(/^[A-Za-z0-9_-]+$/)

	await openDashboard(page)
	await enterEditMode(page)

	const menu = page.getByTestId('container-child-menu').first()
	await expect(menu).toBeVisible({ timeout: 30_000 })
	await menu.locator('button').first().click()
	await expect(
		page.getByTestId('cn-widget-edit-cog-edit').filter({ visible: true }),
	).toHaveCount(1)
	await expect(
		page.getByTestId('widget-duplicate').filter({ visible: true }),
	).toHaveCount(1)
	await expect(
		page.getByTestId('cn-widget-edit-cog-delete').filter({ visible: true }),
	).toHaveCount(1)
	const entry = page.locator(EMBED).filter({ visible: true })
	await expect(entry).toHaveCount(1)
	const href = await entry.evaluate(
		(el) =>
			(el.closest('a') ?? el.querySelector('a'))?.getAttribute('href') ?? null,
	)
	expect(new URL(href!, 'http://x').searchParams.get('embedId')).toBe(
		`${placement.id}.${key}`,
	)

	// Duplicate puts a copy in the well, in the draft only.
	await page.getByTestId('widget-duplicate').filter({ visible: true }).click()
	await expect(page.getByTestId('container-child-menu')).toHaveCount(2)
	await expect(page.getByTestId('cn-page-edit-bar-draft')).toContainText('1')
	const stored = await (
		await admin.get(`/index.php/apps/launchpad/api/dashboard/${dashboard!.id}`)
	).json()
	const storedWell = (
		(stored.data ?? stored).placements as Array<{
			id: number
			content: { placements: unknown[] }
		}>
	).find((p) => p.id === placement.id)
	expect(storedWell?.content.placements).toHaveLength(1)
	await page.getByTestId('cn-page-edit-bar-cancel').click()
	await page.getByTestId('cn-page-leave-discard').click()

	// Create embed token opens the Embeds form with the child chosen.
	await enterEditMode(page)
	await page
		.getByTestId('container-child-menu')
		.first()
		.locator('button')
		.first()
		.click()
	await page.locator(EMBED).filter({ visible: true }).click()
	await expect(page).toHaveURL(/settings\/admin\/launchpad/, { timeout: 30_000 })
	await expect(page.locator('[data-test="embed-subject-widget"]')).toContainText(
		'›',
		{ timeout: 30_000 },
	)
})

// @e2e widgets::a-member-without-embed-rights
test('a member editing their own dashboard sees Configure, Duplicate and Remove, and no Create embed token', async ({
	browser,
}) => {
	const own = await setUpOwnDashboard(
		'e2e-menu-member',
		`E2E member menu ${STAMP}`,
	)
	// A plain account (no admin): it edits its own dashboard, and only an
	// administrator may create embed tokens.
	await seedTextWidget(
		own.owner.api,
		own.id,
		{ x: 0, y: 0, w: 4, h: 3 },
		'Member widget',
	)
	const { context, page } = await openOwnDashboard(browser, own, 1)
	try {
		await enterEditMode(page)
		const menu = page
			.locator('.launchpad-grid-item')
			.filter({ hasNot: page.locator('.lp-title-widget') })
			.getByTestId('cn-widget-edit-cog')
		await expect(menu).toHaveCount(1, { timeout: 30_000 })
		await menu.locator('button').first().click()
		await expect(
			page.getByTestId('cn-widget-edit-cog-edit').filter({ visible: true }),
		).toHaveCount(1)
		await expect(
			page.getByTestId('widget-duplicate').filter({ visible: true }),
		).toHaveCount(1)
		await expect(
			page.getByTestId('cn-widget-edit-cog-delete').filter({ visible: true }),
		).toHaveCount(1)
		await expect(page.locator(EMBED)).toHaveCount(0)
		await expect(
			page.getByRole('menuitem', { name: /embed token/i }),
		).toHaveCount(0)
		await page.keyboard.press('Escape')
	} finally {
		await context.close()
		await tearDownOwnDashboard(own)
	}
})
