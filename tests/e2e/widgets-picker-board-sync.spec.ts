/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The four scenarios of the open change widget-picker-board-sync
 * (REQ-WDG-040 to REQ-WDG-043, a delta on `widgets`): the widget picker as
 * board LpChooseWidget draws it, its kinds with counts, its App tiles
 * section, and a widget type the reader's role may not add. Gate-19 reads a
 * delta scenario as `widgets::<slug>`, so until this file the four were
 * uncited.
 *
 * THE FIXTURE
 * ===========
 * Pieter is a throwaway account (English, the scenarios' language) in a
 * group that stands for the role Employee. His one personal dashboard is
 * "My workspace", empty; he opens the picker from the edit bar's
 * Add widget, as "Pieter edits My workspace ... he chooses Add widget"
 * says.
 *   - "Case system" is an app-catalogue entry the admin approved for that
 *     group (POST /api/admin/catalogue), so it is in Pieter's tile catalogue.
 *   - The role's feature permission denies `iframe` (Embedded page) to the
 *     group (POST /api/role-feature-permissions), so Embedded page is a type
 *     his role may not add. Both are removed afterwards.
 *
 * "Only the data and chart widgets are shown": the change names the kind but
 * not its members. The test holds Pie chart and Graph (registered for data,
 * src/constants/widgetRegistry.js) as in it, Clock, Section heading and
 * Embedded page as outside it, and requires the kind's count to equal the
 * number of cards it leaves.
 *
 * Not serial on purpose: each scenario stands on its own.
 *
 * The role rule copies the shipped Employee rule's allow-list without
 * Embedded page (an empty allow-list allows nothing) and puts the group
 * first in group_order, since a rule is only read for a group listed there;
 * both are put back afterwards.
 *
 * Verified live 25 Nov 2026 on Nextcloud 34.0.6 + MariaDB: 4/4.
 *
 * Gate-19 @e2e traceability:
 *   @e2e widgets::open-the-picker
 *   @e2e widgets::filter-by-kind
 *   @e2e widgets::embedded-page-not-allowed
 *   @e2e widgets::a-role-still-cannot-add-what-it-may-not
 *   @e2e widgets::the-window-is-the-shared-component
 *   @e2e widgets::the-tile-form-opens-inside-the-window
 *
 * @spec openspec/specs/widgets/spec.md
 */

import type {
	APIRequestContext,
	Browser,
	BrowserContext,
	Locator,
	Page,
} from '@playwright/test'
import type { RoleFeaturePermissionRow } from './fixtures/role-feature-permissions.ts'
import type { OwnDashboard } from './support/ownDashboard.ts'

import { expect, test } from '@playwright/test'
import { readdirSync } from 'node:fs'
import { basename, join } from 'node:path'
import {
	deleteRoleFeaturePermission,
	listRoleFeaturePermissions,
	readGroupOrder,
	saveRoleFeaturePermission,
	writeGroupOrder,
} from './fixtures/role-feature-permissions.ts'
import { enterEditMode, saveEditDraft } from './support/dashboardSwitcher.ts'
import { setLanguage } from './support/orWidget.ts'
import {
	openOwnDashboard,
	placedWidgetCount,
	readPlacements,
	setUpOwnDashboard,
	tearDownOwnDashboard,
} from './support/ownDashboard.ts'
import {
	addToGroup,
	adminContext,
	API,
	createGroup,
	removeGroup,
} from './support/principals.ts'

const STAMP = `${Date.now()}`
const DASHBOARD = `My workspace ${STAMP}`
const EMPLOYEE = `e2e-employee-${STAMP}`
const CASE_SYSTEM = 'Case system'
// REQ-OFT-001 (#2580, review item 34): no Office kind; an office tile is an
// App or link tile.
const KINDS = [
	'All',
	'Content',
	'Tiles and links',
	'People',
	'Data and charts',
	'From other apps',
]
// add-widget-dialog-with-miniatures REQ-WDG-040: two card sections; apps are
// picked in the App or link tile's form (app-link-tile-widget REQ-APPTILE-001).
const SECTIONS = ['Widgets from Launchpad', 'From other Nextcloud apps']

let own: OwnDashboard
let admin: APIRequestContext
let catalogueUuid: string | null = null
let rule: RoleFeaturePermissionRow | null = null
let groupOrderBefore: string[] | null = null

test.setTimeout(120_000)

/**
 * Open My workspace, enter edit mode and choose Add widget in the edit bar.
 *
 * @param browser The browser.
 * @return The context, page and picker.
 */
async function openPicker(
	browser: Browser,
): Promise<{ context: BrowserContext; page: Page; picker: Locator }> {
	const count = await placedWidgetCount(own.owner.api, own.id)
	const { context, page } = await openOwnDashboard(browser, own, count)
	await enterEditMode(page)
	await page
		.locator('.launchpad-edit-mode')
		.getByRole('button', { name: 'Add widget', exact: true })
		.first()
		.click()
	const picker = page.getByRole('dialog').filter({ hasText: 'Add widget' }).last()
	await expect(picker).toBeVisible({ timeout: 10_000 })
	return { context, page, picker }
}

/**
 * The kind column.
 *
 * @param picker The picker.
 * @return The list of kinds (a tab list or a navigation list).
 */
function kinds(picker: Locator): Locator {
	return picker
		.getByRole('tablist')
		.or(picker.getByRole('navigation'))
		.or(picker.getByRole('list', { name: /kind/i }))
		.first()
}

/**
 * One kind in the column.
 *
 * @param picker The picker.
 * @param name The kind.
 * @return The kind's control.
 */
function kind(picker: Locator, name: string): Locator {
	const label = new RegExp(`^${name}\\s*\\(?\\d+\\)?$`)
	return kinds(picker)
		.getByRole('tab', { name: label })
		.or(kinds(picker).getByRole('button', { name: label }))
		.first()
}

/**
 * The number a kind shows.
 *
 * @param control The kind's control.
 * @return The count.
 */
async function countOf(control: Locator): Promise<number> {
	const text = (await control.innerText()).trim()
	const match = text.match(/(\d+)\)?$/)
	expect(match, `the kind "${text}" shows no count`).not.toBeNull()
	return Number(match![1])
}

