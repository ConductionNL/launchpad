/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The dashboard's subline and a launcher tile look the same in the first
 * paint and after load (REVIEW-LAUNCHPAD 61, boards LpLoading and
 * LpLoadingPartial): the server prints the subline complete, the kind chip with
 * its icon included, and a tile waits as one block the size of the tile, not
 * a grid of small squares.
 *
 * Runs against a live instance; it creates one dashboard and removes it.
 *
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-the-page-header-as-text-req-fps-001
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-page-takes-over-without-a-layout-shift-req-fps-003
 */

import type { APIRequestContext, Page } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, test } from '@playwright/test'
import {
	clearSeededWidgets,
	removeSeededDashboard,
	seedActiveDashboard,
	setTitleWidget,
} from './support/dashboardFixture.ts'
import { adminContext, API } from './support/principals.ts'

const ADMIN = {
	user: process.env.NC_ADMIN_USER ?? 'admin',
	pass: process.env.NC_ADMIN_PASS ?? 'admin',
}
const BUNDLE = /\/apps\/launchpad\/js\//

type Box = { x: number; y: number; w: number; h: number }

let admin: APIRequestContext
let dashboard: SeededDashboard | null = null
let tileId = 0

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)

test.beforeAll(async () => {
	admin = await adminContext()
	dashboard = await seedActiveDashboard(admin, `E2E Loading tiles ${Date.now()}`)
	await clearSeededWidgets(admin, dashboard.id)
	// The subline of REQ-DPD-001 is the title widget's in description mode (REQ-TTL-005).
	await setTitleWidget(admin, dashboard.id, { subline: 'description' })
	const res = await admin.post(`${API}/dashboard/${dashboard.id}/widgets`, {
		data: { widgetId: 'tile', gridX: 0, gridY: 0, gridWidth: 4, gridHeight: 3 },
	})
	expect(res.status(), await res.text()).toBeLessThan(300)
	const body = await res.json()
	tileId = Number((body.data ?? body).id)
})

test.afterAll(async () => {
	await removeSeededDashboard(admin, dashboard)
	await admin.dispose()
})

/**
 * A box relative to the page's top left.
 *
 * @param page The page.
 * @param selector The element.
 * @return The box, or null when the element is not there.
 */
async function boxOf(page: Page, selector: string): Promise<Box | null> {
	return page.evaluate((sel) => {
		const element = document.querySelector(sel)
		if (!element) {
			return null
		}
		const box = element.getBoundingClientRect()
		return { x: box.x, y: box.y, w: box.width, h: box.height }
	}, selector)
}

/**
 * Text as one line, whatever boxes it sits in.
 *
 * @param text The text.
 * @return The text with its whitespace collapsed.
 */
function oneLine(text: string): string {
	return text.replace(/\s+/g, ' ').trim()
}

test('the subline and a launcher tile are the same at first paint and after load', async ({
	page,
}) => {
	await page
		.context()
		.setHTTPCredentials({ username: ADMIN.user, password: ADMIN.pass })
	await page.setViewportSize({ width: 1440, height: 900 })

	// The first paint alone: the app's scripts never arrive.
	await page.route(BUNDLE, (route) => route.abort())
	await page.goto('/index.php/apps/launchpad/')
	const shell = page.locator('#launchpad-first-paint')
	await expect(shell.locator('.lp-fp__f--tt .lp-fp__tx')).toHaveText(
		/^\s*Personal dashboard · opens first\s+Last changed /,
	)
	const shellText = oneLine(
		await shell.locator('.lp-fp__f--tt .lp-fp__tx').innerText(),
	)
	const shellTitle = await boxOf(page, '#launchpad-first-paint .lp-fp__f--tt h1')
	const shellLine = await boxOf(
		page,
		'#launchpad-first-paint .lp-fp__f--tt .lp-fp__tx',
	)

	const frame = shell.locator(`[data-placement-id="${tileId}"]`)
	await expect(frame.locator('.cn-widget-placeholder')).toHaveAttribute(
		'data-shape',
		'block',
	)
	await expect(frame.locator('.cn-widget-placeholder__tile')).toHaveCount(0)
	const shellTile = await boxOf(
		page,
		`#launchpad-first-paint [data-placement-id="${tileId}"] .lp-fp__d`,
	)
	const shellBlock = await boxOf(
		page,
		`#launchpad-first-paint [data-placement-id="${tileId}"] .cn-widget-placeholder__block`,
	)
	expect(shellTile && shellBlock).toBeTruthy()
	// One block the size of the tile.
	for (const key of ['x', 'y', 'w', 'h'] as const) {
		expect(
			Math.abs(shellTile![key] - shellBlock![key]),
			`block ${key}`,
		).toBeLessThanOrEqual(1)
	}

	// The mounted page.
	await page.unroute(BUNDLE)
	await page.goto('/index.php/apps/launchpad/')
	await expect(page.locator('#launchpad-first-paint')).toHaveCount(0, {
		timeout: 30_000,
	})
	const meta = page.getByTestId('title-widget-subline')
	await expect(meta).toBeVisible()
	expect(oneLine(await meta.innerText())).toBe(shellText)

	const pairs: Array<[string, Box | null, string]> = [
		['title', shellTitle, '[data-testid="title-widget-title"]'],
		['subline', shellLine, '[data-testid="title-widget-subline"]'],
		// A tile placement renders TileWidget straight in its grid cell, without
		// the widget wrapper and its widget-placement test id.
		[
			'tile',
			shellTile,
			`#app-content-vue .launchpad-grid-item[data-placement-id="${tileId}"] .tile-widget`,
		],
	]
	for (const [name, before, selector] of pairs) {
		// The grid mounts its widgets after the title: wait for each box.
		await expect(page.locator(selector), `${name} after load`).toBeVisible()
		const after = await boxOf(page, selector)
		expect(before, `${name} in the first paint`).not.toBeNull()
		expect(after, `${name} after load`).not.toBeNull()
		for (const key of ['x', 'y', 'w', 'h'] as const) {
			expect(
				Math.abs(before![key] - after![key]),
				`${name} ${key}: first paint ${before![key]}, loaded ${after![key]}`,
			).toBeLessThanOrEqual(1)
		}
	}
})
