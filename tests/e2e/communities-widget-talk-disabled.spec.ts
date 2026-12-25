/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Communities widget when Talk is disabled on the server
 * (communities-widget, REQ-COMM-004): the widget shows the Talk message and
 * the browser makes no request to `/ocs/v2.php/apps/spreed`. The counterpart
 * of communities-widget.spec.ts, which needs Talk and skips without it; this
 * one needs Talk absent and skips when the server has it.
 *
 * Gate-19 @e2e traceability:
 *   @e2e communities-widget::talk-disabled
 *
 * @spec openspec/specs/communities-widget/spec.md
 */

import type { APIRequestContext } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, test } from '@playwright/test'
import {
	clearSeededWidgets,
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import { apiAs } from './support/filesWidget.ts'

const API = '/index.php/apps/launchpad/api'
const TALK = '/ocs/v2.php/apps/spreed/api/v4'

let api: APIRequestContext
let dashboard: SeededDashboard | null = null

test.describe.configure({ timeout: 120_000 })

test.beforeAll(async () => {
	api = await apiAs()
	const talk = await api.get(`${TALK}/listed-room`)
	test.skip(talk.status() !== 404, 'Talk (spreed) is enabled on this instance')
	dashboard = await seedActiveDashboard(
		api,
		`E2E Communities no Talk ${Date.now()}`,
	)
	await clearSeededWidgets(api, dashboard.id)
	// GIVEN a dashboard with a Communities widget.
	const res = await api.post(`${API}/dashboard/${dashboard.id}/widgets`, {
		data: {
			widgetId: 'communities',
			gridX: 0,
			gridY: 0,
			gridWidth: 6,
			gridHeight: 6,
			content: {},
		},
	})
	expect(res.status(), await res.text()).toBeLessThan(300)
})

test.afterAll(async () => {
	await removeSeededDashboard(api, dashboard)
	await api?.dispose()
})

// @e2e communities-widget::talk-disabled
test('with Talk disabled the widget shows the Talk message and no request goes to Talk', async ({
	page,
}) => {
	const talkRequests: string[] = []
	page.on('request', (request) => {
		if (request.url().includes('/ocs/v2.php/apps/spreed')) {
			talkRequests.push(request.url())
		}
	})
	await page.goto('/index.php/apps/launchpad/')
	const message = page.getByTestId('communities-no-talk')
	await expect(message).toBeVisible({ timeout: 30_000 })
	await expect(message).toHaveText(
		'Communities need Nextcloud Talk. Ask your administrator to enable it.',
	)
	await expect(page.getByTestId('communities-loading')).toHaveCount(0)
	// Give a stray request time to leave before counting.
	await page.waitForTimeout(1_000)
	expect(talkRequests, talkRequests.join(', ')).toEqual([])
})
