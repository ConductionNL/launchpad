/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The status-list widget (board LpManagement's Compliance and Security and
 * access cards): rows with a line under each and the value in a pill of its
 * tone, and a link under the rows.
 *
 * @spec openspec/specs/status-list-widget/spec.md
 */

import type { APIRequestContext } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, test } from '@playwright/test'
import { installBundleOverride } from './support/bundleOverride.ts'
import {
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import { adminApi } from './support/headerWidget.ts'

const API = '/index.php/apps/launchpad/api'

let api: APIRequestContext
let seeded: SeededDashboard | null = null

test.beforeAll(async () => {
	api = await adminApi()
	seeded = await seedActiveDashboard(api, `E2E Status list ${Date.now()}`)
	const res = await api.post(`${API}/dashboard/${seeded.id}/widgets`, {
		data: {
			widgetId: 'status-list',
			gridX: 0,
			gridY: 2,
			gridWidth: 4,
			gridHeight: 6,
			showTitle: 1,
			customTitle: 'Security and access',
			content: {
				rows: [
					{
						label: 'MFA switched on',
						note: '412 of 431 accounts',
						value: '96%',
						tone: 'ok',
					},
					{
						label: 'Accounts without MFA',
						note: 'of which 4 with admin rights',
						value: '19',
						tone: 'bad',
					},
				],
				link: {
					label: 'View accounts without MFA',
					href: '/index.php/settings/users',
				},
			},
		},
	})
	expect(res.status(), await res.text()).toBeLessThan(300)
})

test.afterAll(async () => {
	await removeSeededDashboard(api, seeded)
	await api?.dispose()
})

test('a status list shows its rows with a coloured value and the link under them', async ({
	browser,
}) => {
	// @e2e status-list-widget::compliance-as-the-board-draws-it
	// @e2e status-list-widget::a-link-under-the-rows
	const context = await browser.newContext()
	await installBundleOverride(context)
	try {
		const page = await context.newPage()
		await page.goto('/index.php/apps/launchpad/')
		const widget = page.getByTestId('status-list-widget')
		await expect(widget).toBeVisible({ timeout: 30_000 })

		const rows = widget.getByTestId('status-list-row')
		await expect(rows).toHaveCount(2)
		await expect(rows.first()).toContainText('MFA switched on')
		await expect(rows.first()).toContainText('412 of 431 accounts')
		const pills = widget.getByTestId('status-list-pill')
		await expect(pills.nth(0)).toHaveText('96%')
		await expect(pills.nth(0)).toHaveAttribute('data-tone', 'ok')
		await expect(pills.nth(1)).toHaveAttribute('data-tone', 'bad')
		const green = await pills
			.nth(0)
			.evaluate((el) => getComputedStyle(el).backgroundColor)
		const red = await pills
			.nth(1)
			.evaluate((el) => getComputedStyle(el).backgroundColor)
		expect(green).not.toBe(red)

		await expect(widget.getByTestId('status-list-link')).toHaveAttribute(
			'href',
			'/index.php/settings/users',
		)
	} finally {
		await context.close()
	}
})