/**
 * The widget cards the picker shows now.
 *
 * @param picker The picker.
 * @return The cards.
 */
function cards(picker: Locator): Locator {
	return picker.locator('.cn-widget-picker__card:visible')
}

test.beforeAll(async () => {
	admin = await adminContext()
	own = await setUpOwnDashboard('e2e-picker-pieter', DASHBOARD)
	await setLanguage(own.owner, 'en')
	await createGroup(admin, EMPLOYEE)
	await addToGroup(admin, own.owner.username, EMPLOYEE)

	const entry = await admin.post(`${API}/admin/catalogue`, {
		data: {
			name: CASE_SYSTEM,
			description: 'Cases for the front office',
			linkType: 'url',
			linkValue: 'https://zaken.e2e.invalid/',
			targetGroups: [EMPLOYEE],
		},
	})
	expect(entry.status(), await entry.text()).toBe(201)
	catalogueUuid = (await entry.json()).app.uuid

	// The role allows what the shipped Employee rule allows (else the shipped
	// default rule) except Embedded page. An empty allow-list would allow
	// nothing at all, and a rule is only read for a group in group_order.
	const shipped = await listRoleFeaturePermissions(admin)
	const base =
		shipped.find((row) => row.groupId === 'medewerkers')
		?? own.defaultRuleBefore
		?? shipped.find((row) => row.groupId === 'default')
	// The board draws "From other Nextcloud apps" with cards in it, so the
	// employee may add at least one Nextcloud widget this instance has: the
	// shipped list names widgets of apps (Activity, Notes, Calendar) an
	// instance need not run.
	const offered = await admin.get(`${API}/widgets`)
	expect(offered.status(), await offered.text()).toBe(200)
	const ncWidgets = ((await offered.json()) as Array<{ id: string }>)
		.map((widget) => widget.id)
		.filter((id) => !id.startsWith('launchpad_'))
	expect(
		ncWidgets.length,
		'this instance offers no Nextcloud dashboard widget',
	).toBeGreaterThan(0)
	const allowedWidgets = [
		...new Set([
			...(base?.allowedWidgets ?? [
				'clock',
				'graph',
				'pie-chart',
				'section-heading',
				'tile',
				'app-tile',
				'text',
			]),
			ncWidgets[0],
		]),
	].filter((id) => id !== 'iframe')
	rule = await saveRoleFeaturePermission(admin, {
		groupId: EMPLOYEE,
		name: `Employee ${STAMP}`,
		allowedWidgets,
		deniedWidgets: ['iframe'],
	})
	groupOrderBefore = await readGroupOrder(admin)
	await writeGroupOrder(admin, [
		EMPLOYEE,
		...groupOrderBefore.filter((g) => g !== EMPLOYEE),
	])
})

