/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Which announcements reach a reader, as the reader sees them: news for one
 * group shows for a member and not for anyone else, an announcement leaves
 * the widget after its end time, and the compact display lists each item as
 * one row with its category and day that opens the announcement's view.
 *
 * The admin writes the announcements and places the widgets; throwaway
 * members read, on dashboards the admin shares with them. The member reads in
 * Dutch, so the day reads "vandaag".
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
import {
	addToGroup,
	createGroup,
	publishForRecipients,
	removeGroup,
} from './support/principals.ts'
import { holdsFor } from './support/quietWindow.ts'

const ADMIN = {
	user: process.env.NC_ADMIN_USER ?? 'admin',
	pass: process.env.NC_ADMIN_PASS ?? 'admin',
}
const API = '/index.php/apps/launchpad/api'
const STAMP = `${Date.now()}`
const GROUP = `Medewerkers-${STAMP}`
const PRIVACY = `Privacy${STAMP}`
const GROUP_TITLE = `Inloopspreekuur privacy ${STAMP}`
const NEWS = `zuiddrecht${STAMP}.nl`
const NEWS_TITLES = [
	`Proef met deelauto's in Oosthaven ${STAMP}`,
	`Nieuwe bibliotheek ${STAMP}`,
]

type Account = { username: string; password: string }

let admin: APIRequestContext
let pieter: Account | null = null
let sanne: Account | null = null
const dashboards: number[] = []
const announcements: string[] = []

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
 * Write and publish one news announcement.
 *
 * @param data the announcement's fields; kind and a two-day end time are added.
 * @return its uuid.
 */
async function publishNews(data: Record<string, unknown>): Promise<string> {
	const expiresAt = new Date(Date.now() + 2 * 24 * 3600 * 1000).toISOString()
	const created = await admin.post(`${API}/announcements`, {
		data: { kind: 'news', expiresAt, ...data },
	})
	expect(created.status(), await created.text()).toBe(201)
	const uuid = String((await created.json()).uuid)
	announcements.push(uuid)
	const published = await admin.post(`${API}/announcements/${uuid}/publish`)
	expect(published.status(), await published.text()).toBeLessThan(300)
	return uuid
}

/**
 * Create a dashboard with one announcements widget, share it with the readers
 * and make it their active one.
 *
 * @param name the dashboard name.
 * @param content the widget's content.
 * @param readers who read it.
 */
async function placeFor(
	name: string,
	content: Record<string, unknown>,
	readers: Account[],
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
	await publishForRecipients(admin, Number(dash.id))
	for (const reader of readers) {
		const share = await admin.post(`${API}/dashboard/${dash.id}/shares`, {
			data: {
				shareType: 'user',
				shareWith: reader.username,
				permissionLevel: 'view_only',
			},
		})
		expect(share.status(), await share.text()).toBeLessThan(300)
		const api = await apiAs(reader.username, reader.password)
		try {
			const active = await api.post(`${API}/dashboards/default`, {
				data: { uuid: String(dash.uuid) },
				timeout: 60_000,
			})
			expect(active.status(), await active.text()).toBeLessThan(300)
		} finally {
			await api.dispose()
		}
	}
}

/**
 * Log a reader in, open the workspace and wait for the widget.
 *
 * @param browser the browser.
 * @param reader the account.
 * @param run what to check on the page.
 */
async function asReader(
	browser: Browser,
	reader: Account,
	run: (page: Page) => Promise<void>,
): Promise<void> {
	const { context, page } = await loginAs(
		browser,
		reader.username,
		reader.password,
	)
	try {
		await installBundleOverride(context)
		await page.goto('/index.php/apps/launchpad/')
		await expect(page.locator('[data-test="announcements-widget"]')).toBeVisible(
			{ timeout: 60_000 },
		)
		await run(page)
	} finally {
		await context.close()
	}
}

test.describe.configure({ mode: 'serial' })
test.setTimeout(150_000)

test.beforeAll(async () => {
	admin = await apiAs(ADMIN.user, ADMIN.pass)
	const enable = await admin.put(`${API}/admin/settings`, {
		data: { allowUserDash: true },
	})
	expect(enable.status(), await enable.text()).toBeLessThan(300)
	pieter = await provisionThrowawayUser('e2e-pieter')
	sanne = await provisionThrowawayUser('e2e-sanne')
	for (const reader of [pieter, sanne]) {
		for (const [key, value] of [
			['language', 'nl'],
			['locale', 'nl_NL'],
		]) {
			const set = await admin.put(
				`/ocs/v2.php/cloud/users/${encodeURIComponent(reader.username)}`,
				{ form: { key, value } },
			)
			expect(set.status(), await set.text()).toBe(200)
		}
	}
	await createGroup(admin, GROUP)
	await addToGroup(admin, pieter.username, GROUP)
})

test.afterAll(async () => {
	for (const uuid of announcements) {
		await admin.delete(`${API}/announcements/${uuid}`)
	}
	for (const id of dashboards) {
		await admin.delete(`${API}/dashboard/${id}`)
	}
	for (const reader of [pieter, sanne]) {
		if (reader !== null) {
			await deprovisionUser(reader.username)
		}
	}
	await removeGroup(admin, GROUP)
	await admin.dispose()
})

