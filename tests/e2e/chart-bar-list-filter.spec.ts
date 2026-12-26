/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A bar-list chart drawn as a filter list, as board LpDemoDrilldown draws
 * Provincies, Gemeenten, Status and Wijken (nextcloud-vue change
 * chart-bar-list-filter, its live check): a total line over the rows that
 * sums every group even when the list is cut, rows 32px tall with 150px
 * labels and 18px bars, the chosen row bold with a darker bar and no ring,
 * and the caption under a rule at the card's foot.
 *
 * Seeds its own OpenRegister register (45 meldingen over six provinces), so
 * it needs OpenRegister enabled on the instance.
 *
 *   @e2e chart-presets::a-cut-filter-list-still-totals-every-group
 *   @e2e chart-presets::the-chosen-row-is-bold-with-a-darker-bar-and-no-ring
 */

import type { APIRequestContext } from '@playwright/test'
import type { Placement } from './support/widgetPlacements.ts'

import { expect, test } from '@playwright/test'
import { clearSeededWidgets } from './support/dashboardFixture.ts'
import {
	adminApi,
	gridItem,
	LP_API,
	openWorkspace,
	Seeds,
} from './support/widgetPlacements.ts'

const OR_API = '/index.php/apps/openregister/api'
const STAMP = Date.now().toString(36)
const REGISTER = `meldingen-${STAMP}`
const SCHEMA = `melding-${STAMP}`
const PROVINCES: Record<string, number> = {
	'Noord-Holland': 14,
	'Zuid-Holland': 12,
	Utrecht: 8,
	Gelderland: 6,
	Groningen: 3,
	Zeeland: 2,
}
const ROW = '[data-testid="cn-chart-widget-bar-row"]'

let api: APIRequestContext
let seeds: Seeds
let chart: Placement
let schemaId = 0
let registerId = 0

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)

test.beforeAll(async () => {
	api = await adminApi()
	seeds = new Seeds(api)

	const schema = await api.post(`${OR_API}/schemas`, {
		data: {
			title: 'Melding',
			slug: SCHEMA,
			properties: {
				provincie: { type: 'string' },
				status: { type: 'string' },
			},
		},
	})
	expect(schema.status(), await schema.text()).toBeLessThan(300)
	schemaId = Number((await schema.json()).id)
	const register = await api.post(`${OR_API}/registers`, {
		data: { title: 'Meldingen', slug: REGISTER, schemas: [schemaId] },
	})
	expect(register.status(), await register.text()).toBeLessThan(300)
	registerId = Number((await register.json()).id)
	for (const [provincie, count] of Object.entries(PROVINCES)) {
		for (let i = 0; i < count; i++) {
			const made = await api.post(`${OR_API}/objects/${REGISTER}/${SCHEMA}`, {
				data: { provincie, status: 'Nieuw' },
			})
			expect(made.status(), await made.text()).toBeLessThan(300)
		}
	}

	const dash = await seeds.dashboard(`Bar list filter ${STAMP}`)
	await clearSeededWidgets(api, dash.id)
	chart = await seeds.widget(dash, {
		widgetId: 'chart',
		gridX: 0,
		gridY: 0,
		gridWidth: 6,
		gridHeight: 5,
		content: {
			chartKind: 'bar-list',
			barListFilter: true,
			barListTotal: 'Totaal {total} meldingen',
			footnote: 'Klik op een provincie.',
			dataSource: {
				register: REGISTER,
				schema: SCHEMA,
				groupBy: { field: 'provincie', sort: 'desc', limit: 4 },
			},
			publishes: [{ dimension: 'provincie', fromField: 'provincie' }],
		},
	})
	const titled = await api.put(`${LP_API}/widgets/${chart.id}`, {
		data: { customTitle: 'Provincies' },
	})
	expect(titled.status(), await titled.text()).toBeLessThan(300)
})

test.afterAll(async () => {
	if (registerId) {
		await api.delete(`${OR_API}/registers/${registerId}`)
	}
	if (schemaId) {
		await api.delete(`${OR_API}/schemas/${schemaId}`)
	}
	await seeds?.cleanup()
})

// @e2e chart-presets::a-cut-filter-list-still-totals-every-group
test('the filter list draws the board: total over every group, 32px rows, 150px labels, 18px bars, ruled caption', async ({
	page,
}) => {
	await page.setViewportSize({ width: 1440, height: 900 })
	await openWorkspace(page, chart.id)
	const cell = gridItem(page, chart.id)
	const rows = cell.locator(ROW)
	await expect(rows.first()).toBeVisible({ timeout: 60_000 })

	// The list is cut after four groups; the total still counts all six.
	await expect(rows).toHaveCount(4)
	const total = cell.locator('[data-testid="cn-chart-widget-bar-total"]')
	await expect(total).toHaveText(/Totaal\s*45\s*meldingen/)
	await expect(total.locator('strong')).toHaveText('45')

	const line = cell.locator('.cn-chart-widget__bar-line').first()
	expect(Math.round((await line.boundingBox())!.height), 'row height').toBe(32)
	expect(
		Math.round(
			(await cell
				.locator('.cn-chart-widget__bar-label')
				.first()
				.boundingBox())!.width,
		),
		'label width',
	).toBe(150)
	expect(
		Math.round(
			(await cell
				.locator('.cn-chart-widget__bar-track')
				.first()
				.boundingBox())!.height,
		),
		'bar height',
	).toBe(18)

	const caption = cell.locator('.cn-chart-widget__footnote--ruled')
	await expect(caption).toHaveText('Klik op een provincie.')
	expect(await caption.evaluate((el) => getComputedStyle(el).borderTopWidth)).toBe(
		'1px',
	)
	// The caption stands at the card's foot, under the rows.
	const lastRow = (await rows.last().boundingBox())!
	expect((await caption.boundingBox())!.y).toBeGreaterThanOrEqual(
		lastRow.y + lastRow.height,
	)
})

// @e2e chart-presets::the-chosen-row-is-bold-with-a-darker-bar-and-no-ring
test('the chosen row is bold with a darker bar and no ring', async ({ page }) => {
	await page.setViewportSize({ width: 1440, height: 900 })
	await openWorkspace(page, chart.id)
	const cell = gridItem(page, chart.id)
	await expect(cell.locator(ROW).first()).toBeVisible({ timeout: 60_000 })

	const first = cell.locator('.cn-chart-widget__bar-line').first()
	const before = await first
		.locator('.cn-chart-widget__bar-fill')
		.evaluate((el) => getComputedStyle(el).backgroundColor)
	await first.click()
	await expect(first).toHaveClass(/cn-chart-widget__bar-line--selected/, {
		timeout: 15_000,
	})
	const style = await first.evaluate((el) => ({
		weight: getComputedStyle(el).fontWeight,
		shadow: getComputedStyle(el).boxShadow,
	}))
	expect(style.weight).toBe('700')
	expect(style.shadow).toBe('none')
	const after = await first
		.locator('.cn-chart-widget__bar-fill')
		.evaluate((el) => getComputedStyle(el).backgroundColor)
	expect(after, 'darker bar').not.toBe(before)
})
