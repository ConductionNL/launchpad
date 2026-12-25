/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Tabs widget (layout-widgets-replace-multi-tile D1): added through Add
 * widget, Layout; its form adds a second tab; each tab shows its own widgets
 * on the well's inner grid; the strip follows the WAI-ARIA tabs pattern; and
 * the server keeps wells and tabs to three nested levels (REQ-CONT-006).
 *
 * The widgets inside the tabs are written over the API here. Putting an App
 * or link tile in a tab through the UI and the edit-mode Save join this file
 * when the app-link-tile-widget and edit-mode-draft-and-save changes land.
 *
 * Gate-19 @e2e traceability:
 *   @e2e tabs-widget::add-tabs
 *   @e2e tabs-widget::move-with-the-keyboard
 *   @e2e tabs-widget::tiles-in-two-tabs
 *
 * @spec openspec/changes/archive/2026-11-27-layout-widgets-replace-multi-tile/tasks.md#task-1
 */

import type { APIRequestContext } from '@playwright/test'
import type { Principal } from './support/principals.ts'

import { expect, test } from '@playwright/test'
import { loginAs } from './fixtures/secondary-user.ts'
import { enterEditMode, saveEditDraft } from './support/dashboardSwitcher.ts'
import {
	adminContext,
	allowPersonalDashboards,
	API,
	createPrincipal,
	removePrincipal,
} from './support/principals.ts'

const APP = '/index.php/apps/launchpad'
const RUN = Date.now()

let admin: APIRequestContext
let owner: Principal | null = null
let dashboard: { id: number; slug: string } | null = null

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)