test.afterAll(async () => {
	await tearDownOwnDashboard(own)
	if (admin) {
		if (catalogueUuid) {
			await admin.delete(`${API}/admin/catalogue/${catalogueUuid}`)
		}
		if (groupOrderBefore !== null) {
			await writeGroupOrder(admin, groupOrderBefore)
		}
		if (rule) {
			await deleteRoleFeaturePermission(admin, rule.id)
		}
		await removeGroup(admin, EMPLOYEE)
		await admin.dispose()
	}
})

// @e2e widgets::open-the-picker
test('Add widget on My workspace opens one dialog with the search, the kinds and the card sections in that order', async ({
	browser,
}) => {
	const { context, picker } = await openPicker(browser)
	try {
		// Titled with the dashboard name over "Add widget", 1120 px wide (REQ-WDG-040).
		const dashboardName = picker.getByText(DASHBOARD, { exact: true }).first()
		const title = picker.getByRole('heading', {
			name: 'Add widget',
			exact: true,
		})
		await expect(dashboardName).toBeVisible()
		await expect(title).toBeVisible()
		expect((await dashboardName.boundingBox())!.y).toBeLessThan(
			(await title.boundingBox())!.y,
		)
		// The dialog role sits on the full-screen mask; the dialog box is its .modal-container.
		const width = (await picker
			.locator('.modal-container')
			.first()
			.boundingBox())!.width
		expect(
			Math.abs(width - 1120),
			`the dialog is ${width} px wide`,
		).toBeLessThanOrEqual(24)

		// The search, then the kinds, with the cards to their right.
		const search = picker
			.getByRole('textbox', { name: /search/i })
			.or(picker.getByRole('searchbox'))
			.first()
		await expect(search).toBeVisible()
		const column = kinds(picker)
		await expect(column).toBeVisible()
		const searchBox = (await search.boundingBox())!
		const columnBox = (await column.boundingBox())!
		expect(columnBox.y).toBeGreaterThan(searchBox.y)

		const tops: number[] = []
		for (const section of SECTIONS) {
			const heading = picker.getByRole('heading', {
				name: section,
				exact: true,
			})
			await expect(heading, `no section ${section}`).toBeVisible()
			const box = (await heading.boundingBox())!
			expect(
				box.x,
				`${section} is not to the right of the kinds`,
			).toBeGreaterThan(columnBox.x + columnBox.width - 1)
			tops.push(box.y)
		}
		expect([...tops].sort((a, b) => a - b)).toEqual(tops)

		// Cards in four columns (board LpChooseWidget at 1120 px), each with a
		// miniature, an icon, a name and one line.
		const visible = cards(picker)
		await expect(visible.first()).toBeVisible()
		const lefts = new Set<number>()
		for (const card of (await visible.all()).slice(0, 8)) {
			lefts.add(Math.round((await card.boundingBox())!.x))
		}
		expect(lefts.size, 'the cards do not stand in four columns').toBe(4)

		// It ends with Cancel and Add widget.
		const cancel = picker.getByRole('button', { name: 'Cancel', exact: true })
		const add = picker.getByRole('button', { name: 'Add widget', exact: true })
		await expect(cancel).toBeVisible()
		await expect(add).toBeVisible()
		// The card list scrolls; the footer stays under it, at the dialog's bottom.
		const body = (await picker
			.locator('.cn-widget-picker__body')
			.first()
			.boundingBox())!
		expect((await add.boundingBox())!.y).toBeGreaterThanOrEqual(
			body.y + body.height - 1,
		)
	} finally {
		await context.close()
	}
})

