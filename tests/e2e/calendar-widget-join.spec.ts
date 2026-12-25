/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright end-to-end tests for the calendar widget's Join button
 * (openspec/changes/calendar-join-button, REQ-CAL-021): an event that carries
 * an http(s) `URL` ends its row with Join (Deelnemen in Dutch), opening the
 * address in a new tab; an event without one, or with another scheme, has no
 * button and its `url` is null on the events endpoint.
 *
 * Each test writes its own calendar and events over CalDAV
 * (`support/calendarFixture.ts`) and places a calendar widget in the `start`
 * or `list` agenda layout on a fresh active dashboard. The browser clock is
 * fixed to Wednesday 2026-05-06 08:00 UTC, the timezone to UTC.
 *
 * Gate-19 @e2e traceability:
 *   @e2e calendar-widget::an-online-meeting-shows-join
 *   @e2e calendar-widget::an-event-without-an-address-shows-no-button
 *
 * @spec openspec/specs/calendar-widget/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'
import type { EventSpec, SeededCalendar } from './support/calendarFixture.ts'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, test } from '@playwright/test'
import {
	deprovisionUser,
	loginAs,
	provisionThrowawayUser,
} from './fixtures/secondary-user.ts'
import { gotoLaunchPad } from './fixtures/widget-flow.ts'
import {
	API,
	calendarKey,
	createCalendar,
	createDashboard,
	deleteCalendar,
	placeCalendar,
	putEvent,
} from './support/calendarFixture.ts'
import {
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import {
	adminContext,
	allowPersonalDashboards,
	contextFor,
} from './support/principals.ts'

const ADMIN_USER = process.env.NC_ADMIN_USER ?? 'admin'
const STAMP = Date.now().toString(36)
const NOW = new Date('2026-05-06T08:00:00Z')
const EVENTS_REQUEST = /\/apps\/launchpad\/api\/widgets\/calendar\/\d+\/events/
const TALK = 'https://cloud.example.nl/call/abc123'

const ONLINE: EventSpec = {
	uid: `online-${STAMP}`,
	summary: 'Overleg Havenpark',
	start: '20260506T100000Z',
	end: '20260506T110000Z',
	location: 'Online',
	url: TALK,
}
const IN_PERSON: EventSpec = {
	uid: `room-${STAMP}`,
	summary: 'Werkcollege',
	start: '20260506T130000Z',
	end: '20260506T140000Z',
	location: 'Zaal 2',
}
const SCRIPTED: EventSpec = {
	uid: `script-${STAMP}`,
	summary: 'Scripted address',
	start: '20260506T150000Z',
	end: '20260506T160000Z',
	url: 'javascript:alert(1)',
}

let admin: APIRequestContext
const calendars: SeededCalendar[] = []
const dashboards: SeededDashboard[] = []

test.use({ timezoneId: 'UTC', locale: 'en-US' })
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
 * Seed a calendar with the three events and a calendar widget in the given
 * agenda layout, open LaunchPad and wait for the events response.
 *
 * @param page the admin's page.
 * @param layout the agenda layout.
 * @return the rendered widget and the events the endpoint returned.
 */
async function showCalendar(
	page: Page,
	layout: 'start' | 'list',
): Promise<{ widget: Locator; events: Array<Record<string, unknown>> }> {
	const calendar = await createCalendar(
		admin,
		ADMIN_USER,
		`E2E Join ${layout} ${STAMP}`,
	)
	calendars.push(calendar)
	for (const event of [ONLINE, IN_PERSON, SCRIPTED]) {
		await putEvent(admin, calendar, event)
	}
	const key = await calendarKey(admin, calendar.name)
	const dashboard = await seedActiveDashboard(
		admin,
		`E2E Calendar Join ${layout} ${STAMP}`,
	)
	dashboards.push(dashboard)
	await placeCalendar(admin, dashboard.id, {
		internalCalendars: [key],
		viewMode: 'agenda',
		agendaLayout: layout,
		daysAhead: 6,
	})

	await page.clock.setFixedTime(NOW)
	const response = page.waitForResponse(
		(res) => EVENTS_REQUEST.test(res.url()) && res.status() === 200,
	)
	await gotoLaunchPad(page)
	const body = await (await response).json()
	const widget = page.locator('.cn-calendar-widget')
	await expect(widget).toHaveCount(1, { timeout: 30_000 })
	await expect(widget.getByText('Overleg Havenpark')).toBeVisible({
		timeout: 20_000,
	})
	return { widget, events: body.events ?? body.data?.events ?? [] }
}

/**
 * The list row that shows an event.
 *
 * @param widget the widget.
 * @param title the event's title.
 * @return the row.
 */
function row(widget: Locator, title: string): Locator {
	return widget.locator('.cn-calendar-widget__list-row').filter({ hasText: title })
}

test.describe('calendar widget: Join on an online meeting (REQ-CAL-021)', () => {
	for (const layout of ['start', 'list'] as const) {
		// @e2e calendar-widget::an-online-meeting-shows-join
		test(`an event with an https URL ends its ${layout} row with Join in a new tab`, async ({
			page,
		}) => {
			const { widget, events } = await showCalendar(page, layout)

			const online = events.find((event) => event.title === ONLINE.summary)
			expect(online?.url, JSON.stringify(events)).toBe(TALK)

			const join = row(widget, ONLINE.summary).locator(
				'.cn-calendar-widget__list-join',
			)
			await expect(join).toHaveCount(1)
			await expect(join).toHaveText('Join')
			await expect(join).toHaveAttribute('href', TALK)
			await expect(join).toHaveAttribute('target', '_blank')
			await expect(join).toHaveAttribute('rel', /noopener/)
			await expect(join).toHaveAccessibleName(`Join ${ONLINE.summary}`)

			// As the boards draw it: 30 px high, 8 px radius, the primary colour.
			const box = await join.boundingBox()
			expect(Math.round(box?.height ?? 0)).toBe(30)
			const style = await join.evaluate((el) => {
				const s = getComputedStyle(el)
				return {
					radius: s.borderTopLeftRadius,
					weight: Number(s.fontWeight),
					size: s.fontSize,
				}
			})
			expect(style).toEqual({ radius: '8px', weight: 600, size: '13px' })

			// The button sits at the end of the row, right of the title.
			const title = await row(widget, ONLINE.summary)
				.locator('.cn-calendar-widget__list-title')
				.boundingBox()
			expect(box?.x ?? 0).toBeGreaterThan(
				(title?.x ?? 0) + (title?.width ?? 0) - 1,
			)
		})
	}

	// @e2e calendar-widget::an-event-without-an-address-shows-no-button
	test('an event without a URL, or with a javascript: URL, has no Join and a null url', async ({
		page,
	}) => {
		const { widget, events } = await showCalendar(page, 'start')

		for (const event of [IN_PERSON, SCRIPTED]) {
			const normalised = events.find((e) => e.title === event.summary)
			expect(normalised, JSON.stringify(events)).toBeTruthy()
			expect(normalised?.url ?? null).toBeNull()
			await expect(row(widget, event.summary)).toHaveCount(1)
			await expect(
				row(widget, event.summary).locator('.cn-calendar-widget__list-join'),
			).toHaveCount(0)
		}
		await expect(widget.locator('.cn-calendar-widget__list-join')).toHaveCount(1)
		await expect(widget.locator('a[href^="javascript"]')).toHaveCount(0)
	})

	// @e2e calendar-widget::an-online-meeting-shows-join
	test('a Dutch reader sees Deelnemen', async ({ browser }) => {
		await allowPersonalDashboards(admin, true)
		const reader = await provisionThrowawayUser('e2e-join-nl')
		const api = await contextFor(reader.username, reader.password)
		let calendar: SeededCalendar | null = null
		try {
			const language = await admin.put(
				`/ocs/v1.php/cloud/users/${encodeURIComponent(reader.username)}`,
				{
					form: { key: 'language', value: 'nl' },
				},
			)
			expect(language.status(), await language.text()).toBeLessThan(300)

			calendar = await createCalendar(
				api,
				reader.username,
				`E2E Join NL ${STAMP}`,
			)
			await putEvent(api, calendar, ONLINE)
			const key = await calendarKey(api, calendar.name)
			const dash = await createDashboard(api, `E2E Join NL ${STAMP}`)
			expect(
				(await api.post(`${API}/dashboard/${dash.id}/activate`)).status(),
			).toBeLessThan(300)
			expect(
				(
					await api.post(`${API}/dashboards/default`, {
						data: { uuid: dash.uuid },
					})
				).status(),
			).toBeLessThan(300)
			await placeCalendar(api, dash.id, {
				internalCalendars: [key],
				viewMode: 'agenda',
				agendaLayout: 'start',
				daysAhead: 6,
			})

			const session = await loginAs(browser, reader.username, reader.password)
			try {
				await session.page.clock.setFixedTime(NOW)
				await session.page.goto('/index.php/apps/launchpad')
				const widget = session.page.locator('.cn-calendar-widget')
				await expect(widget).toHaveCount(1, { timeout: 30_000 })
				const join = row(widget, ONLINE.summary).locator(
					'.cn-calendar-widget__list-join',
				)
				await expect(join).toHaveText('Deelnemen', { timeout: 20_000 })
				await expect(join).toHaveAttribute('href', TALK)
			} finally {
				await session.context.close()
			}
			await api.delete(`${API}/dashboard/${dash.id}`)
		} finally {
			await deleteCalendar(api, calendar)
			await api.dispose()
			await deprovisionUser(reader.username)
		}
	})
})
