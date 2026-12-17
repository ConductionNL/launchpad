// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>

/**
 * The summary sentence of a title widget (`content.summary`): one sentence
 * under the heading whose `{name}` placeholders become live counts, each in
 * its `one` form for 1 and its `other` form otherwise (`{n}` is the number).
 *
 * `summary` is `{ text, counts: [{ name, register, schema, filter?, one?, other? }] }`.
 * A count can instead read a Nextcloud dashboard widget's items
 * (`{ name, type: 'nc-widget', widgetId, limit? }`, unread mail say; the API
 * lists 7 items unless `limit` asks for up to 30).
 * A `counts` object keyed by name (`{ <name>: { register, schema, ... } }`, the
 * shape of nextcloud-vue's CnHeaderWidget) is read the same way. No app is
 * named here: the counts are tileCount sources.
 *
 * @spec openspec/changes/archive/2026-12-04-title-widget-summary/specs/dashboard-title-widget/spec.md#requirement-req-ttl-010-the-title-widget-can-say-a-sentence-with-live-counts
 */

/**
 * The readable counts of a summary: those with a name and either a register
 * and a schema or, with `type: 'nc-widget'`, a dashboard widget id.
 *
 * @param {object|null} summary The title's `content.summary`.
 * @return {Array<{name: string, type: string, register: string, schema: string, widgetId: string, limit: number, filter: object, one: string, other: string}>}
 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md#requirement-req-tfw-002-one-sentence-of-live-counts
 */
export function summaryCounts(summary) {
	if (!hasSummaryText(summary)) {
		return []
	}
	return countList(summary.counts).filter(isReadableCount).map(normalCount)
}

/**
 * Whether a summary is an object with a sentence.
 *
 * @param {unknown} summary The title's `content.summary`.
 * @return {boolean}
 */
function hasSummaryText(summary) {
	return (
		Boolean(summary)
		&& typeof summary === 'object'
		&& typeof summary.text === 'string'
		&& summary.text !== ''
	)
}

/**
 * Whether a value is a non-empty text.
 *
 * @param {unknown} value The value.
 * @return {boolean}
 */
function isText(value) {
	return typeof value === 'string' && value !== ''
}

/**
 * Whether a value is an object (not null).
 *
 * @param {unknown} value The value.
 * @return {boolean}
 */
function isObject(value) {
	return Boolean(value) && typeof value === 'object'
}

/**
 * A summary's counts as a list: the list as is, or an object's entries named by their key.
 *
 * @param {unknown} raw The summary's `counts`.
 * @return {Array<unknown>}
 */
function countList(raw) {
	if (Array.isArray(raw)) {
		return raw
	}
	if (!isObject(raw)) {
		return []
	}
	return Object.entries(raw).map(([name, count]) => ({
		...(isObject(count) ? count : {}),
		name,
	}))
}

/**
 * Whether a value is a count name: letters, digits and underscores.
 *
 * @param {unknown} name The value.
 * @return {boolean}
 */
function isCountName(name) {
	return typeof name === 'string' && /^[A-Za-z0-9_]+$/.test(name)
}

/**
 * Whether a count can be read: a name, and a widget id for an `nc-widget`
 * count or a register and a schema for any other.
 *
 * @param {unknown} c The count.
 * @return {boolean}
 */
function isReadableCount(c) {
	if (!isObject(c) || !isCountName(c.name)) {
		return false
	}
	return c.type === 'nc-widget'
		? isText(c.widgetId)
		: isText(c.register) && isText(c.schema)
}

/**
 * A readable count with every field filled in.
 *
 * @param {object} c The count.
 * @return {{name: string, type: string, register: string, schema: string, widgetId: string, limit: number, filter: object, one: string, other: string}}
 */
function normalCount(c) {
	return {
		name: c.name,
		...(c.type === 'nc-widget' ? widgetCount(c) : registerCount(c)),
		filter: isObject(c.filter) ? c.filter : {},
		one: typeof c.one === 'string' ? c.one : '',
		other: typeof c.other === 'string' ? c.other : '',
	}
}

/**
 * The source fields of an `nc-widget` count.
 *
 * @param {object} c The count.
 * @return {object}
 */
function widgetCount(c) {
	return {
		type: 'nc-widget',
		register: '',
		schema: '',
		widgetId: c.widgetId,
		limit: Number.isInteger(c.limit) && c.limit > 0 ? c.limit : 0,
	}
}

/**
 * The source fields of a register count.
 *
 * @param {object} c The count.
 * @return {object}
 */
function registerCount(c) {
	return {
		type: 'register',
		register: c.register,
		schema: c.schema,
		widgetId: '',
		limit: 0,
	}
}

/**
 * The tileCount source of one summary count.
 *
 * @param {{type: string, register: string, schema: string, widgetId: string, filter: object}} count A count from {@link summaryCounts}.
 * @return {object} The source to hand to resolveTileCount.
 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md#requirement-req-tfw-002-one-sentence-of-live-counts
 */
export function countSource(count) {
	return count.type === 'nc-widget'
		? {
				type: 'nc-widget',
				widgetId: count.widgetId,
				...(count.limit ? { limit: count.limit } : {}),
			}
		: {
				type: 'register',
				register: count.register,
				schema: count.schema,
				filter: count.filter,
			}
}

/**
 * The sentence with each `{name}` replaced by its count in words; '' unless
 * every count named in `summaryCounts` has a number.
 *
 * @param {object|null} summary The title's `content.summary`.
 * @param {Object<string, number|null>|null} values The counts read, by name.
 * @param {string} [locale] The reader's locale, for the number.
 * @return {string}
 */
export function summaryText(summary, values, locale) {
	const counts = summaryCounts(summary)
	if (counts.length === 0 || !values) {
		return ''
	}
	if (counts.some((c) => !Number.isFinite(values[c.name]))) {
		return ''
	}
	const byName = Object.fromEntries(counts.map((c) => [c.name, c]))
	return summary.text.replace(/\{([A-Za-z0-9_]+)\}/g, (match, name) => {
		if (!byName[name]) {
			return match
		}
		const n = values[name]
		const number = n.toLocaleString(locale || undefined)
		const form = n === 1 ? byName[name].one : byName[name].other
		return form !== '' ? form.replace(/\{n\}/g, number) : number
	})
}
