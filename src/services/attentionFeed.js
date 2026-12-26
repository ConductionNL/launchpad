/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The attention feed's browser half (openspec/specs/attention-feed). Pure
 * functions plus one loader: no component state lives here, so every rule can
 * be tested without mounting anything.
 *
 * A source is what an app declared in its `appinfo/attention.json`, as
 * `GET /api/attention/sources` returns it. For each one the feed asks
 * OpenRegister for a count as the signed-in user, decides whether it needs
 * attention, and builds the link into the app FROM THE SAME FILTER, so the
 * number and the list it opens cannot drift (REQ-ATT-003).
 *
 * A count that cannot run is a FAILED entry. It is never a zero: a zero says
 * "nothing to do", and that is the one thing a failure must not say
 * (REQ-ATT-005).
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { readCalendarEvents } from './calendarEventsRequest.js'

/** Most urgent first. */
export const SEVERITIES = ['error', 'warning', 'info']

const DAY_TOKEN = /^@today([+-])(\d+)d$/

/**
 * Format a date as local `YYYY-MM-DD`.
 *
 * @param {Date} date The date.
 * @return {string} The date-only string.
 */
function ymd(date) {
	const month = String(date.getMonth() + 1).padStart(2, '0')
	const day = String(date.getDate()).padStart(2, '0')
	return `${date.getFullYear()}-${month}-${day}`
}

/**
 * The signed-in user's id, for `@me`.
 *
 * @param {{userId: string}} ctx Who asks.
 * @return {string} The user id.
 * @throws {Error} Without a signed-in user.
 */
function currentUser(ctx) {
	if (!ctx.userId) {
		throw new Error('@me needs a signed-in user')
	}
	return ctx.userId
}

/** The tokens that need no argument, each resolved from the context. */
const FIXED_TOKENS = {
	'@me': currentUser,
	'@now': (ctx) => ctx.now.toISOString(),
	'@today': (ctx) => ymd(ctx.now),
	'@monthStart': ({ now }) => ymd(new Date(now.getFullYear(), now.getMonth(), 1)),
	'@quarterStart': ({ now }) =>
		ymd(new Date(now.getFullYear(), Math.floor(now.getMonth() / 3) * 3, 1)),
	'@yearStart': ({ now }) => ymd(new Date(now.getFullYear(), 0, 1)),
}

/**
 * Resolve one filter value. A value that starts with `@` MUST be a token this
 * function knows; anything else throws, so an unknown token fails its source
 * instead of being sent to OpenRegister as a literal (REQ-ATT-003).
 *
 * @param {unknown} value The filter value.
 * @param {{userId: string, now: Date}} ctx Who asks, and when.
 * @return {unknown} The resolved value.
 * @spec openspec/specs/attention-feed/spec.md#req-att-003
 */
export function resolveToken(value, ctx) {
	if (typeof value !== 'string' || value.charAt(0) !== '@') {
		return value
	}
	if (Object.hasOwn(FIXED_TOKENS, value)) {
		return FIXED_TOKENS[value](ctx)
	}
	const delta = DAY_TOKEN.exec(value)
	if (delta) {
		return shiftedDay(ctx.now, delta)
	}
	throw new Error(`unknown token ${value}`)
}

/**
 * The day `@today+Nd` or `@today-Nd` names.
 *
 * @param {Date} now Now.
 * @param {Array<string>} delta The token's match: sign and number of days.
 * @return {string} The date-only string.
 */
function shiftedDay(now, delta) {
	const days = Number(delta[2]) * (delta[1] === '-' ? -1 : 1)
	return ymd(new Date(now.getFullYear(), now.getMonth(), now.getDate() + days))
}

/**
 * Write a flat filter as query pairs, in the filter's own key order. A list
 * becomes repeated `key[]` pairs, the form OpenRegister reads as an IN-list.
 * `resolve` is applied to every value: the count passes the token resolver,
 * the link passes nothing.
 *
 * @param {object} filter The declared filter.
 * @param {(value: unknown) => unknown} [resolve] Maps each value before it is written.
 * @return {Array<[string, string]>} The pairs.
 * @spec openspec/specs/attention-feed/spec.md#req-att-003
 */
export function filterPairs(filter, resolve = (value) => value) {
	return Object.entries(filter || {}).flatMap(([key, value]) =>
		Array.isArray(value)
			? value.map((entry) => [`${key}[]`, String(resolve(entry))])
			: [[key, String(resolve(value))]],
	)
}

/**
 * Join pairs into a query string. Brackets in keys and `@` in values stay
 * readable (`deadline[lt]=@today%2B1d`); everything else is percent-encoded,
 * `+` included, because a bare `+` in a query reads as a space.
 *
 * @param {Array<[string, string]>} pairs The pairs.
 * @return {string} `a=b&c=d`, or an empty string.
 * @spec openspec/specs/attention-feed/spec.md#req-att-003
 */
export function toQuery(pairs) {
	return pairs
		.map(
			([key, value]) =>
				`${encodeURIComponent(key).replace(/%5B/g, '[').replace(/%5D/g, ']')}=${encodeURIComponent(value).replace(/%40/g, '@')}`,
		)
		.join('&')
}

/**
 * The OpenRegister request that counts a source, tokens resolved.
 *
 * @param {object} source A source from the sources endpoint.
 * @param {{userId: string, now: Date}} ctx Who asks, and when.
 * @return {string} App-relative URL, before `generateUrl`.
 * @spec openspec/specs/attention-feed/spec.md#req-att-003
 */
