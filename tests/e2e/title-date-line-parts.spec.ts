/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The date line above a greeting heading (REQ-TTL-013, REQ-TTL-014; board
 * kvk/LpTeamLead): with the date on, the title writes the date, then who the
 * page is for (`dateLineContext`), then the ISO week (`dateLineWeek`), joined
 * by " · "; without them the date alone; with the date off no line at all.
 * The context text follows the reader's language like the other title texts.
 *
 * A throwaway reader owns the dashboard this file creates; both are removed in
 * afterAll. The browser clock is fixed on Monday 30 November 2026 (week 49),
 * the day the scenario names.
 *
 * Gate-19 @e2e traceability:
 *   @e2e dashboard-title-widget::a-team-leads-date-line
 *   @e2e dashboard-title-widget::nothing-asked
 *   @e2e dashboard-title-widget::the-date-is-off
 *   @e2e dashboard-title-widget::a-team-leads-date-line
 *   @e2e dashboard-title-widget::nothing-asked
 *   @e2e dashboard-title-widget::the-date-is-off
 *
 * @e2e openspec/changes/archive/2026-12-04-title-date-line-parts/specs/dashboard-title-widget/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'
import type { Principal } from './support/principals.ts'

import { expect, test } from '@playwright/test'
import { loginAs } from './fixtures/secondary-user.ts'
import {
	readAllowUserDashboards,
	setAllowUserDashboards,
} from './support/adminTemplates.ts'
import {
	adminContext,
	API,
	createPrincipal,
	removePrincipal,
} from './support/principals.ts'

const APP = '/index.php/apps/launchpad'
const STAMP = Date.now()
// Monday 30 November 2026, mid-morning in the runner's (and the browser's) time zone.
const MONDAY = new Date(2026, 10, 30, 10, 15)
const DATE_LINE = '[data-testid="title-widget-date"]'
const CONTEXT = { nl: 'team registratie Utrecht', en: 'registration team Utrecht' }

let admin: APIRequestContext
let reader: Principal
let allowedBefore: boolean | null = null
let dashboard: { id: number; slug: string } | null = null
let titleId = 0

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)

/**
 * Set one of the reader's Nextcloud settings (language or locale) through the
 * provisioning API.
 *
 * @param key 'language' or 'locale'.
 * @param value The value.
 * @return void
 */
async function setReader(key: 'language' | 'locale', value: string): Promise<void> {
	const res = await admin.put(
		`/ocs/v1.php/cloud/users/${encodeURIComponent(reader.username)}`,
		{
			form: { key, value },
		},
	)
	expect(res.ok(), await res.text()).toBe(true)
}

/**
 * Store the title widget's content.
 *
 * @param content The content.
 * @return void
 */
async function setTitle(content: Record<string, unknown>): Promise<void> {
	const res = await reader.api.put(`${API}/widgets/${titleId}`, {
		data: { content },
	})
	expect(res.status(), await res.text()).toBeLessThan(300)
}

/**
 * Open the dashboard as the reader, on the fixed Monday.
 *
 * @param page The reader's page.
 * @return void
 */
async function open(page: Page): Promise<void> {
	await page.clock.setFixedTime(MONDAY)
	await page.goto(`${APP}/${dashboard!.slug}`)
	await expect(page.locator('[data-testid="title-widget"]')).toBeVisible({
		timeout: 60_000,
	})
}

test.beforeAll(async () => {
	admin = await adminContext()
	allowedBefore = await readAllowUserDashboards(admin)
	await setAllowUserDashboards(admin, true)
	reader = await createPrincipal(admin, 'tdl')
	await setReader('language', 'nl')
	await setReader('locale', 'nl_NL')

	const name = `E2E Datumregel ${STAMP}`
	const created = await reader.api.post(`${API}/dashboard`, {
		data: { name, slug: name.toLowerCase().replace(/[^a-z0-9]+/g, '-') },
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	const body = await created.json()
	const dash = body.dashboard ?? body.data?.dashboard ?? body
	dashboard = { id: Number(dash.id), slug: String(dash.slug) }

	const read = await reader.api.get(`${API}/dashboard/${dashboard.id}`)
	expect(read.status(), await read.text()).toBe(200)
	const stored = await read.json()
	const placements = (stored.placements
		?? stored.data?.placements
		?? []) as Array<{ id: number; widgetId: string }>
	const title = placements.find((p) => p.widgetId === 'title')
	expect(title, 'a new dashboard has its title widget').toBeDefined()
	titleId = Number(title!.id)
})

test.afterAll(async () => {
	if (admin) {
		if (dashboard !== null && reader) {
			await reader.api
				.delete(`${API}/dashboard/${dashboard.id}`)
				.catch(() => undefined)
		}
		if (reader) {
			await reader.api.dispose().catch(() => undefined)
			await removePrincipal(admin, reader.username).catch(() => undefined)
		}
		if (allowedBefore !== null) {
			await setAllowUserDashboards(admin, allowedBefore).catch(() => undefined)
		}
		await admin.dispose()
	}
})

// @e2e dashboard-title-widget::a-team-leads-date-line
// @e2e dashboard-title-widget::nothing-asked
// @e2e dashboard-title-widget::the-date-is-off
// The same three scenarios now live in the main spec (REQ-TTL-013):
// @e2e dashboard-title-widget::a-team-leads-date-line
// @e2e dashboard-title-widget::nothing-asked
// @e2e dashboard-title-widget::the-date-is-off
test('the date line names the date, who the page is for and the week; the date alone without them; nothing with the date off', async ({
	browser,
}) => {
	const { context, page } = await loginAs(
		browser,
		reader.username,
		reader.password,
	)
	try {
		await setTitle({
			heading: 'greeting',
			showDate: true,
			dateLineContext: CONTEXT.nl,
			dateLineWeek: true,
		})
		await open(page)
		await expect(page.locator(DATE_LINE)).toHaveText(
			'maandag 30 november 2026 · team registratie Utrecht · week 49',
		)

		await setTitle({ heading: 'greeting', showDate: true })
		await open(page)
		await expect(page.locator(DATE_LINE)).toHaveText('maandag 30 november 2026')

		await setTitle({
			heading: 'greeting',
			showDate: false,
			dateLineContext: CONTEXT.nl,
			dateLineWeek: true,
		})
		await open(page)
		await expect(
			page
				.locator('[data-testid="title-widget"]')
				.getByRole('heading', { level: 1 }),
		).toBeVisible()
		await expect(page.locator(DATE_LINE)).toHaveCount(0)
	} finally {
		await context.close()
	}
})

// @e2e dashboard-title-widget::the-context-part-in-the-readers-language
test("the context part follows the reader's language, Dutch then English", async ({
	browser,
}) => {
	await setTitle({
		heading: 'greeting',
		showDate: true,
		dateLineContext: CONTEXT,
		dateLineWeek: true,
	})
	const { context, page } = await loginAs(
		browser,
		reader.username,
		reader.password,
	)
	try {
		await open(page)
		await expect(page.locator(DATE_LINE)).toHaveText(
			'maandag 30 november 2026 · team registratie Utrecht · week 49',
		)

		await setReader('language', 'en')
		await setReader('locale', 'en_GB')
		await open(page)
		// The date is the browser's en-GB long date (ICU writes "Monday, 30 November 2026");
		// the context part is the English variant.
		await expect(page.locator(DATE_LINE)).toHaveText(
			/^Monday,? 30 November 2026 · registration team Utrecht · week 49$/,
		)
	} finally {
		await context.close()
		await setReader('language', 'nl')
		await setReader('locale', 'nl_NL')
	}
})
