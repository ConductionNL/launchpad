/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The menu widget twice on one dashboard, as the LpMenuWidget board draws it
 * (openspec/specs/menu-widget REQ-MENU-001): a bar at the top and a tree at
 * the left. The bar is one row of its first-level items with a chevron on the
 * headings and its title for screen readers only; the tree carries its title
 * as the card title, its headings open with their icons, the active item on
 * the primary tint, the external-link icon on an item that opens in a new
 * tab, and the line about groups under it. Neither card adds a second title
 * of its own.
 *
 * Gate-19 @e2e traceability:
 *   @e2e menu-widget::twice-on-one-dashboard-as-the-board-draws
 *
 * @spec openspec/specs/menu-widget/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	activate,
	API,
	APP,
	createDashboard,
	removeDashboards,
} from './support/menuWidget.ts'
import { adminContext } from './support/principals.ts'

const RUN = Date.now()
const SLUG = `e2e-menu-board-${RUN}`

const BAR = {
	title: 'Snel naar',
	style: 'dropdown',
	showIcons: false,
	activeItemHighlight: 'background',
	items: [
		{ id: 'b1', label: 'Smoelenboek', url: '/apps/contacts' },
		{ id: 'b2', label: 'Kantine', url: 'https://example.org/kantine' },
		{
			id: 'b3',
			label: 'Nieuws',
			children: [{ id: 'b31', label: 'Alle nieuws', url: '/apps/news' }],
		},
	],
}

const TREE = {
	title: 'Organisatiemenu',
	style: 'tree',
	showIcons: true,
	expandedByDefault: true,
	activeItemHighlight: 'background',
	items: [
		{
			id: 't1',
			label: 'Werken bij Zuiddrecht',
			icon: 'BriefcaseOutline',
			children: [
				{
					id: 't11',
					label: 'Personeelsgids',
					url: 'https://example.org/gids',
					openInNewTab: true,
				},
				{
					id: 't12',
					label: 'Verlof en verzuim',
					children: [{ id: 't121', label: 'Ziek melden', url: '/ziek' }],
				},
			],
		},
		{
			id: 't2',
			label: 'Werkinstructies',
			icon: 'BookOpenVariant',
			groupVisibility: ['admin'],
			children: [
				{ id: 't21', label: 'Klantcontact', url: `/${SLUG}` },
				{ id: 't22', label: 'Meldingen openbare ruimte', url: '/mor' },
			],
		},
	],
}

let api: APIRequestContext
const dashboards: number[] = []

test.beforeAll(async () => {
	api = await adminContext()
})

test.afterAll(async () => {
	await removeDashboards(api, dashboards)
	await api?.dispose()
})

// @e2e menu-widget::twice-on-one-dashboard-as-the-board-draws
test('a bar at the top and a tree at the left, each as LpMenuWidget draws it', async ({
	page,
}) => {
	const dash = await createDashboard(api, `E2E Menu board ${RUN}`, SLUG)
	dashboards.push(dash.id)
	for (const [content, grid] of [
		[BAR, { gridX: 0, gridY: 0, gridWidth: 12, gridHeight: 2 }],
		[TREE, { gridX: 0, gridY: 2, gridWidth: 4, gridHeight: 10 }],
	] as const) {
		const res = await api.post(`${API}/dashboard/${dash.id}/widgets`, {
			data: { widgetId: 'menu', ...grid, content },
		})
		expect(res.status(), await res.text()).toBeLessThan(300)
	}
	await activate(api, dash)

	const response = await page.goto(`${APP}/${SLUG}`)
	expect(response?.status()).toBe(200)
	const bar = page.locator('.cn-menu-widget--style-dropdown')
	const tree = page.locator('.cn-menu-widget--style-tree')
	await expect(bar).toBeVisible({ timeout: 20_000 })
	await expect(tree).toBeVisible()

	// The card heads a titled menu (#3498); the menu draws no heading of its own.
	const barCard = page.locator('.launchpad-widget').filter({ has: bar })
	const treeCard = page.locator('.launchpad-widget').filter({ has: tree })
	for (const widget of [bar, tree]) {
		await expect(widget.locator('.cn-menu-widget__title--card')).toBeHidden()
	}

	// The bar: its title for screen readers only, its first-level items on one row.
	await expect(barCard.locator('.cn-widget-wrapper__title')).toHaveText(
		'Snel naar',
	)
	expect(
		(await barCard.locator('.cn-widget-wrapper__header-left').boundingBox())
			?.width ?? 0,
	).toBeLessThanOrEqual(1)
	const top = bar.getByRole('menubar').getByRole('menuitem')
	await expect(top).toHaveCount(3)
	const tops = await top.evaluateAll((items) =>
		items.map((i) => Math.round(i.getBoundingClientRect().top)),
	)
	expect(new Set(tops).size, `one row, tops ${tops}`).toBe(1)
	const nieuws = bar.getByRole('menuitem', { name: 'Nieuws', exact: true })
	await expect(nieuws.locator('.cn-menu-widget__caret')).toBeVisible()
	await expect(
		bar
			.getByRole('menuitem', { name: 'Kantine', exact: true })
			.locator('.cn-menu-widget__caret'),
	).toHaveCount(0)
	expect((await nieuws.boundingBox())!.height).toBeGreaterThanOrEqual(36)

	// The tree: its title as the card title, its headings open.
	const treeTitle = treeCard.locator('.cn-widget-wrapper__title')
	await expect(treeTitle).toHaveText('Organisatiemenu')
	await expect(treeTitle).toBeVisible()
	for (const label of [
		'Personeelsgids',
		'Verlof en verzuim',
		'Ziek melden',
		'Klantcontact',
		'Meldingen openbare ruimte',
	]) {
		await expect(tree.getByText(label, { exact: true })).toBeVisible()
	}
	const heading = tree
		.locator('.cn-menu-tree-node--depth-1 > .cn-menu-tree-node__row')
		.first()
	await expect(heading.locator('.cn-menu-tree-node__icon svg')).toBeVisible()
	await expect(heading).toHaveCSS('font-weight', '600')
	await expect(heading).toHaveCSS('text-transform', 'none')
	// The chevron stands at the heading's end.
	const caret = (await heading.locator('.cn-menu-tree-node__caret').boundingBox())!
	const label = (await heading.locator('.cn-menu-tree-node__label').boundingBox())!
	expect(caret.x).toBeGreaterThan(label.x + label.width)

	// The active item on the primary tint.
	const active = tree.locator('.cn-menu-widget__item--active')
	await expect(active).toHaveCount(1)
	await expect(active).toContainText('Klantcontact')
	const tint = await active.evaluate((el) => getComputedStyle(el).backgroundColor)
	expect(tint).not.toBe('rgba(0, 0, 0, 0)')
	// A second level with children, open, draws no chevron.
	const verlof = tree
		.locator('.cn-menu-tree-node--depth-2 > .cn-menu-tree-node__row')
		.filter({ hasText: 'Verlof en verzuim' })
	await expect(verlof.locator('.cn-menu-tree-node__caret')).toBeHidden()

	// The external-link icon on the item that opens in a new tab.
	const gids = tree.getByRole('link', { name: /Personeelsgids/ })
	await expect(gids).toHaveAttribute('target', '_blank')
	await expect(gids.locator('.cn-menu-tree-node__new-tab')).toBeVisible()

	await expect(tree.getByTestId('cn-menu-widget-groups-line')).toHaveText(
		'You only see the items for your groups',
	)
})
