/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The pure parts of LaunchPad's object-list options that the shared
 * CnObjectListWidget does not have: a footer sum with an optional weighted
 * sum (`content.footerSum`), a next-step column (`columns[].type:
 * "next-step"`), a row link to another app (`content.rowLink`) and query
 * parameters on a header link (`headerLink.query`). ObjectListHost and
 * WidgetWrapper use them; nothing here reads the network or the DOM.
 *
 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md
 */

/** The cell formatter id a next-step column is drawn with. */
export const NEXT_STEP_FORMATTER = 'launchpad-next-step'

/** How many records the footer sum reads when the placement names no limit. */
export const FOOTER_SUM_LIMIT = 200

/**
 * Read a dotted path off a value.
 *
 * @param {unknown} value The value.
 * @param {string} path The path (`client.name`).
 * @return {unknown}
 */
export function readField(value, path) {
	if (typeof path !== 'string' || path === '') {
		return undefined
	}
	return path
		.split('.')
		.reduce(
			(at, key) =>
				at !== null && typeof at === 'object' ? at[key] : undefined,
			value,
		)
}

/**
 * A record's own id: `id`, else `@self.id`, else ''.
 *
 * @param {object} record The record.
 * @return {string}
 */
export function recordId(record) {
	const raw = record ? (record.id ?? record['@self']?.id) : undefined
	return typeof raw === 'string' || typeof raw === 'number' ? String(raw) : ''
}

/**
 * A number from a field value, or null.
 *
 * @param {unknown} raw The value.
 * @return {number|null}
 */
function toNumber(raw) {
	if (typeof raw === 'number') {
		return Number.isFinite(raw) ? raw : null
	}
	if (typeof raw === 'string' && raw.trim() !== '') {
		const parsed = Number(raw)
		return Number.isFinite(parsed) ? parsed : null
	}
	return null
}

/**
 * The weight of one record (`footerSum.weight`): `field` read on the record,
 * on its extended `relation`, or on the item of `list` on that relation whose
 * fields equal the record's fields named in `match`; divided by `scale`.
 *
 * @param {object} record The record, its relation extended.
 * @param {{relation?: string, list?: string, match?: object, field: string, scale?: number}} weight The weight config.
 * @return {number} The weight, 0 when it cannot be read.
 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md#requirement-the-footer-sum-can-be-weighted-through-a-relation-req-wdg-079
 */
export function weightOf(record, weight) {
	if (!isFilled(weight?.field)) {
		return 0
	}
	const value = toNumber(readField(weightSource(record, weight), weight.field))
	if (value === null) {
		return 0
	}
	const scale = toNumber(weight.scale)
	return scale ? value / scale : value
}

/**
 * Whether a value is a non-empty string.
 *
 * @param {unknown} value The value.
 * @return {boolean}
 */
function isFilled(value) {
	return typeof value === 'string' && value !== ''
}

/**
 * Where a record's weight is read: the record, its extended relation, or the
 * item of `list` on that relation that matches the record.
 *
 * @param {object} record The record.
 * @param {{relation?: string, list?: string, match?: object}} weight The weight config.
 * @return {object|undefined} The object to read the weight field on.
 */
function weightSource(record, weight) {
	const source = weight.relation ? readField(record, weight.relation) : record
	if (!isFilled(weight.list)) {
		return source
	}
	const list = readField(source, weight.list)
	const match =
		weight.match && typeof weight.match === 'object'
			? Object.entries(weight.match)
			: []
	if (!Array.isArray(list) || match.length === 0) {
		return undefined
	}
	return list.find((item) => item && matchesRecord(item, record, match))
}

/**
 * Whether a list item's fields equal the record's fields named in `match`.
 *
 * @param {object} item The list item.
 * @param {object} record The record.
 * @param {Array<Array<string>>} match Pairs of item key and record key.
 * @return {boolean}
 */
function matchesRecord(item, record, match) {
	return match.every(([itemKey, rowKey]) => {
		const want = readField(record, rowKey)
		return !isAbsent(want) && String(item[itemKey]) === String(want)
	})
}

/**
 * Whether a value is null or undefined.
 *
 * @param {unknown} value The value.
 * @return {boolean}
 */
function isAbsent(value) {
	return value === null || value === undefined
}

/**
 * Whether a value cannot fill a token: absent, '' or an object.
 *
 * @param {unknown} value The value.
 * @return {boolean}
 */
function isUnfillable(value) {
	return isAbsent(value) || value === '' || typeof value === 'object'
}

/**
 * The sum and the weighted sum over the records (`content.footerSum`).
 *
 * @param {Array<object>} records The records the list's filter matches.
 * @param {{field: string, weight?: object, roundTo?: number}} config The footer config.
 * @return {{sum: number, weighted: number|null}}
 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md#requirement-an-object-list-can-close-with-the-sum-of-a-field-req-wdg-075
 */
