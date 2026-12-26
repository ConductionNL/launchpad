/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The announcement frame's first paint (REQ-FPS-012): the server draws the
 * first announcement the widget would list, as text (chip, title, body), and
 * keeps the frame's placeholder rows once the reader has closed the only
 * announcement of the category. The app's scripts never arrive, so what is on
 * the page is the server's shell.
 *
 * Runs against a live instance; it creates one dashboard and two
 * announcements and removes them.
 *
 * @e2e first-paint-shell::todays-announcement-card
 * @e2e first-paint-shell::the-reader-closed-the-announcement
 *
 * @spec openspec/specs/first-paint-shell/spec.md#requirement-req-fps-012
 */

import type { APIRequestContext } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, test } from '@playwright/test'
import {
	clearSeededWidgets,
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import { adminContext, API } from './support/principals.ts'

const ADMIN = {
	user: process.env.NC_ADMIN_USER ?? 'admin',
	pass: process.env.NC_ADMIN_PASS ?? 'admin',
}
const BUNDLE = /\/apps\/launchpad\/js\//
const STAMP = `${Date.now()}`
const CATEGORY = `fp${STAMP}`
const TITLE = `Parkeren bij het stadskantoor ${STAMP}`
const BODY = `De ondergrondse garage sluit om 18:00. ${STAMP}`

let admin: APIRequestContext
let dashboard: SeededDashboard | null = null
let placementId = 0
const announcements: string[] = []

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)

test.beforeAll(async () => {
	admin = await adminContext()
	dashboard = await seedActiveDashboard(admin, `E2E Announcement frame ${STAMP}`)
	await clearSeededWidgets(admin, dashboard.id)
	const placed = await admin.post(`${API}/dashboard/${dashboard.id}/widgets`, {
		data: {
			widgetId: 'announcements',
			gridX: 0,
			gridY: 0,
			gridWidth: 6,
			gridHeight: 4,
			content: {
				frame: 'announcement',
				display: 'full',
				showFilter: false,
				category: CATEGORY,
			},
		},
	})
	expect(placed.status(), await placed.text()).toBeLessThan(300)
	const body = await placed.json()
	placementId = Number((body.data ?? body).id)

	const created = await admin.post(`${API}/announcements`, {
		data: {
			kind: 'news',
			title: TITLE,
			body: BODY,
			category: CATEGORY,
			expiresAt: new Date(Date.now() + 24 * 3600 * 1000).toISOString(),
		},
	})
	expect(created.status(), await created.text()).toBe(201)
	const uuid = String((await created.json()).uuid)
	announcements.push(uuid)
	const published = await admin.post(`${API}/announcements/${uuid}/publish`)
	expect(published.status(), await published.text()).toBeLessThan(300)
})

test.afterAll(async () => {
	for (const uuid of announcements) {
		await admin.delete(`${API}/announcements/${uuid}`)
	}
	await removeSeededDashboard(admin, dashboard)
	await admin.dispose()
})

test("today's announcement card is drawn by the server with its chip, title and body", async ({
	page,
}) => {
	await page
		.context()
		.setHTTPCredentials({ username: ADMIN.user, password: ADMIN.pass })
	await page.route(BUNDLE, (route) => route.abort())
	await page.goto('/index.php/apps/launchpad/')

	const frame = page.locator(
		`#launchpad-first-paint [data-placement-id="${placementId}"]`,
	)
	await expect(frame.locator('.lp-fp__ac')).toHaveText(CATEGORY)
	await expect(frame.locator('.lp-fp__at')).toHaveText(TITLE)
	await expect(frame.locator('.lp-fp__ab')).toHaveText(BODY)
	// The card replaces the placeholder rows.
	await expect(frame.locator('.cn-widget-placeholder')).toHaveCount(0)
})

test('an announcement the reader closed leaves the frame on its placeholder rows', async ({
	page,
}) => {
	const closed = await admin.post(
		`${API}/announcements/${announcements[0]}/confirm`,
		{
			data: { via: 'x' },
		},
	)
	expect(closed.status(), await closed.text()).toBeLessThan(300)

	await page
		.context()
		.setHTTPCredentials({ username: ADMIN.user, password: ADMIN.pass })
	await page.route(BUNDLE, (route) => route.abort())
	await page.goto('/index.php/apps/launchpad/')

	const frame = page.locator(
		`#launchpad-first-paint [data-placement-id="${placementId}"]`,
	)
	await expect(frame.locator('.cn-widget-placeholder')).toHaveCount(1)
	await expect(frame.locator('.lp-fp__at')).toHaveCount(0)
	await expect(page.locator('#launchpad-first-paint')).not.toContainText(TITLE)
})