test.beforeAll(async () => {
	admin = await adminContext()
	await allowPersonalDashboards(admin, true)
	owner = await createPrincipal(admin, 'e2e-tabs')
	const created = await owner.api.post(`${API}/dashboard`, {
		data: { name: `E2E Tabs ${RUN}`, slug: `e2e-tabs-${RUN}` },
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	const dash = (await created.json()).dashboard
	dashboard = { id: Number(dash.id), slug: String(dash.slug) }
})

test.afterAll(async () => {
	if (dashboard !== null && owner !== null) {
		await owner.api.delete(`${API}/dashboard/${dashboard.id}`)
	}
	await removePrincipal(admin, owner)
	await admin.dispose()
})

/** A text widget as a child of a tab or a well. */
function text(value: string) {
	return {
		type: 'text',
		gridX: 0,
		gridY: 0,
		gridWidth: 2,
		gridHeight: 2,
		content: { text: value, contentMode: 'markdown' },
	}
}

// @e2e tabs-widget::add-tabs
test('Tabs is added through Add widget, Layout, with a second tab from its form', async ({
	browser,
}) => {
	const { context, page } = await loginAs(
		browser,
		owner!.username,
		owner!.password,
	)
	try {
		await page.goto(`${APP}/${dashboard!.slug}`)
		await enterEditMode(page)
		await page.locator('[data-testid="cn-page-edit-bar-add-widget"]').click()
		await page
			.getByRole('button', { name: /^Layout/ })
			.first()
			.click()
		// The Tabs card itself: since REQ-WDG-040 every card also repeats its
		// line in an aria-hidden hover overlay, so the line's text is on the
		// page twice.
		await page.getByTestId('widget-picker-type-tabs').click()
		await page
			.getByRole('button', { name: 'Add widget', exact: true })
			.last()
			.click()
		await expect(page.locator('[data-testid="tabs-widget-form"]')).toBeVisible()
		await page.locator('[data-testid="tabs-widget-form-add"]').click()
		// The "Set up widget" window's submit reads Save in create mode too (REQ-WDG-010).
		await page
			.getByRole('dialog', { name: /set up widget/i })
			.getByRole('button', { name: 'Save', exact: true })
			.click()

		const widget = page.locator('[data-testid="tabs-widget"]').last()
		await expect(widget.getByRole('tab')).toHaveText(['Tab 1', 'Tab 2'])
		// REQ-EDIT-002: the edit-mode Save stores the new widget.
		expect(await saveEditDraft(page)).toBe(200)
		const stored = await (
			await owner!.api.get(`${API}/dashboard/${dashboard!.id}`)
		).json()
		const tabs = (stored.placements ?? []).find(
			(row: { widgetId: string }) => row.widgetId === 'tabs',
		)
		expect(tabs?.content?.tabs).toHaveLength(2)
	} finally {
		await context.close()
	}
})

// @e2e tabs-widget::move-with-the-keyboard
test('each tab shows its own widgets, and the arrow keys, Home and End move between tabs', async ({
	browser,
}) => {
	const res = await owner!.api.post(`${API}/dashboard/${dashboard!.id}/widgets`, {
		data: {
			widgetId: 'tabs',
			gridX: 0,
			gridY: 8,
			gridWidth: 6,
			gridHeight: 5,
			content: {
				title: 'Werk',
				tabs: [
					{ id: 'team', title: 'Team', placements: [text(`team ${RUN}`)] },
					{
						id: 'projects',
						title: 'Projects',
						placements: [text(`projects ${RUN}`)],
					},
					{ id: 'news', title: 'News', placements: [] },
				],
			},
		},
	})
	expect(res.status(), await res.text()).toBeLessThan(300)

	const { context, page } = await loginAs(
		browser,
		owner!.username,
		owner!.password,
	)
	try {
		await page.goto(`${APP}/${dashboard!.slug}`)
		const widget = page
			.locator('[data-testid="tabs-widget"]')
			.filter({ has: page.getByRole('tab', { name: 'Projects' }) })
		const strip = widget.getByRole('tablist', { name: 'Werk' })
		await expect(strip).toBeVisible({ timeout: 30_000 })
		const tabs = strip.getByRole('tab')
		await expect(tabs.nth(0)).toHaveAttribute('aria-selected', 'true')
		await expect(widget.getByRole('tabpanel')).toContainText(`team ${RUN}`)

		await tabs.nth(0).focus()
		await page.keyboard.press('ArrowRight')
		await expect(tabs.nth(1)).toHaveAttribute('aria-selected', 'true')
		await expect(tabs.nth(1)).toBeFocused()
		await expect(widget.getByRole('tabpanel')).toContainText(`projects ${RUN}`)
		await expect(widget.getByRole('tabpanel')).not.toContainText(`team ${RUN}`)

		await page.keyboard.press('End')
		await expect(tabs.nth(2)).toHaveAttribute('aria-selected', 'true')
		await page.keyboard.press('ArrowRight')
		await expect(tabs.nth(0)).toHaveAttribute('aria-selected', 'true')
		await page.keyboard.press('ArrowLeft')
		await expect(tabs.nth(2)).toHaveAttribute('aria-selected', 'true')
		await page.keyboard.press('Home')
		await expect(tabs.nth(0)).toHaveAttribute('aria-selected', 'true')
	} finally {
		await context.close()
	}
})

test('wells and tabs nest at most three levels deep', async () => {
	const nest = (levels: number, asTabs: boolean): Record<string, unknown> => {
		const child =
			levels === 0
				? text('deepest')
				: {
						type: asTabs ? 'container' : 'tabs',
						gridX: 0,
						gridY: 0,
						gridWidth: 2,
						gridHeight: 2,
						content: nest(levels - 1, !asTabs),
					}
		return asTabs
			? { tabs: [{ id: 'a', title: 'A', placements: [child] }] }
			: { placements: [child] }
	}
	const place = (levels: number) =>
		owner!.api.post(`${API}/dashboard/${dashboard!.id}/widgets`, {
			data: {
				widgetId: 'tabs',
				gridX: 6,
				gridY: 0,
				gridWidth: 6,
				gridHeight: 5,
				content: nest(levels, true),
			},
		})

	expect((await place(3)).status()).toBeLessThan(300)
	const refused = await place(4)
	expect(refused.status()).toBe(400)
	expect((await refused.json()).error).toBe('container_depth_exceeded')
})

// REQ-TABS-002 "Tiles in two tabs": a dashboard tile moves into a tab through
// the tile form's Group, which lists each tab as "<Tabs title> > <tab title>".
// One tile goes into each tab; each tab then shows only its own tile.
// @e2e tabs-widget::tiles-in-two-tabs
test('a tile moves into each tab through its Group field', async ({ browser }) => {
	const tabsTitle = `Werk ${RUN}`
	const moves = [
		{ title: `Teamsite ${RUN}`, tab: 'Team', at: 0 },
		{ title: `Zaaksysteem ${RUN}`, tab: 'Samenwerken', at: 1 },
	]
	const placed = await owner!.api.post(
		`${API}/dashboard/${dashboard!.id}/widgets`,
		{
			data: {
				widgetId: 'tabs',
				gridX: 0,
				gridY: 12,
				gridWidth: 6,
				gridHeight: 4,
				content: {
					title: tabsTitle,
					tabs: [
						{ id: 'team', title: 'Team', placements: [] },
						{ id: 'samen', title: 'Samenwerken', placements: [] },
					],
				},
			},
		},
	)
	expect(placed.status(), await placed.text()).toBeLessThan(300)
	const tabsId = Number((await placed.json()).id)
	for (const [index, move] of moves.entries()) {
		const tile = await owner!.api.post(
			`${API}/dashboard/${dashboard!.id}/tile`,
			{
				data: {
					title: move.title,
					linkType: 'url',
					linkValue: `https://example.org/${move.at}`,
					gridX: 6 + index * 2,
					gridY: 12,
					gridWidth: 2,
					gridHeight: 2,
				},
			},
		)
		expect(tile.status(), await tile.text()).toBeLessThan(300)
	}

	const { context, page } = await loginAs(
		browser,
		owner!.username,
		owner!.password,
	)
	try {
		await page.goto(`${APP}/${dashboard!.slug}`)
		await expect(
			page.locator('.tile-widget').filter({ hasText: moves[0].title }),
		).toBeVisible({ timeout: 30_000 })
		await enterEditMode(page)
		for (const move of moves) {
			const card = page.locator('.tile-widget').filter({ hasText: move.title })
			await card.getByRole('button', { name: 'Tile menu' }).click()
			await page.getByRole('menuitem', { name: 'Edit tile' }).click()
			await page.locator('[data-testid="tile-group"]').click()
			await page
				.locator('.vs__dropdown-option')
				.filter({ hasText: `${tabsTitle} > ${move.tab}` })
				.first()
				.click()
			await page
				.getByRole('dialog')
				.getByRole('button', { name: 'Save', exact: true })
				.click()
			await expect(card).toHaveCount(0, { timeout: 15_000 })
		}
		// The moves sit in the edit-mode draft until the edit bar's Save (REQ-EDIT-002).
		expect(await saveEditDraft(page)).toBeLessThan(300)

		await page.reload()
		// The tab strip carries the Tabs title as its label, which tells this widget apart.
		const widget = page
			.getByTestId('tabs-widget')
			.filter({ has: page.getByRole('tablist', { name: tabsTitle }) })
		await expect(widget).toHaveCount(1, { timeout: 30_000 })
		for (const move of moves) {
			await widget.getByRole('tab', { name: move.tab }).click()
			const panel = widget.getByRole('tabpanel')
			await expect(panel.getByText(move.title)).toBeVisible({
				timeout: 15_000,
			})
			const other = moves.find((candidate) => candidate !== move)!
			await expect(panel.getByText(other.title)).toHaveCount(0)
		}
	} finally {
		await context.close()
	}

	const stored = await (
		await owner!.api.get(`${API}/dashboard/${dashboard!.id}`)
	).json()
	const tabs = (stored.placements ?? []).find(
		(row: { id: number }) => Number(row.id) === tabsId,
	)
	for (const move of moves) {
		expect(tabs.content.tabs[move.at].placements).toHaveLength(1)
		expect(tabs.content.tabs[move.at].placements[0].content.title).toBe(
			move.title,
		)
		expect(
			(stored.placements ?? []).some(
				(row: { content?: { title?: string } }) =>
					row.content?.title === move.title,
			),
		).toBe(false)
	}
})