export function footerTotals(records, config) {
	const rows = Array.isArray(records) ? records : []
	const field = config?.field
	let sum = 0
	let weighted = 0
	for (const row of rows) {
		const value = toNumber(readField(row, field)) ?? 0
		sum += value
		weighted += value === 0 ? 0 : value * weightOf(row, config.weight)
	}
	if (!config?.weight) {
		return { sum, weighted: null }
	}
	return { sum, weighted: roundToStep(weighted, toNumber(config.roundTo)) }
}

/**
 * A figure rounded to a multiple of `step`; unrounded without a positive step.
 *
 * @param {number} value The figure.
 * @param {number|null} step The step.
 * @return {number}
 */
function roundToStep(value, step) {
	return step && step > 0 ? Math.round(value / step) * step : value
}

/**
 * A figure in the reader's locale (`footerSum.format`): a currency with
 * `style: "currency"`, else a number, with `decimals` fraction digits.
 *
 * @param {number} value The figure.
 * @param {{style?: string, currency?: string, decimals?: number}} [format] The format.
 * @param {string} [locale] The BCP 47 locale; undefined is the runtime's.
 * @return {string}
 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md#requirement-the-footer-figures-follow-the-readers-locale-req-wdg-080
 */
export function formatFigure(value, format, locale) {
	const options = { ...decimalOptions(format), ...currencyOptions(format) }
	try {
		return new Intl.NumberFormat(locale, options).format(value)
	} catch {
		return new Intl.NumberFormat(undefined, options).format(value)
	}
}

/**
 * The fraction-digit options of a figure format.
 *
 * @param {{decimals?: number}} [format] The format.
 * @return {object}
 */
function decimalOptions(format) {
	const decimals = format?.decimals
	return Number.isInteger(decimals)
		? { minimumFractionDigits: decimals, maximumFractionDigits: decimals }
		: {}
}

/**
 * The currency options of a figure format.
 *
 * @param {{style?: string, currency?: string}} [format] The format.
 * @return {object}
 */
function currencyOptions(format) {
	return format?.style === 'currency' && isFilled(format.currency)
		? { style: 'currency', currency: format.currency }
		: {}
}

/**
 * The footer line: `text` with `{sum}` and `{weighted}` filled.
 *
 * @param {string} text The reader text.
 * @param {{sum: number, weighted: number|null}} totals The figures.
 * @param {object} [format] The figure format.
 * @param {string} [locale] The reader's locale.
 * @return {string}
 */
export function footerLine(text, totals, format, locale) {
	if (typeof text !== 'string' || text === '' || !totals) {
		return ''
	}
	return text.replace(/\{(sum|weighted)\}/g, (match, key) => {
		const value = totals[key]
		return typeof value === 'number'
			? formatFigure(value, format, locale)
			: match
	})
}

/**
 * Whether a record is open by a `nextStep.open` map (every field holds one of
 * its values; a single value is a list of one).
 *
 * @param {object} record The record.
 * @param {object} [open] The map.
 * @return {boolean}
 */
function isOpen(record, open) {
	if (!open || typeof open !== 'object') {
		return true
	}
	return Object.entries(open).every(([field, allowed]) => {
		const values = Array.isArray(allowed) ? allowed : [allowed]
		return values.map(String).includes(String(readField(record, field)))
	})
}

/**
 * The time of a date field, or null.
 *
 * @param {unknown} raw The value.
 * @return {number|null}
 */
function timeOf(raw) {
	if (typeof raw !== 'string' || raw === '') {
		return null
	}
	const time = Date.parse(raw)
	return Number.isNaN(time) ? null : time
}

/**
 * The next step per row id: for each id the earliest open record whose
 * `relation` field holds it, dated ones first, then the undated in the order
 * they came.
 *
 * @param {Array<object>} records The related records.
 * @param {{relation: string, date?: string, open?: object}} config The column's `nextStep`.
 * @return {Map<string, object>} Row id → record.
 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md#requirement-an-object-list-column-can-show-a-rows-next-step-req-wdg-076
 */
export function pickNextSteps(records, config) {
	const picked = new Map()
	for (const record of Array.isArray(records) ? records : []) {
		if (!record || !isOpen(record, config.open)) {
			continue
		}
		const owner = ownerId(readField(record, config.relation))
		if (owner !== '' && isEarlier(record, picked.get(owner), config.date)) {
			picked.set(owner, record)
		}
	}
	return picked
}

/**
 * The row id a relation field holds: an extended record's id, else the text.
 *
 * @param {unknown} raw The relation value.
 * @return {string} The id, '' when none.
 */
function ownerId(raw) {
	if (raw && typeof raw === 'object') {
		return recordId(raw)
	}
	return isAbsent(raw) ? '' : String(raw)
}

/**
 * Whether a record goes before the one picked so far: anything beats none, a
 * dated one beats an undated one and a later one.
 *
 * @param {object} record The candidate.
 * @param {object|undefined} current The record picked so far.
 * @param {string} [dateField] The date field.
 * @return {boolean}
 */
