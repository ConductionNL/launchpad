/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Where the kiosk playlist is (REQ-KIOSKUI-003 as kiosk-looks-like-the-dashboard
 * changed it, board LpKiosk): a two-dashboard playlist shows two dots in the
 * bottom right corner, the first one current, then the second once the first
 * dwell time is over; no position text and no countdown anywhere; a playlist
 * of one dashboard shows no dots.
 *
 * Written from the change's scenarios; it runs in the nightly against a
 * live instance.
 *
 * @e2e openspec/changes/kiosk-looks-like-the-dashboard/specs/dashboard-kiosk-mode/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { adminContext, API } from './support/principals.ts'

const APP = '/index.php/apps/launchpad'
const PLAYLISTS = `${API}/kiosk/playlists`
const STAMP = Date.now()
/** The shortest dwell time a playlist entry takes, in seconds (KioskService::DWELL_MIN). */
const DWELL = 10

/** A logged-out browser: no cookies, no local storage. */
const LOGGED_OUT = { cookies: [], origins: [] }

let admin: APIRequestContext
const dashboards: number[] = []
const playlists: number[] = []

/**
 * Create a dashboard and answer its uuid.
 *
 * @param label The dashboard label.
 * @return The uuid.
 */
async function createDashboard(label: string): Promise<string> {
	const name = `E2E Positie ${label} ${STAMP}`
	const created = await admin.post(`${API}/dashboard`, {
		data: { name, slug: name.toLowerCase().replace(/[^a-z0-9]+/g, '-') },
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	const body = await created.json()
	const dash = body.dashboard ?? body.data?.dashboard ?? body
	dashboards.push(Number(dash.id))
	return String(dash.uuid)
}

/**
 * Create a playlist and answer its token.
 *
 * @param name The playlist name.
 * @param uuids The dashboards, in order.
 * @return The token.
 */
async function createPlaylist(name: string, uuids: string[]): Promise<string> {
	const res = await admin.post(PLAYLISTS, {
		data: {
			name: `${name} ${STAMP}`,
			entries: uuids.map((dashboardUuid) => ({ dashboardUuid, dwellSeconds: DWELL })),
			refreshSeconds: 300,
		},
	})
	expect(res.status(), await res.text()).toBe(201)
	const playlist = await res.json()
	playlists.push(Number(playlist.id))
	return String(playlist.token)
}

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)

let twoToken = ''
let oneToken = ''

test.beforeAll(async () => {
	admin = await adminContext()
	const first = await createDashboard('Eerste')
	const second = await createDashboard('Tweede')
	twoToken = await createPlaylist('E2E Positie twee', [first, second])
	oneToken = await createPlaylist('E2E Positie een', [first])
})

test.afterAll(async () => {
	for (const id of playlists) {
		await admin.delete(`${PLAYLISTS}/${id}`)
	}
	for (const id of dashboards.reverse()) {
		await admin.delete(`${API}/dashboard/${id}`)
	}
	await admin.dispose()
})

/**
 * Which dot is current (0-based), or -1 when none is.
 *
 * @param page The screen.
 * @return The index of the current dot.
 */
async function currentDot(page: Page): Promise<number> {
	return page.getByTestId('kiosk-dot').evaluateAll((dots) =>
		dots.findIndex((dot) => dot.classList.contains('kiosk-player__dot--current')),
	)
}

// @e2e dashboard-kiosk-mode::the-canteen-screen
test('a two-dashboard playlist shows two dots, the current one moving on, and no text', async ({ browser }) => {
	const context = await browser.newContext({ storageState: LOGGED_OUT })
	const page = await context.newPage()
	try {
		await page.goto(`${APP}/kiosk/${twoToken}`)
		const dots = page.getByTestId('kiosk-dots')
		await expect(page.getByTestId('kiosk-dot')).toHaveCount(2, { timeout: 30_000 })
		await expect.poll(() => currentDot(page)).toBe(0)
		await expect(dots).toHaveAttribute('aria-hidden', 'true')

		// No words: the position line and its countdown are gone.
		await expect(page.getByTestId('kiosk-position')).toHaveCount(0)
		await expect(dots).toHaveText('')
		await expect(page.getByTestId('kiosk-dashboard')).not.toContainText(/\b1 (van|of) 2\b/)
		await expect(page.getByTestId('kiosk-dashboard')).not.toContainText(/(volgende over|next in) \d+ s/)

		// In the bottom right corner of the screen, and not a control.
		const box = (await dots.boundingBox())!
		const viewport = page.viewportSize()!
		expect(box.x + box.width / 2, 'right half').toBeGreaterThan(viewport.width / 2)
		expect(box.y + box.height / 2, 'bottom half').toBeGreaterThan(viewport.height / 2)
		expect(await dots.evaluate((el) => (el as HTMLElement).tabIndex)).toBe(-1)

		await expect.poll(() => currentDot(page), { timeout: (DWELL + 10) * 1000 }).toBe(1)
		await expect(page.getByTestId('kiosk-announcement')).toContainText('Tweede')
	} finally {
		await context.close()
	}
})

// @e2e dashboard-kiosk-mode::one-dashboard
//
// Absent dots alone prove nothing: a playlist that never loaded shows none
// either. The test therefore (1) shows on the same build that the dots render
// for two dashboards, so the selector is live; (2) requires the dashboard's
// own header to name the one dashboard, so its entry IS current; and (3)
// waits out a dwell time, so dots that appear on the first rotation are
// caught too.
test('a playlist of one dashboard shows no dots and no position text', async ({ browser }) => {
	const context = await browser.newContext({ storageState: LOGGED_OUT })
	const page = await context.newPage()
	try {
		await page.goto(`${APP}/kiosk/${twoToken}`)
		await expect(page.getByTestId('kiosk-dot')).toHaveCount(2, { timeout: 30_000 })

		await page.goto(`${APP}/kiosk/${oneToken}`)
		const title = page.getByTestId('kiosk-dashboard').getByRole('heading', { level: 1 })
		await expect(title).toHaveText(`E2E Positie Eerste ${STAMP}`, { timeout: 30_000 })
		await expect(page.getByTestId('kiosk-dots')).toHaveCount(0)

		await page.waitForTimeout((DWELL + 2) * 1000)
		await expect(title).toHaveText(`E2E Positie Eerste ${STAMP}`)
		await expect(page.getByTestId('kiosk-dots')).toHaveCount(0)
		await expect(page.getByTestId('kiosk-position')).toHaveCount(0)
	} finally {
		await context.close()
	}
})
