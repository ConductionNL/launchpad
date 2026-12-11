/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Review item 30 (REVIEW-LAUNCHPAD, 29 Nov; console audit 2026-11-29): the
 * start page and the Add widget dialog leave no console error or warning
 * of launchpad's own making.
 *   L1  CnAppRoot's "customComponents prop is deprecated" warning on every
 *       page load: the header-action handler is a registry entry now.
 *   L2  "[CnStatsBlockWidget] Exactly one of dataSource / entries" from the
 *       Statistic card miniature: a block without a source is drawn plain.
 *   E1  GET /api/weather/<id> 502 on an instance without a weather provider:
 *       "no reading" is the error shape, answered 200.
 *
 * @spec openspec/specs/runtime-shell/spec.md
 */

import type { ConsoleMessage, Page, Response } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { BASE_URL } from './support/baseUrl.ts'
import { enterEditMode } from './support/dashboardSwitcher.ts'
import { API } from './support/principals.ts'

const ADMIN = {
	user: process.env.NC_ADMIN_USER ?? 'admin',
	pass: process.env.NC_ADMIN_PASSWORD ?? 'admin',
}

const OURS = [
	/customComponents.* prop is deprecated/,
	/\[CnStatsBlockWidget\]/,
]

/**
 * Collect console errors and warnings, and failed weather requests.
 *
 * @param page the page.
 * @return the live lists.
 */
function watch(page: Page): { messages: string[], weather: string[] } {
	const messages: string[] = []
	const weather: string[] = []
	page.on('console', (message: ConsoleMessage) => {
		if (message.type() === 'error' || message.type() === 'warning') {
			messages.push(message.text())
		}
	})
	page.on('response', (response: Response) => {
		if (/\/apps\/launchpad\/api\/weather\//.test(response.url()) && response.status() >= 400) {
			weather.push(`${response.status()} ${response.url()}`)
		}
	})
	return { messages, weather }
}

test('the start page and the Add widget dialog log none of launchpad\'s own console messages (review item 30)', async ({ page }) => {
	const api = await request.newContext({
		baseURL: BASE_URL,
		storageState: { cookies: [], origins: [] },
		httpCredentials: { username: ADMIN.user, password: ADMIN.pass, send: 'always' },
		extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
	})
	const created = await api.post(`${API}/dashboard`, { data: { name: `Console check ${Date.now()}` } })
	expect(created.status(), await created.text()).toBeLessThan(300)
	const dashboard = (await created.json()).dashboard
	try {
		const seen = watch(page)
		await page.goto('/index.php/apps/launchpad/start', { waitUntil: 'domcontentloaded' })
		await expect(page.locator('[data-testid="launchpad-more-menu-trigger"]')).toBeVisible({ timeout: 30_000 })
		// Give the widgets' first requests time to answer (weather, E1).
		await page.waitForTimeout(3_000)

		// The Add widget dialog, on a dashboard of the admin's own.
		await page.goto(`/index.php/apps/launchpad/${dashboard.slug}`)
		await enterEditMode(page)
		await page.getByTestId('cn-page-edit-bar-add-widget').click()
		const kinds = page.locator('[data-testid^="cn-widget-picker-kind-"]')
		await expect(kinds.first()).toBeVisible({ timeout: 15_000 })
		for (let i = 0; i < await kinds.count(); i++) {
			await kinds.nth(i).click()
			await page.waitForTimeout(400)
		}
		await page.getByTestId('cn-widget-picker-cancel').click()

		const ours = seen.messages.filter((text) => OURS.some((pattern) => pattern.test(text)))
		expect(ours, ours.join('\n')).toEqual([])
		expect(seen.weather, seen.weather.join('\n')).toEqual([])
	} finally {
		await api.delete(`${API}/dashboard/${dashboard.id}`)
		await api.dispose()
	}
})
