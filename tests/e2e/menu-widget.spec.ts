/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright end-to-end tests for the `menu` widget
 * (openspec/specs/menu-widget): registration, save-time validation, the
 * add/edit form and the empty state. Written for e2e-coverage-programme.
 *
 * The form scenarios drive the real Add Widget modal (sidebar → dashboard
 * row cog → "Add widget" → "Custom widget" → type "Menu") and read the placement the
 * server stored back by id, so "the content updates before save" is proven
 * by what was saved, not by what the form displayed. The rendering scenarios
 * seed a placement with exactly the content the scenario names
 * (`support/menuWidget.ts`) and assert the rendered DOM.
 *
 * The one save the UI cannot make, a four-level tree (the form refuses a
 * fourth level), is sent to the placement API directly, which is the only
 * way such a payload can reach the server. The form's rows are built and
 * moved from the keyboard (Alt with the arrow keys), as LpConfigureMenuWidget
 * describes.
 *
 * Styles, keyboard behaviour and links live in the sibling files
 * `menu-widget-styles.spec.ts` and `menu-widget-links.spec.ts`.
 *
 * Gate-19 @e2e traceability:
 *   @e2e menu-widget::widget-registers-with-default-config
 *   @e2e menu-widget::hierarchical-item-structure
 *   @e2e menu-widget::depth-validation-rejects-4-level-nesting
 *   @e2e menu-widget::three-level-nesting-is-valid
 *   @e2e menu-widget::config-section-controls-all-fields
 *   @e2e menu-widget::nest-with-the-keyboard
 *   @e2e menu-widget::drag-and-drop-reorders-items
 *   @e2e menu-widget::groups-per-item
 *   @e2e menu-widget::depth-validation-prevents-overly-nested-drops
 *   @e2e menu-widget::icon-picker-per-item
 *   @e2e menu-widget::empty-menu-shows-placeholder
 *   @e2e menu-widget::non-empty-menu-hides-placeholder
 *
 * @spec openspec/specs/menu-widget/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { ensureDefaultWidgetRestriction } from './fixtures/role-feature-permissions.ts'
import { gotoLaunchPad } from './fixtures/widget-flow.ts'
import { enterEditMode } from './support/dashboardSwitcher.ts'
import {
	activate,
	addItemByKeyboard,
	API,
	chooseOption,
	createDashboard,
	DEFAULT_CONTENT,
	EMPTY_TEXT,
	formRows,
	menuWidget,
	moveRow,
	openMenuDashboard,
	openMenuForm,
	openRowMenu,
	postMenuPlacement,
	readPlacements,
	removeDashboards,
	seedMenuDashboard,
	submitMenuForm,
} from './support/menuWidget.ts'
import { adminContext, createGroup, removeGroup } from './support/principals.ts'

const RUN = Date.now()

let api: APIRequestContext
/** Dashboards a test created, removed after it. */
const dashboards: number[] = []
/** Placements the Add Widget modal created, removed after the test. */
const placements: number[] = []

let restoreWidgetRestriction: (() => Promise<void>) | null = null

test.beforeAll(async () => {
	restoreWidgetRestriction = await ensureDefaultWidgetRestriction()
	api = await adminContext()
})

test.afterAll(async () => {
	await restoreWidgetRestriction?.()
})

test.afterEach(async () => {
	while (placements.length > 0) {
		await api.delete(`${API}/widgets/${placements.pop()}`)
	}
	await removeDashboards(api, dashboards)
})

test.afterAll(async () => {
	await api?.dispose()
})

/**
 * Seed and remember a dashboard with one menu placement.
 *
 * @param name a readable part of the dashboard name.
 * @param content the placement content.
 * @return the seeded dashboard.
 */
async function seed(name: string, content: Record<string, unknown>) {
	const dash = await seedMenuDashboard(api, `E2E Menu ${name} ${RUN}`, { content })
	dashboards.push(dash.id)
	return dash
}

/**
 * Seed and activate an EMPTY dashboard, so the Add Widget modal has a home.
 *
 * @param name a readable part of the dashboard name.
 * @return nothing.
 */
async function seedEmptyActive(name: string): Promise<void> {
	const dash = await createDashboard(api, `E2E Menu ${name} ${RUN}`)
	dashboards.push(dash.id)
	await activate(api, dash)
}

