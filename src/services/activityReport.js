/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A person's activity as counts per type and per day, with the purpose the
 * administrator recorded (openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them
 * REQ-DWMS-005 and REQ-DWMS-006).
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

const REPORT_URL = '/apps/launchpad/api/activity-report'

/**
 * The query the report and its CSV share: an empty user means the reader.
 *
 * @param {object} request the request
 * @param {string} request.user the person reported on, empty for yourself
 * @param {string} request.from first day, YYYY-MM-DD
 * @param {string} request.to last day, YYYY-MM-DD
 * @return {object} the query parameters
 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/tasks.md#task-4.2
 */
function queryOf({ user, from, to }) {
	const params = {}
	if (typeof user === 'string' && user.trim() !== '') {
		params.user = user.trim()
	}
	if (from) {
		params.from = from
	}
	if (to) {
		params.to = to
	}
	return params
}

/**
 * Load the report. A refusal is an answer, not an error: it comes back as
 * `{ refused: true, message, enabled }` so the screen can say why.
 *
 * @param {object} request the request, as for queryOf
 * @return {Promise<object>} the report, or the refusal
 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/tasks.md#task-4.2
 */
export async function loadActivityReport(request) {
	try {
		const { data } = await axios.get(generateUrl(REPORT_URL), {
			params: queryOf(request),
		})
		return reportOf(data)
	} catch (error) {
		const refusal = refusalOf(error)
		if (refusal) {
			return refusal
		}
		throw error
	}
}

/**
 * A plain object as it is; anything else (null, an array, a scalar) as {}.
 *
 * @param {object|Array|string|number|boolean|null|undefined} value The value.
 * @return {object}
 */
function plainObject(value) {
	return value && typeof value === 'object' && !Array.isArray(value) ? value : {}
}

/**
 * A value as text; '' when it is missing.
 *
 * @param {string|number|null|undefined} value The value.
 * @return {string}
 */
function textOf(value) {
	return String(value ?? '')
}

/**
 * The report's purpose, or null when it has none.
 *
 * @param {string|null|undefined} purpose The purpose the API sent.
 * @return {string|null}
 */
function purposeOf(purpose) {
	return typeof purpose === 'string' && purpose !== '' ? purpose : null
}

/**
 * The report screen's fields from the API's answer.
 *
 * @param {object|undefined} data The answer body.
 * @return {object} The report.
 */
function reportOf(data) {
	const body = plainObject(data)
	return {
		refused: false,
		subject: textOf(body.subject),
		self: body.self === true,
		from: textOf(body.from),
		to: textOf(body.to),
		purpose: purposeOf(body.purpose),
		available: body.available === true,
		counts: plainObject(body.counts),
		days: plainObject(body.days),
		total: Number(body.total) || 0,
	}
}

/**
 * A 400 or 403 answer as a refusal the screen explains; null for any other
 * failure.
 *
 * @param {object} error The request error.
 * @return {object|null} The refusal, or null.
 */
function refusalOf(error) {
	const status = error?.response?.status
	if (status !== 400 && status !== 403) {
		return null
	}
	return {
		refused: true,
		status,
		message: String(error.response.data?.error ?? ''),
		enabled: error.response.data?.activityReportingEnabled === true,
	}
}

/**
 * The CSV of the same report, for a download link.
 *
 * @param {object} request the request, as for queryOf
 * @return {string} the URL
 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/tasks.md#task-4.6
 */
export function activityReportCsvUrl(request) {
	const query = new URLSearchParams(queryOf(request)).toString()
	return generateUrl(REPORT_URL + '/export') + (query === '' ? '' : '?' + query)
}