export function countPath(source, ctx) {
	const { register, schema, filter } = source.source
	const pairs = filterPairs(filter, (value) => resolveToken(value, ctx))
	pairs.push(['_limit', String(Math.max(1, Number(ctx?.perSource) || 1))])
	return `/apps/openregister/api/objects/${encodeURIComponent(register)}/${encodeURIComponent(schema)}?${toQuery(pairs)}`
}

/**
 * The link into the owning app: the declared path with the SAME filter as its
 * query, tokens left as written, which is what the apps' own links carry.
 *
 * @param {object} source A source from the sources endpoint.
 * @return {string} App-relative URL, before `generateUrl`.
 * @spec openspec/specs/attention-feed/spec.md#req-att-003
 */
export function actionPath(source) {
	// A calendar source (REQ-ATT-CALENDAR-001) has no filter: its plain path.
	const query = toQuery(filterPairs(source.source?.filter ?? {}))
	return query === '' ? source.action.path : `${source.action.path}?${query}`
}

/** The rule operators a source may declare, each comparing count to value. */
const OPERATORS = {
	gt: (count, value) => count > value,
	gte: (count, value) => count >= value,
	lt: (count, value) => value > count,
	lte: (count, value) => value >= count,
	eq: (count, value) => count === value,
	neq: (count, value) => count !== value,
}

/**
 * Whether a count needs attention under the source's rule.
 *
 * @param {number} count The count.
 * @param {string} op `gt`, `gte`, `lt`, `lte`, `eq` or `neq`.
 * @param {number} value The right-hand side.
 * @return {boolean} True when the item should be shown.
 * @spec openspec/specs/attention-feed/spec.md#req-att-004
 */
export function needsAttention(count, op, value) {
	if (!Object.hasOwn(OPERATORS, op)) {
		throw new Error(`unknown operator ${op}`)
	}
	return OPERATORS[op](count, value)
}

/**
 * Order the entries that need attention: severity, then the higher count,
 * then app name, then item id, so the order is stable.
 *
 * @param {Array<object>} entries Entries with `severity`, `count`, `appName`, `id`.
 * @return {Array<object>} A sorted copy.
 * @spec openspec/specs/attention-feed/spec.md#req-att-004
 */
export function rank(entries) {
	return [...entries].sort(
		(a, b) =>
			SEVERITIES.indexOf(a.severity) - SEVERITIES.indexOf(b.severity)
			|| b.count - a.count
			|| a.appName.localeCompare(b.appName)
			|| a.id.localeCompare(b.id),
	)
}

/**
 * Count one source. Resolves to an entry that is either checked (`count`,
 * `attention`) or failed (`failed: true`). It never rejects, so one source
 * cannot take the others down, and it never turns a failure into a zero.
 *
 * @param {object} source A source from the sources endpoint.
 * @param {{userId: string, now: Date}} ctx Who asks, and when.
 * @return {Promise<object>} The entry.
 * @spec openspec/specs/attention-feed/spec.md#req-att-005
 */
export async function checkSource(source, ctx) {
	const entry = sourceEntry(source)
	if (source.kind === 'calendar') {
		return checkCalendarSource(source, ctx, entry)
	}
	try {
		const { data } = await axios.get(
			generateUrl(countPath(source, readContext(source, ctx))),
		)
		const total = numericTotal(data)
		return {
			...entry,
			...countedFields(source, total),
			...recordFields(source),
			objects: Array.isArray(data?.results) ? data.results : [],
			schema: source.source.schema,
		}
	} catch (error) {
		return failedEntry(entry, error)
	}
}

/**
 * The count a count request answered.
 *
 * @param {object} data The answer.
 * @return {number} Its total.
 * @throws {Error} When the answer has no numeric total.
 */
function numericTotal(data) {
	const total = data?.total
	if (typeof total !== 'number' || !Number.isFinite(total)) {
		throw new Error('the answer has no numeric total')
	}
	return total
}

/**
 * The fields every entry carries, checked or failed.
 *
 * @param {object} source A source from the sources endpoint.
 * @return {object} The entry's identity, title, severity and link.
 */
function sourceEntry(source) {
	return {
		key: `${source.appId}/${source.id}`,
		id: source.id,
		appId: source.appId,
		appName: source.appName,
		title: source.title,
		severity: source.severity,
		actionLabel: source.action.label,
		href: generateUrl(actionPath(source)),
		...(Number.isInteger(source.position) ? { position: source.position } : {}),
	}
}

/**
 * The context a source is counted with: its own `perSource` raises how many
 * records the request lists.
 *
 * @param {object} source A source from the sources endpoint.
 * @param {{userId: string, now: Date, perSource?: number}} ctx Who asks, and when.
 * @return {object} The context for the count.
 */
function readContext(source, ctx) {
	if (!Number.isInteger(source.perSource)) {
		return ctx
	}
	return {
		...ctx,
		perSource: Math.max(Number(ctx?.perSource) || 1, source.perSource),
	}
}

/**
 * The fields of a checked entry that follow from its count.
 *
 * @param {object} source The source.
 * @param {number} count The count.
 * @return {object} `failed`, `count`, `attention`, `reason` and `itemPath`.
 */
function countedFields(source, count) {
	return {
		failed: false,
		count,
		attention: needsAttention(count, source.op, source.value),
		reason: source.reason.replace(/\{value\}/g, String(count)),
		itemPath: source.action.path,
	}
}

/**
 * A source's optional text, or '' when it is not a text.
 *
 * @param {object} source The source.
 * @param {string} key The field.
 * @return {string} The text, or ''.
 */
function textOf(source, key) {
	return typeof source[key] === 'string' ? source[key] : ''
}

/**
 * The per-record settings of a checked entry, each '' when the source sets none.
 *
 * @param {object} source The source.
 * @return {object} The record line, title, date fields and record path.
 */
