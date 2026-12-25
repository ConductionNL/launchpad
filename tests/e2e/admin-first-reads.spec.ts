// SPDX-License-Identifier: EUPL-1.2
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * The admin page carries its first reads (REQ-ADM-040): opened by an
 * administrator, it sends none of the reads it used to make as it mounted, and
 * shows the settings it carries. Runs as the admin (the project's storage state).
 *
 * Gate-19 @e2e traceability:
 *   @e2e admin-settings::an-administrator-opens-the-admin-page
 *
 * @spec openspec/changes/archive/2026-12-12-admin-page-carries-its-first-reads/specs/admin-settings/spec.md
 */

import { expect, test } from '@playwright/test'
import { BASE_URL as BASE } from './support/baseUrl.ts'
import { holdsFor } from './support/quietWindow.ts'

const ADMIN_URL = `${BASE}/index.php/settings/admin/launchpad`

/** The reads the page carries, by the path the browser would ask. */
const CARRIED = [
	/\/apps\/launchpad\/api\/admin\/settings$/,
	/\/apps\/launchpad\/api\/admin\/setup-wizard\/state$/,
	/\/apps\/launchpad\/api\/admin\/footer-settings$/,
	/\/apps\/launchpad\/api\/admin\/org-navigation$/,
	/\/apps\/launchpad\/api\/dashboards\/group\/default$/,
	/\/apps\/launchpad\/api\/preferences\/admin-walkthrough-(completed|paused)-version$/,
]

// @e2e admin-settings::an-administrator-opens-the-admin-page
test('the admin page sends none of the reads it carries', async ({ page }) => {
	const asked: string[] = []
	page.on('request', (request) => {
		const url = request.url().split('?')[0]
		if (
			request.method() === 'GET'
			&& CARRIED.some((pattern) => pattern.test(url))
		) {
			asked.push(url)
		}
	})

	await page.goto(ADMIN_URL)
	await expect(page.getByTestId('cn-admin-settings-tabs')).toBeVisible({
		timeout: 30_000,
	})
	// The tabs show before every mount-time read would have gone out, so the
	// absence of the carried reads is held over a window, not sampled once.
	await holdsFor(page, () => {
		expect(asked).toEqual([])
	})
	await expect(page.getByText('Default permission level')).toBeVisible()
})
