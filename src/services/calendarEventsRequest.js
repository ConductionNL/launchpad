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

/** @type {() => number} */
let clock = Date.now

/**
 * Use another clock (tests).
 *
 * @param {() => number} [now] The clock; none restores `Date.now`.
 * @spec openspec/specs/calendar-widget/spec.md#requirement-req-cal-003-events-endpoint
 */
export function setCalendarEventsClock(now) {
	clock = now || Date.now
}

/**
 * The cache key of one read.
 *
 * @param {{placementId: string|number, from?: string, to?: string}} read The read.
 * @return {string} The key.
 */
function keyOf(read) {
	return `${read.placementId}|${read.from ?? ''}|${read.to ?? ''}`
}

/**
 * The events URL of a placement.
 *
 * @param {string|number} placementId The placement.
 * @return {string} The URL.
 */
function eventsUrl(placementId) {
	return generateUrl('/apps/launchpad/api/widgets/calendar/{placementId}/events', {
		placementId,
	})
}

/**
 * Send one read and remember it under its key until it fails.
 *
 * @param {{placementId: string|number, from?: string, to?: string}} read The read.
 * @return {Promise<object>} The response body.
 */
function send(read) {
	const key = keyOf(read)
	const request = axios
		.get(eventsUrl(read.placementId), {
			params: { from: read.from, to: read.to },
		})
		.then((response) => response?.data || {})
	const entry = { at: clock(), request }
	requests.set(key, entry)
	request.catch(() => requests.get(key) === entry && requests.delete(key))
	return request
}

/**
 * Read a placement's events in a window, sharing a request that is under way
 * or answered less than {@link CALENDAR_EVENTS_TTL_MS} ago.
 *
 * @param {string|number} placementId The placement.
 * @param {{from?: string, to?: string}} [window] The window.
 * @return {Promise<object>} The response body (`{ events, failures }`).
 * @spec openspec/specs/calendar-widget/spec.md#requirement-req-cal-003-events-endpoint
 */
export function readCalendarEvents(placementId, window = {}) {
	const read = { placementId, from: window.from, to: window.to }
	const held = requests.get(keyOf(read))
	if (held && clock() - held.at < CALENDAR_EVENTS_TTL_MS) {
		return held.request
	}
	return send(read)
}

/**
 * Forget every shared read (tests, and a page that changed a calendar).
 *
 * @spec openspec/specs/calendar-widget/spec.md#requirement-req-cal-003-events-endpoint
 */
export function resetCalendarEvents() {
	requests.clear()
	clock = Date.now
}
