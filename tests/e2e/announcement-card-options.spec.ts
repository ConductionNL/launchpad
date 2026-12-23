/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The announcements widget's placement options, as a reader sees them: the
 * meta line under a card (day only, the author, the category first), the
 * lede's first sentence, the height of the picture band, categories a
 * placement leaves out, yesterday with its time, marked compact rows and the
 * full display without its toolbar.
 *
 * The admin writes the announcements and places the widgets; a throwaway
 * member whose language is Dutch reads, on dashboards the admin shares with
 * them. The browser runs in Europe/Amsterdam so "gisteren 17:20" is exact.
 *
 * @e2e openspec/specs/announcements/spec.md
 */

import type { APIRequestContext, Browser, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import {
	deprovisionUser,
	loginAs,
	provisionThrowawayUser,
} from './fixtures/secondary-user.ts'
import { BASE_URL } from './support/baseUrl.ts'
import { installBundleOverride } from './support/bundleOverride.ts'
import { publishForRecipients } from './support/principals.ts'

const ADMIN = {
	user: process.env.NC_ADMIN_USER ?? 'admin',
	pass: process.env.NC_ADMIN_PASS ?? 'admin',
}
const API = '/index.php/apps/launchpad/api'
const STAMP = `${Date.now()}`
const TZ = 'Europe/Amsterdam'

/** Today's item, in its own category; its body has two sentences. */
const FAC = `fac${STAMP}`
const FAC_TITLE = `Inwerkdagen ${STAMP}`
const FAC_BODY = 'Extra afspraken voor starters. Wie wil meedraaien meldt zich.'

/** Yesterday's item at 17:20 Amsterdam time, in a second category. */
const PRIV = `priv${STAMP}`
const PRIV_TITLE = `Nieuwe privacyregels ${STAMP}`

/** Two items written for the exclusion: the newest in FAC, the next in PRIV. */
const EXCL_PRIV_TITLE = `Datalek gemeld ${STAMP}`
const EXCL_FAC_TITLE = `Koffieautomaat ${STAMP}`

let admin: APIRequestContext
let member: { username: string; password: string } | null = null
const dashboards: number[] = []
const announcements: string[] = []

test.use({ timezoneId: TZ })

/**
 * A basic-auth API context with an empty jar.
 *
 * @param user the account.
 * @param pass its password.
 * @return the context.
 */
async function apiAs(user: string, pass: string): Promise<APIRequestContext> {
	return request.newContext({
		baseURL: BASE_URL,
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {
			'OCS-APIRequest': 'true',
			Authorization: `Basic ${Buffer.from(`${user}:${pass}`).toString('base64')}`,
		},
	})
}

/**
 * The UTC instant of yesterday at hh:mm in Amsterdam.
 *
 * @param hh the hour.
 * @param mm the minute.
 * @return the ISO string.
 */
function yesterdayInAmsterdam(hh: number, mm: number): string {
	const now = new Date()
	const ymd = new Intl.DateTimeFormat('en-CA', {
		timeZone: TZ,
		year: 'numeric',
		month: '2-digit',
		day: '2-digit',
	}).format(now)
	const [y, m, d] = ymd.split('-').map(Number)
	// Noon UTC yesterday, then shift by Amsterdam's offset on that day.
	const guess = new Date(Date.UTC(y, m - 1, d - 1, hh, mm))
	const local = new Date(guess.toLocaleString('en-US', { timeZone: TZ }))
	const utc = new Date(guess.toLocaleString('en-US', { timeZone: 'UTC' }))
	return new Date(
		guess.getTime() - (local.getTime() - utc.getTime()),
	).toISOString()
}

/**
 * Write and publish one news announcement.
 *
 * @param title the title.
 * @param category the category.
 * @param body the body.
 * @param publishAt the publication moment, or undefined for now.
 */
async function publishNews(
	title: string,
	category: string,
	body: string,
	publishAt?: string,
): Promise<void> {
	const expiresAt = new Date(Date.now() + 2 * 24 * 3600 * 1000).toISOString()
	const data: Record<string, unknown> = {
		kind: 'news',
		title,
		body,
		category,
		expiresAt,
	}
	if (publishAt !== undefined) {
		data.publishAt = publishAt
	}
	const created = await admin.post(`${API}/announcements`, { data })
	expect(created.status(), await created.text()).toBe(201)
	const uuid = String((await created.json()).uuid)
	announcements.push(uuid)
	const published = await admin.post(`${API}/announcements/${uuid}/publish`)
	expect(published.status(), await published.text()).toBeLessThan(300)
}

/**
 * Create a dashboard with one announcements widget, share it with the reader
 * and make it the reader's active one.
 *
 * @param name the dashboard name.
 * @param content the widget's content.
 * @param cssVars the placement's `styleConfig.cssVars`, if any.
 */
async function placeFor(
	name: string,
	content: Record<string, unknown>,
	cssVars?: Record<string, string>,
): Promise<void> {
	const created = await admin.post(`${API}/dashboard`, {
		data: { name: `${name} ${STAMP}` },
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	const dash = (await created.json()).dashboard
	dashboards.push(Number(dash.id))
	const widget = await admin.post(`${API}/dashboard/${dash.id}/widgets`, {
		data: {
			widgetId: 'announcements',
			gridX: 0,
			gridY: 0,
			gridWidth: 12,
			gridHeight: 8,
			content,
		},
	})
	expect(widget.status(), await widget.text()).toBeLessThan(300)
	if (cssVars !== undefined) {
		const body = await widget.json()
		const id = Number(body.id ?? body.data?.id)
		expect(id, `no placement id in ${JSON.stringify(body)}`).toBeTruthy()
		const styled = await admin.put(`${API}/widgets/${id}`, {
			data: { styleConfig: { cssVars } },
		})
		expect(styled.status(), await styled.text()).toBe(200)
	}
	await publishForRecipients(admin, Number(dash.id))
	const share = await admin.post(`${API}/dashboard/${dash.id}/shares`, {
		data: {
			shareType: 'user',
			shareWith: member!.username,
			permissionLevel: 'view_only',
		},
	})
	expect(share.status(), await share.text()).toBeLessThan(300)

	const reader = await apiAs(member!.username, member!.password)
	try {
		const active = await reader.post(`${API}/dashboards/default`, {
			data: { uuid: String(dash.uuid) },
			timeout: 60_000,
		})
		expect(active.status(), await active.text()).toBeLessThan(300)
	} finally {
		await reader.dispose()
	}
}

/**
 * Log the reader in, open the workspace and wait for the widget's display.
 *
 * @param browser the browser.
 * @param display the data-test of the display to wait for.
 * @param run what to check on the page.
 */
async function asReader(
	browser: Browser,
	display: string,
	run: (page: Page) => Promise<void>,
): Promise<void> {
	const { context, page } = await loginAs(
		browser,
		member!.username,
		member!.password,
	)
	try {
		await installBundleOverride(context)
		await page.goto('/index.php/apps/launchpad/')
		await expect(page.locator(`[data-test="${display}"]`)).toBeVisible({
			timeout: 60_000,
		})
		await run(page)
	} finally {
		await context.close()
	}
}

/**
 * The one card whose title is given.
 *
 * @param page the page.
 * @param title the title.
 * @return the card.
 */
function card(page: Page, title: string) {
	return page
		.locator('[data-test="announcements-cards"] [data-test="announcement-tile"]')
		.filter({ hasText: title })
}

test.describe.configure({ mode: 'serial' })
test.setTimeout(150_000)

test.beforeAll(async () => {
	admin = await apiAs(ADMIN.user, ADMIN.pass)
	const enable = await admin.put(`${API}/admin/settings`, {
		data: { allowUserDash: true },
	})
	expect(enable.status(), await enable.text()).toBeLessThan(300)
	member = await provisionThrowawayUser('e2e-cardopts')
	for (const [key, value] of [
		['language', 'nl'],
		['locale', 'nl_NL'],
	]) {
		const set = await admin.put(
			`/ocs/v2.php/cloud/users/${encodeURIComponent(member.username)}`,
			{ form: { key, value } },
		)
		expect(set.status(), await set.text()).toBe(200)
	}

	await publishNews(
		PRIV_TITLE,
		PRIV,
		'Wat er verandert. Lees verder.',
		yesterdayInAmsterdam(17, 20),
	)
	await publishNews(FAC_TITLE, FAC, FAC_BODY)
})

test.afterAll(async () => {
	for (const uuid of announcements) {
		await admin.delete(`${API}/announcements/${uuid}`)
	}
	for (const id of dashboards) {
		await admin.delete(`${API}/dashboard/${id}`)
	}
	if (member !== null) {
		await deprovisionUser(member.username)
	}
	await admin.dispose()
})

// @e2e announcements::default-shows-the-day-only
// @e2e announcements::default-keeps-the-chip
test('without cardMetaAuthor or cardCategory a card keeps its chip and its meta line shows the day only', async ({
	browser,
}) => {
	await placeFor('Dag', { display: 'cards', category: FAC, cardMedia: false })
	await asReader(browser, 'announcements-cards', async (page) => {
		const tile = card(page, FAC_TITLE)
		await expect(tile).toHaveCount(1, { timeout: 30_000 })
		await expect(
			tile.locator('.announcements-widget__card-chip--inline'),
		).toHaveText(FAC)
		await expect(
			tile.locator('[data-test="announcement-card-meta"]'),
		).toHaveText('vandaag')
	})
})

// @e2e announcements::the-option-adds-the-author-also-under-a-picture-band
test('with cardMetaAuthor the meta line reads "vandaag · <author>", also under a picture band', async ({
	browser,
}) => {
	await placeFor('Auteur', {
		display: 'cards',
		category: FAC,
		cardMetaAuthor: true,
	})
	await asReader(browser, 'announcements-cards', async (page) => {
		const tile = card(page, FAC_TITLE)
		await expect(tile).toHaveCount(1, { timeout: 30_000 })
		await expect(tile.locator('.announcements-widget__card-media')).toHaveCount(
			1,
		)
		await expect(
			tile.locator('[data-test="announcement-card-meta"]'),
		).toHaveText(`vandaag · ${ADMIN.user}`)
	})
})

// @e2e announcements::the-category-opens-the-meta-line
test('with cardCategory "meta" no chip is drawn and the meta line starts with the category', async ({
	browser,
}) => {
	await placeFor('Categorie', {
		display: 'cards',
		category: FAC,
		cardCategory: 'meta',
	})
	await asReader(browser, 'announcements-cards', async (page) => {
		const tile = card(page, FAC_TITLE)
		await expect(tile).toHaveCount(1, { timeout: 30_000 })
		await expect(tile.locator('.announcements-widget__card-chip')).toHaveCount(0)
		await expect(
			tile.locator('[data-test="announcement-card-meta"]'),
		).toHaveText(`${FAC} · vandaag`)
	})
})

// @e2e announcements::first-sentence-only
test('with ledeFirstSentence a card shows only the first sentence of the body', async ({
	browser,
}) => {
	await placeFor('Eerste zin', {
		display: 'cards',
		category: FAC,
		ledeFirstSentence: true,
	})
	await asReader(browser, 'announcements-cards', async (page) => {
		const tile = card(page, FAC_TITLE)
		await expect(tile).toHaveCount(1, { timeout: 30_000 })
		await expect(tile.locator('.announcements-widget__card-lede')).toHaveText(
			'Extra afspraken voor starters.',
		)
	})
})

// @e2e announcements::default-lede-unchanged
// @e2e announcements::default-image-band-unchanged
test('without ledeFirstSentence the lede is the whole body, and the picture band is 150px high', async ({
	browser,
}) => {
	await placeFor('Hele lede', { display: 'cards', category: FAC })
	await asReader(browser, 'announcements-cards', async (page) => {
		const tile = card(page, FAC_TITLE)
		await expect(tile).toHaveCount(1, { timeout: 30_000 })
		await expect(tile.locator('.announcements-widget__card-lede')).toHaveText(
			FAC_BODY,
		)
		const band = (await tile
			.locator('.announcements-widget__card-media')
			.boundingBox())!
		expect(Math.round(band.height)).toBe(150)
	})
})

// @e2e announcements::height-set
test('a placement that sets --cn-announcements-card-media-height to 174px gets a 174px picture band', async ({
	browser,
}) => {
	await placeFor(
		'Bandhoogte',
		{ display: 'cards', category: FAC },
		{ '--cn-announcements-card-media-height': '174px' },
	)
	await asReader(browser, 'announcements-cards', async (page) => {
		const tile = card(page, FAC_TITLE)
		await expect(tile).toHaveCount(1, { timeout: 30_000 })
		const band = tile.locator('.announcements-widget__card-media')
		await expect
			.poll(async () => Math.round((await band.boundingBox())!.height), {
				timeout: 15_000,
			})
			.toBe(174)
	})
})

// @e2e announcements::yesterday-with-the-time
test('with yesterdayWithTime an item published yesterday at 17:20 reads "gisteren 17:20"', async ({
	browser,
}) => {
	await placeFor('Gisteren', {
		display: 'cards',
		category: PRIV,
		cardMedia: false,
		yesterdayWithTime: true,
	})
	await asReader(browser, 'announcements-cards', async (page) => {
		const tile = card(page, PRIV_TITLE)
		await expect(tile).toHaveCount(1, { timeout: 30_000 })
		await expect(
			tile.locator('[data-test="announcement-card-meta"]'),
		).toHaveText('gisteren 17:20')
	})
})

// @e2e announcements::default-keeps-the-weekday
test('without yesterdayWithTime an item published yesterday reads as its weekday', async ({
	browser,
}) => {
	const weekday = new Date(yesterdayInAmsterdam(17, 20)).toLocaleDateString(
		'nl-NL',
		{ weekday: 'long', timeZone: TZ },
	)
	await placeFor('Weekdag', { display: 'cards', category: PRIV, cardMedia: false })
	await asReader(browser, 'announcements-cards', async (page) => {
		const tile = card(page, PRIV_TITLE)
		await expect(tile).toHaveCount(1, { timeout: 30_000 })
		await expect(
			tile.locator('[data-test="announcement-card-meta"]'),
		).toHaveText(weekday)
	})
})

// @e2e announcements::default-shows-every-category
test('without excludeCategories a placement shows news of every category', async ({
	browser,
}) => {
	await placeFor('Alles', { display: 'cards', limit: 50 })
	await asReader(browser, 'announcements-cards', async (page) => {
		await expect(card(page, FAC_TITLE)).toHaveCount(1, { timeout: 30_000 })
		await expect(card(page, PRIV_TITLE)).toHaveCount(1)
	})
})

// @e2e announcements::excluded-category-is-skipped-and-the-limit-is-filled-from-the-rest
test('excludeCategories skips the newest item in that category and fills the limit from the next one', async ({
	browser,
}) => {
	// The next item in PRIV a minute ago, the newest in FAC now.
	await publishNews(
		EXCL_PRIV_TITLE,
		PRIV,
		'Een melding.',
		new Date(Date.now() - 60_000).toISOString(),
	)
	await publishNews(EXCL_FAC_TITLE, FAC, 'Hij is weer stuk.')
	await placeFor('Zonder facilitair', {
		display: 'cards',
		excludeCategories: [FAC],
		limit: 1,
	})
	await asReader(browser, 'announcements-cards', async (page) => {
		const tiles = page.locator(
			'[data-test="announcements-cards"] [data-test="announcement-tile"]',
		)
		await expect(tiles).toHaveCount(1, { timeout: 30_000 })
		await expect(tiles).toContainText(EXCL_PRIV_TITLE)
		await expect(page.getByText(EXCL_FAC_TITLE)).toHaveCount(0)
	})
})

// @e2e announcements::a-placement-colours-the-bar
test('a marked compact placement with --cn-announcements-row-mark-color draws every bar in that colour', async ({
	browser,
}) => {
	await placeFor(
		'Balk oranje',
		{ display: 'compact', itemLayout: 'marked', category: FAC },
		{ '--cn-announcements-row-mark-color': '#ff9300' },
	)
	await asReader(browser, 'announcements-compact', async (page) => {
		const marks = page.locator('[data-test="announcement-row-mark"]')
		await expect(marks.first()).toBeVisible({ timeout: 30_000 })
		for (const color of await marks.evaluateAll((nodes) =>
			nodes.map((node) => getComputedStyle(node).backgroundColor),
		)) {
			expect(color).toBe('rgb(255, 147, 0)')
		}
		const width = await marks
			.first()
			.evaluate((node) => getComputedStyle(node).width)
		expect(width).toBe('4px')
	})
})

// @e2e announcements::no-colour-set
test('a marked compact placement without the variable draws every bar in the primary colour', async ({
	browser,
}) => {
	await placeFor('Balk primair', {
		display: 'compact',
		itemLayout: 'marked',
		category: FAC,
	})
	await asReader(browser, 'announcements-compact', async (page) => {
		const marks = page.locator('[data-test="announcement-row-mark"]')
		await expect(marks.first()).toBeVisible({ timeout: 30_000 })
		const primary = await page.evaluate(() => {
			const probe = document.createElement('span')
			probe.style.background = 'var(--color-primary-element)'
			document.body.appendChild(probe)
			const value = getComputedStyle(probe).backgroundColor
			probe.remove()
			return value
		})
		expect(primary).not.toBe('rgba(0, 0, 0, 0)')
		for (const color of await marks.evaluateAll((nodes) =>
			nodes.map((node) => getComputedStyle(node).backgroundColor),
		)) {
			expect(color).toBe(primary)
		}
	})
})

// @e2e announcements::a-placement-fixed-on-one-category
test('a full placement with showFilter false shows one card with its read row and no category filter or Manage', async ({
	browser,
}) => {
	await placeFor('Vast', { category: FAC, limit: 1, showFilter: false })
	await asReader(browser, 'announcements-widget', async (page) => {
		const cards = page.locator(
			'[data-test="announcements-widget"] [data-test="announcement-card"]',
		)
		await expect(cards).toHaveCount(1, { timeout: 30_000 })
		await expect(
			cards.locator('[data-test="announcement-read-row"]'),
		).toBeVisible()
		await expect(
			page.locator('[data-test="announcements-category"]'),
		).toHaveCount(0)
		await expect(page.locator('[data-test="announcements-manage"]')).toHaveCount(
			0,
		)
		await expect(page.locator('.announcements-widget__toolbar')).toHaveCount(0)
	})
})
