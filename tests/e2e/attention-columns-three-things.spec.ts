/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * lpvandaag-start-page REQ "Vandaag eerst is one row": three apps report
 * something that needs attention; the widget with `layout: "columns"` names
 * the number beside its heading and draws the three items side by side in one
 * row. The counts are answered in the browser, as attention-feed-states does.
 *
 * Gate-19 @e2e traceability:
 *   @e2e lpvandaag-start-page::three-things-today
 *
 * @spec openspec/specs/lpvandaag-start-page/spec.md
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
import {
	readAllowUserDashboards,
	restoreAllowUserDashboards,
	seedPlacement,
} from './support/widgets.ts'

const APP = '/index.php/apps/launchpad'
const STAMP = Date.now().toString(36)
const WIDGET = '[data-testid="attention-widget"]'
const APPS: Array<[string, string]> = [
	['dossiq', 'Dossiq'],
	['pipelinq', 'Pipelinq'],
	['decidiq', 'Decidiq'],
]

test.setTimeout(120_000)

let admin: APIRequestContext
let allowBefore: boolean | null = null
let dashboard: SeededDashboard | null = null
let placementId = 0

test.beforeAll(async () => {
	admin = await adminContext()
	allowBefore = await readAllowUserDashboards(admin)
	dashboard = await seedActiveDashboard(admin, `Vandaag eerst ${STAMP}`)
	await clearSeededWidgets(admin, dashboard.id)
	placementId = (
		await seedPlacement(admin, dashboard.id, {
			widgetId: 'attention',
			gridX: 0,
			gridY: 0,
			gridWidth: 12,
			gridHeight: 3,
			content: { title: 'Vandaag eerst', layout: 'columns', limit: 3 },
		})
	).id
	const sources = APPS.map(([appId, appName]) => ({
		appId,
		appName,
		id: 'open-cases',
		title: `${appName} cases`,
		reason: `{value} things wait in ${appName}.`,
		severity: 'warning',
		source: {
			register: `e2e-${appId}-${STAMP}`,
			schema: 'case',
			filter: { assignee: '@me' },
		},
		action: { label: `Open ${appName}`, path: '/cases' },
	}))
	const put = await admin.put(`${API}/widgets/${placementId}`, {
		data: {
			content: {
				title: 'Vandaag eerst',
				layout: 'columns',
				limit: 3,
				appSources: false,
				sources,
			},
		},
	})
	expect(put.status(), await put.text()).toBeLessThan(300)
})

test.afterAll(async () => {
	if (admin) {
		if (dashboard !== null) {
			await removeSeededDashboard(admin, dashboard).catch(() => undefined)
		}
		await restoreAllowUserDashboards(admin, allowBefore).catch(() => undefined)
		await admin.dispose()
	}
})

// @e2e lpvandaag-start-page::three-things-today
test('three apps report something: the heading counts three and the three items stand side by side', async ({
	page,
}) => {
	await page.route('**/apps/openregister/api/v1/objects/reads', async (route) => {
		const body = route.request().postDataJSON() as {
			reads: Array<{ register: string }>
		}
		const results = body.reads.map(() => ({
			status: 200,
			data: { results: [], total: 4 },
			headers: {},
		}))
		await route.fulfill({
			status: 200,
			contentType: 'application/json',
			body: JSON.stringify({ results }),
		})
	})
	// A count may also leave as a plain GET on the register's objects.
	await page.route(`**/apps/openregister/api/objects/e2e-*`, async (route) => {
		await route.fulfill({
			status: 200,
			contentType: 'application/json',
			body: JSON.stringify({ results: [], total: 4 }),
		})
	})
	await page.goto(`${APP}/`)
	const widget = page.locator(WIDGET)
	await expect(widget).toBeVisible({ timeout: 60_000 })
	await expect(widget).toHaveClass(/attention-widget--columns/)
	await expect(
		widget.getByRole('heading', { name: 'Vandaag eerst' }),
	).toBeVisible()
	await expect(page.locator('[data-testid="attention-summary"]')).toHaveText(
		'3 things from all your apps that need attention today',
		{ timeout: 30_000 },
	)

	const items = widget.locator('.attention-widget__item')
	await expect(items).toHaveCount(3)
	const boxes = await Promise.all(
		[0, 1, 2].map((index) => items.nth(index).boundingBox()),
	)
	for (const box of boxes) {
		expect(box).not.toBeNull()
	}
	// One row: the same top edge, each item to the right of the one before it.
	const [first, second, third] = boxes as Array<{ x: number; y: number }>
	expect(Math.abs(second.y - first.y)).toBeLessThan(2)
	expect(Math.abs(third.y - first.y)).toBeLessThan(2)
	expect(second.x).toBeGreaterThan(first.x)
	expect(third.x).toBeGreaterThan(second.x)
})
