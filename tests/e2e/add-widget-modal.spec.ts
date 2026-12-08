/*
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright end-to-end tests for AddWidgetModal close-discipline and
 * stale-state scenarios. Covers REQ-WDG-013 (close triggers) and the
 * edit-mode no-stale-state contract from the widget-add-edit-modal spec.
 *
 * Gate-19 @e2e traceability:
 *   @e2e add-widget-modal::cancel-closes-without-submit
 *   @e2e add-widget-modal::esc-closes-without-submit
 *   @e2e add-widget-modal::backdrop-click-closes-without-submit
 *   @e2e add-widget-modal::edit-mode-no-stale-state-on-reopen
 *   @e2e add-widget-modal::set-up-widget-window-create-and-edit
 *   @e2e add-widget-modal::cards-align-in-an-even-grid
 *   @e2e add-widget-modal::one-scroll-search-and-footer-visible
 *   @e2e add-widget-modal::hover-shows-full-description
 *   @e2e add-widget-modal::other-app-cards-draw-their-own-widget
 */

import type { APIRequestContext } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, request, test } from '@playwright/test'
import { ensureDefaultWidgetRestriction } from './fixtures/role-feature-permissions.ts'
import { BASE_URL } from './support/baseUrl.ts'
import {
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import { MORE_MENU } from './support/dashboardSwitcher.ts'
import { chooseAndAdd } from './support/widgetPicker.ts'

const ADMIN = {
	user: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	pass: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}

let api: APIRequestContext
let seeded: SeededDashboard | null = null

// Install a restrictive `default` role-feature-permission; the admin
// break-glass bypass lets the admin still add widgets (see fixtures helper).
let restoreWidgetRestriction: (() => Promise<void>) | null = null

test.beforeAll(async () => {
	restoreWidgetRestriction = await ensureDefaultWidgetRestriction()

	/*
	 * SEED A DASHBOARD. The More menu's "Add widget" acts on the active
	 * dashboard, and `tests/e2e/seed.sh` creates none, so on a fresh instance
	 * the start page would show its empty state instead.
	 */
	api = await request.newContext({
		baseURL: BASE_URL,
		httpCredentials: { username: ADMIN.user, password: ADMIN.pass },
		extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
	})
	seeded = await seedActiveDashboard(api, `E2E AddWidget ${Date.now()}`)
})

test.afterAll(async () => {
	await restoreWidgetRestriction?.()
})

test.afterAll(async () => {
	await removeSeededDashboard(api, seeded)
	await api?.dispose()
})

// ─────────────────────────────────────────────────────────────────────────────
// Helpers
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Open the start page and wait for its More menu.
 *
 * @param page the page.
 * @return nothing.
 */
async function gotoLaunchPad(page: any) {
	await page.goto('/index.php/apps/launchpad/')
	await expect(page.locator(MORE_MENU)).toBeVisible({ timeout: 30_000 })
}

/**
 * Open the configure window ("Set up widget: <type>") the way a person does:
 * More, "Add widget", then a Launchpad widget type in the picker.
 *
 * @param page the page, on the start page.
 * @param type the registry key picked in the picker.
 * @return nothing.
 */
async function openAddWidgetModal(page: any, type = 'label') {
	await page.locator(`${MORE_MENU} [data-testid="launchpad-more-menu-trigger"]`).click()
	await page.locator('[data-testid="launchpad-more-menu-item-add-widget"]').click()
	await chooseAndAdd(page.locator(`[data-testid="widget-picker-type-${type}"]`))

	await expect(
		page.getByRole('dialog', { name: /set up widget/i }),
	).toBeVisible({ timeout: 10_000 })
}

// ─────────────────────────────────────────────────────────────────────────────
// REQ-WDG-013: Close discipline
// ─────────────────────────────────────────────────────────────────────────────

test.describe('add-widget-modal close discipline', () => {
	test.beforeEach(async ({ page }) => {
		await gotoLaunchPad(page)
	})

	// @e2e add-widget-modal::cancel-closes-without-submit
	test('Cancel button closes the modal without placing a widget', async ({
		page,
	}) => {
		await openAddWidgetModal(page)

		const dialog = page.getByRole('dialog', { name: /set up widget/i })
		await expect(dialog).toBeVisible()

		// Intercept any POST to the placement API — there must be none on cancel.
		const submissions: string[] = []
		page.on('request', (req) => {
			if (req.method() === 'POST' && /placements|widgets/i.test(req.url())) {
				submissions.push(req.url())
			}
		})

		const cancelBtn = dialog.getByRole('button', { name: /cancel/i })
		await cancelBtn.click()

		// Dialog MUST disappear after cancel.
		await expect(dialog).not.toBeVisible({ timeout: 5_000 })
		// No placement API call MUST have fired.
		expect(submissions).toHaveLength(0)
	})

	// @e2e add-widget-modal::esc-closes-without-submit
	test('Escape key closes the modal without placing a widget', async ({
		page,
	}) => {
		await openAddWidgetModal(page)

		const dialog = page.getByRole('dialog', { name: /set up widget/i })
		await expect(dialog).toBeVisible()

		const submissions: string[] = []
		page.on('request', (req) => {
			if (req.method() === 'POST' && /placements|widgets/i.test(req.url())) {
				submissions.push(req.url())
			}
		})

		await page.keyboard.press('Escape')
		await expect(dialog).not.toBeVisible({ timeout: 5_000 })
		expect(submissions).toHaveLength(0)
	})

	// @e2e add-widget-modal::backdrop-click-closes-without-submit
	test('Clicking the backdrop closes the modal without placing a widget', async ({
		page,
	}) => {
		await openAddWidgetModal(page)

		const dialog = page.getByRole('dialog', { name: /set up widget/i })
		await expect(dialog).toBeVisible()

		const submissions: string[] = []
		page.on('request', (req) => {
			if (req.method() === 'POST' && /placements|widgets/i.test(req.url())) {
				submissions.push(req.url())
			}
		})

		// The top-left corner of the viewport is backdrop: the dialog panel is centred.
		await page.mouse.click(5, 5)
		await expect(dialog).not.toBeVisible({ timeout: 5_000 })
		expect(submissions).toHaveLength(0)
	})
})

// ─────────────────────────────────────────────────────────────────────────────
// Edit-mode no-stale-state contract
// ─────────────────────────────────────────────────────────────────────────────

test.describe('add-widget-modal edit-mode stale-state', () => {
	// Full add → edit-mode round-trip on a slow dev instance.
	test.describe.configure({ timeout: 90_000 })

	test.beforeEach(async ({ page }) => {
		await gotoLaunchPad(page)
	})

	// @e2e add-widget-modal::edit-mode-no-stale-state-on-reopen
	test('right-click Edit reaches the content editor pre-filled with the placement content', async ({
		page,
	}) => {
		// FIXED 2026-06-07: the right-click context-menu "Edit" now resolves
		// the placement's type from its `widgetId` via the registry and opens
		// the AddWidgetModal in CONTENT edit mode (was: always fell through to
		// the style editor because `placement.type` was never set). This drives
		// the real edit-mode path end-to-end as the admin (under a restrictive
		// `default` role-feature-permission — see beforeAll).
		const text = `Modal Edit ${Date.now()}`

		// Add a label widget via the real add flow.
		await openAddWidgetModal(page, 'label')
		const addDialog = page.getByRole('dialog', { name: /set up widget/i })
		await addDialog
			.getByLabel(/label text/i)
			.first()
			.fill(text)
		const addBtn = addDialog.getByRole('button', { name: /^save$/i })
		await expect(addBtn).toBeEnabled({ timeout: 5_000 })
		await addBtn.click()
		await expect(addDialog).not.toBeVisible({ timeout: 8_000 })

		const placement = page
			.locator('.cn-label-widget')
			.filter({ hasText: text })
			.first()
		await expect(placement).toBeVisible({ timeout: 8_000 })

		// Adding a widget puts the dashboard in edit mode, where the
		// right-click popover is available.
		await expect(page.locator('.launchpad-edit-mode')).toBeVisible({ timeout: 8_000 })

		// Right-click the rendered widget content to open the popover, then Edit.
		const cell = page
			.locator('.grid-stack-item')
			.filter({ hasText: text })
			.first()
		await expect(cell).toBeVisible({ timeout: 8_000 })
		await cell
			.locator('.cn-widget-wrapper__content')
			.first()
			.click({ button: 'right' })
		const menu = page.locator('[data-testid="widget-context-menu"]')
		await expect(menu).toBeVisible({ timeout: 5_000 })
		await page.locator('[data-testid="ctx-edit"]').click()

		// The CONTENT editor opens (primary button reads "Save"), pre-filled
		// with the saved label text — the no-stale-state contract. Previously
		// this routed to the STYLE editor (no label-text field, no Save button).
		const editDialog = page.getByRole('dialog', { name: /widget settings/i })
		await expect(editDialog).toBeVisible({ timeout: 8_000 })
		await expect(editDialog.getByLabel(/label text/i).first()).toHaveValue(
			text,
			{ timeout: 5_000 },
		)
		await expect(
			editDialog.getByRole('button', { name: /^save$/i }),
		).toBeVisible({ timeout: 5_000 })
	})
})

// ─────────────────────────────────────────────────────────────────────────────
// REQ-WDG-010: the configure window as board LpConfigureWidget draws it
// ─────────────────────────────────────────────────────────────────────────────

test.describe('add-widget-modal set-up-widget window', () => {
	// Add → edit round-trip on a slow dev instance.
	test.describe.configure({ timeout: 90_000 })

	test.beforeEach(async ({ page }) => {
		await gotoLaunchPad(page)
	})

	// @e2e add-widget-modal::set-up-widget-window-create-and-edit
	// @spec openspec/specs/widgets/spec.md#requirement-widget-picker-req-wdg-010
	test('REQ-WDG-010: the window is titled "Set up widget: <type>" with no type select, in create and edit mode', async ({
		page,
	}) => {
		const text = `Set up ${Date.now()}`

		// CREATE: the type is picked in the widget picker, not in the window.
		await openAddWidgetModal(page, 'label')
		const createDialog = page.getByRole('dialog', { name: /^Set up widget: / })
		await expect(createDialog).toBeVisible()
		// The picker ("Add widget") closed when the window opened.
		await expect(page.getByRole('dialog', { name: /^add widget$/i })).toHaveCount(0)
		await expect(createDialog.getByTestId('cn-dialog-title')).toHaveText(/^Set up widget: \S/)
		const kicker = createDialog.getByTestId('cn-dialog-eyebrow')
		await expect(kicker).toBeVisible()
		await expect(kicker).toHaveText(seeded!.name)
		await expect(createDialog.locator('[data-testid="widget-type-select"]')).toHaveCount(0)
		await expect(createDialog.getByLabel(/widget type/i)).toHaveCount(0)
		await expect(createDialog.getByTestId('cn-add-widget-modal-content')).toBeVisible()
		await expect(createDialog.getByTestId('cn-add-widget-modal-appearance')).toBeVisible()
		await expect(createDialog.getByRole('button', { name: /^cancel$/i })).toBeVisible()
		const save = createDialog.getByRole('button', { name: /^save$/i })
		await expect(save).toBeVisible()
		await expect(createDialog.getByRole('button', { name: /^add$/i })).toHaveCount(0)
		const title = (await createDialog.getByTestId('cn-dialog-title').textContent())?.trim() ?? ''

		await createDialog.getByLabel(/label text/i).first().fill(text)
		await expect(save).toBeEnabled({ timeout: 5_000 })
		await save.click()
		await expect(createDialog).not.toBeVisible({ timeout: 8_000 })

		// EDIT: right-click the placement → Edit opens the same window.
		const cell = page
			.locator('.grid-stack-item')
			.filter({ hasText: text })
			.first()
		await expect(cell).toBeVisible({ timeout: 8_000 })
		await expect(page.locator('.launchpad-edit-mode')).toBeVisible({ timeout: 8_000 })
		await cell
			.locator('.cn-widget-wrapper__content')
			.first()
			.click({ button: 'right' })
		await expect(page.locator('[data-testid="widget-context-menu"]')).toBeVisible({ timeout: 5_000 })
		await page.locator('[data-testid="ctx-edit"]').click()

		const editDialog = page.getByRole('dialog', { name: /^Set up widget: / })
		await expect(editDialog).toBeVisible({ timeout: 8_000 })
		// Same title as in create mode; no separate "Edit Widget" title.
		await expect(editDialog.getByTestId('cn-dialog-title')).toHaveText(title)
		await expect(page.getByRole('dialog', { name: /edit widget/i })).toHaveCount(0)
		await expect(editDialog.locator('[data-testid="widget-type-select"]')).toHaveCount(0)
		await expect(editDialog.getByLabel(/label text/i).first()).toHaveValue(text, { timeout: 5_000 })
		await expect(editDialog.getByRole('button', { name: /^cancel$/i })).toBeVisible()
		await expect(editDialog.getByRole('button', { name: /^save$/i })).toBeVisible()
	})

	// @e2e add-widget-modal::announcements-window-follows-the-board
	// @spec openspec/specs/widgets/spec.md#requirement-widget-picker-req-wdg-010
	test('REQ-WDG-010: Announcements opens the board window (kicker, Content, Appearance, Preview) and Save adds it', async ({
		page,
	}) => {
		const before = await page.locator('.grid-stack-item').count()
		await openAddWidgetModal(page, 'announcements')
		const dialog = page.getByRole('dialog', { name: /^Set up widget: Announcements$/ })
		await expect(dialog).toBeVisible()
		const header = dialog.getByTestId('cn-dialog-header')
		await expect(header.getByTestId('cn-dialog-title')).toHaveText('Set up widget: Announcements')
		await expect(header.getByTestId('cn-dialog-eyebrow')).toHaveText(seeded!.name)
		await expect(header.getByTestId('cn-dialog-close')).toBeVisible()
		await expect(dialog.locator('[data-testid="widget-type-select"]')).toHaveCount(0)
		const sections = dialog.locator('section.cn-add-widget-modal__section')
		await expect(sections).toHaveCount(3)
		await expect(sections.nth(0)).toHaveAttribute('data-testid', 'cn-add-widget-modal-content')
		await expect(sections.nth(1)).toHaveAttribute('data-testid', 'cn-add-widget-modal-appearance')
		await expect(sections.nth(2)).toHaveAttribute('data-testid', 'cn-add-widget-modal-preview')
		// One title control set: no separate Custom title.
		await expect(dialog.getByText('Custom title', { exact: true })).toHaveCount(0)
		await expect(dialog.getByTestId('cn-add-widget-modal-show-title')).toHaveCount(1)
		await expect(dialog.getByRole('button', { name: /^cancel$/i })).toBeVisible()
		const save = dialog.getByRole('button', { name: /^save$/i })
		await expect(save).toBeEnabled({ timeout: 5_000 })
		await save.click()
		await expect(dialog).not.toBeVisible({ timeout: 8_000 })
		await expect(page.locator('.grid-stack-item')).toHaveCount(before + 1, { timeout: 8_000 })
	})
})

// ─────────────────────────────────────────────────────────────────────────────
// Board LpChooseWidget: cards align, one scroll, full description on hover
// ─────────────────────────────────────────────────────────────────────────────

test.describe('add-widget picker layout', () => {
	test.beforeEach(async ({ page }) => {
		await page.setViewportSize({ width: 1440, height: 900 })
		await gotoLaunchPad(page)
		await page.locator(`${MORE_MENU} [data-testid="launchpad-more-menu-trigger"]`).click()
		await page.locator('[data-testid="launchpad-more-menu-item-add-widget"]').click()
		await expect(page.locator('.cn-widget-picker__card').first()).toBeVisible({ timeout: 10_000 })
	})

	// @e2e add-widget-modal::cards-align-in-an-even-grid
	test('every card in a row shares its top, width and height, and nothing scrolls sideways', async ({ page }) => {
		const layout = await page.evaluate(() => {
			const rows: Record<string, string[]> = {}
			document.querySelectorAll('.cn-widget-picker__cards').forEach((grid, index) => {
				for (const card of Array.from(grid.children)) {
					const box = card.getBoundingClientRect()
					const key = `${index}:${Math.round(box.top)}`
					;(rows[key] ??= []).push(`${Math.round(box.width)}x${Math.round(box.height)}`)
				}
			})
			const sideways = ['.cn-widget-picker .modal-container', '.cn-widget-picker__body', '.cn-widget-picker__list', '.cn-widget-picker__kinds']
				.map((selector) => document.querySelector(selector))
				.filter((node): node is Element => node !== null)
				.filter((node) => node.scrollWidth > node.clientWidth + 1)
				.map((node) => node.className)
			return { uneven: Object.values(rows).filter((sizes) => new Set(sizes).size > 1), sideways }
		})
		expect(layout.uneven).toEqual([])
		expect(layout.sideways).toEqual([])
	})

	// @e2e add-widget-modal::one-scroll-search-and-footer-visible
	test('only the dialog body scrolls; the search and the footer stay in view', async ({ page }) => {
		const scrollers = await page.evaluate(() => Array.from(document.querySelectorAll('.cn-widget-picker .modal-container *'))
			// A miniature renders the real widget inside an inert frame: its inner
			// scroll boxes cannot be scrolled, so they are not a second scroll.
			.filter((node) => node.closest('[inert]') === null)
			.filter((node) => ['auto', 'scroll'].includes(getComputedStyle(node).overflowY) && node.scrollHeight > node.clientHeight + 1)
			.map((node) => node.className))
		expect(scrollers).toEqual([expect.stringContaining('cn-widget-picker__body')])
		await page.locator('.cn-widget-picker__body').evaluate((node) => { node.scrollTop = node.scrollHeight })
		await expect(page.getByTestId('cn-widget-picker-search')).toBeInViewport()
		await expect(page.locator('[data-testid="cn-widget-picker-add"]')).toBeInViewport()
	})

	// @e2e add-widget-modal::hover-shows-full-description
	test('hovering or focusing a card shows its full description', async ({ page }) => {
		// The shared CnWidgetPicker never clamps a card's name or line, so the
		// full description is the card's own line: in view, and not cut off,
		// while the card is hovered or focused.
		const card = page.locator('.cn-widget-picker__card').filter({ has: page.locator('.cn-widget-picker__card-description') }).first()
		const full = card.locator('.cn-widget-picker__card-description')
		const clipped = () => full.evaluate((node) => node.scrollHeight > node.clientHeight + 1 || node.scrollWidth > node.clientWidth + 1)
		await card.hover()
		await expect(full).toBeVisible()
		expect(await clipped()).toBe(false)
		await page.mouse.move(0, 0)
		await card.focus()
		await expect(full).toBeVisible()
		expect(await clipped()).toBe(false)
	})

	// @e2e add-widget-modal::other-app-cards-draw-their-own-widget
	test('other apps\' cards draw their own title in their declared placeholder shape', async ({ page }) => {
		const miniatures = page.locator('[data-testid="cn-widget-picker-section-apps"] [data-testid="cn-widget-miniature-nc"]')
		test.skip(await miniatures.count() === 0, 'this instance offers no widgets from other apps')
		const first = miniatures.first()
		await expect(first.locator('.cn-widget-miniature__nc-title')).not.toHaveText('')
		await expect(first.locator('.cn-widget-placeholder')).toHaveCount(1)
	})
})
