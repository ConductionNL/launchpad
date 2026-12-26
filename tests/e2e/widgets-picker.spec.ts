/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The two add flows and the style editor, driven the way a person drives them
 * (openspec/specs/widgets/spec.md, REQ-WDG-010..013), written for the
 * e2e-coverage-programme:
 *
 *  - "Add widget" in the More menu opens the shared CnWidgetPicker (AddWidgetPicker), the one add
 *    flow: Nextcloud dashboard widgets, apps and the Launchpad widget types
 *    (src/modals/AddWidgetPicker.vue);
 *  - a Launchpad type picked there opens CnAddWidgetModal, the
 *    registry-driven "Set up widget: <type>" window, with no type select
 *    (src/views/Views.vue, board LpConfigureWidget);
 *  - a placement's edit cog opens the content editor for a registry type and
 *    the style editor (CnWidgetStyleEditorModal) for a Nextcloud widget
 *    (Views.vue handleContextMenuEdit).
 *
 * "Emits submit" / "emits close" are observed where they land: the
 * placement request the host sends on submit, or the absence of one, and the
 * dashboard re-read afterwards.
 *
 * The admin owns a fresh active dashboard per test and the browser runs as
 * the admin (the suite's stored session).
 *
 * Gate-19 @e2e traceability:
 *   @e2e widgets::open-in-create-mode
 *   @e2e widgets::open-in-edit-mode
 *   @e2e widgets::another-type-means-picking-again
 *   @e2e widgets::submit-emits-only-relevant-fields
 *   @e2e widgets::one-entry-point-adds-every-kind-of-widget
 *   @e2e widgets::widget-picker-displays-available-widgets
 *   @e2e widgets::widget-picker-filters-installed-widgets
 *   @e2e widgets::widget-selection-creates-placement
 *   @e2e widgets::style-editor-opens-for-a-widget
 *   @e2e widgets::style-changes-saved-via-api
 *   @e2e widgets::required-field-empty-disables-submit
 *   @e2e widgets::filling-required-field-enables-submit
 *   @e2e widgets::backdrop-click-closes-without-submit
 *   @e2e widgets::esc-key-closes-modal
 *   @e2e widgets::cancel-button-closes-without-submit
 *   @e2e widgets::the-close-button-or-escape-in-a-set-up-form-closes-both-windows
 *
 * @spec openspec/specs/widgets/spec.md
 */

import type { APIRequestContext, Locator, Page, Request } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'
import type { Placement } from './support/widgets.ts'

import { expect, test } from '@playwright/test'
import { readSettings } from './support/adminSettings.ts'
import {
	clearSeededWidgets,
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import {
	addAndSaveDraft,
	enterEditMode,
	MORE_MENU,
	saveEditDraft,
} from './support/dashboardSwitcher.ts'
import { adminContext, API } from './support/principals.ts'
import { chooseAndAdd } from './support/widgetPicker.ts'
import {
	overlaps,
	placementsOf,
	readAllowUserDashboards,
	restoreAllowUserDashboards,
	seedPlacement,
} from './support/widgets.ts'

const STAMP = `E2E WidgetPicker ${Date.now()}`
const TYPE_SELECT = '[data-testid="widget-type-select"]'
const PRIMARY = '[data-testid="add-widget-save"]'
const TEXT_FORM_FIELDS = [
	'text',
	'fontSize',
	'color',
	'backgroundColor',
	'textAlign',
	'contentMode',
	'tableMode',
	'tableData',
]

interface CatalogWidget {
	id: string
	title: string
	iconUrl: string | null
	iconClass: string
	itemApiVersions?: number[]
}

let admin: APIRequestContext
let dashboard: SeededDashboard | null = null
let allowBefore: boolean | null = null
let catalog: CatalogWidget[] = []
let legacyBridge = false

/**
 * Open LaunchPad and wait for the More menu.
 *
 * @param page the page.
 * @return nothing.
 */
async function openLaunchPad(page: Page): Promise<void> {
	await page.goto('/index.php/apps/launchpad/')
	await expect(page.locator(MORE_MENU)).toBeVisible({ timeout: 30_000 })
}

/**
 * Choose an item of the More menu.
 *
 * @param page the page.
 * @param id the item id (`add-widget`).
 * @return nothing.
 */
async function moreMenu(page: Page, id: string): Promise<void> {
	await page
		.locator(`${MORE_MENU} [data-testid="launchpad-more-menu-trigger"]`)
		.click()
	await page.locator(`[data-testid="launchpad-more-menu-item-${id}"]`).click()
}

/**
 * Open the "Set up widget" window in create mode by picking a Launchpad type
 * in the widget picker.
 *
 * @param page the page.
 * @param type the registry key picked in the picker.
 * @return the dialog.
 */
async function openCustomModal(page: Page, type = 'text'): Promise<Locator> {
	await moreMenu(page, 'add-widget')
	await chooseAndAdd(page.locator(`[data-testid="widget-picker-type-${type}"]`))
	const dialog = page.getByRole('dialog', { name: /^Set up widget: / })
	await expect(dialog).toBeVisible({ timeout: 10_000 })
	return dialog
}

/**
 * Pick a Launchpad type in the Add widget window that Cancel brought back.
 *
 * @param page the page.
 * @param type the Launchpad type.
 * @return the "Set up widget" window.
 */
async function pickAgain(page: Page, type: string): Promise<Locator> {
	await expect(page.locator('.cn-widget-picker')).toBeVisible({ timeout: 10_000 })
	await chooseAndAdd(page.locator(`[data-testid="widget-picker-type-${type}"]`))
	const dialog = page.getByRole('dialog', { name: /^Set up widget: / })
	await expect(dialog).toBeVisible({ timeout: 10_000 })
	return dialog
}

/**
 * The Nextcloud widgets the picker offers: with the legacy widget bridge off
 * (the default) an older-type widget, one without item API versions, can never
 * show content and is left out (#3781); with the bridge on it is offered too.
 *
 * @return the offered widgets.
 */
function offered(): CatalogWidget[] {
	if (legacyBridge) {
		return catalog
	}
	return catalog.filter(
		(w) => !(Array.isArray(w.itemApiVersions) && w.itemApiVersions.length === 0),
	)
}

/**
 * Collect every placement write the page sends from now on.
 *
 * @param page the page.
 * @return the live list of `METHOD path` strings.
 */
function placementWrites(page: Page): string[] {
	const writes: string[] = []
	page.on('request', (req: Request) => {
		const path = new URL(req.url()).pathname
		if (
			(req.method() === 'POST'
				&& /\/api\/dashboard\/\d+\/(widgets|tile)$/.test(path))
			|| (req.method() === 'PUT' && /\/api\/widgets\/\d+$/.test(path))
		) {
			writes.push(`${req.method()} ${path}`)
		}
	})
	return writes
}

/**
 * Type into the text type's (markdown) text area.
 *
 * @param dialog the open window, opened on the text type.
 * @param text what to type.
 * @return nothing.
 */
async function fillText(dialog: Locator, text: string): Promise<void> {
	await dialog.locator('[data-testid="cn-markdown-textarea"]').fill(text)
}

/**
 * Open the edit cog of a placement and choose "Edit widget".
 *
 * @param page the page (in edit mode).
 * @param placementId the placement.
 * @return nothing.
 */
async function editViaCog(page: Page, placementId: number): Promise<void> {
	const cog = page.locator(
		`[data-testid="widget-placement-${placementId}"] [data-testid="cn-widget-edit-cog"]`,
	)
	await expect(cog).toBeVisible({ timeout: 10_000 })
	await cog.getByRole('button').first().click()
	await page.locator('[data-testid="cn-widget-edit-cog-edit"]').click()
}

/** A stock Nextcloud widget the style-editor tests place. */
function stockWidget(): CatalogWidget {
	const chosen = catalog.find((w) => w.iconUrl) ?? catalog[0]
	expect(chosen, 'no Nextcloud widget on this server').toBeTruthy()
	return chosen!
}

/** `#rrggbb` as the `rgb(r, g, b)` a browser reports. */
function rgb(hex: string): string {
	const m = /^#?([a-f\d]{2})([a-f\d]{2})([a-f\d]{2})$/i.exec(hex)
	expect(m, `${hex} is not a six-digit hex colour`).toBeTruthy()
	return `rgb(${parseInt(m![1], 16)}, ${parseInt(m![2], 16)}, ${parseInt(m![3], 16)})`
}

test.describe.configure({ mode: 'serial' })

test.beforeAll(async () => {
	admin = await adminContext()
	allowBefore = await readAllowUserDashboards(admin)
	legacyBridge = (await readSettings(admin)).legacyWidgetBridgeEnabled === true
	const list = await admin.get(`${API}/widgets`)
	expect(list.status(), await list.text()).toBe(200)
	catalog = (await list.json()) as CatalogWidget[]
	expect(catalog.length).toBeGreaterThan(0)
})

test.afterAll(async () => {
	await restoreAllowUserDashboards(admin, allowBefore)
	await admin.dispose()
})

test.beforeEach(async () => {
	dashboard = await seedActiveDashboard(
		admin,
		`${STAMP} ${test.info().title.slice(0, 40)}`,
	)
	// A new dashboard comes with the default bundle; each test places its own.
	await clearSeededWidgets(admin, dashboard.id)
})

test.afterEach(async () => {
	await removeSeededDashboard(admin, dashboard)
	dashboard = null
})

test.describe('REQ-WDG-010 the add/edit modal', () => {
	// @e2e widgets::open-in-create-mode
	test("create mode is titled with the picked type, has no type select, shows the type's sub-form and Cancel / Save", async ({
		page,
	}) => {
		await openLaunchPad(page)
		const dialog = await openCustomModal(page, 'image')

		// The type is chosen in the picker; the window names it instead of
		// offering a select (REQ-WDG-010, board LpConfigureWidget).
		await expect(dialog).toHaveAccessibleName('Set up widget: Image')
		await expect(dialog.getByTestId('cn-dialog-title')).toHaveText(
			'Set up widget: Image',
		)
		await expect(dialog.getByTestId('cn-dialog-eyebrow')).toHaveText(
			dashboard!.name,
		)
		await expect(dialog.locator(TYPE_SELECT)).toHaveCount(0)
		await expect(dialog.getByLabel(/widget type/i)).toHaveCount(0)
		await expect(dialog.getByTestId('cn-add-widget-modal-content')).toBeVisible()
		await expect(
			dialog.getByRole('group', { name: 'Where does the image come from?' }),
		).toBeVisible()
		await expect(
			dialog.getByTestId('cn-add-widget-modal-appearance'),
		).toBeVisible()
		await expect(
			dialog.getByRole('button', { name: 'Cancel', exact: true }),
		).toBeVisible()
		await expect(page.locator(PRIMARY)).toHaveText('Save')
	})

	// @e2e widgets::open-in-edit-mode
	test('edit mode has no type select, pre-fills the image form, and opens the shared Widget settings window', async ({
		page,
	}) => {
		const image = await seedPlacement(admin, dashboard!.id, {
			widgetId: 'image',
			gridX: 0,
			gridY: 0,
			gridWidth: 4,
			gridHeight: 4,
			content: { url: '/img/x.png', alt: 'X', fit: 'cover' },
		})

		await openLaunchPad(page)
		await enterEditMode(page)
		await editViaCog(page, image.id)

		// Edit opens the shared Widget settings window (hydra shared-page-editor-kit
		// 2.3, launchpad#3902); Set up widget is only the create window.
		const dialog = page.getByRole('dialog', { name: /widget settings/i })
		await expect(dialog).toBeVisible({ timeout: 10_000 })
		await expect(page.getByRole('dialog', { name: /edit widget/i })).toHaveCount(
			0,
		)
		await expect(dialog.locator(TYPE_SELECT)).toHaveCount(0)
		// The drawn Image form (REQ-IMG-020): a url that is not a web address
		// is a file, shown as the chosen file by its name; the alternative
		// text is "Text for who does not see the image"; the Fit select is
		// REQ-IMG-005 (kept by Ruben's decision of 25 Nov 2026).
		await expect(
			dialog.getByRole('radio', { name: /^Upload file/ }),
		).toBeChecked()
		await expect(dialog.getByTestId('image-chosen')).toContainText('x.png')
		await expect(
			dialog.getByRole('textbox', {
				name: 'Text for who does not see the image',
			}),
		).toHaveValue('X')
		await expect(
			dialog.getByTestId('image-fit').locator('.vs__selected'),
		).toHaveText(/cover/i)
		await expect(
			page.getByRole('dialog', { name: /^Set up widget: / }),
		).toHaveCount(0)
		await expect(
			dialog.getByRole('button', { name: 'Save', exact: true }),
		).toBeVisible()
		await expect(
			dialog.getByRole('button', { name: 'Cancel', exact: true }),
		).toBeVisible()
	})

	// @e2e widgets::another-type-means-picking-again
	test('another type means cancelling and picking again, and nothing typed carries over', async ({
		page,
	}) => {
		const typed = `${STAMP} leak`
		await openLaunchPad(page)
		const dialog = await openCustomModal(page, 'text')
		await fillText(dialog, typed)
		await expect(
			dialog.locator('[data-testid="cn-markdown-textarea"]'),
		).toHaveValue(typed)
		// The window offers no type switch.
		await expect(dialog.locator(TYPE_SELECT)).toHaveCount(0)

		// Cancel goes back to Add widget (#3500); pick Image there.
		await dialog.getByRole('button', { name: 'Cancel', exact: true }).click()
		await expect(dialog).toHaveCount(0, { timeout: 5_000 })
		const image = await pickAgain(page, 'image')
		await expect(image).toHaveAccessibleName('Set up widget: Image')
		await expect(
			image.getByRole('group', { name: 'Where does the image come from?' }),
		).toBeVisible()
		await expect(
			image.locator('[data-testid="cn-markdown-textarea"]'),
		).toHaveCount(0)
		await expect(
			image.getByRole('textbox', {
				name: 'Text for who does not see the image',
			}),
		).toHaveValue('')
		await image.getByText('Web address', { exact: true }).click()
		await expect(image.getByLabel('Image URL')).toHaveValue('')
		const values = await image
			.locator('input, textarea')
			.evaluateAll((els) => els.map((el) => (el as HTMLInputElement).value))
		expect(values).not.toContain(typed)

		// Back to text, picked again: defaults, not the lost input.
		await image.getByRole('button', { name: 'Cancel', exact: true }).click()
		await expect(image).toHaveCount(0, { timeout: 5_000 })
		const again = await pickAgain(page, 'text')
		await expect(
			again.locator('[data-testid="cn-markdown-textarea"]'),
		).toHaveValue('')
	})

	// @e2e widgets::cancel-in-a-set-up-form-returns-to-add-widget-where-it-was-left
	test('Cancel in Set up widget brings Add widget back with its kind, search and chosen card (#3500)', async ({
		page,
	}) => {
		await openLaunchPad(page)
		await moreMenu(page, 'add-widget')
		const picker = page.locator('.cn-widget-picker')
		await expect(picker).toBeVisible({ timeout: 10_000 })
		await picker.locator('[data-testid="cn-widget-picker-kind-content"]').click()
		const search = picker.getByRole('textbox', { name: 'Search widgets' })
		await search.fill('Text')
		await chooseAndAdd(page.locator('[data-testid="widget-picker-type-text"]'))
		const setUp = page.getByRole('dialog', { name: /^Set up widget: / })
		await expect(setUp).toBeVisible({ timeout: 10_000 })

		await setUp.getByRole('button', { name: 'Cancel', exact: true }).click()
		await expect(setUp).toHaveCount(0, { timeout: 5_000 })
		await expect(picker).toBeVisible({ timeout: 10_000 })
		await expect(search).toHaveValue('Text')
		await expect(
			picker.locator('[data-testid="cn-widget-picker-kind-content"]'),
		).toHaveAttribute('aria-pressed', 'true')
		const card = page.locator('[data-testid="widget-picker-type-text"]')
		await expect(card).toHaveAttribute('aria-pressed', 'true')
		await expect(card).toBeFocused({ timeout: 5_000 })

		// Opened afresh from the menu, it starts from All with an empty search.
		await page.keyboard.press('Escape')
		await expect(picker).toHaveCount(0, { timeout: 5_000 })
		await moreMenu(page, 'add-widget')
		await expect(picker).toBeVisible({ timeout: 10_000 })
		await expect(search).toHaveValue('')
		await expect(
			picker.locator('[data-testid="cn-widget-picker-kind-all"]'),
		).toHaveAttribute('aria-pressed', 'true')
	})

	// @e2e widgets::submit-emits-only-relevant-fields
	test('Save sends the text type with its own fields and none of the image fields', async ({
		page,
	}) => {
		await openLaunchPad(page)
		const dialog = await openCustomModal(page, 'text')
		// Font size applies to the HTML mode only (CnTextWidgetForm).
		await dialog.getByLabel('Mode', { exact: true }).click()
		await page.getByRole('option', { name: 'HTML', exact: true }).click()
		// The text is a translatable field named Text (CnTranslatableTextField).
		await dialog
			.getByRole('textbox', { name: 'Text', exact: true })
			.first()
			.fill('Hello')
		await dialog.getByLabel('Font size').fill('16px')

		// REQ-EDIT-001/002: the window's Save puts the widget in the draft; the edit-mode Save
		// sends it, new and without an id, in the one dashboard request.
		const dialogBox = page
			.locator(PRIMARY)
			.locator('xpath=ancestor::*[@role="dialog"][1]')
		const { sent } = await addAndSaveDraft(page, dialogBox, /^save$/i)
		const body = sent as {
			widgetId: string
			content: Record<string, unknown>
		}

		expect(body.widgetId).toBe('text')
		expect(body.content.text).toBe('Hello')
		expect(body.content.fontSize).toBe('16px')
		for (const foreign of ['url', 'alt', 'fit', 'link']) {
			expect(
				body.content,
				`content carries the image field ${foreign}`,
			).not.toHaveProperty(foreign)
		}
		for (const key of Object.keys(body.content)) {
			expect(
				TEXT_FORM_FIELDS,
				`content carries ${key}, which the text form does not own`,
			).toContain(key)
		}

		await expect(dialog).toHaveCount(0, { timeout: 10_000 })
		const stored = (await placementsOf(admin, dashboard!.id)).filter(
			(p) => p.widgetId === 'text',
		)
		expect(stored).toHaveLength(1)
		expect(stored[0].content).toMatchObject({ text: 'Hello', fontSize: '16px' })
	})
})

test.describe('REQ-WDG-010 the widget picker', () => {
	/**
	 * Open the picker and return the Nextcloud-widget rows (the sections
	 * below them hold catalogue apps, office tiles and discovered apps).
	 *
	 * @param page the page.
	 * @return the rows.
	 */
	async function openPicker(page: Page): Promise<Locator> {
		await moreMenu(page, 'add-widget')
		const picker = page.locator('.cn-widget-picker')
		await expect(picker).toBeVisible({ timeout: 15_000 })
		return picker.locator(
			'[data-testid="cn-widget-picker-section-apps"] .cn-widget-picker__card',
		)
	}

	// @e2e widgets::one-entry-point-adds-every-kind-of-widget
	test('one "Add widget" entry: the picker lists the Launchpad types, and one opens its window titled with the type, without a type select', async ({
		page,
	}) => {
		await openLaunchPad(page)
		await page
			.locator(`${MORE_MENU} [data-testid="launchpad-more-menu-trigger"]`)
			.click()
		await expect(
			page.locator('[data-testid="launchpad-more-menu-item-add-widget"]'),
		).toBeVisible()
		await expect(
			page.locator(
				'[data-testid="launchpad-more-menu-item-add-custom-widget"]',
			),
		).toHaveCount(0)
		await page.keyboard.press('Escape')

		await openPicker(page)
		const section = page.locator(
			'[data-testid="cn-widget-picker-section-launchpad"]',
		)
		await expect(
			section.locator('[data-testid="widget-picker-type-text"]'),
		).toBeVisible()
		await page.locator('.cn-widget-picker input').first().fill('image')
		const image = section.locator('[data-testid="widget-picker-type-image"]')
		await expect(image).toBeVisible()
		await expect(
			section.locator('[data-testid="widget-picker-type-text"]'),
		).toHaveCount(0)
		// The drawn picker (widget-picker-board-sync): a card is chosen, then
		// the picker's Add widget places it.
		await chooseAndAdd(image)

		await expect(page.locator('.cn-widget-picker')).toHaveCount(0)
		const dialog = page.getByRole('dialog', {
			name: 'Set up widget: Image',
			exact: true,
		})
		await expect(dialog).toBeVisible({ timeout: 10_000 })
		await expect(dialog.locator(TYPE_SELECT)).toHaveCount(0)
		await page.keyboard.press('Escape')
	})

	// @e2e widgets::widget-picker-displays-available-widgets
	test('the picker lists every available widget, each with its icon and title', async ({
		page,
	}) => {
		await openLaunchPad(page)
		const rows = await openPicker(page)
		await expect(rows).toHaveCount(offered().length)

		for (const widget of offered()) {
			const row = rows
				.filter({
					has: page.locator('.cn-widget-picker__card-name', {
						hasText: widget.title,
					}),
				})
				.first()
			await expect(row).toBeVisible()
			if (widget.iconUrl) {
				await expect(
					row.locator('img.cn-widget-picker__card-image'),
				).toHaveAttribute('src', widget.iconUrl)
			} else {
				await expect(
					row.locator('span.cn-widget-picker__card-icon'),
				).toHaveCount(1)
			}
		}
	})

	// @e2e widgets::widget-picker-filters-installed-widgets
	test('a widget already on the dashboard is still listed and can be added again', async ({
		page,
	}) => {
		const widget = offered()[0]
		await seedPlacement(admin, dashboard!.id, {
			widgetId: widget.id,
			gridX: 0,
			gridY: 0,
			gridWidth: 4,
			gridHeight: 4,
		})

		await openLaunchPad(page)
		const rows = await openPicker(page)
		await expect(rows).toHaveCount(offered().length)
		const placed = rows
			.filter({
				has: page.locator('.cn-widget-picker__card-name', {
					hasText: widget.title,
				}),
			})
			.first()
		await expect(placed).toContainText('Already added')

		await chooseAndAdd(placed)
		// The second copy lands in the edit-mode draft; Save stores it (REQ-EDIT-002).
		expect(await saveEditDraft(page)).toBeLessThan(300)
		const stored = (await placementsOf(admin, dashboard!.id)).filter(
			(p) => p.widgetId === widget.id,
		)
		expect(stored).toHaveLength(2)
	})

	// @e2e widgets::widget-selection-creates-placement
	test('choosing a widget and saving stores its id, and the new placement lands on a free spot', async ({
		page,
	}) => {
		const existing = await seedPlacement(admin, dashboard!.id, {
			widgetId: catalog[0].id,
			gridX: 0,
			gridY: 0,
			gridWidth: 4,
			gridHeight: 4,
		})
		const pick =
			catalog.find((w) => w.id === 'weather_status')
			?? catalog[catalog.length - 1]

		await openLaunchPad(page)
		const rows = await openPicker(page)
		const row = rows
			.filter({
				has: page.locator('.cn-widget-picker__card-name', {
					hasText: pick.title,
				}),
			})
			.first()
		await chooseAndAdd(row)
		// The new widget lands in the edit-mode draft; Save stores it (REQ-EDIT-002).
		expect(await saveEditDraft(page)).toBeLessThan(300)

		const stored = await placementsOf(admin, dashboard!.id)
		const placement = stored.find(
			(p) => p.widgetId === pick.id && p.id !== existing.id,
		) as Placement
		expect(placement, 'the chosen widget is stored').toBeTruthy()
		expect(
			overlaps(placement, existing),
			'the new widget was placed on top of the existing one',
		).toBe(false)
		await expect(
			page.locator(`[data-testid="widget-placement-${placement.id}"]`),
		).toBeVisible()
	})
})

test.describe('REQ-WDG-011 the style editor', () => {
	// @e2e widgets::style-editor-opens-for-a-widget
	test('the edit cog of a Nextcloud widget opens the style editor with its current style', async ({
		page,
	}) => {
		const widget = stockWidget()
		const placement = await seedPlacement(admin, dashboard!.id, {
			widgetId: widget.id,
			gridX: 0,
			gridY: 0,
			gridWidth: 4,
			gridHeight: 4,
		})
		const styled = await admin.put(`${API}/widgets/${placement.id}`, {
			data: {
				customTitle: `${STAMP} styled`,
				styleConfig: { backgroundColor: '#336699' },
			},
		})
		expect(styled.status(), await styled.text()).toBe(200)

		await openLaunchPad(page)
		await enterEditMode(page)
		await editViaCog(page, placement.id)

		const editor = page.locator('[data-testid="cn-widget-style-editor"]')
		await expect(editor).toBeVisible({ timeout: 10_000 })
		await expect(
			editor.getByRole('textbox', { name: 'Custom title' }),
		).toHaveValue(`${STAMP} styled`)
		await expect(
			editor.locator('[data-testid="cn-widget-style-color"]'),
		).toContainText('#336699')
	})

	// @e2e widgets::style-changes-saved-via-api
	test('a new background shows at once and is stored with the edit-mode Save', async ({
		page,
	}) => {
		const widget = stockWidget()
		const placement = await seedPlacement(admin, dashboard!.id, {
			widgetId: widget.id,
			gridX: 0,
			gridY: 0,
			gridWidth: 4,
			gridHeight: 4,
		})

		await openLaunchPad(page)
		await enterEditMode(page)
		await editViaCog(page, placement.id)
		const editor = page.locator('[data-testid="cn-widget-style-editor"]')
		await expect(editor).toBeVisible({ timeout: 10_000 })

		// The colour picker offers a palette, not a free hex field, so the
		// colour is a palette swatch and the assertion uses whatever it is.
		await editor.locator('[data-testid="cn-widget-style-color"]').click()
		await page.locator('.color-picker__simple-color-circle').first().click()
		await page.getByRole('button', { name: 'Choose', exact: true }).click()
		const picked = (
			await editor.locator('[data-testid="cn-widget-style-color"]').innerText()
		).trim()
		expect(picked).toMatch(/^#[0-9a-f]{6}$/i)

		await page.locator('[data-testid="cn-widget-style-save"]').click()

		// Immediately, without a reload.
		const wrapper = page
			.locator(
				`[data-testid="widget-placement-${placement.id}"] .cn-widget-wrapper`,
			)
			.first()
		await expect
			.poll(() =>
				wrapper.evaluate((el) => (el as HTMLElement).style.backgroundColor),
			)
			.toBe(rgb(picked))

		// The style lands in the edit-mode draft; Save stores it (REQ-EDIT-002).
		expect(await saveEditDraft(page)).toBeLessThan(300)
		const stored = (await placementsOf(admin, dashboard!.id)).find(
			(p) => p.id === placement.id,
		)
		expect(String(stored?.styleConfig.backgroundColor).toLowerCase()).toBe(
			picked.toLowerCase(),
		)
	})
})

test.describe('REQ-WDG-012 per-type validation', () => {
	// @e2e widgets::required-field-empty-disables-submit
	test('with the required text empty the Save button is disabled and says why', async ({
		page,
	}) => {
		await openLaunchPad(page)
		const dialog = await openCustomModal(page, 'text')
		await expect(
			dialog.locator('[data-testid="cn-markdown-textarea"]'),
		).toHaveValue('')
		await expect(page.locator(PRIMARY)).toBeDisabled()
		await expect(page.locator(PRIMARY)).toHaveAttribute(
			'title',
			'Text is required',
		)
	})

	// @e2e widgets::filling-required-field-enables-submit
	test('typing the required text enables the Save button', async ({ page }) => {
		await openLaunchPad(page)
		const dialog = await openCustomModal(page, 'text')
		await expect(page.locator(PRIMARY)).toBeDisabled()
		await dialog.locator('[data-testid="cn-markdown-textarea"]').fill('Hello')
		await expect(page.locator(PRIMARY)).toBeEnabled()
	})
})

test.describe('REQ-WDG-013 modal close discipline', () => {
	/**
	 * Open the modal with a valid text form, the Save button enabled.
	 *
	 * @param page the page.
	 * @return the dialog.
	 */
	async function validModal(page: Page): Promise<Locator> {
		await openLaunchPad(page)
		const dialog = await openCustomModal(page)
		await fillText(dialog, `${STAMP} valid`)
		await expect(page.locator(PRIMARY)).toBeEnabled()
		return dialog
	}

	// @e2e widgets::backdrop-click-closes-without-submit
	test('a click on the backdrop closes the modal and adds nothing', async ({
		page,
	}) => {
		// Was test.fixme: CnAddWidgetModal rendered NcDialog without
		// `closeOnClickOutside`. @conduction/nextcloud-vue 2.203.0 sets it
		// (src/dialogs/CnAddWidgetModal.vue), so a backdrop click closes.
		const dialog = await validModal(page)
		const writes = placementWrites(page)
		await page.mouse.click(5, 5)
		await expect(dialog).toHaveCount(0, { timeout: 5_000 })
		expect(writes).toEqual([])
		// Nothing but the dashboard's title (REQ-TTL-002).
		expect(
			(await placementsOf(admin, dashboard!.id)).filter(
				(p) => p.widgetId !== 'title',
			),
		).toHaveLength(0)
	})

	// @e2e widgets::esc-key-closes-modal
	test('Escape closes the modal and focus goes back to the menu that opened it', async ({
		page,
	}) => {
		const dialog = await validModal(page)
		const writes = placementWrites(page)
		await page.keyboard.press('Escape')
		await expect(dialog).toHaveCount(0, { timeout: 5_000 })
		await expect(
			page.locator(`${MORE_MENU} [data-testid="launchpad-more-menu-trigger"]`),
		).toBeFocused()
		expect(writes).toEqual([])
		// Nothing but the dashboard's title (REQ-TTL-002).
		expect(
			(await placementsOf(admin, dashboard!.id)).filter(
				(p) => p.widgetId !== 'title',
			),
		).toHaveLength(0)
	})

	// @e2e widgets::the-close-button-or-escape-in-a-set-up-form-closes-both-windows
	test('the close button and Escape in Set up widget close it and Add widget, adding nothing', async ({
		page,
	}) => {
		for (const how of ['close button', 'Escape']) {
			const dialog = await validModal(page)
			const writes = placementWrites(page)
			if (how === 'Escape') {
				await page.keyboard.press('Escape')
			} else {
				await dialog
					.getByRole('button', { name: 'Close', exact: true })
					.first()
					.click()
			}
			await expect(dialog, how).toHaveCount(0, { timeout: 5_000 })
			// Add widget, which opened the form, is closed too: no picker, no cards.
			await page.waitForTimeout(500)
			await expect(page.locator('.cn-widget-picker'), how).toHaveCount(0)
			await expect(
				page.locator('[data-testid="widget-picker-type-text"]'),
				how,
			).toHaveCount(0)
			expect(writes, how).toEqual([])
			expect(
				(await placementsOf(admin, dashboard!.id)).filter(
					(p) => p.widgetId !== 'title',
				),
				how,
			).toHaveLength(0)
		}
	})

	// @e2e widgets::cancel-button-closes-without-submit
	test('Cancel closes the modal, adds nothing and goes back to Add widget', async ({
		page,
	}) => {
		const dialog = await validModal(page)
		const writes = placementWrites(page)
		await dialog.getByRole('button', { name: 'Cancel', exact: true }).click()
		await expect(dialog).toHaveCount(0, { timeout: 5_000 })
		expect(writes).toEqual([])
		// Nothing but the dashboard's title (REQ-TTL-002).
		expect(
			(await placementsOf(admin, dashboard!.id)).filter(
				(p) => p.widgetId !== 'title',
			),
		).toHaveLength(0)

		// #3500: Cancel in Set up widget goes back to Add widget, not to the page.
		const textCard = page.locator('[data-testid="widget-picker-type-text"]')
		await expect(textCard).toBeVisible({ timeout: 5_000 })

		// Reopening starts from defaults, not from what was typed.
		await chooseAndAdd(textCard)
		const again = page.getByRole('dialog', { name: /^Set up widget: / })
		await expect(again).toBeVisible({ timeout: 10_000 })
		await expect(
			again.locator('[data-testid="cn-markdown-textarea"]'),
		).toHaveValue('')
	})
})
