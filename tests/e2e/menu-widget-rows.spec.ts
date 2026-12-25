/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The menu widget's two opt-in row looks (openspec/specs/menu-widget
 * REQ-MENU-014 link rows, REQ-MENU-015 group rows): a placement with
 * `content.linkRows` / `content.groupRows` draws as the board does, and one
 * without keeps its plain look and carries no marker class.
 *
 * Gate-19 @e2e traceability:
 *   @e2e menu-widget::the-department-pages-guide
 *   @e2e menu-widget::the-organisation-menu-keeps-its-look
 *   @e2e menu-widget::the-intranet-menu-on-the-start-page
 *   @e2e menu-widget::the-organisation-menu-keeps-its-look-menu-placement-can-draw-its-groups-as-headings-over
 *
 * @spec openspec/specs/menu-widget/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	openMenuDashboard,
	removeDashboards,
	seedMenuDashboard,
} from './support/menuWidget.ts'
import { adminContext } from './support/principals.ts'

const RUN = Date.now()

let api: APIRequestContext
const dashboards: number[] = []

test.beforeAll(async () => {
	api = await adminContext()
})

test.afterEach(async () => {
	await removeDashboards(api, dashboards)
})

test.afterAll(async () => {
	await api?.dispose()
})

/** Two groups of two links, shown in tree style, opened fully. */
const TREE = {
	style: 'tree',
	showIcons: false,
	expandedByDefault: true,
	items: [
		{
			id: 'g1',
			label: 'Werken bij',
			children: [
				{ id: 'g11', label: 'Personeelsgids', url: '/gids' },
				{ id: 'g12', label: 'Verlof', url: '/verlof' },
			],
		},
		{
			id: 'g2',
			label: 'Hulp',
			children: [
				{ id: 'g21', label: 'Helpdesk', url: '/helpdesk' },
				{ id: 'g22', label: 'Storing melden', url: '/storing' },
			],
		},
	],
}

/**
 * Seed a dashboard with the tree and the given extra content, open it.
 *
 * @param page the page.
 * @param name a readable part of the dashboard name.
 * @param extra content merged over the tree.
 * @return the widget root and the card that holds it.
 */
async function render(
	page: Page,
	name: string,
	extra: Record<string, unknown>,
): Promise<{ widget: Locator; card: Locator }> {
	const dash = await seedMenuDashboard(api, `E2E MenuRows ${name} ${RUN}`, {
		content: { ...TREE, ...extra },
	})
	dashboards.push(dash.id)
	const widget = await openMenuDashboard(page, dash)
	const card = page.locator('.launchpad-widget').filter({ has: widget })
	return { widget, card }
}