function recordFields(source) {
	return {
		recordReason: textOf(source, 'recordReason'),
		recordTitle: textOf(source, 'recordTitle'),
		whenField: textOf(source, 'whenField'),
		whenPrecision: source.whenPrecision === 'day' ? 'day' : '',
		dueField: textOf(source, 'dueField'),
		recordPath: textOf(source, 'recordPath'),
	}
}

/**
 * A failed entry: the entry with the reason its count did not run.
 *
 * @param {object} entry The entry.
 * @param {unknown} error What went wrong.
 * @return {object} The failed entry.
 */
function failedEntry(entry, error) {
	return { ...entry, failed: true, error: error?.message || String(error) }
}

/**
 * Count a calendar source: as {@link checkSource}, its events the records.
 *
 * @param {object} source A calendar source.
 * @param {{userId: string, now: Date, perSource?: number, placementId?: number|string}} ctx Who asks, when, how many rows, and which placement.
 * @param {object} entry The entry fields every source carries.
 * @return {Promise<object>} The entry, checked or failed.
 * @spec openspec/changes/attention-calendar-source/specs/attention-feed/spec.md
 */
async function checkCalendarSource(source, ctx, entry) {
	try {
		const events = await calendarEvents(source, ctx)
		return {
			...entry,
			failed: false,
			count: events.length,
			attention: needsAttention(events.length, source.op, source.value),
			reason: source.reason.replace(/\{value\}/g, String(events.length)),
			recordReason: source.recordReason || '',
			recordTitle: source.recordTitle || '',
			whenField: source.whenField,
			whenPrecision: '',
			recordPath: source.recordPath,
			objects: events.slice(0, Math.max(1, ctx.perSource || 1)),
			itemPath: source.action.path,
			schema: '',
		}
	} catch (error) {
		return failedEntry(entry, error)
	}
}

/**
 * A source's per-record line filled from one record (REQ-ATT-RECORD-REASON-001):
 * `{path}` reads a field (dots for nested ones), `{path|longdate}` writes a
 * date with the month in words ("3 december"). An empty field leaves its
 * token empty; a line in which no token was filled reads as none.
 *
 * @param {string} template The line, or ''.
 * @param {object} record The record.
 * @param {string} [locale] The language for dates, the page's by default.
 * @return {string} The line, or '' without a template or text.
 * @spec openspec/changes/archive/2026-12-04-attention-row-meta/specs/attention-feed/spec.md
 */
export function recordLine(template, record, locale = pageLocale()) {
	if (!isTemplate(template) || !record || typeof record !== 'object') {
		return ''
	}
	return filledLine(template, (path, format) =>
		tokenText(fieldAt(record, path), { format, locale }),
	)
}

/**
 * A record line with its tokens filled.
 *
 * @param {string} template The line.
 * @param {function(string, string|undefined): string} fill The text of a token, given its path and format.
 * @return {string} The line, or '' when no token was filled.
 */
function filledLine(template, fill) {
	let filled = false
	const line = template.replace(
		/\{([A-Za-z0-9_.]+)(?:\|([a-z]+))?\}/g,
		(...match) => {
			const text = fill(match[1], match[2])
			filled = filled || text !== ''
			return text
		},
	)
	return filled ? line.trim() : ''
}

/**
 * The page's language, or undefined outside a browser or without one.
 *
 * @return {string|undefined} The language.
 */
function pageLocale() {
	return (
		(typeof document !== 'undefined' && document.documentElement.lang)
		|| undefined
	)
}

/**
 * Whether a record line template is a non-empty text.
 *
 * @param {unknown} template The template.
 * @return {boolean} True when it is.
 */
function isTemplate(template) {
	return typeof template === 'string' && template.trim() !== ''
}

/**
 * A record's field by its dotted path.
 *
 * @param {object} record The record.
 * @param {string} path The path, dots for nested fields.
 * @return {unknown} The value, or undefined.
 */
function fieldAt(record, path) {
	return path
		.split('.')
		.reduce(
			(at, key) => (at && typeof at === 'object' ? at[key] : undefined),
			record,
		)
}

/**
 * Whether a field value is empty: missing, null or ''.
 *
 * @param {unknown} value The value.
 * @return {boolean} True when it is empty.
 */
function isBlank(value) {
	return value === undefined || value === null || value === ''
}

/**
 * One token of a record line: the value as text, or a date in words for
 * `longdate`. '' for an empty value, an invalid date or an object.
 *
 * @param {unknown} value The field's value.
 * @param {{format: string|undefined, locale: string|undefined}} how The token's format (`longdate` or none) and the language for dates.
 * @return {string} The text, or ''.
 */
function tokenText(value, how) {
	if (isBlank(value)) {
		return ''
	}
	if (how.format === 'longdate') {
		return longDate(new Date(value), how.locale)
	}
	return typeof value === 'object' ? '' : String(value)
}

/**
 * A date with the month in words ("3 december"), in the given language when
 * the browser knows it.
 *
 * @param {Date} date The date.
 * @param {string|undefined} locale The language.
 * @return {string} The date, or '' when it is invalid.
 */
function longDate(date, locale) {
	if (Number.isNaN(date.getTime())) {
		return ''
	}
	const options = { day: 'numeric', month: 'long' }
	try {
		return new Intl.DateTimeFormat(locale, options).format(date)
	} catch {
		return new Intl.DateTimeFormat(undefined, options).format(date)
	}
}

/**
 * A record row's link (REQ-ATT-RECORD-PATH-001): the source's `recordPath`
 * filled from the record when every field it names has a value, else the
 * source's action path with the record's id.
 *
 * @param {object} entry The entry.
 * @param {object} record The record.
 * @param {string} id The record's id.
 * @return {string} The path, inside the app.
 */