test.describe('menu widget — registration and structure (REQ-MENU-001)', () => {
	// @e2e menu-widget::widget-registers-with-default-config
	test('the picker offers Menu, and picking it saves the six-field default content', async ({
		page,
	}) => {
		await seedEmptyActive('Defaults')
		await gotoLaunchPad(page)
		const dialog = await openMenuForm(page)

		// Untouched form: what it assembles is exactly the registry default.
		const saved = await submitMenuForm(page, dialog, api)
		placements.push(saved.placementId)
		const six = Object.fromEntries(
			Object.keys(DEFAULT_CONTENT).map((key) => [key, saved.content[key]]),
		)
		expect(six).toEqual(DEFAULT_CONTENT)
	})

	// @e2e menu-widget::hierarchical-item-structure
	test('a parent and its child both render, the child nested under the parent', async ({
		page,
	}) => {
		const dash = await seed('Hierarchy', {
			items: [
				{
					label: 'Parent',
					url: 'https://example.com',
					children: [{ label: 'Child', url: '/route' }],
				},
			],
		})
		const widget = await openMenuDashboard(page, dash)

		const parent = widget.getByRole('menuitem', { name: 'Parent', exact: true })
		await expect(parent).toBeVisible()
		await parent.click()
		const child = widget.getByRole('menuitem', { name: 'Child', exact: true })
		await expect(child).toBeVisible()

		// In the DOM: the child sits inside the parent's own list item.
		// `has` is matched inside each <li>, so it takes a locator without the widget root.
		const parentItem = widget.locator('li.cn-menu-widget__bar-item').filter({
			has: page.getByRole('menuitem', { name: 'Parent', exact: true }),
		})
		await expect(
			parentItem.getByRole('menuitem', { name: 'Child', exact: true }),
		).toBeVisible()

		// Visually: the child is drawn below the parent.
		const p = (await parent.boundingBox())!
		const c = (await child.boundingBox())!
		expect(c.y).toBeGreaterThanOrEqual(p.y + p.height - 1)
	})
})

test.describe('menu widget — save-time depth validation (REQ-MENU-002)', () => {
	// @e2e menu-widget::depth-validation-rejects-4-level-nesting
	test('a four-level tree is refused with 400 and the depth message, and nothing is saved', async () => {
		// The form cannot build this (no "Add Children" at level 3), so the
		// API is the only route by which such a save reaches the server.
		const dash = await createDashboard(api, `E2E Menu Depth4 ${RUN}`)
		dashboards.push(dash.id)

		const res = await postMenuPlacement(api, dash.id, {
			items: [
				{
					label: 'L1',
					children: [
						{
							label: 'L2',
							children: [{ label: 'L3', children: [{ label: 'L4' }] }],
						},
					],
				},
			],
		})
		expect(res.status(), await res.text()).toBe(400)
		expect((await res.json()).error).toBe(
			'Menu items can nest at most 3 levels deep',
		)

		const menus = (await readPlacements(api, dash.id)).filter(
			(p) => p.widgetId === 'menu',
		)
		expect(menus, 'a refused placement must not be stored').toHaveLength(0)
	})

	// @e2e menu-widget::three-level-nesting-is-valid
	test('a three-level tree built with the keyboard only saves', async ({
		page,
	}) => {
		await seedEmptyActive('Depth3')
		await gotoLaunchPad(page)
		const dialog = await openMenuForm(page)
		const form = dialog.locator('.cn-menu-form')

		await addItemByKeyboard(form, 'L1')
		await addItemByKeyboard(form, 'L2')
		await addItemByKeyboard(form, 'L3')
		expect(await moveRow(form, 'L2', 'ArrowRight')).toBe(
			'Moved to position 1 of 1 under L1',
		)
		expect(await moveRow(form, 'L3', 'ArrowRight')).toBe(
			'Moved to position 2 of 2 under L1',
		)
		expect(await moveRow(form, 'L3', 'ArrowRight')).toBe(
			'Moved to position 1 of 1 under L2',
		)
		await expect(
			form.getByRole('treeitem', { name: 'L1', exact: true }),
		).toHaveAttribute('aria-level', '1')
		await expect(
			form.getByRole('treeitem', { name: 'L2', exact: true }),
		).toHaveAttribute('aria-level', '2')
		await expect(
			form.getByRole('treeitem', { name: 'L3', exact: true }),
		).toHaveAttribute('aria-level', '3')

		const saved = await submitMenuForm(page, dialog, api)
		placements.push(saved.placementId)
		const l1 = saved.content.items?.[0]
		expect(l1?.label).toBe('L1')
		expect(l1?.children?.[0]?.label).toBe('L2')
		expect(l1?.children?.[0]?.children?.[0]?.label).toBe('L3')
		expect(l1?.children?.[0]?.children?.[0]?.children ?? []).toEqual([])
	})
})

