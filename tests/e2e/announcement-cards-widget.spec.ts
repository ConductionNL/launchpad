/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The announcements widget as news cards (REQ-ANN-012 and the two card
 * requirements after it): three cards side by side with category, title and
 * lede; a card opens the announcement's view by a click anywhere on it or by
 * Enter on its title; the picture band holds the category chip unless
 * `content.cardMedia` is false, then chip, title, lede and day sit in the body.
 *
 * The admin writes and places the widgets; a throwaway member reads, on a
 * dashboard the admin shares with them.
 *
 * @e2e openspec/specs/announcements/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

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
const CATEGORY = `zd${STAMP}`
const TITLES = [
	`Deelauto's in Oosthaven ${STAMP}`,
	`Nieuwe werkplekken ${STAMP}`,
	`Zomerstop bibliotheek ${STAMP}`,
]

let admin: APIRequestContext
let member: { username: string; password: string } | null = null
const dashboards: Array<{ id: number; uuid: string }> = []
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
 * Create a dashboard with one announcements widget, share it with the reader.
 *
 * @param name the dashboard name.
 * @param content the widget's content.
 * @return the dashboard.
 */
async function cardsDashboard(
	name: string,
	content: Record<string, unknown>,
): Promise<{ id: number; uuid: string }> {
	const created = await admin.post(`${API}/dashboard`, {
		data: { name: `${name} ${STAMP}` },
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	const dash = (await created.json()).dashboard
	const entry = { id: Number(dash.id), uuid: String(dash.uuid) }
	dashboards.push(entry)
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
	await publishForRecipients(admin, entry.id)
	const share = await admin.post(`${API}/dashboard/${dash.id}/shares`, {
		data: {
			shareType: 'user',
			shareWith: member!.username,
			permissionLevel: 'view_only',
		},
	})
	expect(share.status(), await share.text()).toBeLessThan(300)
	return entry
}

/**
 * Make a dashboard the reader's active one.
 *
 * @param uuid the dashboard.
 */
async function activateFor(uuid: string): Promise<void> {
	const reader = await apiAs(member!.username, member!.password)
	try {
		const active = await reader.post(`${API}/dashboards/default`, {
			data: { uuid },
			timeout: 60_000,
		})
		expect(active.status(), await active.text()).toBeLessThan(300)
	} finally {
		await reader.dispose()
	}
}

/**
 * Open the workspace as the reader and wait for the cards.
 *
 * @param page the page.
 */
async function openWorkspace(page: Page): Promise<void> {
	await page.goto('/index.php/apps/launchpad/')
	await expect(page.locator('[data-test="announcements-cards"]')).toBeVisible({
		timeout: 60_000,
	})
}

test.describe.configure({ mode: 'serial' })
test.setTimeout(150_000)

test.beforeAll(async () => {
	admin = await apiAs(ADMIN.user, ADMIN.pass)
	const enable = await admin.put(`${API}/admin/settings`, {
		data: { allowUserDash: true },
	})
	expect(enable.status(), await enable.text()).toBeLessThan(300)
	member = await provisionThrowawayUser('e2e-cards')

	const tomorrow = new Date(Date.now() + 24 * 3600 * 1000).toISOString()
	for (const title of TITLES) {
		const created = await admin.post(`${API}/announcements`, {
			data: {
				kind: 'news',
				title,
				body: `Lede van ${title}. Tweede zin.`,
				category: CATEGORY,
				expiresAt: tomorrow,
			},
		})
		expect(created.status(), await created.text()).toBe(201)
		const uuid = String((await created.json()).uuid)
		announcements.push(uuid)
		const published = await admin.post(`${API}/announcements/${uuid}/publish`)
		expect(published.status(), await published.text()).toBeLessThan(300)
	}
})

test.afterAll(async () => {
	for (const uuid of announcements) {
		await admin.delete(`${API}/announcements/${uuid}`)
	}
	for (const dash of dashboards) {
		await admin.delete(`${API}/dashboard/${dash.id}`)
	}
	if (member !== null) {
		await deprovisionUser(member.username)
	}
	await admin.dispose()
})

// @e2e announcements::three-news-cards
// @e2e announcements::default-cards-keep-the-picture-band
test('three announcements show as three cards side by side, each with its category in a picture band, title and lede', async ({
	browser,
}) => {
	const dash = await cardsDashboard('Kaarten', {
		display: 'cards',
		category: CATEGORY,
	})
	await activateFor(dash.uuid)
	const { context, page } = await loginAs(
		browser,
		member!.username,
		member!.password,
	)
	try {
		await installBundleOverride(context)
		await openWorkspace(page)
		const tiles = page.locator(
			'[data-test="announcements-cards"] [data-test="announcement-tile"]',
		)
		await expect(tiles).toHaveCount(3, { timeout: 30_000 })

		// Side by side: one row, three different columns.
		const boxes = await tiles.evaluateAll((nodes) =>
			nodes.map((node) => {
				const rect = node.getBoundingClientRect()
				return { x: Math.round(rect.x), y: Math.round(rect.y) }
			}),
		)
		expect(new Set(boxes.map((box) => box.y)).size, 'all cards in one row').toBe(
			1,
		)
		expect(new Set(boxes.map((box) => box.x)).size, 'three columns').toBe(3)

		for (const title of TITLES) {
			const tile = tiles.filter({ hasText: title })
			await expect(tile).toHaveCount(1)
			await expect(
				tile.locator('.announcements-widget__card-title'),
			).toHaveText(title)
			await expect(
				tile.locator('.announcements-widget__card-lede'),
			).toContainText(`Lede van ${title}`)
			// The default keeps the picture band and the chip sits in it.
			const band = tile.locator('.announcements-widget__card-media')
			await expect(band).toHaveCount(1)
			await expect(
				band.locator('.announcements-widget__card-chip'),
			).toContainText(CATEGORY)
			await expect(
				tile.locator('.announcements-widget__card-chip--inline'),
			).toHaveCount(0)
		}
	} finally {
		await context.close()
	}
})

// @e2e announcements::a-reader-opens-a-news-card
test('a click anywhere on a card, or Enter on its title, opens the announcement view; the chip is not part of a button', async ({
	browser,
}) => {
	const dash = dashboards[0]
	await activateFor(dash.uuid)
	const { context, page } = await loginAs(
		browser,
		member!.username,
		member!.password,
	)
	try {
		await installBundleOverride(context)
		await openWorkspace(page)
		const tiles = page.locator(
			'[data-test="announcements-cards"] [data-test="announcement-tile"]',
		)
		const tile = tiles.filter({ hasText: TITLES[0] })
		await expect(tile).toHaveCount(1, { timeout: 30_000 })
		const modal = page.locator('[data-test="announcement-modal"]')

		// The title is the only button, and the chip is not inside it.
		await expect(tile.getByRole('button')).toHaveCount(1)
		await expect(tile.getByRole('button')).toHaveText(TITLES[0])
		await expect(tile.getByRole('button', { name: CATEGORY })).toHaveCount(0)
		await expect(
			tile.locator('button .announcements-widget__card-chip'),
		).toHaveCount(0)

		// A click on the lede, away from the title, opens the view.
		// The title's ::after spans the card, so the pointer lands on it: click at the lede's coordinates, as a user does.
		await tile
			.locator('.announcements-widget__card-lede')
			.scrollIntoViewIfNeeded()
		const lede = (await tile
			.locator('.announcements-widget__card-lede')
			.boundingBox())!
		await page.mouse.click(lede.x + lede.width / 2, lede.y + lede.height / 2)
		await expect(modal).toBeVisible({ timeout: 15_000 })
		await expect(modal).toContainText(TITLES[0])
		await page.keyboard.press('Escape')
		await expect(modal).toHaveCount(0)

		// Tab to the title and press Enter.
		await tile.getByRole('button').focus()
		await page.keyboard.press('Enter')
		await expect(modal).toBeVisible({ timeout: 15_000 })
		await expect(modal).toContainText(TITLES[0])
	} finally {
		await context.close()
	}
})

// @e2e announcements::cards-without-a-picture-band
test('with cardMedia false no card has a picture band; the chip sits above the title and the day under the lede', async ({
	browser,
}) => {
	const dash = await cardsDashboard('Kaarten zonder band', {
		display: 'cards',
		category: CATEGORY,
		cardMedia: false,
	})
	await activateFor(dash.uuid)
	const { context, page } = await loginAs(
		browser,
		member!.username,
		member!.password,
	)
	try {
		await installBundleOverride(context)
		await openWorkspace(page)
		const tiles = page.locator(
			'[data-test="announcements-cards"] [data-test="announcement-tile"]',
		)
		await expect(tiles).toHaveCount(3, { timeout: 30_000 })
		await expect(page.locator('.announcements-widget__card-media')).toHaveCount(
			0,
		)

		const tile = tiles.filter({ hasText: TITLES[1] })
		const chip = tile.locator('.announcements-widget__card-chip--inline')
		await expect(chip).toContainText(CATEGORY)
		const meta = tile.locator('[data-test="announcement-card-meta"]')
		await expect(meta).toHaveCount(1)
		await expect(meta).not.toHaveText('')

		// Order in the body: chip, title, lede, then the day.
		const y = async (selector: string) =>
			(await tile.locator(selector).first().boundingBox())!.y
		const chipY = await y('.announcements-widget__card-chip--inline')
		const titleY = await y('.announcements-widget__card-title')
		const ledeY = await y('.announcements-widget__card-lede')
		const metaY = await y('[data-test="announcement-card-meta"]')
		expect(chipY).toBeLessThan(titleY)
		expect(titleY).toBeLessThan(ledeY)
		expect(ledeY).toBeLessThan(metaY)
	} finally {
		await context.close()
	}
})
