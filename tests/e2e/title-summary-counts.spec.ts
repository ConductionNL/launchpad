/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The title widget's summary sentence (dashboard-title-widget REQ-TTL-010):
 * its `{name}` placeholders become the live counts of OpenRegister sources,
 * and the sentence is left out when a count does not answer.
 *
 * A throwaway reader named Sanne owns the dashboard this file creates; both are
 * removed in afterAll. The browser clock is fixed on a Monday morning.
 *
 * Gate-19 @e2e traceability:
 *   @e2e dashboard-title-widget::the-kcc-page-says-what-is-waiting
 *   @e2e dashboard-title-widget::a-count-does-not-answer
 */

import type { APIRequestContext, Page } from '@playwright/test'
import type { Principal } from './support/principals.ts'

import { expect, test } from '@playwright/test'
import { loginAs } from './fixtures/secondary-user.ts'
import { readAllowUserDashboards, setAllowUserDashboards } from './support/adminTemplates.ts'
import { isOrApi } from './support/orApiPath.ts'
import { adminContext, API, createPrincipal, removePrincipal } from './support/principals.ts'

const APP = '/index.php/apps/launchpad'
const STAMP = Date.now()
// Monday 30 November 2026, 09:10 in the runner's (and the browser's) time zone.
const MORNING = new Date(2026, 10, 30, 9, 10)
const TITLE = '[data-testid="title-widget"]'
const FIGURES = [
	{ caption: 'open zaken', staticValue: 7, format: { style: 'decimal', decimals: 0 } },
	{ caption: 'open vragen', staticValue: 1, format: { style: 'decimal', decimals: 0 } },
	{ caption: 'afspraken vandaag', staticValue: 3, format: { style: 'decimal', decimals: 0 } },
	{ caption: 'termijnen deze week', staticValue: 12, format: { style: 'decimal', decimals: 0 } },
]

let admin: APIRequestContext
let reader: Principal
let allowedBefore: boolean | null = null
let dashboard: { id: number, uuid: string, slug: string } | null = null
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
	const res = await admin.put(`/ocs/v1.php/cloud/users/${encodeURIComponent(reader.username)}`, {
		form: { key, value },
	})
	expect(res.ok(), await res.text()).toBe(true)
}

/**
 * Store the title widget's content.
 *
 * @param content The content.
 * @return void
 */
async function setTitle(content: Record<string, unknown>): Promise<void> {
	const res = await reader.api.put(`${API}/widgets/${titleId}`, { data: { content } })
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
	reader = await createPrincipal(admin, 'tsc')
	await setReader('displayname', 'Sanne Visser')
	await setReader('language', 'nl')
	await setReader('locale', 'nl_NL')

	const name = `E2E Samenvatting ${STAMP}`
	const created = await reader.api.post(`${API}/dashboard`, {
		data: { name, slug: name.toLowerCase().replace(/[^a-z0-9]+/g, '-') },
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	const body = await created.json()
	const dash = body.dashboard ?? body.data?.dashboard ?? body
	dashboard = { id: Number(dash.id), uuid: String(dash.uuid), slug: String(dash.slug) }

	const read = await reader.api.get(`${API}/dashboard/${dashboard.id}`)
	expect(read.status(), await read.text()).toBe(200)
	const stored = await read.json()
	const placements = (stored.placements ?? stored.data?.placements ?? []) as Array<{ id: number, widgetId: string }>
	const title = placements.find((p) => p.widgetId === 'title')
	expect(title, 'a new dashboard has its title widget').toBeDefined()
	titleId = Number(title!.id)
})

test.afterAll(async () => {
	if (admin) {
		if (dashboard !== null && reader) {
			await reader.api.delete(`${API}/dashboard/${dashboard.id}`).catch(() => undefined)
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

const SUMMARY = {
	text: 'Vandaag staan er {cases} op jouw naam, {questions} van het KCC.',
	counts: [
		{ name: 'cases', register: 'dossiq', schema: 'zaak', filter: { assignee: '@me' }, one: '{n} zaak', other: '{n} zaken' },
		{ name: 'questions', register: 'kcc', schema: 'vraag', one: '{n} vraag', other: '{n} vragen' },
	],
}
const SUMMARY_LINE = '[data-testid="title-widget-summary"]'

/**
 * Answer the two count reads of the summary in the reader's browser.
 *
 * @param page The reader's page.
 * @param questions What the questions source answers with: a total, or null
 *   when the source is not installed (the register is unknown, a 404).
 * @return The filters the cases source was asked with, one entry per read.
 */
async function stageCounts(page: Page, questions: number | null): Promise<URLSearchParams[]> {
	const asked: URLSearchParams[] = []
	// An OpenRegister that serves `objectReadBatch` gets the reads as one POST
	// objects/reads; answer it as a server that cannot batch, so each read is
	// its own GET, which is answered below.
	await page.route((url) => isOrApi(url.pathname, 'objects/reads', { exact: true }), (route) =>
		route.fulfill({ status: 503, contentType: 'application/json', body: '{"batchable":false}' }),
	)
	await page.route((url) => isOrApi(url.pathname, 'objects/dossiq/zaak', { exact: true }), (route) => {
		asked.push(new URL(route.request().url()).searchParams)
		return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ total: 7, results: [] }) })
	})
	await page.route((url) => isOrApi(url.pathname, 'objects/kcc/vraag', { exact: true }), (route) =>
		questions === null
			? route.fulfill({ status: 404, contentType: 'application/json', body: '{"message":"Register not found"}' })
			: route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ total: questions, results: [] }) }),
	)
	return asked
}

// @e2e dashboard-title-widget::the-kcc-page-says-what-is-waiting
test('7 open cases and 1 open question read "7 zaken ... 1 vraag" under the greeting, the cases read for the reader', async ({ browser }) => {
	const { context, page } = await loginAs(browser, reader.username, reader.password)
	try {
		await setTitle({ heading: 'greeting', showDate: true, summary: SUMMARY })
		const asked = await stageCounts(page, 1)
		await open(page)
		await expect(page.locator(`${TITLE} ${SUMMARY_LINE}`)).toHaveText('Vandaag staan er 7 zaken op jouw naam, 1 vraag van het KCC.', { timeout: 30_000 })
		expect(asked.length, 'the cases source was read').toBeGreaterThan(0)
		expect(asked[0].get('assignee'), 'the @me filter is the reader').toBe(reader.username)
	} finally {
		await context.close()
	}
})

// @e2e dashboard-title-widget::a-count-does-not-answer
test('a questions source that is not installed leaves the sentence out, with no number guessed', async ({ browser }) => {
	const { context, page } = await loginAs(browser, reader.username, reader.password)
	try {
		await setTitle({ heading: 'greeting', showDate: true, summary: SUMMARY })
		const asked = await stageCounts(page, null)
		await open(page)
		await expect.poll(() => asked.length, { timeout: 30_000 }).toBeGreaterThan(0)
		await expect(page.locator(`${TITLE} h1`)).toHaveText('Goedemorgen, Sanne')
		await expect(page.locator(SUMMARY_LINE)).toHaveCount(0)
		await expect(page.locator(TITLE)).not.toContainText('7 zaken')
	} finally {
		await context.close()
	}
})