// @e2e widgets::filter-by-kind
test('choosing Data and charts shows only the data and chart widgets, and the kind shows their count', async ({
	browser,
}) => {
	const { context, picker } = await openPicker(browser)
	try {
		for (const name of KINDS) {
			await expect(
				kind(picker, name),
				`no kind ${name} with a count`,
			).toBeVisible()
		}
		const all = await countOf(kind(picker, 'All'))

		const data = kind(picker, 'Data and charts')
		await data.click()
		await expect
			.poll(() =>
				data.evaluate((el) =>
					['aria-selected', 'aria-current', 'aria-pressed'].some((name) =>
						['true', 'page'].includes(el.getAttribute(name) ?? ''),
					),
				),
			)
			.toBe(true)

		for (const name of ['Pie chart', 'Graph']) {
			await expect(
				picker.getByText(name, { exact: true }).first(),
				`${name} is a chart`,
			).toBeVisible()
		}
		for (const name of ['Clock', 'Section heading', 'Embedded page']) {
			await expect(
				picker.getByText(name, { exact: true }),
				`${name} is not a chart`,
			).toBeHidden()
		}
		const shown = await cards(picker).count()
		expect(await countOf(data)).toBe(shown)
		expect(shown).toBeLessThan(all)
	} finally {
		await context.close()
	}
})

// @e2e app-tile-widget::add-one-app-from-the-catalogue
test('choosing Case system in the App or link tile form and Add widget places a tile for Case system', async ({
	browser,
}) => {
	const before = new Set(
		(await readPlacements(own.owner.api, own.id)).map((p) => Number(p.id)),
	)
	const { context, page, picker } = await openPicker(browser)
	try {
		// app-link-tile-widget REQ-APPTILE-001/004: the App tiles gallery became
		// the App or link tile, whose "Choose the app" list holds the app
		// catalogue entries the admin approved for the reader's group.
		// The tile card opens its form in the window as soon as it is chosen.
		await picker.getByTestId('widget-picker-type-tile').click()
		await page
			.getByTestId('tile-mode')
			.getByText('An app', { exact: true })
			.click()
		const chooser = page.getByTestId('tile-app-chooser')
		const row = chooser
			.getByRole('checkbox', { name: new RegExp(CASE_SYSTEM) })
			.first()
		await expect(row).toBeVisible()
		await row.check()
		// Chosen, not yet placed.
		expect((await readPlacements(own.owner.api, own.id)).length).toBe(
			before.size,
		)
		await page.getByTestId('tile-editor-save').click()
		// The tile lands in the edit-mode draft; the edit bar's Save stores it
		// (edit-mode-draft-and-save REQ-EDIT-002).
		expect(await saveEditDraft(page)).toBe(200)

		await expect
			.poll(async () => (await readPlacements(own.owner.api, own.id)).length, {
				timeout: 15_000,
			})
			.toBe(before.size + 1)
		const placed = (await readPlacements(own.owner.api, own.id)).find(
			(p) => !before.has(Number(p.id)),
		)!
		const content =
			typeof placed.content === 'string'
				? JSON.parse(placed.content)
				: (placed.content ?? {})
		const name = String(
			placed.tileTitle ?? placed.customTitle ?? content.title ?? '',
		)
		expect(name).toBe(CASE_SYSTEM)
	} finally {
		await context.close()
	}
})

