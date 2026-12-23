/*!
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
 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md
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
 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md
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
	const value = typeof raw === 'number' ? raw : numericText(raw)
	return Number.isFinite(value) ? value : null
}

/**
 * The number a non-empty text spells, else NaN.
 *
 * @param {unknown} raw The value.
 * @return {number}
 */
function numericText(raw) {
	return typeof raw === 'string' && raw.trim() !== '' ? Number(raw) : NaN
}

/**
 * Whether a field value is empty for a link: missing, null, '' or an object.
 *
 * @param {unknown} value The value.
 * @return {boolean}
 */
function isEmptyValue(value) {
	return (
		value === null
		|| value === undefined
		|| value === ''
		|| typeof value === 'object'
	)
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
	if (!hasWeightField(weight)) {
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
 * Whether a weight config names the field it reads.
 *
 * @param {object} [weight] The weight config.
 * @return {boolean}
 */
function hasWeightField(weight) {
	return Boolean(weight) && typeof weight.field === 'string' && weight.field !== ''
}

/**
 * What a weight is read on: the record, its extended `relation`, or the item
 * of `list` on that relation that `match` picks.
 *
 * @param {object} record The record.
 * @param {{relation?: string, list?: string, match?: object}} weight The weight config.
 * @return {unknown} The object to read the weight field on.
 */
function weightSource(record, weight) {
	const source = weight.relation ? readField(record, weight.relation) : record
	if (typeof weight.list !== 'string' || weight.list === '') {
		return source
	}
	return matchingItem(readField(source, weight.list), {
		record,
		match: weight.match,
	})
}

/**
 * The item of a list whose fields equal the record's fields named in `match`.
 *
 * @param {unknown} list The list.
 * @param {{record: object, match?: object}} wanted The record, and item field → record field.
 * @return {object|undefined} The item.
 */
function matchingItem(list, wanted) {
	const { record, match } = wanted
	const pairs = match && typeof match === 'object' ? Object.entries(match) : []
	if (!Array.isArray(list) || pairs.length === 0) {
		return undefined
	}
	return list.find((item) => itemMatches(item, { pairs, record }))
}

/**
 * Whether a list item's fields equal the record's for every match pair.
 *
 * @param {unknown} item The item.
 * @param {{pairs: Array<[string, string]>, record: object}} wanted Item field and record field pairs, and the record.
 * @return {boolean}
 */
function itemMatches(item, wanted) {
	const { pairs, record } = wanted
	return (
		Boolean(item)
		&& pairs.every(([itemKey, rowKey]) =>
			sameValue(item[itemKey], readField(record, rowKey)),
		)
	)
}

/**
 * Whether an item's value equals the record's, as text; a missing record value never does.
 *
 * @param {unknown} value The item's value.
 * @param {unknown} want The record's value.
 * @return {boolean}
 */
function sameValue(value, want) {
	return want !== undefined && want !== null && String(value) === String(want)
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
	const field = config?.field
	const values = (Array.isArray(records) ? records : [])
		.map((row) => ({ row, value: toNumber(readField(row, field)) }))
		.filter(({ value }) => value !== null)
	const sum = values.reduce((total, { value }) => total + value, 0)
	if (!config?.weight) {
		return { sum, weighted: null }
	}
	const weighted = values.reduce(
		(total, { row, value }) => total + value * weightOf(row, config.weight),
		0,
	)
	return { sum, weighted: roundedTo(weighted, toNumber(config.roundTo)) }
}

/**
 * A figure rounded to a step (`roundTo`), unchanged without a positive step.
 *
 * @param {number} value The figure.
 * @param {number|null} step The step.
 * @return {number}
 */
function roundedTo(value, step) {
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
	const options = {
		...fractionOptions(format?.decimals),
		...currencyOptions(format),
	}
	try {
		return new Intl.NumberFormat(locale, options).format(value)
	} catch {
		return new Intl.NumberFormat(undefined, options).format(value)
	}
}

/**
 * The fraction digits a figure is written with, or {} for the default.
 *
 * @param {unknown} decimals The configured `decimals`.
 * @return {object}
 */
function fractionOptions(decimals) {
	return Number.isInteger(decimals)
		? { minimumFractionDigits: decimals, maximumFractionDigits: decimals }
		: {}
}

/**
 * The currency a figure is written in, or {} for a plain number.
 *
 * @param {{style?: string, currency?: string}} [format] The format.
 * @return {object}
 */
function currencyOptions(format) {
	return format?.style === 'currency'
		&& typeof format.currency === 'string'
		&& format.currency !== ''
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
 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md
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
		const owner = ownerOf(record, config)
		if (
			owner !== ''
			&& isEarlier({ record, current: picked.get(owner) }, config.date)
		) {
			picked.set(owner, record)
		}
	}
	return picked
}

/**
 * The row id an open related record belongs to, or ''.
 *
 * @param {object} record The related record.
 * @param {{relation: string, open?: object}} config The column's `nextStep`.
 * @return {string}
 */
function ownerOf(record, config) {
	if (!record || !isOpen(record, config.open)) {
		return ''
	}
	return ownerId(readField(record, config.relation))
}

/**
 * A relation value as a row id: an object's record id, else the value as text.
 *
 * @param {unknown} raw The relation value.
 * @return {string}
 */
function ownerId(raw) {
	if (raw && typeof raw === 'object') {
		return recordId(raw)
	}
	return raw === null || raw === undefined ? '' : String(raw)
}

/**
 * Whether a record goes before the one picked so far: there is none, or it
 * has a date and the picked one has none or a later one.
 *
 * @param {{record: object, current: object|undefined}} pair The record, and the record picked so far.
 * @param {string} [dateField] The date field.
 * @return {boolean}
 */
function isEarlier(pair, dateField) {
	const { record, current } = pair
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
	return [title, stepWhen(record, { ...config, locale })]
		.filter((part) => part !== '')
		.join(' · ')
}

/**
 * When a next step is: its date short, else its `dateFallback` field, else ''.
 *
 * @param {object} record The picked record.
 * @param {{date?: string, dateFallback?: string, locale?: string}} config The column's `nextStep`, with the reader's locale.
 * @return {string}
 */
function stepWhen(record, config) {
	const time = timeOf(readField(record, config.date))
	if (time !== null) {
		return shortDate(time, config.locale)
	}
	return config.dateFallback
		? String(readField(record, config.dateFallback) ?? '').trim()
		: ''
}

/**
 * A date short in the reader's locale, without dots and commas ("ma 3 dec").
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
		const value = tokenValue(row, path)
		if (isEmptyValue(value)) {
			missing = true
			return ''
		}
		return encodeURIComponent(String(value))
	})
	return missing ? null : filled
}

/**
 * A path token's value on a row; `id` falls back to the record id.
 *
 * @param {object} row The row.
 * @param {string} path The token.
 * @return {unknown}
 */
function tokenValue(row, path) {
	return path === 'id'
		? (readField(row, 'id') ?? recordId(row))
		: readField(row, path)
}

/**
 * The app route a row opens (`content.rowLink`), as a path for the URL
 * generator (`/apps/pipelinq/leads/<id>`), or null.
 *
 * @param {{app?: string, path?: string}} rowLink The row link config.
 * @param {object} row The row.
 * @return {string|null}
 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md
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
	const pairs = typeof href === 'string' ? queryPairs(query) : []
	return pairs.length === 0 ? href : appendQuery(href, pairs)
}

/**
 * The `key=value` pairs of the non-empty query parameters, encoded.
 *
 * @param {object} [query] The parameters.
 * @return {Array<string>}
 */
function queryPairs(query) {
	if (!query || typeof query !== 'object') {
		return []
	}
	return Object.entries(query)
		.filter(([, value]) => !isEmptyValue(value))
		.map(
			([key, value]) =>
				`${encodeURIComponent(key)}=${encodeURIComponent(String(value))}`,
		)
}

/**
 * An href with encoded pairs added to its query, before its hash.
 *
 * @param {string} href The link.
 * @param {Array<string>} pairs The pairs.
 * @return {string}
 */
function appendQuery(href, pairs) {
	const hashAt = href.indexOf('#')
	const base = hashAt >= 0 ? href.slice(0, hashAt) : href
	const hash = hashAt >= 0 ? href.slice(hashAt) : ''
	return `${base}${base.includes('?') ? '&' : '?'}${pairs.join('&')}${hash}`
}

/**
 * Whether a click asks for a new tab: ctrl, cmd, shift or a middle click.
 *
 * @param {MouseEvent} [event] The event.
 * @return {boolean}
 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md
 */
export function wantsNewTab(event) {
	return Boolean(event) && (hasModifier(event) || isMiddleClick(event))
}

/**
 * Whether ctrl, cmd or shift is held.
 *
 * @param {MouseEvent} event The event.
 * @return {boolean}
 */
function hasModifier(event) {
	return Boolean(event.ctrlKey || event.metaKey || event.shiftKey)
}

/**
 * Whether the click is a middle click.
 *
 * @param {MouseEvent} event The event.
 * @return {boolean}
 */
function isMiddleClick(event) {
	return event.button === 1 || event.type === 'auxclick'
}