test.describe('menu widget — add/edit form (REQ-MENU-009)', () => {
	// @e2e menu-widget::config-section-controls-all-fields
	test('Content and Appearance hold every field, and every change is saved', async ({
		page,
	}) => {
		await seedEmptyActive('Config')
		await gotoLaunchPad(page)
		const dialog = await openMenuForm(page)
		const form = dialog.locator('.cn-menu-form')
		const content = form.getByTestId('cn-menu-form-content')
		const appearance = form.getByTestId('cn-menu-form-appearance')

		// One Content and one Appearance part: the form owns the window's Appearance.
		await expect(
			dialog.getByRole('heading', { name: 'Content', exact: true }),
		).toHaveCount(1)
		await expect(
			dialog.getByRole('heading', { name: 'Appearance', exact: true }),
		).toHaveCount(1)
		await expect(
			appearance.getByRole('heading', { name: 'Appearance' }),
		).toBeVisible()
		await expect(
			dialog.getByTestId('cn-add-widget-modal-appearance'),
		).toHaveCount(0)
		await expect(content.getByText(/^Up to three levels\./)).toBeVisible()
		const styles = appearance.getByRole('radiogroup', { name: 'Style' })
		await expect(styles.getByRole('radio')).toHaveCount(3)
		for (const name of ['Tree', 'Bar', 'Mega menu']) {
			await expect(styles.getByText(name, { exact: true })).toBeVisible()
		}
		await expect(styles.getByRole('radio', { name: /^Tree/ })).toBeChecked()
		await expect(appearance.getByText('Mark the active item')).toBeVisible()
		await expect(
			appearance.getByRole('switch', { name: 'Show icons' }),
		).toBeChecked()
		// "Show headings open" is a tree-only switch.
		await expect(
			appearance.getByRole('switch', { name: 'Show headings open' }),
		).toBeChecked()
		await styles.getByText('Bar', { exact: true }).click()
		await expect(
			appearance.getByRole('switch', { name: 'Show headings open' }),
		).toHaveCount(0)
		await styles.getByText('Tree', { exact: true }).click()
		await appearance
			.getByRole('switch', { name: 'Show headings open' })
			.uncheck({ force: true })

		await chooseOption(page, appearance.locator('.v-select'), 2)
		await appearance
			.getByRole('switch', { name: 'Show icons' })
			.uncheck({ force: true })
		const title = content.getByLabel('Widget title').first()
		await title.fill('Snel naar')
		await addItemByKeyboard(form, 'Only')
		await formRows(form)
			.first()
			.getByPlaceholder('Address, empty for a heading')
			.fill('/apps/files')

		const saved = await submitMenuForm(page, dialog, api)
		placements.push(saved.placementId)
		expect(saved.content.title).toBe('Snel naar')
		expect(saved.content.style).toBe('tree')
		expect(saved.content.activeItemHighlight).toBe('left-bar')
		expect(saved.content.showIcons).toBe(false)
		expect(saved.content.expandedByDefault).toBe(false)
		expect(
			saved.content.items?.map((i: { label: string; url: string }) => [
				i.label,
				i.url,
			]),
		).toEqual([['Only', '/apps/files']])
	})

	// @e2e menu-widget::nest-with-the-keyboard
	test('Alt+ArrowRight nests B under A with the announcement, Alt+ArrowLeft lifts it back after A', async ({
		page,
	}) => {
		await seedEmptyActive('Nest')
		await gotoLaunchPad(page)
		const dialog = await openMenuForm(page)
		const form = dialog.locator('.cn-menu-form')
		await addItemByKeyboard(form, 'A')
		await addItemByKeyboard(form, 'B')

		expect(await moveRow(form, 'B', 'ArrowRight')).toBe(
			'Moved to position 1 of 1 under A',
		)
		await expect(
			form.getByRole('treeitem', { name: 'B', exact: true }),
		).toHaveAttribute('aria-level', '2')
		const lifted = await moveRow(form, 'B', 'ArrowLeft')
		expect(lifted).toMatch(/^Moved to position 2 of 2/)
		await expect(
			form.getByRole('treeitem', { name: 'B', exact: true }),
		).toHaveAttribute('aria-level', '1')
		expect(
			await formRows(form).evaluateAll((rows) =>
				rows.map((r) => r.getAttribute('aria-label')),
			),
		).toEqual(['A', 'B'])
	})

	// @e2e menu-widget::drag-and-drop-reorders-items
	test('dragging A at its handle below B saves [B, A]', async ({ page }) => {
		await seedEmptyActive('Drag')
		await gotoLaunchPad(page)
		const dialog = await openMenuForm(page)
		const form = dialog.locator('.cn-menu-form')
		await addItemByKeyboard(form, 'A')
		await addItemByKeyboard(form, 'B')

		const handleA = form
			.getByRole('treeitem', { name: 'A', exact: true })
			.locator('.cn-menu-form__handle')
		await handleA.dragTo(form.getByRole('treeitem', { name: 'B', exact: true }))
		expect(
			await formRows(form).evaluateAll((rows) =>
				rows.map((r) => r.getAttribute('aria-label')),
			),
		).toEqual(['B', 'A'])

		const saved = await submitMenuForm(page, dialog, api)
		placements.push(saved.placementId)
		expect(saved.content.items?.map((i: { label: string }) => i.label)).toEqual([
			'B',
			'A',
		])
	})

	// @e2e menu-widget::depth-validation-prevents-overly-nested-drops
	test('a row with two ancestors offers no Level down or Add item below, and a fourth level is refused', async ({
		page,
	}) => {
		await seedEmptyActive('MaxDepth')
		await gotoLaunchPad(page)
		const dialog = await openMenuForm(page)
		const form = dialog.locator('.cn-menu-form')
		for (const label of ['L1', 'L2', 'L3', 'L4']) {
			await addItemByKeyboard(form, label)
		}
		await moveRow(form, 'L2', 'ArrowRight')
		await moveRow(form, 'L3', 'ArrowRight')
		await moveRow(form, 'L3', 'ArrowRight')
		await expect(
			form.getByRole('treeitem', { name: 'L3', exact: true }),
		).toHaveAttribute('aria-level', '3')

		const menu = await openRowMenu(page, form, 'L3')
		await expect(
			menu.getByRole('menuitem', { name: 'Level down' }),
		).toBeDisabled()
		await expect(
			menu.getByRole('menuitem', { name: 'Add item below' }),
		).toBeDisabled()
		// Close the row menu with its own toggle: Escape would close the window.
		await form
			.getByRole('treeitem', { name: 'L3', exact: true })
			.getByRole('button', { name: 'Item actions' })
			.click()
		await expect(menu).toBeHidden()

		// L4 under L1 (after L2), then under L2, then a fourth level is refused.
		await moveRow(form, 'L4', 'ArrowRight')
		await moveRow(form, 'L4', 'ArrowRight')
		await expect(
			form.getByRole('treeitem', { name: 'L4', exact: true }),
		).toHaveAttribute('aria-level', '3')
		await moveRow(form, 'L4', 'ArrowRight')
		await expect(
			form.getByRole('treeitem', { name: 'L4', exact: true }),
		).toHaveAttribute('aria-level', '3')
		await expect(form.getByTestId('cn-menu-form-depth-hint')).toHaveText(
			'Three levels is the maximum',
		)
	})

	// @e2e menu-widget::groups-per-item
	test("picking a group in a row's groups select saves it as the item's groupVisibility", async ({
		page,
	}) => {
		const group = `e2e-team-informatie-${RUN}`
		await createGroup(api, group)
		try {
			await seedEmptyActive('Groups')
			await gotoLaunchPad(page)
			const dialog = await openMenuForm(page)
			const form = dialog.locator('.cn-menu-form')
			const row = await addItemByKeyboard(form, 'Woo-verzoeken')
			await row.getByPlaceholder('Address, empty for a heading').fill('/woo')

			const groups = row.locator('.cn-menu-form__groups')
			await expect(groups).toContainText('Everyone')
			await groups.locator('.vs__dropdown-toggle').click()
			await groups.locator('input').pressSequentially(group)
			const option = page
				.locator('.vs__dropdown-menu .vs__dropdown-option')
				.filter({ hasText: group })
			await expect(option).toBeVisible({ timeout: 10_000 })
			await option.click()
			await row.getByPlaceholder('Label', { exact: true }).click()

			const saved = await submitMenuForm(page, dialog, api)
			placements.push(saved.placementId)
			expect(saved.content.items?.[0]?.groupVisibility).toEqual([group])
		} finally {
			await removeGroup(api, group)
		}
	})

	// @e2e menu-widget::icon-picker-per-item
	test("an item's icon button opens the icon picker, and the picked icon is saved and drawn", async ({
		page,
	}) => {
		await seedEmptyActive('IconPick')
		await gotoLaunchPad(page)
		const dialog = await openMenuForm(page)
		const form = dialog.locator('.cn-menu-form')
		const row = await addItemByKeyboard(form, 'With icon')
		await row
			.getByPlaceholder('Address, empty for a heading')
			.fill('/apps/files')

		await row.locator('.cn-icon-browser__trigger').click()
		const picker = page.getByRole('dialog', { name: 'Icon browser' })
		await expect(picker).toBeVisible({ timeout: 5_000 })
		const cell = picker.locator('.cn-icon-browser-panel__cell').first()
		await expect(cell).toBeVisible({ timeout: 10_000 })
		await cell.click()
		await expect(
			row.locator('.cn-icon-browser__trigger-placeholder'),
		).toHaveCount(0)

		const saved = await submitMenuForm(page, dialog, api)
		placements.push(saved.placementId)
		const icon = saved.content.items?.[0]?.icon
		expect(
			typeof icon === 'string' && icon !== '',
			`saved icon: ${JSON.stringify(icon)}`,
		).toBe(true)

		// And the tree draws it next to the label.
		const label = menuWidget(page).getByText('With icon', { exact: true })
		await expect(label).toBeVisible({ timeout: 10_000 })
		await expect(
			menuWidget(page).locator('.cn-menu-tree-node__icon').locator('svg, img'),
		).toHaveCount(1)
	})
})