function recordHref(entry, record, id) {
	const path = entry.recordPath ? filledRecordPath(entry.recordPath, record) : null
	return path ?? `${entry.itemPath}/${encodeURIComponent(id)}`
}

/**
 * A `recordPath` with every `{field}` filled from the record.
 *
 * @param {string} template The path.
 * @param {object} record The record.
 * @return {string|null} The path, or null when a field it names has no value.
 */
function filledRecordPath(template, record) {
	let complete = true
	const path = template.replace(/\{([A-Za-z0-9_.]+)\}/g, (whole, field) => {
		const value = fieldAt(record, field)
		if (isBlank(value) || typeof value === 'object') {
			complete = false
			return ''
		}
		return encodeURIComponent(String(value))
	})
	return complete ? path : null
}

/**
 * One card per record instead of one per source (LpToday "Vandaag eerst":
 * "Parkeervergunningen binnenstad … Zaak openen"): each record a source
 * counted becomes its own item, named by the record, with the source's title
 * as its reason and a link to the record. A source whose answer listed no
 * records stays one item.
 *
 * @param {Array<object>} entries Ranked entries that need attention.
 * @param {function(string, object): string} label Names the action, given the schema, when the source names none.
 * @return {Array<object>} The items.
 * @spec openspec/specs/attention-feed/spec.md#req-att-004
 * @spec openspec/changes/archive/2026-11-24-start-page-board-sync/specs/attention-feed/spec.md#requirement-vandaag-eerst-can-draw-one-card-per-record-req-att-007
 */
export function expandToRecords(entries, label) {
	const items = []
	for (const entry of entries) {
		const records = (entry.objects || []).filter(
			(record) => record && (record.id || record.uuid),
		)
		if (records.length === 0) {
			items.push(entry)
			continue
		}
		for (const record of records) {
			items.push(recordItem({ entry, label }, record))
		}
	}
	return items
}

/**
 * The item of one record a source counted.
 *
 * @param {{entry: object, label: function(string, object): string}} source The source's entry, and what names the action when the source names none.
 * @param {object} record The record.
 * @return {object} The item.
 */
function recordItem(source, record) {
	const { entry, label } = source
	const id = String(record.id || record.uuid)
	return {
		...entry,
		key: `${entry.key}/${id}`,
		id: `${entry.id}/${id}`,
		// The source's title line ("{subject}") when it sets one.
		title:
			recordLine(entry.recordTitle, record)
			|| String(record.title || record.name || id),
		// The source's per-record line ("{identifier} · termijn
		// {deadline|longdate}") when it sets one, else its title.
		reason: recordLine(entry.recordReason, record) || entry.title,
		// The source's own action ("Zaak openen") first (REQ-ATT-007).
		actionLabel: entry.actionLabel || label(entry.schema, record),
		href: generateUrl(recordHref(entry, record, id)),
		// The record itself, for a layout that reads one of its fields.
		record,
	}
}

const APP_ID = /^[a-z0-9][a-z0-9_-]{0,63}$/
const ITEM_ID = /^[a-z0-9][a-z0-9-]{0,63}$/
const SLUG = /^[A-Za-z0-9][A-Za-z0-9_-]{0,127}$/
// "/" is the app's own start page; any other path stays below it.
const APP_PATH = /^(?:\/|(\/[A-Za-z0-9._~-]+)+\/?)$/
const FIELD = /^[A-Za-z0-9_.]{1,128}$/
// "/" links every row to the app's start page (Tasks has no page per task id).
const RECORD_PATH = /^(?:\/|(\/([A-Za-z0-9._~-]|\{[A-Za-z0-9_.]+\})+)+\/?)$/
const MAX_PER_SOURCE = 100

/**
 * Whether a filter value is flat: a text, number or boolean, or a non-empty
 * list of those. The count and the link are written from the same filter.
 *
 * @param {unknown} value The value.
 * @return {boolean} True when it is flat.
 */
function isFlat(value) {
	const scalar = (entry) => ['string', 'number', 'boolean'].includes(typeof entry)
	return (
		scalar(value)
		|| (Array.isArray(value) && value.length > 0 && value.every(scalar))
	)
}

/**
 * Check a source the widget itself declares (`content.sources`) and give it
 * the shape the sources endpoint gives an app's declared item: the same
 * rules as `appinfo/attention.json`, with the owning app named in `appId`.
 * Its texts are written in the page's language, so they are not translated.
 *
 * @param {object} raw The declared source.
 * @return {object} The source, defaults filled in, `action.path` inside `/apps/<appId>`.
 * @throws {Error} With the reason when it breaks a rule.
 * @spec openspec/changes/archive/2026-12-04-attention-widget-sources/specs/attention-feed/spec.md
 */
export function widgetSource(raw) {
	const item = asObject(raw)
	if (item.kind === 'calendar') {
		return calendarSource(item)
	}
	requireMatch(item.appId, {
		pattern: APP_ID,
		message: '"appId" must be an app id',
	})
	requireTexts(item)
	const rule = sourceRule(item)
	const source = sourceRef(item.source)
	const path = item.action.path
	requireAppPath(
		path,
		'"action.path" must be a path inside the app, such as "/cases"',
	)
	return {
		appId: item.appId,
		appName: appNameOf(item, item.appId),
		id: item.id,
		title: item.title,
		reason: item.reason,
		...optionalText(item, 'recordReason'),
		// A row's own title from the record (REQ-ATT-RECORD-TITLE-001) and the
		// date its "when" column reads (REQ-ATT-WHEN-SOURCE-001).
		...optionalText(item, 'recordTitle'),
		...optionalField(item, 'whenField'),
		...dayPrecisionOf(item),
		// The record's due date for `order: "first"` (overdue, due today, undated),
		// and how many records the source reads so the pick sees past one page.
		...optionalField(item, 'dueField'),
		...perSourceOf(item),
		...recordPathOf(item),
		severity: rule.severity,
		source,
		op: rule.op,
		value: rule.value,
		action: { label: item.action.label, path: `/apps/${item.appId}${path}` },
	}
}

