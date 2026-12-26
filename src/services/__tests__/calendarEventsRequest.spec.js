/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * calendarEventsRequest: one read per placement and window, shared by the
 * calendar widget and the attention feed; a failure is not kept.
 */

import axios from '@nextcloud/axios'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import {
	CALENDAR_EVENTS_TTL_MS,
	readCalendarEvents,
	resetCalendarEvents,
	setCalendarEventsClock,
} from '../calendarEventsRequest.js'
import { fetchCalendarEvents } from '../widgetDataAdapters.js'

vi.mock('@nextcloud/axios', () => ({
	default: { get: vi.fn() },
}))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (path, params = {}) =>
		'/index.php' + path.replace(/\{(\w+)\}/g, (_m, k) => String(params[k])),
}))

const window = { from: '2026-12-19T23:00:00Z', to: '2026-12-20T23:00:00Z' }

beforeEach(() => {
	resetCalendarEvents()
	axios.get.mockReset()
	axios.get.mockResolvedValue({ data: { events: [{ id: 'e1' }], failures: [] } })
})

describe('readCalendarEvents', () => {
	it('sends one request for fifteen readers of the same placement and window', async () => {
		const answers = await Promise.all(
			Array.from({ length: 15 }, () => readCalendarEvents(7, window)),
		)
		expect(axios.get).toHaveBeenCalledTimes(1)
		expect(axios.get).toHaveBeenCalledWith(
			'/index.php/apps/launchpad/api/widgets/calendar/7/events',
			{ params: window },
		)
		expect(answers.every((a) => a.events[0].id === 'e1')).toBe(true)
	})

	it('asks again for another placement or another window', async () => {
		await readCalendarEvents(7, window)
		await readCalendarEvents(8, window)
		await readCalendarEvents(7, { ...window, to: '2026-12-21T23:00:00Z' })
		expect(axios.get).toHaveBeenCalledTimes(3)
	})

	it('asks again once the answer is older than the shared window', async () => {
		let clock = 1000
		setCalendarEventsClock(() => clock)
		await readCalendarEvents(7, window)
		clock += CALENDAR_EVENTS_TTL_MS - 1
		await readCalendarEvents(7, window)
		expect(axios.get).toHaveBeenCalledTimes(1)
		clock += 1
		await readCalendarEvents(7, window)
		expect(axios.get).toHaveBeenCalledTimes(2)
	})

	it('forgets a failed read, so the next reader asks again', async () => {
		axios.get.mockRejectedValueOnce(new Error('403'))
		await expect(readCalendarEvents(7, window)).rejects.toThrow('403')
		await expect(readCalendarEvents(7, window)).resolves.toEqual({
			events: [{ id: 'e1' }],
			failures: [],
		})
		expect(axios.get).toHaveBeenCalledTimes(2)
	})

	it('hands every widget its own arrays', async () => {
		const first = await fetchCalendarEvents(7, window)
		first.events.push({ id: 'mine' })
		const second = await fetchCalendarEvents(7, window)
		expect(second.events).toEqual([{ id: 'e1' }])
		expect(axios.get).toHaveBeenCalledTimes(1)
	})
})