function isEarlier(record, current, dateField) {
	if (!current) {
		return true
	}
	const time = timeOf(readField(record, dateField))
	const currentTime = timeOf(readField(current, dateField))
	return time !== null && (currentTime === null || time < currentTime)
}

/**
 * A next step as the cell writes it: "title · date", the date short in the
 * reader's locale, `dateFallback` without a date, or the title alone.
 *
 * @param {object|null} record The picked record.
 * @param {{title?: string, date?: string, dateFallback?: string}} config The column's `nextStep`.
 * @param {string} [locale] The reader's locale.
 * @return {string}
 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md#requirement-a-next-step-without-a-date-req-wdg-081
 */
export function nextStepText(record, config, locale) {
	if (!record) {
		return ''
	}
	const title = String(readField(record, config.title || 'title') ?? '').trim()
	const time = timeOf(readField(record, config.date))
	const when =
		time !== null
			? shortDate(time, locale)
			: fallbackWhen(record, config.dateFallback)
	return [title, when].filter((part) => part !== '').join(' · ')
}

/**
 * A short date ("di 3 dec") in the reader's locale, without dots and commas.
 *
 * @param {number} time The time.
 * @param {string} [locale] The reader's locale.
 * @return {string}
 */
function shortDate(time, locale) {
	const options = { weekday: 'short', day: 'numeric', month: 'short' }
	let when
	try {
		when = new Intl.DateTimeFormat(locale, options).format(new Date(time))
	} catch {
		when = new Intl.DateTimeFormat(undefined, options).format(new Date(time))
	}
	return when.replace(/\./g, '').replace(/,/g, '')
}

/**
 * The `dateFallback` field's text of a record without a date, or ''.
 *
 * @param {object} record The record.
 * @param {string} [field] The fallback field.
 * @return {string}
 */
function fallbackWhen(record, field) {
	return field ? String(readField(record, field) ?? '').trim() : ''
}

/**
 * Fill `{field}` tokens from a row, each URL-encoded; `{id}` is the record id.
 *
 * @param {string} template The path template (`/leads/{id}`).
 * @param {object} row The row.
 * @return {string|null} The path, null when a token stays empty.
 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md#requirement-an-object-list-row-can-open-a-route-of-another-app-req-wdg-077
 */
export function fillPath(template, row) {
	if (typeof template !== 'string' || template === '') {
		return null
	}
	let missing = false
	const filled = template.replace(/\{([\w.@-]+)\}/g, (match, path) => {
		const value =
			path === 'id'
				? (readField(row, 'id') ?? recordId(row))
				: readField(row, path)
		if (isUnfillable(value)) {
			missing = true
			return ''
		}
		return encodeURIComponent(String(value))
	})
	return missing ? null : filled
}

/**
 * The app route a row opens (`content.rowLink`), as a path for the URL
 * generator (`/apps/pipelinq/leads/<id>`), or null.
 *
 * @param {{app?: string, path?: string}} rowLink The row link config.
 * @param {object} row The row.
 * @return {string|null}
 */
export function rowLinkPath(rowLink, row) {
	const app = typeof rowLink?.app === 'string' ? rowLink.app.trim() : ''
	if (!/^[a-z0-9_-]+$/i.test(app)) {
		return null
	}
	const path = fillPath(rowLink.path || '/', row)
	if (path === null) {
		return null
	}
	return `/apps/${app}${path.startsWith('/') ? path : `/${path}`}`
}

/**
 * An href with query parameters appended (`headerLink.query`); empty values
 * are left out.
 *
 * @param {string} href The link.
 * @param {object} [query] The parameters.
 * @return {string}
 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md#requirement-a-widgets-header-link-can-carry-query-parameters-req-wdg-078
 */
export function withQuery(href, query) {
	if (typeof href !== 'string' || !query || typeof query !== 'object') {
		return href
	}
	const pairs = Object.entries(query)
		.filter(([, value]) => !isUnfillable(value))
		.map(
			([key, value]) =>
				`${encodeURIComponent(key)}=${encodeURIComponent(String(value))}`,
		)
	if (pairs.length === 0) {
		return href
	}
	return appendQuery(href, pairs.join('&'))
}

/**
 * An href with a query string appended before its hash.
 *
 * @param {string} href The link.
 * @param {string} query The encoded parameters.
 * @return {string}
 */
function appendQuery(href, query) {
	const hashAt = href.indexOf('#')
	const base = hashAt >= 0 ? href.slice(0, hashAt) : href
	const hash = hashAt >= 0 ? href.slice(hashAt) : ''
	return `${base}${base.includes('?') ? '&' : '?'}${query}${hash}`
}

/**
 * Whether a click asks for a new tab: ctrl, cmd, shift or a middle click.
 *
 * @param {MouseEvent} [event] The event.
 * @return {boolean}
 */
export function wantsNewTab(event) {
	return Boolean(
		event
		&& (event.ctrlKey
			|| event.metaKey
			|| event.shiftKey
			|| event.button === 1
			|| event.type === 'auxclick'),
	)
}
