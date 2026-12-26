/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A publication is a version (publication-is-a-version): a save makes a draft
 * that colleagues do not see, Publish now moves them onto it, a schedule
 * shows on the bar, a member who may change but not publish sees the bar
 * without buttons, the Versions tab marks Published and Draft, View this
 * version opens the page read-only, Restore makes a draft and Back writes
 * nothing, and kiosk and public share show the published version only.
 *
 * The owner is the admin; Jan reads the dashboard and Eva may change it.
 *
 * @e2e openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md
 * @e2e openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'
import type { Principal } from './support/principals.ts'

import { expect, request, test } from '@playwright/test'
import { loginAs } from './fixtures/secondary-user.ts'
import { BASE_URL } from './support/baseUrl.ts'
import { clearSeededWidgets } from './support/dashboardFixture.ts'
import {
	adminContext,
	API,
	createPrincipal,
	removePrincipal,
} from './support/principals.ts'

const APP = '/index.php/apps/launchpad'
const STAMP = Date.now().toString(36)
const LOGGED_OUT = { cookies: [], origins: [] }
const BAR = '[data-testid="draft-bar"]'
const VIEW_BAR = '[data-testid="version-view-bar"]'

let admin: APIRequestContext
let jan: Principal
let eva: Principal
let dash = { id: 0, uuid: '', slug: '' }
let first = 0
let second = 0
let playlistId = 0
let kioskToken = ''
let shareToken = ''

/**
 * Place a text widget and answer its id.
 *
 * @param text The widget's text.
 * @return The placement id.
 */
async function place(text: string): Promise<number> {
	const res = await admin.post(`${API}/dashboard/${dash.id}/widgets`, {
		data: {
			widgetId: 'text',
			gridX: 0,
			gridY: 0,
			gridWidth: 4,
			gridHeight: 2,
			content: { text },
		},
	})
	expect(res.status(), await res.text()).toBeLessThan(300)
	const body = await res.json()
	return Number(body.id ?? body.data?.id ?? body.placement?.id)
}

/**
 * Save the dashboard settings, which makes a version (REQ-VERS-010).
 *
 * @param description The new description.
 */
async function save(description: string): Promise<void> {
	const res = await admin.put(`${API}/dashboard/${dash.id}`, {
		data: { description },
	})
	expect(res.status(), await res.text()).toBeLessThan(300)
}

/**
 * The placement ids someone gets when opening the dashboard.
 *
 * @param api The person's API context.
 * @return The ids.
 */
async function idsFor(api: APIRequestContext): Promise<number[]> {
	const res = await api.get(`${API}/dashboard/${dash.id}`)
	expect(res.status(), await res.text()).toBe(200)
	const body = await res.json()
	const data = body.data ?? body
	return ((data.placements ?? []) as Array<{ id: number }>).map((p) =>
		Number(p.id),
	)
}

/**
 * The versions with their state, newest first.
 *
 * @return The rows.
 */
async function versions(): Promise<
	Array<{ versionNumber: number; state: string; note?: string }>
> {
	const res = await admin.get(`${API}/dashboards/${dash.uuid}/versions`)
	expect(res.status(), await res.text()).toBe(200)
	const body = await res.json()
	return (body.data ?? body).versions
}

/**
 * Open the dashboard as its owner.
 *
 * @param page The page.
 * @param query An address query, such as `?version=2`.
 */
async function openAsOwner(page: Page, query = ''): Promise<void> {
	await page.goto(`${APP}/${dash.slug}${query}`, { waitUntil: 'domcontentloaded' })
	await expect(
		page.locator(
			`[data-testid="launchpad-dashboard-region"][data-dashboard-uuid="${dash.uuid}"]`,
		),
	).toBeVisible({ timeout: 30_000 })
}

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)

