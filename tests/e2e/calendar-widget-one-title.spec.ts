/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * #3441: a Calendar card says "Calendar" once. With its card title on, the
 * card title is the only title; with it off, the widget keeps its own.
 *
 * Gate-19 @e2e traceability:
 *   @e2e calendar-widget::the-card-title-is-the-calendars-only-title
 *   @e2e calendar-widget::without-a-card-title-the-calendar-keeps-its-own
 *
 * @spec openspec/specs/calendar-widget/spec.md#requirement-req-cal-008-render-modes
 */

import type { APIRequestContext, Page } from '@playwright/test'
import type { SeededCalendar } from './support/calendarFixture.ts'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, test } from '@playwright/test'
import { gotoLaunchPad } from './fixtures/widget-flow.ts'
import {
	API,
	calendarKey,
	createCalendar,
	deleteCalendar,
	placeCalendar,
} from './support/calendarFixture.ts'
import {
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import { adminContext } from './support/principals.ts'

const ADMIN_USER = process.env.NC_ADMIN_USER ?? 'admin'
const STAMP = Date.now().toString(36)

let admin: APIRequestContext
const calendars: SeededCalendar[] = []
const dashboards: SeededDashboard[] = []

test.use({ locale: 'en-US' })
test.setTimeout(120_000)

test.beforeAll(async () => {
	admin = await adminContext()
})

test.afterEach(async () => {
	for (const dashboard of dashboards.splice(0)) {
		await removeSeededDashboard(admin, dashboard)
	}
	for (const calendar of calendars.splice(0)) {
		await deleteCalendar(admin, calendar)
	}
})

test.afterAll(async () => {
	await admin?.dispose()
})

/**
 * An active dashboard with one agenda calendar card, then LaunchPad.
 *
 * @param page the admin's page.
 * @param label a readable part of the names.
 * @param cardTitle whether the card shows its title.
 * @param content more calendar content, such as a stored `showTitle`.
 * @return the calendar card.
 */
async function calendarCard(
	page: Page,
	label: string,
	cardTitle: boolean,
	content: Record<string, unknown> = {},
) {
	const calendar = await createCalendar(admin, ADMIN_USER, `E2E ${label} ${STAMP}`)
	calendars.push(calendar)
	const dashboard = await seedActiveDashboard(
		admin,
		`E2E Calendar ${label} ${STAMP}`,
	)
	dashboards.push(dashboard)
	const placementId = await placeCalendar(admin, dashboard.id, {
		viewMode: 'agenda',
		internalCalendars: [await calendarKey(admin, calendar.name)],
		...content,
	})
	if (!cardTitle) {
		const res = await admin.put(`${API}/widgets/${placementId}`, {
			data: { showTitle: 0 },
		})
		expect(res.status(), await res.text()).toBeLessThan(300)
	}
	await gotoLaunchPad(page)
	const card = page.locator(`[data-testid="widget-placement-${placementId}"]`)
	await expect(card.locator('.cn-calendar-widget')).toBeVisible({
		timeout: 20_000,
	})
	return card
}

test("the card title is the calendar's only title (#3441)", async ({ page }) => {
	const card = await calendarCard(page, 'one title', true)
	await expect(card.locator('.cn-calendar-widget__title')).toHaveCount(0)
	await expect(card.getByRole('button', { name: 'Agenda' })).toBeVisible()
})

test('without a card title the calendar keeps its own, even one stored hidden as the start page seeded it', async ({
	page,
}) => {
	const card = await calendarCard(page, 'own title', false, { showTitle: false })
	await expect(card.locator('.cn-calendar-widget__title')).toHaveText('Calendar')
})
