/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A list waits in the rows it will show (REQ-FPS-010): the placement's
 * content picks the placeholder shape before its type's declaration, in the
 * shell and again in the mounted card. An attention list waits in dated rows,
 * an object list with a row mark in marked rows, an agenda in timed rows and
 * a month or week calendar in a block.
 *
 * Runs against a live instance; it creates one dashboard and removes it. The
 * placements sit below the fold, so the mounted cards still wait when the
 * page has taken over.
 *
 * @e2e first-paint-shell::vandaag-eerst-waits-in-dated-rows
 * @e2e first-paint-shell::mijn-werkvoorraad-waits-in-marked-rows
 * @e2e first-paint-shell::agenda-waits-in-timed-rows
 *
 * @spec openspec/specs/first-paint-shell/spec.md#requirement-a-list-waits-in-the-rows-it-loads-into-req-fps-010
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

/** The placements, the shape each waits in, and whether the mounted card keeps it. */
const CASES: Array<{
	name: string
	widgetId: string
	content: Record<string, unknown>
	shape: string
	id?: number
}> = [
	{
		name: 'attention list',
		widgetId: 'attention',
		content: { layout: 'list', limit: 20 },
		shape: 'dated',
	},
	{
		name: 'object list with a row mark',
		widgetId: 'object-list',
		content: { rowMark: { field: 'deadline' }, limit: 4 },
		shape: 'marked',
	},
	{
		name: 'agenda',
		widgetId: 'calendar',
		content: {},
		shape: 'timed',
	},
	{
		name: 'month calendar',
		widgetId: 'calendar',
		content: { viewMode: 'month' },
		shape: 'block',
	},
]

let admin: APIRequestContext
let dashboard: SeededDashboard | null = null

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)

test.beforeAll(async () => {
	admin = await adminContext()
	dashboard = await seedActiveDashboard(admin, `E2E Content shapes ${Date.now()}`)
	await clearSeededWidgets(admin, dashboard.id)
	for (const [index, entry] of CASES.entries()) {
		const res = await admin.post(`${API}/dashboard/${dashboard.id}/widgets`, {
			data: {
				widgetId: entry.widgetId,
				gridX: (index % 3) * 4,
				gridY: 80 + Math.floor(index / 3) * 5,
				gridWidth: 4,
				gridHeight: 4,
				content: entry.content,
			},
		})
		expect(res.status(), await res.text()).toBeLessThan(300)
		const body = await res.json()
		entry.id = Number((body.data ?? body).id)
	}
})

test.afterAll(async () => {
	await removeSeededDashboard(admin, dashboard)
	await admin.dispose()
})

test('a list waits in the shape its content asks for, in the shell and in the mounted card', async ({
	page,
}) => {
	await page
		.context()
		.setHTTPCredentials({ username: ADMIN.user, password: ADMIN.pass })

	// The shell alone: the app's scripts never arrive.
	await page.route(BUNDLE, (route) => route.abort())
	await page.goto('/index.php/apps/launchpad/')
	for (const entry of CASES) {
		await expect(
			page.locator(
				`#launchpad-first-paint [data-placement-id="${entry.id}"] .cn-widget-placeholder`,
			),
			`${entry.name} in the shell`,
		).toHaveAttribute('data-shape', entry.shape)
	}

	// The mounted page: each card waits below the fold in the same shape.
	await page.unroute(BUNDLE)
	await page.goto('/index.php/apps/launchpad/')
	for (const entry of CASES) {
		const card = page.locator(`[data-testid="widget-placement-${entry.id}"]`)
		await expect(card, `${entry.name} mounted`).toHaveCount(1, {
			timeout: 30_000,
		})
		await expect(
			card.locator('.cn-widget-placeholder'),
			`${entry.name} in the mounted card`,
		).toHaveAttribute('data-shape', entry.shape)
	}
})
