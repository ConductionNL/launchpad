/**
 * One read of a calendar placement's events per page load.
 *
 * The calendar widget (through `cnCalendarSource.fetchEvents`) and the
 * attention feed (a calendar source) both read
 * `GET /apps/launchpad/api/widgets/calendar/{placementId}/events`. Every
 * re-render, remount and feed refresh asked again, so one start page sent the
 * same `events?from=…&to=…` request about fifteen times (live launchpad,
 * 20 Dec 2026). The same placement and window now share one request: while it
 * is under way, and for a short while after it answered. A failed request is
 * forgotten at once, so the next caller asks again.
 *
 * @spec openspec/specs/calendar-widget/spec.md#requirement-req-cal-003-events-endpoint
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/** How long an answer is shared, in milliseconds. */
export const CALENDAR_EVENTS_TTL_MS = 30000

/** @type {Map<string, {at: number, request: Promise<object>}>} */
const requests = new Map()

/**
 * The cache key of one read.
 *
 * @param {string|number} placementId The placement.
 * @param {string|undefined} from Window start.
 * @param {string|undefined} to Window end.
 * @return {string} The key.
 */
function keyOf(placementId, from, to) {
	return `${placementId}|${from ?? ''}|${to ?? ''}`
}

/**
 * Read a placement's events in a window, sharing a request that is under way
 * or answered less than {@link CALENDAR_EVENTS_TTL_MS} ago.
 *
 * @param {string|number} placementId The placement.
 * @param {{from?: string, to?: string}} window The window.
 * @param {() => number} [now] Clock, for tests.
 * @return {Promise<object>} The response body (`{ events, failures }`).
 * @spec openspec/specs/calendar-widget/spec.md#requirement-req-cal-003-events-endpoint
 */
export function readCalendarEvents(placementId, { from, to } = {}, now = Date.now) {
	const key = keyOf(placementId, from, to)
	const held = requests.get(key)
	if (held && now() - held.at < CALENDAR_EVENTS_TTL_MS) {
		return held.request
	}
	const request = axios
		.get(
			generateUrl(
				'/apps/launchpad/api/widgets/calendar/{placementId}/events',
				{
					placementId,
				},
			),
			{ params: { from, to } },
		)
		.then((response) => response?.data || {})
	const entry = { at: now(), request }
	requests.set(key, entry)
	request.catch(() => {
		if (requests.get(key) === entry) {
			requests.delete(key)
		}
	})
	return request
}

/**
 * Forget every shared read (tests, and a page that changed a calendar).
 *
 * @spec openspec/specs/calendar-widget/spec.md#requirement-req-cal-003-events-endpoint
 */
export function resetCalendarEvents() {
	requests.clear()
}
