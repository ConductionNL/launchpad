/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The attention widget ("Vandaag eerst") with its own sources, against real
 * OpenRegister records: a run creates a register and a schema of its own,
 * puts appointments in it, and places attention widgets on an admin
 * dashboard whose `content.sources` read that schema. Nothing is answered in
 * the browser; every row on screen comes from an OpenRegister search.
 *
 * What the placements show:
 *  - `layout: "list"` with `order: "when"`: each row one link, a when column
 *    ("11:00" today, "3 Dec" later, empty without a date), the row named by
 *    the source's `recordTitle`, its line from `recordReason`, its link from
 *    `recordPath`; the apps' own sources left out (`appSources: false`);
 *  - the same with `rowAlign: "center"` and a source whose when column reads
 *    the day only (`whenPrecision: "day"`);
 *  - `layout: "rows"`: mark, text, app chip and action on one line;
 *  - `layout: "columns"`: app chip and action, no mark, no ruled row link;
 *  - a source with a broken rule beside a good one;
 *  - a source for the reader's cases due in the coming week (`@me`,
 *    `@today+1d`, `@today+7d`), linking each case into its app;
 *  - a widget without `content.sources` on an instance where no app declares
 *    attention items.
 *
 * Gate-19 @e2e traceability:
 *   @e2e attention-feed::own-sources-only
 *   @e2e attention-feed::an-appointment-named-by-place-and-subject
 *   @e2e attention-feed::a-callback-due-today-at-1700
 *   @e2e attention-feed::appointment-before-a-termijn
 *   @e2e attention-feed::appointment-links-to-its-client
 *   @e2e attention-feed::a-case-due-today-at-eleven
 *   @e2e attention-feed::a-widget-without-the-option
 *   @e2e attention-feed::centred-rows
 *   @e2e attention-feed::option-left-out
 *   @e2e attention-feed::line-from-the-record
 *   @e2e attention-feed::nothing-to-fill
 *   @e2e attention-feed::a-case-due-in-three-days
 *   @e2e attention-feed::an-invalid-widget-source
 *   @e2e attention-feed::today-first-on-the-start-page
 *
 * @spec openspec/specs/attention-feed/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, test } from '@playwright/test'
