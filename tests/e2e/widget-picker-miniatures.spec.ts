/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e for add-widget-dialog-with-miniatures (board LpChooseWidget):
 * Add widget is 1120 px wide, every visible card shows a miniature of its
 * widget, no miniature sends a request, Tiles and links lists the tile
 * widgets, Layout holds Container, and the edit bar has no Add tiles button.
 *
 * Gate-19 @e2e traceability:
 *   @e2e widgets::open-the-picker
 *   @e2e widgets::filter-by-kind
 *   @e2e widgets::layout-holds-the-container
 *   @e2e widgets::the-weather-card-shows-a-weather-widget
 *   @e2e widgets::no-add-tiles-button
 *
 * @spec openspec/changes/archive/2026-11-27-add-widget-dialog-with-miniatures/specs/widgets/spec.md
 */
import type { APIRequestContext } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, request, test } from '@playwright/test'
import { gotoLaunchPad } from './fixtures/widget-flow.ts'
import { BASE_URL } from './support/baseUrl.ts'
import { basicAuth } from './support/basicAuth.ts'
import {
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import { enterEditMode } from './support/dashboardSwitcher.ts'

const ADMIN = {
	user: process.env.NEXTCLOUD_USER || 'admin',
	pass: process.env.NEXTCLOUD_PASS || 'admin',
}

// A type that reads through an app is offered only where that app is enabled
// (REQ-WDG-048, offeredForViewer): Communities needs Talk, the activity
// report Activity.
const NEEDS_APP: Record<string, string> = {
	communities: 'spreed',
	'activity-report': 'activity',
}

let api: APIRequestContext
let seeded: SeededDashboard | null = null
let enabledApps: string[] = []

test.describe.configure({ mode: 'serial' })

test.beforeAll(async () => {
	api = await request.newContext({
		baseURL: BASE_URL,
		...basicAuth(ADMIN.user, ADMIN.pass),
		extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
	})
	seeded = await seedActiveDashboard(api, `E2E Picker miniatures ${Date.now()}`)
	const apps = await api.get('/ocs/v1.php/cloud/apps?filter=enabled&format=json')
	expect(apps.ok(), `the enabled-apps list answered ${apps.status()}`).toBe(true)
	enabledApps = (await apps.json())?.ocs?.data?.apps ?? []
})

test.afterAll(async () => {
	await removeSeededDashboard(api, seeded)
	await api?.dispose()
})

test('Add widget is 1120 px wide and every card shows a miniature that sends no request', async ({ page }) => {
	await gotoLaunchPad(page)
	await enterEditMode(page)
	await expect(page.getByTestId('cn-page-edit-bar-add-tiles')).toHaveCount(0)
	// Let the dashboard's own widgets finish their reads first.
	await expect(page.getByTestId('launchpad-dashboard-region')).toBeVisible()
	await page.waitForTimeout(1500)
	// REQ-WDG-048: miniatures send nothing. The picker's own reads (the tile
	// form's lists, the assistant check) are not miniature requests.
	const miniatureRequests: string[] = []
	page.on('request', (req) => {
		if (/\/api\/(weather|people|announcements|attention|colleague-activity|livetile|work-packages|activity-report)\b|\/core\/navigation\/apps|\/avatar\/|\/activity\/api\//.test(req.url())) {
			miniatureRequests.push(req.url())
		}
	})
	await page.getByTestId('cn-page-edit-bar-add-widget').click()

	const dialog = page.locator('.cn-widget-picker .modal-container, .modal-container:has(.cn-widget-picker)').first()
	await expect(dialog).toBeVisible()
	const box = await dialog.boundingBox()
	const viewport = page.viewportSize()
	expect(Math.round(box?.width ?? 0)).toBe(Math.min(1120, (viewport?.width ?? 1120) - 32))

	const cards = page.locator('.cn-widget-picker__card')
	await expect(cards.first()).toBeVisible()
	const count = await cards.count()
	for (let index = 0; index < Math.min(count, 9); index++) {
		await expect(cards.nth(index).locator('.cn-widget-miniature .cn-widget-miniature')).toHaveAttribute('aria-hidden', 'true')
	}

	const weather = page.getByTestId('widget-picker-type-weather')
	await weather.scrollIntoViewIfNeeded()
	await expect(weather.getByTestId('cn-widget-miniature-weather')).toHaveAttribute('data-state', 'ready')
	await expect(weather.getByTestId('cn-widget-miniature-weather')).toContainText('Utrecht')
	for (let index = 0; index < count; index++) {
		await cards.nth(index).scrollIntoViewIfNeeded()
	}
	await page.waitForTimeout(1500)
	expect(miniatureRequests).toEqual([])
	// The shared people list draws its sample people, not the server's.
	await expect(page.getByTestId('widget-picker-type-people').locator('.cn-widget-miniature .cn-widget-miniature')).toContainText('Anna de Vries')
})

test('Tiles and links lists the tile widgets and Layout holds Container', async ({ page }) => {
	await gotoLaunchPad(page)
	await enterEditMode(page)
	await page.getByTestId('cn-page-edit-bar-add-widget').click()

	await page.getByTestId('cn-widget-picker-kind-tiles').click()
	await expect(page.getByTestId('widget-picker-type-tile')).toBeVisible()
	await expect(page.getByTestId('widget-picker-type-container')).toHaveCount(0)

	await page.getByTestId('cn-widget-picker-kind-layout').click()
	await expect(page.getByTestId('widget-picker-type-container')).toBeVisible()
})

test('the KPI, calendar, activity report, communities, week strip, stacked bar, news, notepad, running flows, tasks, saved view and object table miniatures draw their samples without a request', async ({ page }) => {
	await gotoLaunchPad(page)
	await enterEditMode(page)
	await expect(page.getByTestId('launchpad-dashboard-region')).toBeVisible()
	await page.waitForTimeout(1500)
	// REQ-WDG-048: these read OpenRegister aggregates, the calendar, Talk or
	// the activity report, flow runs, tasks or saved views when in use; as a
	// miniature they read nothing.
	const miniatureRequests: string[] = []
	page.on('request', (req) => {
		// An app's icon is a static file, not a read: a card from another app
		// shows that app's icon (REQ-WDG-048), e.g. Talk's apps/spreed/img/app-dark.svg.
		if (/\/img\/[^?]+\.(svg|png)(\?|$)/.test(req.url())) {
			return
		}
		if (/\/api\/widgets\/news\/|\/provisioning_api\/|\/apps\/provisioning_api\/|\/aggregations\/|\/api\/objects\/|\/api\/activity-report|\/api\/calendar|\/apps\/spreed\/|\/ocs\/v2\.php\/apps\/spreed|\/api\/flow-runs|\/api\/flow-tasks|\/api\/views/.test(req.url())) {
			miniatureRequests.push(req.url())
		}
	})
	await page.getByTestId('cn-page-edit-bar-add-widget').click()

	const samples: Record<string, string> = {
		stat: '42',
		delta: '18',
		gauge: '82%',
		calendar: 'Team meeting',
		'activity-report': 'file changed',
		communities: 'Cycling club',
		'week-strip': 'Council meeting',
		'stacked-bar': 'In progress',
		news: 'Road works on the Dorpsstraat',
		notepad: 'Call Anna about the permit',
		'flow-runs': 'Permit intake',
		tasks: 'Review permit Dorpsstraat 12',
		'saved-view': 'Permit Dorpsstraat 12',
		'object-table': 'Permit Dorpsstraat 12',
	}
	for (const [type, text] of Object.entries(samples)) {
		const card = page.getByTestId(`widget-picker-type-${type}`)
		const app = NEEDS_APP[type]
		if (app !== undefined && !enabledApps.includes(app)) {
			await expect(card, `${type} is not offered without ${app}`).toHaveCount(0)
			continue
		}
		await card.scrollIntoViewIfNeeded()
		const miniature = card.getByTestId(`cn-widget-miniature-${type}`)
		await expect(miniature, type).toHaveAttribute('data-state', 'ready', { timeout: 10_000 })
		await expect(miniature, type).toContainText(text, { timeout: 10_000 })
	}
	await page.waitForTimeout(1000)
	expect(miniatureRequests).toEqual([])
})