/**
 * A declared value as a plain object, or {} when it is not one.
 *
 * @param {unknown} raw The value.
 * @return {object} The object.
 */
function asObject(raw) {
	return raw && typeof raw === 'object' && !Array.isArray(raw) ? raw : {}
}

/**
 * Throw unless a declared value is a text the pattern accepts.
 *
 * @param {unknown} value The value.
 * @param {{pattern: RegExp, message: string}} rule The pattern, and the error message.
 * @throws {Error} When it is not a matching text.
 */
function requireMatch(value, rule) {
	if (typeof value !== 'string' || !rule.pattern.test(value)) {
		throw new Error(rule.message)
	}
}

/**
 * Throw unless a declared path stays inside its app.
 *
 * @param {unknown} path The path.
 * @param {string} message The error message.
 * @throws {Error} When it is not a path inside the app.
 */
function requireAppPath(path, message) {
	requireMatch(path, { pattern: APP_PATH, message })
	if (path.includes('..')) {
		throw new Error(message)
	}
}

/**
 * `{whenPrecision: 'day'}` when the declared source reads its date by the day, else {}.
 *
 * @param {object} item The declared source.
 * @return {object} The field to spread.
 */
function dayPrecisionOf(item) {
	return item.whenPrecision === 'day' ? { whenPrecision: 'day' } : {}
}

/**
 * Throw unless a declared text is a non-empty text.
 *
 * @param {string} name The field, for the message.
 * @param {unknown} text The value.
 * @throws {Error} When it is not a non-empty text.
 */
function requireText(name, text) {
	if (typeof text !== 'string' || text.trim() === '') {
		throw new Error(`"${name}" must be a text`)
	}
}

/**
 * Throw unless a declared source has a valid id and the texts every source shows.
 *
 * @param {object} item The declared source.
 * @throws {Error} With the reason when it breaks a rule.
 */
function requireTexts(item) {
	requireMatch(item.id, {
		pattern: ITEM_ID,
		message: '"id" must be lower-case letters, digits and hyphens',
	})
	requireText('title', item.title)
	requireText('reason', item.reason)
	requireText('action.label', item.action?.label)
}

/**
 * A declared source's rule, defaults filled in: severity `info`, `gt`, 0.
 *
 * @param {object} item The declared source.
 * @return {{severity: string, op: string, value: number}} The rule.
 * @throws {Error} With the reason when it breaks a rule.
 */
function sourceRule(item) {
	const severity = item.severity ?? 'info'
	if (!SEVERITIES.includes(severity)) {
		throw new Error('"severity" must be error, warning or info')
	}
	return {
		severity,
		op: ruleOperator(item.op ?? 'gt'),
		value: ruleValue(item.value ?? 0),
	}
}

/**
 * A rule's operator.
 *
 * @param {unknown} op The declared operator.
 * @return {string} The operator.
 * @throws {Error} When it is not one of the rule operators.
 */
function ruleOperator(op) {
	if (!Object.hasOwn(OPERATORS, op)) {
		throw new Error('"op" must be gt, gte, lt, lte, eq or neq')
	}
	return op
}

/**
 * A rule's right-hand side.
 *
 * @param {unknown} value The declared value.
 * @return {number} The value.
 * @throws {Error} When it is not a finite number.
 */
function ruleValue(value) {
	if (typeof value !== 'number' || !Number.isFinite(value)) {
		throw new Error('"value" must be a number')
	}
	return value
}

/**
 * The register, schema and flat filter a declared source counts.
 *
 * @param {unknown} declared The declared `source`.
 * @return {{register: string, schema: string, filter: object}} The reference.
 * @throws {Error} With the reason when it breaks a rule.
 */
function sourceRef(declared) {
	const source = declared && typeof declared === 'object' ? declared : {}
	for (const field of ['register', 'schema']) {
		requireMatch(source[field], {
			pattern: SLUG,
			message: `"source.${field}" must be a slug`,
		})
	}
	return {
		register: source.register,
		schema: source.schema,
		filter: flatFilter(source.filter ?? {}),
	}
}

/**
 * A declared filter, when it is an object of flat values.
 *
 * @param {unknown} filter The declared filter.
 * @return {object} The filter.
 * @throws {Error} With the reason when it breaks a rule.
 */
function flatFilter(filter) {
	if (asObject(filter) !== filter) {
		throw new Error('"source.filter" must be an object')
	}
	for (const [key, entry] of Object.entries(filter)) {
		if (!isFlat(entry)) {
			throw new Error(
				`filter "${key}" must be a text, number, boolean or a list of those`,
			)
		}
	}
	return filter
}

/**
 * A declared source's app name, else the fallback.
 *
 * @param {object} item The declared source.
 * @param {string} fallback The name without one.
 * @return {string} The name.
 */
function appNameOf(item, fallback) {
	return typeof item.appName === 'string' && item.appName.trim() !== ''
		? item.appName
		: fallback
}

/**
 * `{key: text}` when the declared source sets a non-empty text there, else {}.
 *
 * @param {object} item The declared source.
 * @param {string} key The field.
 * @return {object} The field to spread.
 */