import {
	clearSeededWidgets,
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import { adminContext } from './support/principals.ts'
import {
	readAllowUserDashboards,
	restoreAllowUserDashboards,
	seedPlacement,
} from './support/widgets.ts'

const OR = '/index.php/apps/openregister/api'
const STAMP = Date.now().toString(36)
const REGISTER = `e2eatt${STAMP}`
const SCHEMA = `afspraak${STAMP}`
const SOURCE_TITLE = 'Afspraken vandaag'

test.describe.configure({ mode: 'serial' })
test.setTimeout(150_000)

/**
 * A local date-time with its offset, as a form would store it: the browser
 * runs in the runner's time zone, so "today 11:00" here is 11:00 there.
 *
 * @param date the moment.
 * @return ISO 8601 with the local offset.
 */
function localIso(date: Date): string {
	const pad = (value: number) => String(Math.abs(value)).padStart(2, '0')
	const offset = -date.getTimezoneOffset()
	const sign = offset >= 0 ? '+' : '-'
	return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}:00${sign}${pad(Math.trunc(offset / 60))}:${pad(offset % 60)}`
}

/**
 * Today at a time, in the runner's zone.
 *
 * @param hours the hour.
 * @return the moment.
 */
function todayAt(hours: number): Date {
	const now = new Date()
	return new Date(now.getFullYear(), now.getMonth(), now.getDate(), hours, 0)
}

/**
 * A day from today, at ten in the morning.
 *
 * @param days days from today.
 * @return the moment.
 */
function inDays(days: number): Date {
	const now = new Date()
	return new Date(now.getFullYear(), now.getMonth(), now.getDate() + days, 10, 0)
}

// The 3rd of the month after next: never today, and its label is "3 <Mon>".
const LATER = (() => {
	const now = new Date()
	return new Date(now.getFullYear(), now.getMonth() + 2, 3, 9, 0)
})()

let admin: APIRequestContext
let allowBefore: boolean | null = null
let registerId = 0
let schemaId = 0
let dashboard: SeededDashboard | null = null
const ids: Record<string, string> = {}
const placementIds: Record<string, number> = {}

/**
 * The source the list placements share: group g1, named and lined per record.
 *
 * @param extra fields to add or override.
 * @return the source.
 */
function appointments(extra: Record<string, unknown> = {}): Record<string, unknown> {
	return {
		appId: 'openregister',
		appName: 'Afspraken',
		id: 'e2e-afspraken',
		title: SOURCE_TITLE,
		reason: '{value} afspraken',
		severity: 'warning',
		action: { label: 'Afspraak openen', path: '/afspraken' },
		source: { register: REGISTER, schema: SCHEMA, filter: { group: 'g1' } },
		recordTitle: 'Afspraak {location}: {subject}',
		recordReason: '{identifier} · termijn {deadline|longdate}',
		recordPath: '/clients/{customerId}',
		...extra,
	}
}

/**
 * Create one appointment in the run's schema.
 *
 * @param key the name the test keeps its id under.
 * @param body the record.
 * @return nothing.
 */
async function createRecord(
	key: string,
	body: Record<string, unknown>,
): Promise<void> {
	const res = await admin.post(`${OR}/objects/${REGISTER}/${SCHEMA}`, {
		data: body,
	})
	const text = await res.text()
	expect(res.status(), `create ${key}: ${text}`).toBeLessThan(300)
	ids[key] = String(JSON.parse(text).id)
}

/**
 * Open the admin's start page and return a placement's attention widget once
 * it has finished asking its sources.
 *
 * @param page the page.
 * @param key the placement's name.
 * @return the widget.
 */
async function openWidget(page: Page, key: string): Promise<Locator> {
	if (!page.url().includes('/apps/launchpad')) {
		await page.goto('/index.php/apps/launchpad/')
	}
	const widget = page.locator(
		`.launchpad-grid-item[data-placement-id="${placementIds[key]}"] [data-testid="attention-widget"]`,
	)
	await expect(widget).toBeVisible({ timeout: 30_000 })
	await expect(widget.locator('[data-testid="attention-loading"]')).toHaveCount(
		0,
		{ timeout: 30_000 },
	)
	return widget
}

test.beforeAll(async () => {
	test.setTimeout(240_000)
	admin = await adminContext()
	allowBefore = await readAllowUserDashboards(admin)

	const register = await admin.post(`${OR}/registers`, {
		data: { title: `E2E attention ${STAMP}`, slug: REGISTER },
	})
	expect(register.status(), await register.text()).toBeLessThan(300)
	registerId = Number((await register.json()).id)
	const props = Object.fromEntries(
		[
			'title',
			'location',
			'subject',
			'identifier',
			'customerId',
			'group',
			'assignee',
		].map((name) => [name, { type: 'string' }]),
	)
	const schema = await admin.post(`${OR}/schemas`, {
		data: {
			title: `Afspraak ${STAMP}`,
			slug: SCHEMA,
			properties: {
				...props,
				deadline: { type: 'string', format: 'date-time' },
			},
		},
	})
	expect(schema.status(), await schema.text()).toBeLessThan(300)
	schemaId = Number((await schema.json()).id)
	const linked = await admin.put(`${OR}/registers/${registerId}`, {
		data: {
			title: `E2E attention ${STAMP}`,
			slug: REGISTER,
			schemas: [schemaId],
		},
	})
	expect(linked.status(), await linked.text()).toBeLessThan(300)

	// Created latest first, so the when order is not the order they were made in.
	await createRecord('undated', {
		title: 'Terugbelverzoek zonder datum',
		group: 'g1',
	})
	await createRecord('later', {
		title: 'Later',
		location: 'Balie 1',
		subject: 'Uittreksel',
		identifier: 'HR-2026-0412',
		customerId: 'c2',
		group: 'g1',
		deadline: localIso(LATER),
	})
	await createRecord('eleven', {
		title: 'Elf uur',
		location: 'Balie 2',
		subject: 'Inschrijving eenmanszaak',
		identifier: 'HR-2026-0380',
		customerId: 'c1',
		group: 'g1',
		deadline: localIso(todayAt(11)),
	})
	await createRecord('callback', {
		title: 'Terugbellen mevrouw De Vries',
		group: 'g2',
		deadline: localIso(todayAt(17)),
	})
	await createRecord('mine', {
		title: 'Bezwaar WOZ Havenpark',
		group: 'g3',
		assignee: 'admin',
		deadline: localIso(inDays(3)),
	})
	await createRecord('mine-later', {
		title: 'Vergunning later',
		group: 'g3',
		assignee: 'admin',
		deadline: localIso(inDays(10)),
	})
	await createRecord('theirs', {
		title: 'Zaak van een ander',
		group: 'g3',
		assignee: 'someone-else',
		deadline: localIso(inDays(3)),
	})

	dashboard = await seedActiveDashboard(admin, `Attention sources ${STAMP}`)
	await clearSeededWidgets(admin, dashboard.id)
	const place = async (
		key: string,
		gridY: number,
		content: Record<string, unknown>,
	) => {
		placementIds[key] = (
			await seedPlacement(admin, dashboard!.id, {
				widgetId: 'attention',
				gridX: 0,
				gridY,
				gridWidth: 12,
				gridHeight: 4,
				content: { title: key, ...content },
			})
		).id
	}
	await place('list', 0, {
		layout: 'list',
		itemCards: true,
		limit: 5,
		appSources: false,
		whenField: 'deadline',
		order: 'when',
		sources: [appointments()],
	})
	await place('centred', 4, {
		layout: 'list',
		itemCards: true,
		limit: 5,
		appSources: false,
		rowAlign: 'center',
		sources: [
			appointments({
				id: 'e2e-terugbellen',
				title: 'Terugbellen vandaag',
				source: {
					register: REGISTER,
					schema: SCHEMA,
					filter: { group: 'g2' },
				},
				recordTitle: '{title}',
				recordReason: '',
				whenField: 'deadline',
				whenPrecision: 'day',
			}),
		],
	})
	await place('rows', 8, {
		layout: 'rows',
		itemCards: true,
		limit: 2,
		appSources: false,
		sources: [appointments()],
	})
	await place('columns', 12, {
		layout: 'columns',
		itemCards: true,
		limit: 3,
		appSources: false,
		sources: [appointments()],
	})
	await place('broken', 16, {
		layout: 'list',
		itemCards: true,
		limit: 5,
		appSources: false,
		sources: [
			appointments(),
			appointments({
				appId: 'kapot',
				appName: 'Kapot',
				id: 'luid',
				severity: 'loud',
			}),
		],
	})
	await place('mine', 20, {
		layout: 'list',
		itemCards: true,
		limit: 5,
		appSources: false,
		sources: [
			{
				appId: 'dossiq',
				appName: 'Zaken',
				id: 'cases-due-this-week',
				title: 'Zaken met een termijn deze week',
				reason: '{value} zaken',
				action: { label: 'Zaak openen', path: '/cases' },
				source: {
					register: REGISTER,
					schema: SCHEMA,
					filter: {
						group: 'g3',
						assignee: '@me',
						'deadline[gte]': '@today+1d',
						'deadline[lte]': '@today+7d',
					},
				},
			},
		],
	})
	await place('plain', 24, { layout: 'list', itemCards: true, limit: 5 })
})

test.afterAll(async () => {
	await removeSeededDashboard(admin, dashboard)
	for (const id of Object.values(ids)) {
		await admin.delete(`${OR}/objects/${REGISTER}/${SCHEMA}/${id}`)
	}
	if (registerId) {
		await admin.delete(`${OR}/registers/${registerId}`)
	}
	if (schemaId) {
		await admin.delete(`${OR}/schemas/${schemaId}`)
	}
	await restoreAllowUserDashboards(admin, allowBefore)
	await admin?.dispose()
})

// @e2e attention-feed::own-sources-only
// @e2e attention-feed::appointment-before-a-termijn
// @e2e attention-feed::a-case-due-today-at-eleven
// @e2e attention-feed::an-appointment-named-by-place-and-subject
// @e2e attention-feed::line-from-the-record
// @e2e attention-feed::nothing-to-fill
// @e2e attention-feed::appointment-links-to-its-client
// @e2e attention-feed::option-left-out
test('a list of its own source: rows in time order, named, lined and linked from each record', async ({
	page,
}) => {
	const widget = await openWidget(page, 'list')
	const rows = widget.locator('.attention-widget__item')
	await expect(rows).toHaveCount(3)
	// Only the widget's own source counts; no app is named as failed.
	await expect(widget.locator('[data-testid="attention-failed"]')).toHaveCount(0)
	for (const key of ['eleven', 'later', 'undated']) {
		await expect(
			widget.locator(
				`[data-testid="attention-item-openregister-e2e-afspraken/${ids[key]}"]`,
			),
		).toHaveCount(1)
	}

	// Time order: today 11:00, then the 3rd, then the row without a date.
	const when = rows.locator('[data-testid="attention-when"]')
	await expect(when.nth(0)).toHaveText('11:00')
	const laterLabel = LATER.toLocaleDateString('en', {
		day: 'numeric',
		month: 'short',
	}).replace('.', '')
	await expect(when.nth(1)).toHaveText(laterLabel)
	await expect(when.nth(2)).toHaveText('')

	// The row named by place and subject, its line from the record.
	const eleven = rows.nth(0)
	await expect(eleven.locator('.attention-widget__title')).toContainText(
		'Afspraak Balie 2: Inschrijving eenmanszaak',
	)
	const elevenDay = todayAt(11).toLocaleDateString('en', {
		day: 'numeric',
		month: 'long',
	})
	await expect(eleven.locator('.attention-widget__reason')).toHaveText(
		`HR-2026-0380 · termijn ${elevenDay}`,
	)
	await expect(rows.nth(1).locator('.attention-widget__title')).toContainText(
		'Afspraak Balie 1: Uittreksel',
	)

	// A record that fills no token keeps its title, and its line is the source's title.
	const undated = rows.nth(2)
	await expect(undated.locator('.attention-widget__title')).toContainText(
		'Terugbelverzoek zonder datum',
	)
	await expect(undated.locator('.attention-widget__reason')).toHaveText(
		SOURCE_TITLE,
	)

	// The whole row is the link: to the client when the record names one,
	// else to the record under the source's action path.
	await expect(eleven.locator('a.attention-widget__row')).toHaveAttribute(
		'href',
		/\/apps\/openregister\/clients\/c1$/,
	)
	await expect(rows.nth(1).locator('a.attention-widget__row')).toHaveAttribute(
		'href',
		/\/apps\/openregister\/clients\/c2$/,
	)
	await expect(undated.locator('a.attention-widget__row')).toHaveAttribute(
		'href',
		new RegExp(`/apps/openregister/afspraken/${ids.undated}$`),
	)
	// A list row has no app chip, action button or row filter.
	await expect(widget.locator('.attention-widget__app')).toHaveCount(0)
	await expect(widget.locator('.attention-widget__action')).toHaveCount(0)
	await expect(widget.locator('[data-testid="widget-row-filter"]')).toHaveCount(0)
	// Without rowAlign the rows stay top-aligned.
	await expect(widget).not.toHaveClass(/attention-widget--rows-centred/)

	// The row opens the client page in the app.
	await eleven.locator('a.attention-widget__row').click()
	await expect(page).toHaveURL(/\/apps\/openregister\/clients\/c1$/)
})

// @e2e attention-feed::a-callback-due-today-at-1700
// @e2e attention-feed::centred-rows
test('a callback due today at 17:00 reads "today", in a row whose time sits in the middle', async ({
	page,
}) => {
	const widget = await openWidget(page, 'centred')
	const rows = widget.locator('.attention-widget__item')
	await expect(rows).toHaveCount(1)
	const row = rows.first()
	await expect(row.locator('.attention-widget__title')).toContainText(
		'Terugbellen mevrouw De Vries',
	)
	await expect(row.locator('.attention-widget__reason')).toHaveText(
		'Terugbellen vandaag',
	)
	// whenPrecision "day": today, not 17:00.
	await expect(row.locator('[data-testid="attention-when"]')).toHaveText('today')

	await expect(widget).toHaveClass(/attention-widget--rows-centred/)
	// Title over reason: two lines, and the time is centred on them, left of the title.
	const text = await row.locator('.attention-widget__text').boundingBox()
	const time = await row.locator('[data-testid="attention-when"]').boundingBox()
	const title = await row.locator('.attention-widget__title').boundingBox()
	const reason = await row.locator('.attention-widget__reason').boundingBox()
	expect(text && time && title && reason, 'the row is laid out').toBeTruthy()
	expect(reason!.y, 'the reason is under the title').toBeGreaterThanOrEqual(
		title!.y + title!.height - 1,
	)
	expect(
		Math.abs(time!.y + time!.height / 2 - (text!.y + text!.height / 2)),
		'the time is centred on the text',
	).toBeLessThan(3)
	expect(
		time!.x + time!.width,
		'the time is left of the title',
	).toBeLessThanOrEqual(title!.x + 1)
})

// @e2e attention-feed::today-first-on-the-start-page
test('rows layout: the mark, the text, the app chip and the action on one line, and no filter field', async ({
	page,
}) => {
	const widget = await openWidget(page, 'rows')
	await expect(widget).toHaveClass(/attention-widget--rows/)
	const rows = widget.locator('.attention-widget__item')
	await expect(rows).toHaveCount(2)
	for (let i = 0; i < 2; i++) {
		const row = rows.nth(i)
		const mark = await row.locator('.attention-widget__mark').boundingBox()
		const text = await row.locator('.attention-widget__text').boundingBox()
		const app = await row.locator('.attention-widget__app').boundingBox()
		const action = await row.locator('.attention-widget__action').boundingBox()
		expect(mark && text && app && action, 'every part is drawn').toBeTruthy()
		await expect(row.locator('.attention-widget__app')).toHaveText('Afspraken')
		await expect(row.locator('.attention-widget__action')).toHaveText(
			'Afspraak openen',
		)
		// In that order, left to right, on one line.
		expect(mark!.x + mark!.width).toBeLessThanOrEqual(text!.x + 1)
		expect(text!.x + text!.width).toBeLessThanOrEqual(app!.x + 1)
		expect(app!.x + app!.width).toBeLessThanOrEqual(action!.x + 1)
		for (const box of [mark!, app!, action!]) {
			expect(box.y, "starts within the text's line band").toBeLessThan(
				text!.y + text!.height,
			)
			expect(box.y + box.height).toBeGreaterThan(text!.y)
		}
	}
	await expect(widget.locator('[data-testid="widget-row-filter"]')).toHaveCount(0)
})

// @e2e attention-feed::a-widget-without-the-option
test('columns layout: each item keeps its app chip and action button, and draws no mark or row link', async ({
	page,
}) => {
	const widget = await openWidget(page, 'columns')
	await expect(widget).toHaveClass(/attention-widget--columns/)
	const items = widget.locator('.attention-widget__item')
	await expect(items).toHaveCount(3)
	await expect(widget.locator('.attention-widget__mark')).toHaveCount(0)
	await expect(widget.locator('a.attention-widget__row')).toHaveCount(0)
	await expect(widget.locator('[data-testid="attention-when"]')).toHaveCount(0)
	for (let i = 0; i < 3; i++) {
		await expect(items.nth(i).locator('.attention-widget__app')).toHaveText(
			'Afspraken',
		)
		await expect(items.nth(i).locator('.attention-widget__action')).toHaveText(
			'Afspraak openen',
		)
	}
})

// @e2e attention-feed::an-invalid-widget-source
test('a widget source with severity "loud" is named as failed and the good source still shows', async ({
	page,
}) => {
	const widget = await openWidget(page, 'broken')
	await expect(widget.locator('[data-testid="attention-failed"]')).toHaveText(
		'Could not check: Kapot',
	)
	await expect(widget.locator('.attention-widget__item')).toHaveCount(3)
	for (const key of ['eleven', 'later', 'undated']) {
		await expect(
			widget.locator(
				`[data-testid="attention-item-openregister-e2e-afspraken/${ids[key]}"]`,
			),
		).toHaveCount(1)
	}
	await expect(widget.locator('[data-testid="attention-clear"]')).toHaveCount(0)
})

// @e2e attention-feed::a-case-due-in-three-days
test("the reader's one case due in three days is the only row, linking into the case's app", async ({
	page,
}) => {
	const widget = await openWidget(page, 'mine')
	const rows = widget.locator('.attention-widget__item')
	// Not the case due in ten days, not someone else's case.
	await expect(rows).toHaveCount(1)
	await expect(rows.first().locator('.attention-widget__title')).toContainText(
		'Bezwaar WOZ Havenpark',
	)
	await expect(rows.first().locator('.attention-widget__reason')).toHaveText(
		'Zaken met een termijn deze week',
	)
	await expect(rows.first().locator('a.attention-widget__row')).toHaveAttribute(
		'href',
		new RegExp(`/apps/dossiq/cases/${ids.mine}$`),
	)
})

// @e2e attention-feed::a-widget-without-the-option
test("a widget without its own sources counts the apps' declared sources only", async ({
	page,
}) => {
	const widget = await openWidget(page, 'plain')
	// The run's records are not the apps' declared sources: none of them shows.
	for (const key of Object.keys(ids)) {
		await expect(widget.locator(`[data-testid$="/${ids[key]}"]`)).toHaveCount(0)
	}
	const declared = await admin.get(
		'/index.php/apps/launchpad/api/attention/sources',
	)
	expect(declared.status(), await declared.text()).toBe(200)
	const sources = ((await declared.json()).sources ?? []) as unknown[]
	if (sources.length === 0) {
		await expect(widget.locator('[data-testid="attention-none"]')).toHaveText(
			'None of your apps reports attention items yet.',
		)
	} else {
		await expect(widget.locator('[data-testid="attention-none"]')).toHaveCount(0)
	}
})