// @e2e announcements::news-for-one-group
test("news for one group shows in a member's widget; a non-member does not see it and gets 404 by id", async ({
	browser,
}) => {
	const uuid = await publishNews({
		title: GROUP_TITLE,
		body: 'Elke dinsdag.',
		category: PRIVACY,
		targetGroups: [GROUP],
	})
	await placeFor('Doelgroep', { category: PRIVACY }, [pieter!, sanne!])

	await asReader(browser, pieter!, async (page) => {
		const card = page
			.locator('[data-test="announcement-card"]')
			.filter({ hasText: GROUP_TITLE })
		await expect(card).toHaveCount(1, { timeout: 30_000 })
	})

	await asReader(browser, sanne!, async (page) => {
		// The widget has loaded its list when its toolbar shows; the item is not in it.
		await expect(
			page.locator('[data-test="announcements-category"]'),
		).toBeVisible({ timeout: 30_000 })
		await holdsFor(page, async () => {
			expect(await page.getByText(GROUP_TITLE).count()).toBe(0)
		})
	})

	const asSanne = await apiAs(sanne!.username, sanne!.password)
	try {
		const byId = await asSanne.get(`${API}/announcements/${uuid}`)
		expect(byId.status()).toBe(404)
	} finally {
		await asSanne.dispose()
	}
})

// @e2e announcements::the-announcement-disappears-after-its-end-time
test('an announcement shows until its end time and is gone from the widget after it', async ({
	browser,
}) => {
	const title = `Storing telefonie ${STAMP}`
	const category = `einde${STAMP}`
	const endsAt = Date.now() + 25_000
	await publishNews({
		title,
		body: 'Tot het einde.',
		category,
		expiresAt: new Date(endsAt).toISOString(),
	})
	await placeFor('Einde', { category }, [pieter!])

	const { context, page } = await loginAs(
		browser,
		pieter!.username,
		pieter!.password,
	)
	try {
		await installBundleOverride(context)
		await page.goto('/index.php/apps/launchpad/')
		const card = page
			.locator('[data-test="announcement-card"]')
			.filter({ hasText: title })
		await expect(card).toHaveCount(1, { timeout: 60_000 })
		expect(
			Date.now(),
			'the setup took longer than the announcement lives',
		).toBeLessThan(endsAt)

		// One minute after the end time the dashboard opens without it.
		await page.waitForTimeout(Math.max(0, endsAt - Date.now()) + 2_000)
		await page.reload()
		await expect(page.locator('[data-test="announcements-widget"]')).toBeVisible(
			{ timeout: 60_000 },
		)
		await expect(
			page.locator('[data-test="announcements-category"]'),
		).toBeVisible({ timeout: 30_000 })
		await holdsFor(page, async () => {
			expect(await page.getByText(title).count()).toBe(0)
		})
	} finally {
		await context.close()
	}
})

// @e2e announcements::the-compact-news-list
test('the compact display lists each item as one row with "category · vandaag", divided by a rule, without filter, check, x or Manage; a row opens the view with its read row', async ({
	browser,
}) => {
	for (const title of NEWS_TITLES) {
		await publishNews({ title, body: `Over ${title}.`, category: NEWS })
	}
	await placeFor('Nieuws', { display: 'compact', category: NEWS }, [pieter!])

	await asReader(browser, pieter!, async (page) => {
		const list = page.locator('[data-test="announcements-compact"]')
		await expect(list).toBeVisible({ timeout: 30_000 })
		const rows = list.locator('[data-test="announcement-row"]')
		await expect(rows).toHaveCount(2, { timeout: 30_000 })

		const row = rows.filter({ hasText: NEWS_TITLES[0] })
		await expect(row.locator('.announcements-widget__row-title')).toHaveText(
			NEWS_TITLES[0],
		)
		await expect(row.locator('.announcements-widget__row-meta')).toHaveText(
			`${NEWS} · vandaag`,
		)

		// A rule divides the rows: the second row carries a top border.
		const ruleWidth = await rows
			.nth(1)
			.evaluate((node) => getComputedStyle(node).borderTopWidth)
		expect(ruleWidth).toBe('1px')

		const widget = page.locator('[data-test="announcements-widget"]')
		await expect(
			widget.locator('[data-test="announcements-category"]'),
		).toHaveCount(0)
		await expect(
			widget.locator('[data-test="announcement-confirm-read"]'),
		).toHaveCount(0)
		await expect(widget.locator('[data-test="announcement-close"]')).toHaveCount(
			0,
		)
		await expect(
			widget.locator('[data-test="announcements-manage"]'),
		).toHaveCount(0)
		await expect(
			widget.locator('[data-test="announcement-manage"]'),
		).toHaveCount(0)

		await row.click()
		const modal = page.locator('[data-test="announcement-modal"]')
		await expect(modal).toBeVisible({ timeout: 15_000 })
		await expect(modal).toContainText(NEWS_TITLES[0])
		await expect(
			page.locator('[data-test="announcement-modal-check"]'),
		).toBeVisible()
		await expect(
			page.locator('[data-test="announcement-modal-x"]'),
		).toBeVisible()
	})
})