test.beforeAll(async () => {
	admin = await adminContext()
	jan = await createPrincipal(admin, 'e2e-pub-jan')
	eva = await createPrincipal(admin, 'e2e-pub-eva')

	const created = await admin.post(`${API}/dashboard`, {
		data: { name: `E2E Publicatie ${STAMP}` },
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	const body = await created.json()
	const row = body.dashboard ?? body.data?.dashboard ?? body
	dash = { id: Number(row.id), uuid: String(row.uuid), slug: String(row.slug) }
	await clearSeededWidgets(admin, dash.id)
	first = await place(`Eerste ${STAMP}`)

	const shares = await admin.put(`${API}/dashboard/${dash.id}/shares`, {
		data: {
			shares: [
				{
					shareType: 'user',
					shareWith: jan.username,
					permissionLevel: 'view_only',
				},
				{
					shareType: 'user',
					shareWith: eva.username,
					permissionLevel: 'full',
				},
			],
		},
	})
	expect(shares.status(), await shares.text()).toBeLessThan(300)
	await save('Gepubliceerd')
	const published = await admin.post(`${API}/dashboards/${dash.uuid}/publish`)
	expect(published.status(), await published.text()).toBeLessThan(300)

	const playlist = await admin.post(`${API}/kiosk/playlists`, {
		data: {
			name: `E2E Publicatie ${STAMP}`,
			entries: [{ dashboardUuid: dash.uuid, dwellSeconds: 60 }],
			refreshSeconds: 300,
		},
	})
	expect(playlist.status(), await playlist.text()).toBe(201)
	const list = await playlist.json()
	playlistId = Number(list.id)
	kioskToken = String(list.token)
	const share = await admin.post(`${API}/dashboards/${dash.uuid}/public-share`, {
		data: { expiresAt: '2099-12-31T23:59:59Z' },
	})
	expect(share.status(), await share.text()).toBe(201)
	shareToken = String((await share.json()).token)
})

test.afterAll(async () => {
	if (!admin) {
		return
	}
	if (playlistId !== 0) {
		await admin
			.delete(`${API}/kiosk/playlists/${playlistId}`)
			.catch(() => undefined)
	}
	if (dash.id !== 0) {
		await admin.delete(`${API}/dashboard/${dash.id}`).catch(() => undefined)
	}
	for (const person of [jan, eva]) {
		if (person) {
			await removePrincipal(admin, person.username).catch(() => undefined)
			await person.api.dispose()
		}
	}
	await admin.dispose()
})

// @e2e dashboards::a-save-makes-a-draft-not-a-publication
// @e2e dashboards::colleague-keeps-the-published-layout
// @e2e dashboards::bar-for-a-publisher
test('a save leaves colleagues on the published version and shows the draft bar', async ({
	page,
}) => {
	second = await place(`Tweede ${STAMP}`)
	await save('Concept')

	const seen = await idsFor(jan.api)
	expect(seen, 'CONTROL: Jan gets the published widget').toContain(first)
	expect(seen, 'a draft widget must not reach a reader').not.toContain(second)

	await openAsOwner(page)
	await expect(page.locator(BAR)).toBeVisible()
	await expect(page.locator(BAR)).toHaveAttribute('data-situation', 'publisher')
	await expect(page.getByTestId('draft-bar-publish')).toBeVisible()
	await expect(
		page.locator(`${BAR} .notecard.notecard--warning`),
		'the bar is the shared warning notice',
	).toBeVisible()
	await page
		.locator(BAR)
		.screenshot({ path: test.info().outputPath('draft-bar-publisher.png') })
})

// @e2e dashboards::viewing-the-published-version
test('View published version on the bar opens the published version read-only', async ({
	page,
}) => {
	await openAsOwner(page)
	await page.getByTestId('draft-bar-view-published').click()
	await expect(page.locator(VIEW_BAR)).toBeVisible()
	await expect(
		page.locator(`${VIEW_BAR} .notecard.notecard--info`),
		'the version bar is the shared info notice',
	).toBeVisible()
	await page
		.locator(VIEW_BAR)
		.screenshot({ path: test.info().outputPath('version-view-bar.png') })
	await expect(page).toHaveURL(/[?&]version=\d+/)
	await page.getByTestId('version-view-back').click()
	await expect(page.locator(VIEW_BAR)).toHaveCount(0)
})

// @e2e dashboards::a-member-saves-but-cannot-publish
test('a member who may change but not publish sees the bar without buttons', async ({
	browser,
}) => {
	const { context, page } = await loginAs(browser, eva.username, eva.password)
	try {
		await page.goto(`${APP}/${dash.slug}`, { waitUntil: 'domcontentloaded' })
		await expect(page.locator(BAR)).toBeVisible({ timeout: 30_000 })
		await expect(page.locator(BAR)).toHaveAttribute('data-situation', 'editor')
		await expect(page.getByTestId('draft-bar-publish')).toHaveCount(0)
		await expect(page.getByTestId('draft-bar-schedule')).toHaveCount(0)
	} finally {
		await context.close()
	}
})

// @e2e dashboards::kiosk-share-and-embed
test('kiosk and public share show the published version only', async () => {
	const visitor = await request.newContext({
		baseURL: BASE_URL,
		storageState: LOGGED_OUT,
	})
	try {
		const shared = await visitor.get(`${APP}/s/${shareToken}/data`)
		expect(shared.status(), await shared.text()).toBe(200)
		const sharedIds = ((await shared.json()).placements ?? []).map(
			(p: { id: number }) => Number(p.id),
		)
		expect(sharedIds, 'CONTROL: the share shows the published widget').toContain(
			first,
		)
		expect(sharedIds).not.toContain(second)

		const kiosk = await visitor.get(`${APP}/kiosk/${kioskToken}`, {
			headers: { Accept: 'application/json' },
		})
		expect(kiosk.status(), await kiosk.text()).toBe(200)
		const text = await kiosk.text()
		expect(text, 'CONTROL: the kiosk shows the published widget').toContain(
			`Eerste ${STAMP}`,
		)
		expect(text).not.toContain(`Tweede ${STAMP}`)
	} finally {
		await visitor.dispose()
	}
})

// @e2e dashboard-versioning::owner-opens-the-history
test('the Versions tab marks the published version and the draft', async () => {
	const rows = await versions()
	expect(rows[0].state).toBe('draft')
	expect(rows.some((row) => row.state === 'published')).toBe(true)
})

// @e2e dashboard-versioning::a-reader-may-not-view-versions
test('a reader gets 403 on a version and no version bar', async ({ browser }) => {
	const refused = await jan.api.get(`${API}/dashboards/${dash.uuid}/versions/1`)
	expect(refused.status()).toBe(403)

	const { context, page } = await loginAs(browser, jan.username, jan.password)
	try {
		await page.goto(`${APP}/${dash.slug}?version=1`, {
			waitUntil: 'domcontentloaded',
		})
		await expect(
			page.locator('[data-testid="launchpad-dashboard-region"]'),
		).toBeVisible({ timeout: 30_000 })
		await expect(page.locator(VIEW_BAR)).toHaveCount(0)
	} finally {
		await context.close()
	}
})

// @e2e dashboards::goes-live-on-monday
test('a schedule shows the scheduled bar', async ({ page }) => {
	const monday = new Date(Date.now() + 3 * 24 * 3600 * 1000).toISOString()
	const res = await admin.post(`${API}/dashboards/${dash.uuid}/schedule`, {
		data: { publishAt: monday },
	})
	expect(res.status(), await res.text()).toBeLessThan(300)

	await openAsOwner(page)
	await expect(page.locator(BAR)).toHaveAttribute('data-situation', 'scheduled')
	await expect(
		page.locator(`${BAR} .notecard.notecard--info`),
		'a scheduled draft is the shared info notice',
	).toBeVisible()
	expect(await idsFor(jan.api), 'a scheduled draft is not live yet').not.toContain(
		second,
	)
})

// @e2e dashboards::cancel-the-schedule
test('cancelling the schedule leaves a plain draft', async ({ page }) => {
	const res = await admin.delete(`${API}/dashboards/${dash.uuid}/schedule`)
	expect(res.status(), await res.text()).toBeLessThan(300)
	await openAsOwner(page)
	await expect(page.locator(BAR)).toHaveAttribute('data-situation', 'publisher')
})

// @e2e dashboards::publishing-points-at-the-draft
test('Publish now moves colleagues onto the draft', async ({ page }) => {
	await openAsOwner(page)
	await page.getByTestId('draft-bar-publish').click()
	await expect(page.locator(BAR)).toHaveCount(0, { timeout: 15_000 })

	expect(
		await idsFor(jan.api),
		'Jan now gets the widget the draft added',
	).toContain(second)
})

// @e2e dashboard-versioning::view-restore-from-the-bar-back
// @e2e dashboard-versioning::restore-last-weeks-layout
test('View this version opens it read-only, Back writes nothing, Restore makes a draft', async ({
	page,
}) => {
	await save('Nog een concept')
	const before = await versions()
	const published = before.find((row) => row.state === 'published')!
	const older = before[before.length - 1]
	expect(
		older.versionNumber,
		'CONTROL: an older version than the published one',
	).toBeLessThan(published.versionNumber)

	await openAsOwner(page, `?version=${older.versionNumber}`)
	await expect(page.locator(VIEW_BAR)).toBeVisible({ timeout: 30_000 })
	await expect(page.locator(BAR)).toHaveCount(0)
	await page.getByTestId('version-view-back').click()
	await expect(page.locator(VIEW_BAR)).toHaveCount(0)
	expect((await versions()).length, 'Back writes nothing').toBe(before.length)

	await page.goto(`${APP}/${dash.slug}?version=${older.versionNumber}`, {
		waitUntil: 'domcontentloaded',
	})
	await expect(page.locator(VIEW_BAR)).toBeVisible({ timeout: 30_000 })
	await page.getByTestId('version-view-restore').click()
	await page.getByTestId('restore-version-confirm').click()
	await expect(page.locator(VIEW_BAR)).toHaveCount(0)
	await expect(page.locator(BAR)).toBeVisible()

	const after = await versions()
	expect(after[0].note).toBe(`Restored version ${older.versionNumber}`)
	expect(after[0].state).toBe('draft')
	expect(
		after.find((row) => row.state === 'published')?.versionNumber,
		'the published version stays',
	).toBe(published.versionNumber)
})