// @e2e widgets::embedded-page-not-allowed
// @e2e widgets::a-role-still-cannot-add-what-it-may-not
test('for a role that may not add Embedded page its card is grey, says "Not allowed for your role" and cannot be chosen or dragged', async ({
	browser,
}) => {
	const before = (await readPlacements(own.owner.api, own.id)).length
	const { context, page, picker } = await openPicker(browser)
	try {
		const card = picker
			.getByRole('button', { name: /^Embedded page/ })
			.or(
				picker
					.locator('.cn-widget-picker__card')
					.filter({ hasText: 'Embedded page' }),
			)
			.first()
		await expect(card, 'Embedded page is not shown at all').toBeVisible()
		await expect(card).toContainText('Not allowed for your role')
		expect(
			await card.evaluate(
				(el) =>
					el.getAttribute('aria-disabled') === 'true'
					|| el.hasAttribute('disabled'),
			),
			'the card is not disabled',
		).toBe(true)

		// Grey: the card is visibly dimmed or desaturated against an allowed one.
		const allowed = picker.getByRole('button', { name: /^Clock/ }).first()
		const look = (el: Element): string => {
			const style = getComputedStyle(el)
			return `${style.opacity}|${style.filter}|${style.color}`
		}
		expect(await card.evaluate(look)).not.toBe(await allowed.evaluate(look))

		// It cannot be chosen: a click selects nothing and Add widget places nothing.
		await card.click({ force: true })
		await expect(card).not.toHaveAttribute('aria-pressed', 'true')
		await expect(card).not.toHaveAttribute('aria-selected', 'true')
		const add = picker.getByRole('button', { name: 'Add widget', exact: true })
		if (await add.isEnabled()) {
			await add.click()
		}
		await page.waitForTimeout(1_000)
		expect((await readPlacements(own.owner.api, own.id)).length).toBe(before)

		// It cannot be dragged: the card is not draggable, and a drag onto the
		// grid leaves no drop outline and adds nothing to the draft.
		await expect(card).toHaveAttribute('draggable', 'false')
		if (await picker.isVisible()) {
			await card
				.dragTo(page.locator('.grid-stack').first(), { force: true })
				.catch(() => undefined)
		}
		await expect(page.getByText(/Embedded page goes here/i)).toHaveCount(0)
		const save = page.getByTestId('cn-page-edit-bar-save')
		if ((await save.isVisible()) && (await save.isEnabled())) {
			expect(await saveEditDraft(page)).toBeLessThan(300)
		}
		const after = await readPlacements(own.owner.api, own.id)
		expect(after.length).toBe(before)
		expect(after.some((p) => p.widgetId === 'iframe')).toBe(false)
	} finally {
		await context.close()
	}
})

// @e2e widgets::the-window-is-the-shared-component
test('Add widget on My workspace is the shared CnWidgetPicker with the dashboard as its kicker', async ({
	browser,
}) => {
	const { context, picker } = await openPicker(browser)
	try {
		await expect(picker).toHaveAttribute('data-testid', 'cn-widget-picker')
		await expect(picker.locator('.cn-dialog-header__kicker')).toHaveText(
			DASHBOARD,
		)
		await expect(
			picker.getByRole('heading', { name: 'Add widget' }).first(),
		).toBeVisible()
		// Launchpad ships none of the parts the shared component replaced.
		const replaced = ['WidgetPickerModal', 'DropOutline', 'WidgetMiniature']
		const vueFiles = readdirSync(join(process.cwd(), 'src'), {
			recursive: true,
		}) as string[]
		for (const name of replaced) {
			expect(
				vueFiles.filter((file) => basename(String(file)) === `${name}.vue`),
				name,
			).toEqual([])
		}
	} finally {
		await context.close()
	}
})

// @e2e widgets::the-tile-form-opens-inside-the-window
test('App or link tile opens its form inside Add widget under Tiles and links, and the way back shows the cards', async ({
	browser,
}) => {
	const { context, picker } = await openPicker(browser)
	try {
		await kind(picker, 'Tiles and links').click()
		const tileCard = cards(picker)
			.filter({ hasText: 'App or link tile' })
			.first()
		await expect(tileCard).toBeVisible()
		await tileCard.click()
		const add = picker.getByRole('button', { name: 'Add widget', exact: true })
		const form = picker.getByTestId('widget-picker-tile-form')
		await expect(form.or(add).first()).toBeVisible()
		if (!(await form.isVisible())) {
			await add.click()
		}
		// The form is inside the same window, under its crumbs.
		await expect(form).toBeVisible({ timeout: 10_000 })
		await expect(picker.getByTestId('tile-mode')).toBeVisible()
		const crumbs = form.locator('.add-widget-picker__crumbs')
		await expect(crumbs).toContainText(/Tiles and links\s*\/\s*App or link tile/)
		await expect(cards(picker)).toHaveCount(0)

		// Its back button shows the cards again.
		await form.getByTestId('widget-picker-tile-back').click()
		await expect(form).toHaveCount(0)
		await expect(
			cards(picker).filter({ hasText: 'App or link tile' }).first(),
		).toBeVisible()
		await expect(picker).toBeVisible()
	} finally {
		await context.close()
	}
})
