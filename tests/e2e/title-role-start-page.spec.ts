/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * A role start page's title widget (dashboard-title-widget REQ-TTL-011 figures
 * beside the greeting, REQ-TTL-016 the greeting heading, REQ-TTL-017 the kind
 * chip without its own text).
 *
 * A throwaway reader named Sanne owns the dashboard this file creates; both are
 * removed in afterAll. The browser clock is fixed on a Monday morning.
 *
 * Gate-19 @e2e traceability:
 *   @e2e dashboard-title-widget::a-role-start-page-greets-its-reader
 *   @e2e dashboard-title-widget::a-role-start-page-with-figures
 *   @e2e dashboard-title-widget::without-kindtext-nothing-changes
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
// Monday 30 November 2026, 09:10 in the runner's (and the browser's) time zone.
const MORNING = new Date(2026, 10, 30, 9, 10)
const TITLE = '[data-testid="title-widget"]'
const FIGURES = [
	{
		caption: 'open zaken',
		staticValue: 7,
		format: { style: 'decimal', decimals: 0 },
	},
	{
		caption: 'open vragen',
		staticValue: 1,
		format: { style: 'decimal', decimals: 0 },
	},
	{
		caption: 'afspraken vandaag',
		staticValue: 3,
		format: { style: 'decimal', decimals: 0 },
	},
	{
		caption: 'termijnen deze week',
		staticValue: 12,
		format: { style: 'decimal', decimals: 0 },
	},
]

let admin: APIRequestContext
let reader: Principal
let allowedBefore: boolean | null = null
let dashboard: { id: number; uuid: string; slug: string } | null = null
let titleId = 0

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)
test.use({ viewport: { width: 1440, height: 900 } })

/**
 * Set one of the reader's Nextcloud settings through the provisioning API.
 *
 * @param key The setting (displayname, language, locale).
 * @param value The value.
 * @return void
 */
async function setReader(key: string, value: string): Promise<void> {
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
 * Open the dashboard as the reader, on the fixed morning.
 *
 * @param page The reader's page.
 * @return void
 */
async function open(page: Page): Promise<void> {
	await page.clock.setFixedTime(MORNING)
	await page.goto('about:blank')
	await page.goto(`${APP}/${dashboard!.slug}`)
	await expect(page.locator(TITLE)).toBeVisible({ timeout: 60_000 })
}

test.beforeAll(async () => {
	admin = await adminContext()
	allowedBefore = await readAllowUserDashboards(admin)
	await setAllowUserDashboards(admin, true)
	reader = await createPrincipal(admin, 'trs')
	await setReader('displayname', 'Sanne Visser')
	await setReader('language', 'nl')
	await setReader('locale', 'nl_NL')

	const name = `E2E Startpagina ${STAMP}`
	const created = await reader.api.post(`${API}/dashboard`, {
		data: { name, slug: name.toLowerCase().replace(/[^a-z0-9]+/g, '-') },
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	const body = await created.json()
	const dash = body.dashboard ?? body.data?.dashboard ?? body
	dashboard = {
		id: Number(dash.id),
		uuid: String(dash.uuid),
		slug: String(dash.slug),
	}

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
			await removePrincipal(admin, reader).catch(() => undefined)
		}
		if (allowedBefore !== null) {
			await setAllowUserDashboards(admin, allowedBefore).catch(() => undefined)
		}
		await admin.dispose()
	}
})

// @e2e dashboard-title-widget::a-role-start-page-greets-its-reader
test('a title with the greeting heading and the date reads "Goedemorgen, Sanne" with today\'s date above it', async ({
	browser,
}) => {
	const { context, page } = await loginAs(
		browser,
		reader.username,
		reader.password,
	)
	try {
		await setTitle({ heading: 'greeting', showDate: true })
		await open(page)
		await expect(
			page.locator(TITLE).getByRole('heading', { level: 1 }),
		).toHaveText('Goedemorgen, Sanne')
		await expect(page.locator('[data-testid="title-widget-date"]')).toHaveText(
			'maandag 30 november 2026',
		)
	} finally {
		await context.close()
	}
})

// @e2e dashboard-title-widget::a-role-start-page-with-figures
test("the greeting is the page's one h1 and its four figures stand to the right of it", async ({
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
			subline: 'none',
			figures: FIGURES,
		})
		await open(page)
		const title = page.locator(TITLE)
		await expect(title.locator('.cn-header-widget__figure')).toHaveCount(4, {
			timeout: 30_000,
		})
		await expect(title.getByRole('heading', { level: 1 })).toHaveText(
			'Goedemorgen, Sanne',
		)
		await expect(page.locator('h1:not(.hidden-visually)')).toHaveCount(1)
		const where = await title.evaluate((el) => {
			const box = (node: Element | null) =>
				node?.getBoundingClientRect() ?? new DOMRect()
			return {
				heading: box(el.querySelector('h1')).right,
				figures: box(
					el.querySelector(
						'[data-testid="title-widget-figures"] .cn-header-widget__figures',
					),
				).left,
			}
		})
		expect(
			where.figures,
			'the figures stand to the right of the greeting',
		).toBeGreaterThan(where.heading - 1)
	} finally {
		await context.close()
	}
})

// @e2e dashboard-title-widget::without-kindtext-nothing-changes
test('without kindText the chip of the reader\'s default personal dashboard reads "Personal dashboard · opens first"', async ({
	browser,
}) => {
	await setReader('language', 'en')
	await setReader('locale', 'en_GB')
	const activated = await reader.api.post(`${API}/dashboards/default`, {
		data: { uuid: dashboard!.uuid },
	})
	expect(activated.status(), await activated.text()).toBeLessThan(300)
	const { context, page } = await loginAs(
		browser,
		reader.username,
		reader.password,
	)
	try {
		await setTitle({
			subline: 'description',
			greeting: true,
			showDate: true,
			showWeek: true,
		})
		await open(page)
		await expect(
			page.locator(`${TITLE} [data-testid="title-widget-kind"]`),
		).toHaveText('Personal dashboard · opens first')
	} finally {
		await context.close()
		await setReader('language', 'nl')
		await setReader('locale', 'nl_NL')
	}
})