test.describe('menu widget — empty state (REQ-MENU-011)', () => {
	// @e2e menu-widget::empty-menu-shows-placeholder
	test('an empty menu shows the shared empty state, with no action for a viewer', async ({
		page,
	}) => {
		const dash = await seed('Empty', { items: [] })
		const widget = await openMenuDashboard(page, dash)

		const empty = widget.locator('.cn-menu-widget__empty')
		await expect(empty).toContainText(EMPTY_TEXT)
		await expect(empty).not.toContainText('gear')
		// Not editing: no action.
		await expect(empty.getByRole('button')).toHaveCount(0)
	})

	// @e2e menu-widget::edit-mode-offers-add-menu-items
	test('in edit mode Add menu items opens the edit form, where items can be added', async ({
		page,
	}) => {
		const dash = await seed('EmptyEdit', { items: [] })
		await openMenuDashboard(page, dash)
		await enterEditMode(page)

		const add = menuWidget(page)
			.locator('.cn-menu-widget__empty')
			.getByRole('button', { name: 'Add menu items' })
		await expect(add).toBeVisible()
		await add.click()

		// The edit form is the kit's Widget settings window since #3902.
		const dialog = page.getByRole('dialog', { name: /widget settings/i })
		await expect(dialog).toBeVisible({ timeout: 8_000 })
		const form = dialog.locator('.cn-menu-form')
		await form.locator('.cn-menu-form__add-top').click()
		await expect(formRows(form)).toHaveCount(1)
	})

	// @e2e menu-widget::non-empty-menu-hides-placeholder
	test('a menu with an item renders the item and no placeholder', async ({
		page,
	}) => {
		const dash = await seed('NonEmpty', {
			items: [{ label: 'Item', url: '/path' }],
		})
		const widget = await openMenuDashboard(page, dash)

		await expect(widget.getByRole('menubar')).toBeVisible()
		await expect(
			widget.getByRole('menuitem', { name: 'Item', exact: true }),
		).toBeVisible()
		await expect(widget.locator('.cn-menu-widget__empty')).toHaveCount(0)
		await expect(widget.getByText(EMPTY_TEXT)).toHaveCount(0)
	})
})
