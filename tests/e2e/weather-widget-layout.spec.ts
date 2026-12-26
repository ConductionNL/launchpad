/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The weather widget's two layouts (clock-weather-widgets, REQ-WEATHER-005):
 * a placement without `layout` draws the reading as the centred column
 * (location above the temperature, centred in the card), and one with
 * `layout: "row"` puts the icon at the start of the card, the location above
 * the temperature, and the condition on the temperature's own line.
 *
 * The server's reading is answered in the browser, so no weather provider is
 * needed: the specs under test are about how a reading is drawn.
 *
 * Gate-19 @e2e traceability:
 *   @e2e clock-weather-widgets::default
 *   @e2e clock-weather-widgets::weather-on-the-today-page
 *
 * @spec openspec/specs/clock-weather-widgets/spec.md
 */

import type { APIRequestContext } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, test } from '@playwright/test'
import { ensureDefaultWidgetRestriction } from './fixtures/role-feature-permissions.ts'
import {
	clearSeededWidgets,
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import { apiAs } from './support/filesWidget.ts'

const API = '/index.php/apps/launchpad/api'

let api: APIRequestContext
let dashboard: SeededDashboard | null = null
let restoreWidgetRestriction: (() => Promise<void>) | null = null
const ids: Record<string, number> = {}

test.describe.configure({ timeout: 120_000 })

/**
 * Put a weather placement on the dashboard.
 *
 * @param key The name the id is kept under.
 * @param row The grid row.
 * @param content The placement content.
 */
async function place(
	key: string,
	row: number,
	content: Record<string, unknown>,
): Promise<void> {
	const res = await api.post(`${API}/dashboard/${dashboard!.id}/widgets`, {
		data: {
			widgetId: 'weather',
			gridX: 0,
			gridY: row * 4,
			gridWidth: 4,
			gridHeight: 4,
			content,
		},
	})
	expect(res.status(), await res.text()).toBeLessThan(300)
	const body = await res.json()
	ids[key] = Number(
		body.widget?.id ?? body.placement?.id ?? body.data?.id ?? body.id,
	)
	expect(ids[key]).toBeGreaterThan(0)
}

test.beforeAll(async () => {
	restoreWidgetRestriction = await ensureDefaultWidgetRestriction()
	api = await apiAs()
	dashboard = await seedActiveDashboard(api, `E2E Weather layout ${Date.now()}`)
	await clearSeededWidgets(api, dashboard.id)
	await place('column', 0, { location: 'Zuiddrecht' })
	await place('row', 1, { location: 'Zuiddrecht', layout: 'row' })
})

test.afterAll(async () => {
	await removeSeededDashboard(api, dashboard)
	await api.dispose()
	await restoreWidgetRestriction?.()
})

/**
 * The workspace page without the weather readings it carries (#4515): the
 * page then asks /api/weather/{id} itself and meets the reading below.
 *
 * @param html The page as the server sent it.
 * @return The page.
 */
function withoutCarriedWeather(html: string): string {
	return html.replace(
		/(id="initial-state-launchpad-workspaceApiReads" value=")([^"]*)(")/,
		(whole, before: string, value: string, after: string) => {
			const reads = JSON.parse(Buffer.from(value, 'base64').toString('utf8'))
			if (!Array.isArray(reads)) {
				return whole
			}
			const kept = reads.filter(
				(read) => !String(read?.path ?? '').startsWith('/api/weather/'),
			)
			return (
				before
				+ Buffer.from(JSON.stringify(kept), 'utf8').toString('base64')
				+ after
			)
		},
	)
}

test.beforeEach(async ({ page }) => {
	// The server reads the weather while it renders the page and carries the
	// answer; this instance has no provider, so drop that answer.
	await page.route(
		(url) => /\/apps\/launchpad\/?$/.test(url.pathname),
		async (route) => {
			if (route.request().resourceType() !== 'document') {
				await route.fallback()
				return
			}
			const response = await route.fetch()
			await route.fulfill({
				response,
				body: withoutCarriedWeather(await response.text()),
			})
		},
	)
	// The reading for Zuiddrecht is -1 °C, clear.
	await page.route('**/apps/launchpad/api/weather/*', (route) =>
		route.fulfill({
			status: 200,
			contentType: 'application/json',
			body: JSON.stringify({
				location: 'Zuiddrecht',
				tempValue: -1,
				units: 'metric',
				condition: 'clear',
				conditionText: 'Clear',
			}),
		}),
	)
	await page.setViewportSize({ width: 1400, height: 1000 })
})

// @e2e clock-weather-widgets::default
test('a weather placement without a layout draws the centred column', async ({
	page,
}) => {
	await page.goto('/index.php/apps/launchpad/')
	const cell = page.locator(`[data-placement-id="${ids.column}"]`)
	const reading = cell.locator('.weather-widget__reading')
	await expect(reading).toBeVisible({ timeout: 30_000 })
	await expect(cell.locator('.weather-widget__reading--row')).toHaveCount(0)

	const location = await cell.locator('.weather-widget__location').boundingBox()
	const temp = await cell.locator('.weather-widget__temp').boundingBox()
	const card = await cell.boundingBox()
	expect(location!.y, 'the location stands above the temperature').toBeLessThan(
		temp!.y,
	)
	// The reading is centred in the card, not at its start.
	const centre = card!.x + card!.width / 2
	const readingBox = await reading.boundingBox()
	expect(Math.abs(readingBox!.x + readingBox!.width / 2 - centre)).toBeLessThan(24)
})

// @e2e clock-weather-widgets::weather-on-the-today-page
test('a weather placement with layout row puts the icon first, the location above the temperature and the condition beside it', async ({
	page,
}) => {
	await page.goto('/index.php/apps/launchpad/')
	const cell = page.locator(`[data-placement-id="${ids.row}"]`)
	const reading = cell.locator('.weather-widget__reading--row')
	await expect(reading).toBeVisible({ timeout: 30_000 })

	const icon = await reading.locator('.weather-widget__icon').boundingBox()
	const location = await reading.locator('.weather-widget__location').boundingBox()
	const temp = await reading.locator('.weather-widget__temp').boundingBox()
	const condition = await reading
		.locator('.weather-widget__condition-text')
		.boundingBox()
	await expect(reading.locator('.weather-widget__location')).toHaveText(
		'Zuiddrecht',
	)
	await expect(reading.locator('.weather-widget__temp')).toContainText('-1')
	await expect(reading.locator('.weather-widget__condition-text')).toHaveText(
		'Clear',
	)

	expect(icon!.x, 'the icon stands at the start of the card').toBeLessThan(
		location!.x,
	)
	expect(icon!.x + icon!.width).toBeLessThanOrEqual(temp!.x + 1)
	expect(location!.y, 'Zuiddrecht stands above the temperature').toBeLessThan(
		temp!.y,
	)
	expect(
		Math.abs(
			condition!.y + condition!.height / 2 - (temp!.y + temp!.height / 2),
		),
		'Clear stands on the temperature line',
	).toBeLessThan(12)
})