function optionalText(item, key) {
	return typeof item[key] === 'string' && item[key].trim() !== ''
		? { [key]: item[key] }
		: {}
}

/**
 * `{key: path}` when the declared source names a record field there, else {}.
 *
 * @param {object} item The declared source.
 * @param {string} key The field.
 * @return {object} The field to spread.
 */
function optionalField(item, key) {
	return typeof item[key] === 'string' && FIELD.test(item[key])
		? { [key]: item[key] }
		: {}
}

/**
 * How many records a declared source reads, capped, or {} for the default.
 *
 * @param {object} item The declared source.
 * @return {object} The field to spread.
 */
function perSourceOf(item) {
	return Number.isInteger(item.perSource) && item.perSource >= 1
		? { perSource: Math.min(item.perSource, MAX_PER_SOURCE) }
		: {}
}

/**
 * Where a record's row links to, inside the app (REQ-ATT-RECORD-PATH-001):
 * "/clients/{customerId}" for a record without a page of its own.
 *
 * @param {object} item The declared source.
 * @return {object} The `recordPath` to spread, or {}.
 */
function recordPathOf(item) {
	const path = item.recordPath
	return typeof path === 'string' && RECORD_PATH.test(path) && !path.includes('..')
		? { recordPath: `/apps/${item.appId}${path}` }
		: {}
}

const CALENDAR_APP = 'calendar'
const WINDOW_TOKEN = /^@(now|today|today[+-]\d+d)$/

/**
 * Check a widget source of `kind: "calendar"` (REQ-ATT-CALENDAR-001): the
 * reader's events from the calendars the placement names, in a window and,
 * optionally, with a text in their title. Rows link into the Calendar app.
 *
 * @param {object} item The declared source.
 * @return {object} The source, defaults filled in.
 * @throws {Error} With the reason when it breaks a rule.
 * @spec openspec/changes/attention-calendar-source/specs/attention-feed/spec.md
 */
export function calendarSource(item) {
	requireTexts(item)
	const rule = sourceRule(item)
	const from = windowToken('from', item.from ?? '@now')
	const to = windowToken('to', item.to ?? '@today+1d')
	const titleContains = titleContainsOf(item)
	const href = calendarHref(item.action.path ?? '/')
	return {
		kind: 'calendar',
		appId: CALENDAR_APP,
		appName: appNameOf(item, CALENDAR_APP),
		id: item.id,
		title: item.title,
		reason: item.reason,
		...optionalText(item, 'recordReason'),
		...optionalText(item, 'recordTitle'),
		whenField: optionalField(item, 'whenField').whenField ?? 'start',
		...titleContains,
		recordPath: href,
		...rule,
		from,
		to,
		action: { label: item.action.label, path: href },
	}
}

/**
 * The text a calendar source's event titles must hold, to spread.
 *
 * @param {object} item The declared source.
 * @return {object} `{titleContains}`, or {} without one.
 * @throws {Error} When it is set but not a non-empty text.
 */
function titleContainsOf(item) {
	if (item.titleContains === undefined) {
		return {}
	}
	requireText('titleContains', item.titleContains)
	return { titleContains: item.titleContains }
}

/**
 * A calendar window bound, when it is a token the window reads.
 *
 * @param {string} name The field, for the message.
 * @param {unknown} token The declared token.
 * @return {string} The token.
 * @throws {Error} When it is not @now, @today or @today+Nd.
 */
function windowToken(name, token) {
	if (typeof token !== 'string' || !WINDOW_TOKEN.test(token)) {
		throw new Error(`"${name}" must be @now, @today or @today+Nd`)
	}
	return token
}

/**
 * The link into the Calendar app for a declared path.
 *
 * @param {unknown} path The declared `action.path`.
 * @return {string} The app-relative link.
 * @throws {Error} When the path is not inside the Calendar app.
 */
function calendarHref(path) {
	if (path === '/') {
		return `/apps/${CALENDAR_APP}`
	}
	requireAppPath(
		path,
		'"action.path" must be a path inside the Calendar app, such as "/"',
	)
	return `/apps/${CALENDAR_APP}${path}`
}

/**
 * A window token as a moment: `@now` as is, a day token at local midnight.
 *
 * @param {string} token The token.
 * @param {{userId: string, now: Date}} ctx Who asks, and when.
 * @return {string} An ISO 8601 time.
 */
function windowBound(token, ctx) {
	const at = resolveToken(token, { ...ctx, userId: ctx.userId || '-' })
	if (/^\d{4}-\d{2}-\d{2}$/.test(at)) {
		const [year, month, day] = at.split('-').map(Number)
		return new Date(year, month - 1, day).toISOString()
	}
	return at
}

/**
 * Count a calendar source (REQ-ATT-CALENDAR-001) from the calendar events
 * endpoint of the widget's own placement. Events that ended before the
 * window opened, or whose title lacks `titleContains`, are left out.
 *
 * @param {object} source A calendar source from {@link calendarSource}.
 * @param {{userId: string, now: Date, perSource?: number, placementId?: number|string}} ctx Who asks, when, how many rows, and which placement.
 * @return {Promise<Array<object>>} The events, each with an `id`.
 * @throws {Error} When the placement is unknown or the endpoint fails.
 */
async function calendarEvents(source, ctx) {
	if (
		ctx.placementId === undefined
		|| ctx.placementId === null
		|| ctx.placementId === ''
	) {
		throw new Error('a calendar source needs its placement')
	}
	const from = windowBound(source.from, ctx)
	const to = windowBound(source.to, ctx)
	const data = await readCalendarEvents(ctx.placementId, { from, to })
	const events = data?.events
	if (!Array.isArray(events)) {
		throw new Error('the answer has no events')
	}
	return windowEvents(events, {
		needle: titleNeedle(source),
		opened: new Date(from).getTime(),
	})
}