test.describe('menu widget row looks (REQ-MENU-014, REQ-MENU-015)', () => {
	// @e2e menu-widget::the-department-pages-guide
	test('link rows are at least 34px high with a chevron at their end', async ({
		page,
	}) => {
		const { widget, card } = await render(page, 'LinkRows', { linkRows: true })
		await expect(card).toHaveClass(/launchpad-widget--menu-link-rows/)

		for (const label of [
			'Personeelsgids',
			'Verlof',
			'Helpdesk',
			'Storing melden',
		]) {
			const row = widget
				.locator('.cn-menu-tree-node--depth-2 > .cn-menu-tree-node__row')
				.filter({ hasText: label })
			await expect(row).toBeVisible()
			const box = (await row.boundingBox())!
			expect(box.height, `${label} row height`).toBeGreaterThanOrEqual(33.5)
			// The chevron is the row's ::after, drawn at its end.
			const after = await row.evaluate((el) => {
				const s = getComputedStyle(el, '::after')
				return { content: s.content, width: s.width }
			})
			expect(after.content, `${label} chevron`).not.toBe('none')
			expect(after.width).toBe('14px')
		}

		// The first link's text starts 8px inside the card's 18px inset.
		const cardBox = (await card
			.locator('.cn-widget-wrapper__content')
			.boundingBox())!
		const firstLabel = widget
			.locator('.cn-menu-tree-node--depth-2 > .cn-menu-tree-node__row')
			.first()
			.locator('.cn-menu-tree-node__label')
		const textBox = (await firstLabel.boundingBox())!
		const contentPad = await card
			.locator('.cn-widget-wrapper__content')
			.evaluate((el) => parseFloat(getComputedStyle(el).paddingInlineStart))
		expect(contentPad, 'the card inset').toBe(18)
		expect(Math.round(textBox.x - cardBox.x)).toBe(18 + 8)
	})

	// @e2e menu-widget::the-organisation-menu-keeps-its-look
	test('a menu without linkRows is not marked as link rows', async ({ page }) => {
		const { widget, card } = await render(page, 'NoLinkRows', {})
		await expect(widget).toBeVisible()
		await expect(card).not.toHaveClass(/launchpad-widget--menu-link-rows/)
		// Any other value than true does not switch the look on either.
		const other = await render(page, 'LinkRowsString', { linkRows: 'yes' })
		await expect(other.card).not.toHaveClass(/launchpad-widget--menu-link-rows/)
	})

	// @e2e menu-widget::the-intranet-menu-on-the-start-page
	test('group headings show a chevron at the start, pointing down, over indented links', async ({
		page,
	}) => {
		const { widget, card } = await render(page, 'GroupRows', { groupRows: true })
		await expect(card).toHaveClass(/launchpad-widget--menu-group-rows/)

		const headings = widget.locator(
			'.cn-menu-tree-node--depth-1 > .cn-menu-tree-node__row',
		)
		await expect(headings).toHaveCount(2)
		for (let i = 0; i < 2; i++) {
			const heading = headings.nth(i)
			const caret = heading.locator('.cn-menu-tree-node__caret')
			await expect(caret).toBeVisible()
			const h = (await heading.boundingBox())!
			const c = (await caret.boundingBox())!
			const label = (await heading
				.locator('.cn-menu-tree-node__label')
				.boundingBox())!
			expect(c.x, 'chevron before the heading text').toBeLessThan(label.x)
			expect(c.x - h.x, 'chevron at the start of the row').toBeLessThanOrEqual(
				2,
			)
			expect(h.height).toBeGreaterThanOrEqual(33.5)
			// Open, so the chevron points down: the icon is not rotated.
			await expect(caret).toHaveClass(/cn-menu-tree-node__caret--open/)
			const transform = await caret
				.locator('.material-design-icon')
				.evaluate((el) => getComputedStyle(el).transform)
			expect(['none', 'matrix(1, 0, 0, 1, 0, 0)']).toContain(transform)
		}

		// The group's links stand in from a 2px rule.
		const children = widget
			.locator('.cn-menu-tree-node--depth-1')
			.first()
			.locator('.cn-menu-tree-node__children')
		await expect(children).toBeVisible()
		await expect(children).toHaveCSS('border-inline-start-width', '2px')
		const group = (await widget
			.locator('.cn-menu-tree-node--depth-1 > .cn-menu-tree-node__row')
			.first()
			.boundingBox())!
		const link = (await children
			.locator('.cn-menu-tree-node__label')
			.first()
			.boundingBox())!
		const rule = (await children.boundingBox())!
		// The rule is the group's 2px start border; the links stand 22px inside it.
		expect(
			Math.round(link.x - (rule.x + 2)),
			'links 22px in from the rule',
		).toBe(22)
		expect(rule.x, 'the rule sits inside the group').toBeGreaterThan(group.x)
	})

	// @e2e menu-widget::the-organisation-menu-keeps-its-look-menu-placement-can-draw-its-groups-as-headings-over
	test('a menu without groupRows is not marked as group rows', async ({
		page,
	}) => {
		const { widget, card } = await render(page, 'NoGroupRows', {})
		await expect(widget).toBeVisible()
		await expect(card).not.toHaveClass(/launchpad-widget--menu-group-rows/)
		const other = await render(page, 'GroupRowsString', { groupRows: 'yes' })
		await expect(other.card).not.toHaveClass(/launchpad-widget--menu-group-rows/)
	})
})