/**
 * The lower-cased text a calendar source's event titles must hold, '' for any.
 *
 * @param {object} source The calendar source.
 * @return {string} The text.
 */
function titleNeedle(source) {
	return typeof source.titleContains === 'string'
		? source.titleContains.toLocaleLowerCase()
		: ''
}

/**
 * The events a calendar source counts: objects, with the needle in their
 * title, not ended before the window opened, each with an `id`.
 *
 * @param {Array<unknown>} events The endpoint's events.
 * @param {{needle: string, opened: number}} range The lower-cased title text, and when the window opened in milliseconds.
 * @return {Array<object>} The events.
 */
function windowEvents(events, range) {
	const { needle, opened } = range
	return events
		.filter((event) => event && typeof event === 'object')
		.filter((event) => titleHolds(event, needle))
		.filter((event) => !(new Date(event.end || event.start).getTime() < opened))
		.map((event, index) => ({
			...event,
			id: String(event.uid || `${event.start}/${index}`),
		}))
}

/**
 * Whether an event's title holds the text, case-insensitively.
 *
 * @param {object} event The event.
 * @param {string} needle The lower-cased text; '' holds always.
 * @return {boolean} True when it holds.
 */
function titleHolds(event, needle) {
	return (
		needle === ''
		|| String(event.title || '')
			.toLocaleLowerCase()
			.includes(needle)
	)
}

/**
 * Load the whole feed: the declared sources, each one counted.
 *
 * Rejects only when the sources endpoint itself fails; the widget then says
 * the list could not be loaded.
 *
 * @param {{now?: Date, perSource?: number, sources?: Array<object>, appSources?: boolean, placementId?: number|string}} [ctx] When (default now), how many records to list per source (default 1, only counted), the sources the widget itself declares (`content.sources`, after the apps' own), whether the apps' own sources count (default true), and the widget's placement (for a calendar source). Who asks comes from the endpoint.
 * @return {Promise<{items: Array<object>, failedApps: Array<string>, sourceCount: number, read: Array<{register: string, schema: string}>}>} The ranked items that need attention, the names of apps whose count failed or whose declaration is invalid, how many sources were declared, and the register and schema pairs read.
 * @spec openspec/specs/attention-feed/spec.md#req-att-005
 */
export async function loadAttentionFeed(ctx = {}) {
	const { data } = await axios.get(
		generateUrl('/apps/launchpad/api/attention/sources'),
	)
	const context = feedContext(data, ctx)
	// `appSources: false` (REQ-ATT-WIDGET-ONLY-001): only the widget's own
	// sources count; the apps' declarations are left out, not failed.
	const withApps = ctx.appSources !== false
	const sources = appList(withApps, data?.sources)
	const invalid = appList(withApps, data?.invalid)
	// The widget's own sources (content.sources): checked by the same rules,
	// an invalid one named as failed like an invalid app declaration.
	const declared = Array.isArray(ctx.sources) ? ctx.sources : []
	const checked = declared.map(declaredSource)
	sources.push(...checked.filter((c) => c.source).map((c) => c.source))
	invalid.push(...checked.filter((c) => c.invalid).map((c) => c.invalid))

	const entries = await Promise.all(
		sources.map((source) => checkSource(source, context)),
	)

	return {
		items: rank(entries.filter((entry) => !entry.failed && entry.attention)),
		failedApps: failedNames(entries, invalid),
		sourceCount: sources.length + invalid.length,
		// The register and schema pairs read, so a widget can follow them
		// (widget-subscriptions).
		read: readPairs(sources),
	}
}

/**
 * The names of the apps whose count failed or whose declaration is invalid,
 * each once, sorted.
 *
 * @param {Array<object>} entries The checked entries.
 * @param {Array<object>} invalid The invalid declarations.
 * @return {Array<string>} The names.
 */
function failedNames(entries, invalid) {
	const names = [
		...entries.filter((entry) => entry.failed).map((entry) => entry.appName),
		...invalid.map((entry) => entry.appName || entry.appId),
	]
	return [...new Set(names)].sort((a, b) => a.localeCompare(b))
}

/**
 * The register and schema pairs a list of sources reads.
 *
 * @param {Array<object>} sources The checked sources.
 * @return {Array<{register: string, schema: string}>} The pairs.
 */
function readPairs(sources) {
	return sources
		.filter((source) => source?.source?.schema)
		.map((source) => ({
			register: source.source.register,
			schema: source.source.schema,
		}))
}

/**
 * The context every source of the feed is counted with.
 *
 * @param {object} data The sources endpoint's answer, naming who asks.
 * @param {object} ctx The feed's options.
 * @return {{userId: string, now: Date, perSource: number, placementId: number|string|undefined}} The context.
 */
function feedContext(data, ctx) {
	return {
		userId: data?.userId || '',
		now: ctx.now || new Date(),
		perSource: ctx.perSource || 1,
		placementId: ctx.placementId,
	}
}

/**
 * A copy of a list the sources endpoint answered, or [] when the apps'
 * declarations are left out or the answer has none.
 *
 * @param {boolean} withApps Whether the apps' declarations count.
 * @param {unknown} list The answered list.
 * @return {Array<object>} The copy.
 */
function appList(withApps, list) {
	return withApps && Array.isArray(list) ? [...list] : []
}

/**
 * Check one source the widget declares: the source with its declared
 * position (the tier order of `order: "first"`), or why it is invalid.
 *
 * @param {unknown} raw The declared source.
 * @param {number} position Its place in `content.sources`.
 * @return {{source: object}|{invalid: object}} The checked source, or the failed declaration.
 */
function declaredSource(raw, position) {
	try {
		return { source: { ...widgetSource(raw), position } }
	} catch (error) {
		const appId = typeof raw?.appId === 'string' ? raw.appId : ''
		return {
			invalid: {
				appId,
				appName: raw?.appName || appId || 'launchpad',
				message: error.message,
			},
		}
	}
}

/**
 * The date a row's "when" column reads: the source's `whenField`, else the
 * widget's (REQ-ATT-WHEN-SOURCE-001).
 *
 * @param {object} item A feed item; a per-record item carries `record`.
 * @param {string} [fallback] The widget's `content.whenField`.
 * @return {Date|null} The date, or null without one.
 * @spec openspec/specs/attention-feed/spec.md#req-att-when-source-001
 */
export function whenDate(item, fallback = '') {
	const raw = whenRaw(item, item?.whenField || fallback)
	return raw ? validDate(raw) : null
}

/**
 * The value of a feed item's record in the given field.
 *
 * @param {object} item A feed item.
 * @param {unknown} field The field.
 * @return {unknown} The value, or undefined without a field name.
 */
function whenRaw(item, field) {
	return typeof field === 'string' && field !== ''
		? item?.record?.[field]
		: undefined
}

/**
 * A date from a record's value.
 *
 * @param {unknown} raw The value.
 * @return {Date|null} The date, or null when it is not one.
 */
function validDate(raw) {
	const date = new Date(raw)
	return Number.isNaN(date.getTime()) ? null : date
}

/**
 * Items in the order of their "when" date, earliest first; items without one
 * keep their ranked order after them (`content.order: "when"`, REQ-ATT-ORDER-WHEN-001).
 *
 * @param {Array<object>} items The ranked items.
 * @param {string} [fallback] The widget's `content.whenField`.
 * @return {Array<object>} A new, ordered list.
 */
export function orderByWhen(items, fallback = '') {
	return items
		.map((item, index) => ({
			item,
			index,
			at: whenDate(item, fallback)?.getTime() ?? Infinity,
		}))
		.sort((a, b) => a.at - b.at || a.index - b.index)
		.map(({ item }) => item)
}

const UNDATED_TIER = 1000
const LATER_TIER = UNDATED_TIER - 1

/**
 * The local midnight of a date, `days` later.
 *
 * @param {Date} date The date.
 * @param {number} days Days to add.
 * @return {number} Milliseconds.
 */
function midnight(date, days) {
	return new Date(
		date.getFullYear(),
		date.getMonth(),
		date.getDate() + days,
	).getTime()
}

/**
 * The moment a record was made, for "oldest first": `created`, else its
 * `@self.created`, else none.
 *
 * @param {object} record The record.
 * @return {number} Milliseconds, Infinity without one.
 */
function createdAt(record) {
	const raw = record?.created ?? record?.['@self']?.created
	const at = raw ? new Date(raw).getTime() : NaN
	return Number.isNaN(at) ? Infinity : at
}

/**
 * Where a record with a due date stands in the pick: overdue (tier 0), due
 * today (1), due on a later day (after the other sources, soonest first), no
 * due date (last, oldest first).
 *
 * @param {{record: object, dueField: string}} item A feed item of a source with a `dueField`.
 * @param {Date} now Now.
 * @return {{tier: number, at: number, overdue: boolean}|null} Its place.
 */
function duePlace(item, now) {
	const raw = item.record[item.dueField]
	const at = raw ? new Date(raw).getTime() : NaN
	if (Number.isNaN(at)) {
		return { tier: UNDATED_TIER, at: createdAt(item.record), overdue: false }
	}
	if (at < midnight(now, 0)) {
		return { tier: 0, at, overdue: true }
	}
	return at < midnight(now, 1)
		? { tier: 1, at, overdue: false }
		: { tier: LATER_TIER, at, overdue: false }
}

/**
 * Where an item stands in the pick, or null when it does not belong today.
 * A record of a source with a `dueField`: overdue (tier 0), due today (1),
 * due later (after the other sources, soonest first), no due date (last,
 * oldest first). Every other item:
 * the tier of its source's declared position, after the due tiers.
 *
 * @param {object} item A feed item.
 * @param {Date} now Now.
 * @return {{tier: number, at: number, overdue: boolean}|null} Its place.
 */
function firstPlace(item, now) {
	if (item?.dueField && item.record) {
		return duePlace(item, now)
	}
	const position = Number.isInteger(item?.position)
		? item.position
		: UNDATED_TIER - 2
	return {
		tier: 2 + position,
		at: whenDate(item)?.getTime() ?? Infinity,
		overdue: false,
	}
}

/**
 * The "Vandaag eerst" pick (`content.order: "first"`): overdue and due-today
 * records first, then the other sources in the order the widget declares them
 * (tickets waiting on you, today's agenda), earliest first within each; then
 * records due on a later day, soonest first; a record without a due date only
 * fills what is left, oldest first. An overdue record is marked urgent.
 *
 * @param {Array<object>} items The expanded feed items.
 * @param {Date} [now] Now.
 * @return {Array<object>} A new, ordered list.
 * @spec openspec/changes/today-first-pick/specs/today-first-widget/spec.md
 */
export function orderFirst(items, now = new Date()) {
	return items
		.map((item, index) => ({ item, index, place: firstPlace(item, now) }))
		.filter(({ place }) => place !== null)
		.sort(
			(a, b) =>
				a.place.tier - b.place.tier
				|| a.place.at - b.place.at
				|| a.index - b.index,
		)
		.map(({ item, place }) =>
			place.overdue ? { ...item, severity: 'error' } : item,
		)
}
