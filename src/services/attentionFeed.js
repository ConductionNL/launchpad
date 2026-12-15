/**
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
	const now = ctx.now
	if (value === '@me') {
		if (!ctx.userId) {
			throw new Error('@me needs a signed-in user')
		}
		return ctx.userId
	}
	if (value === '@now') {
		return now.toISOString()
	}
	if (value === '@today') {
		return ymd(now)
	}
	const delta = DAY_TOKEN.exec(value)
	if (delta) {
		const days = Number(delta[2]) * (delta[1] === '-' ? -1 : 1)
		return ymd(new Date(now.getFullYear(), now.getMonth(), now.getDate() + days))
	}
	if (value === '@monthStart') {
		return ymd(new Date(now.getFullYear(), now.getMonth(), 1))
	}
	if (value === '@quarterStart') {
		return ymd(
			new Date(now.getFullYear(), Math.floor(now.getMonth() / 3) * 3, 1),
		)
	}
	if (value === '@yearStart') {
		return ymd(new Date(now.getFullYear(), 0, 1))
	}
	throw new Error(`unknown token ${value}`)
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
	const pairs = []
	for (const [key, value] of Object.entries(filter || {})) {
		if (Array.isArray(value)) {
			for (const entry of value) {
				pairs.push([`${key}[]`, String(resolve(entry))])
			}
		} else {
			pairs.push([key, String(resolve(value))])
		}
	}
	return pairs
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
		const read = readContext(source, ctx)
		const { data } = await axios.get(generateUrl(countPath(source, read)))
		const total = numericTotal(data)
		return {
			...entry,
			failed: false,
			count: total,
			attention: needsAttention(total, source.op, source.value),
			reason: source.reason.replace(/\{value\}/g, String(total)),
			...recordFields(source),
			objects: Array.isArray(data?.results) ? data.results : [],
			itemPath: source.action.path,
			schema: source.source.schema,
		}
	} catch (error) {
		return failedEntry(entry, error)
	}
}

/**
 * The fields every entry carries, checked or failed.
 *
 * @param {object} source A source from the sources endpoint.
 * @return {object} The entry.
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
 * The read context of a source: a source that reads more records per page
 * than the placement asks for widens the page, never narrows it.
 *
 * @param {object} source The source.
 * @param {object} ctx Who asks, and when.
 * @return {object} The context to count with.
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
 * The numeric total of a count answer.
 *
 * @param {object} data The answer.
 * @return {number} The total.
 * @throws {Error} When the answer has none.
 */
function numericTotal(data) {
	const total = data?.total
	refuse(
		typeof total !== 'number' || !Number.isFinite(total),
		'the answer has no numeric total',
	)
	return total
}

/**
 * A value when it is a string, else ''.
 *
 * @param {unknown} value The value.
 * @return {string} The text.
 */
function textOr(value) {
	return typeof value === 'string' ? value : ''
}

/**
 * The per-record settings of an app source, '' where it sets none.
 *
 * @param {object} source The source.
 * @return {object} The entries to spread.
 */
function recordFields(source) {
	return {
		recordReason: textOr(source.recordReason),
		recordTitle: textOr(source.recordTitle),
		whenField: textOr(source.whenField),
		whenPrecision: source.whenPrecision === 'day' ? 'day' : '',
		dueField: textOr(source.dueField),
		recordPath: textOr(source.recordPath),
	}
}

/**
 * An entry that failed, with the reason.
 *
 * @param {object} entry The entry fields.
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
	if (!isText(template) || !record || typeof record !== 'object') {
		return ''
	}
	let filled = false
	const line = template.replace(
		/\{([A-Za-z0-9_.]+)(?:\|([a-z]+))?\}/g,
		(whole, path, format) => {
			const text = tokenText(fieldAt(record, path), format, locale)
			filled = filled || text !== ''
			return text
		},
	)
	return filled ? line.trim() : ''
}

/**
 * The page's language, or undefined outside a page.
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
 * The value at a dotted path in a record.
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
 * Whether a field value is empty for a template: absent, null or ''.
 *
 * @param {unknown} value The value.
 * @return {boolean} True when empty.
 */
function isBlank(value) {
	return value === undefined || value === null || value === ''
}

/**
 * One filled token of a per-record line: '' for an empty field, an object or
 * an unreadable date.
 *
 * @param {unknown} value The field's value.
 * @param {string|undefined} format The token's format, `longdate` or none.
 * @param {string|undefined} locale The language for dates.
 * @return {string} The text.
 */
function tokenText(value, format, locale) {
	if (isBlank(value)) {
		return ''
	}
	if (format === 'longdate') {
		return longDate(value, locale)
	}
	return typeof value === 'object' ? '' : String(value)
}

/**
 * A date with the month in words ("3 december"), '' when unreadable.
 *
 * @param {unknown} value The date.
 * @param {string|undefined} locale The language, the runtime's when it is unknown.
 * @return {string} The text.
 */
function longDate(value, locale) {
	const date = new Date(value)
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
	if (entry.recordPath) {
		let complete = true
		const path = entry.recordPath.replace(
			/\{([A-Za-z0-9_.]+)\}/g,
			(whole, field) => {
				const value = fieldAt(record, field)
				if (isBlank(value) || typeof value === 'object') {
					complete = false
					return ''
				}
				return encodeURIComponent(String(value))
			},
		)
		if (complete) {
			return path
		}
	}
	return `${entry.itemPath}/${encodeURIComponent(id)}`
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
			const id = String(record.id || record.uuid)
			items.push({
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
			})
		}
	}
	return items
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
 * Throw `message` when `broken` holds: the one way a declared source is refused.
 *
 * @param {boolean} broken Whether the rule is broken.
 * @param {string} message Why.
 * @throws {Error} With `message` when `broken`.
 */
function refuse(broken, message) {
	if (broken) {
		throw new Error(message)
	}
}

/**
 * A value when it is a plain object, else an empty one.
 *
 * @param {unknown} value The value.
 * @return {object} The object.
 */
function plainObject(value) {
	return value && typeof value === 'object' && !Array.isArray(value) ? value : {}
}

/**
 * Whether a value is a non-empty text.
 *
 * @param {unknown} value The value.
 * @return {boolean} True for a string with more than white space.
 */
function isText(value) {
	return typeof value === 'string' && value.trim() !== ''
}

/**
 * Whether a value is a string that matches a pattern.
 *
 * @param {unknown} value The value.
 * @param {RegExp} pattern The pattern.
 * @return {boolean} True when it is a matching string.
 */
function matches(value, pattern) {
	return typeof value === 'string' && pattern.test(value)
}

/**
 * `{ [name]: item[name] }` when that is a non-empty text, else nothing.
 *
 * @param {object} item The declared source.
 * @param {string} name The key.
 * @return {object} The entry to spread, or an empty object.
 */
function optionalText(item, name) {
	return isText(item[name]) ? { [name]: item[name] } : {}
}

/**
 * `{ [name]: item[name] }` when that is a record field name, else nothing.
 *
 * @param {object} item The declared source.
 * @param {string} name The key.
 * @return {object} The entry to spread, or an empty object.
 */
function optionalField(item, name) {
	return matches(item[name], FIELD) ? { [name]: item[name] } : {}
}

/**
 * The id, title, reason and action label every declared source carries.
 *
 * @param {object} item The declared source.
 * @throws {Error} With the reason when one is missing.
 */
function checkCommonTexts(item) {
	refuse(
		!matches(item.id, ITEM_ID),
		'"id" must be lower-case letters, digits and hyphens',
	)
	for (const [name, text] of [
		['title', item.title],
		['reason', item.reason],
		['action.label', item.action?.label],
	]) {
		refuse(!isText(text), `"${name}" must be a text`)
	}
}

/**
 * The severity, operator and value of a declared source, defaults filled in.
 *
 * @param {object} item The declared source.
 * @return {{severity: string, op: string, value: number}} The rule.
 * @throws {Error} With the reason when one is wrong.
 */
function checkRule(item) {
	const severity = item.severity ?? 'info'
	refuse(
		!SEVERITIES.includes(severity),
		'"severity" must be error, warning or info',
	)
	const op = item.op ?? 'gt'
	refuse(!Object.hasOwn(OPERATORS, op), '"op" must be gt, gte, lt, lte, eq or neq')
	const value = item.value ?? 0
	refuse(
		typeof value !== 'number' || !Number.isFinite(value),
		'"value" must be a number',
	)
	return { severity, op, value }
}

/**
 * The register, schema and filter an app source counts in.
 *
 * @param {object} item The declared source.
 * @return {{register: string, schema: string, filter: object}} The source.
 * @throws {Error} With the reason when one is wrong.
 */
function checkObjectSource(item) {
	const source = item.source && typeof item.source === 'object' ? item.source : {}
	for (const field of ['register', 'schema']) {
		refuse(!matches(source[field], SLUG), `"source.${field}" must be a slug`)
	}
	const filter = source.filter ?? {}
	refuse(
		typeof filter !== 'object' || filter === null || Array.isArray(filter),
		'"source.filter" must be an object',
	)
	for (const [key, entry] of Object.entries(filter)) {
		refuse(
			!isFlat(entry),
			`filter "${key}" must be a text, number, boolean or a list of those`,
		)
	}
	return { register: source.register, schema: source.schema, filter }
}

/**
 * Whether a path is a path inside an app without a parent step.
 *
 * @param {unknown} path The path.
 * @param {RegExp} pattern The allowed shape.
 * @return {boolean} True when it is safe.
 */
function isInnerPath(path, pattern) {
	return matches(path, pattern) && !path.includes('..')
}

/**
 * The optional extras of an app source: the record's own reason, title, the
 * date its "when" column reads (REQ-ATT-RECORD-TITLE-001,
 * REQ-ATT-WHEN-SOURCE-001), the due date and page size for `order: "first"`,
 * and where a record's row links to (REQ-ATT-RECORD-PATH-001).
 *
 * @param {object} item The declared source.
 * @return {object} The entries to spread.
 */
function appSourceExtras(item) {
	return {
		...optionalText(item, 'recordReason'),
		...optionalText(item, 'recordTitle'),
		...optionalField(item, 'whenField'),
		...(item.whenPrecision === 'day' ? { whenPrecision: 'day' } : {}),
		...optionalField(item, 'dueField'),
		...(Number.isInteger(item.perSource) && item.perSource >= 1
			? { perSource: Math.min(item.perSource, MAX_PER_SOURCE) }
			: {}),
		...(isInnerPath(item.recordPath, RECORD_PATH)
			? { recordPath: `/apps/${item.appId}${item.recordPath}` }
			: {}),
	}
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
	const item = plainObject(raw)
	if (item.kind === 'calendar') {
		return calendarSource(item)
	}
	refuse(!matches(item.appId, APP_ID), '"appId" must be an app id')
	checkCommonTexts(item)
	const { severity, op, value } = checkRule(item)
	const source = checkObjectSource(item)
	const path = item.action.path
	refuse(
		!isInnerPath(path, APP_PATH),
		'"action.path" must be a path inside the app, such as "/cases"',
	)
	return {
		appId: item.appId,
		appName: isText(item.appName) ? item.appName : item.appId,
		id: item.id,
		title: item.title,
		reason: item.reason,
		...appSourceExtras(item),
		severity,
		source,
		op,
		value,
		action: { label: item.action.label, path: `/apps/${item.appId}${path}` },
	}
}

const CALENDAR_APP = 'calendar'
const WINDOW_TOKEN = /^@(now|today|today[+-]\d+d)$/

/**
 * The window of a calendar source, defaults filled in.
 *
 * @param {object} item The declared source.
 * @return {{from: string, to: string}} The window tokens.
 * @throws {Error} With the reason when a token is wrong.
 */
function checkWindow(item) {
	const from = item.from ?? '@now'
	const to = item.to ?? '@today+1d'
	for (const [name, token] of [
		['from', from],
		['to', to],
	]) {
		refuse(
			!matches(token, WINDOW_TOKEN),
			`"${name}" must be @now, @today or @today+Nd`,
		)
	}
	return { from, to }
}

/**
 * The link of a calendar source, inside the Calendar app.
 *
 * @param {object} item The declared source.
 * @return {string} The href.
 * @throws {Error} With the reason when the path is wrong.
 */
function calendarHref(item) {
	const path = item.action.path ?? '/'
	refuse(
		path !== '/' && !isInnerPath(path, APP_PATH),
		'"action.path" must be a path inside the Calendar app, such as "/"',
	)
	return `/apps/${CALENDAR_APP}${path === '/' ? '' : path}`
}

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
	checkCommonTexts(item)
	const { severity, op, value } = checkRule(item)
	const { from, to } = checkWindow(item)
	refuse(
		item.titleContains !== undefined && !isText(item.titleContains),
		'"titleContains" must be a text',
	)
	const href = calendarHref(item)
	return {
		kind: 'calendar',
		appId: CALENDAR_APP,
		appName: isText(item.appName) ? item.appName : CALENDAR_APP,
		id: item.id,
		title: item.title,
		reason: item.reason,
		...optionalText(item, 'recordReason'),
		...optionalText(item, 'recordTitle'),
		whenField: matches(item.whenField, FIELD) ? item.whenField : 'start',
		...(typeof item.titleContains === 'string'
			? { titleContains: item.titleContains }
			: {}),
		recordPath: href,
		severity,
		op,
		value,
		from,
		to,
		action: { label: item.action.label, path: href },
	}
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
	refuse(isBlank(ctx.placementId), 'a calendar source needs its placement')
	const from = windowBound(source.from, ctx)
	const to = windowBound(source.to, ctx)
	const { data } = await axios.get(
		generateUrl('/apps/launchpad/api/widgets/calendar/{placementId}/events', {
			placementId: ctx.placementId,
		}),
		{ params: { from, to } },
	)
	const events = data?.events
	refuse(!Array.isArray(events), 'the answer has no events')
	const opened = new Date(from).getTime()
	const needle = textOr(source.titleContains).toLocaleLowerCase()
	return events
		.filter((event) => event && typeof event === 'object')
		.filter((event) => titleHas(event, needle))
		.filter((event) => !(new Date(event.end || event.start).getTime() < opened))
		.map((event, index) => ({
			...event,
			id: String(event.uid || `${event.start}/${index}`),
		}))
}

/**
 * Whether an event's title holds a lower-case text; any title holds ''.
 *
 * @param {object} event The event.
 * @param {string} needle The text, lower case.
 * @return {boolean} True when it holds it.
 */
function titleHas(event, needle) {
	return (
		needle === ''
		|| String(event.title || '')
			.toLocaleLowerCase()
			.includes(needle)
	)
}

/**
 * A copy of a list, or an empty one.
 *
 * @param {unknown} value The list.
 * @return {Array} The copy.
 */
function listOf(value) {
	return Array.isArray(value) ? [...value] : []
}

/**
 * Who asks and when, for every source of one feed.
 *
 * @param {object} data The sources endpoint's answer.
 * @param {object} ctx The caller's context.
 * @return {object} The context.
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
 * The widget's own sources (content.sources), checked by the same rules: a
 * valid one joins `sources` at its declared position (the tier order of
 * `order: "first"`), an invalid one is named in `invalid` like an invalid app
 * declaration.
 *
 * @param {unknown} declared The declared sources.
 * @param {Array<object>} sources The sources to count, added to.
 * @param {Array<object>} invalid The invalid declarations, added to.
 */
function addDeclaredSources(declared, sources, invalid) {
	for (const [position, raw] of listOf(declared).entries()) {
		try {
			sources.push({ ...widgetSource(raw), position })
		} catch (error) {
			const appId = textOr(raw?.appId)
			invalid.push({
				appId,
				appName: raw?.appName || appId || 'launchpad',
				message: error.message,
			})
		}
	}
}

/**
 * Load the whole feed: the declared sources, each one counted.
 *
 * Rejects only when the sources endpoint itself fails; the widget then says
 * the list could not be loaded.
 *
 * @param {{now?: Date, perSource?: number, sources?: Array<object>, appSources?: boolean, placementId?: number|string}} [ctx] When (default now), how many records to list per source (default 1, only counted), the sources the widget itself declares (`content.sources`, after the apps' own), whether the apps' own sources count (default true), and the widget's placement (for a calendar source). Who asks comes from the endpoint.
 * @return {Promise<{items: Array<object>, failedApps: Array<string>, sourceCount: number}>} The ranked items that need attention, the names of apps whose count failed or whose declaration is invalid, and how many sources were declared.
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
	const sources = withApps ? listOf(data?.sources) : []
	const invalid = withApps ? listOf(data?.invalid) : []
	addDeclaredSources(ctx.sources, sources, invalid)

	const entries = await Promise.all(
		sources.map((source) => checkSource(source, context)),
	)

	const failedApps = [
		...entries.filter((entry) => entry.failed).map((entry) => entry.appName),
		...invalid.map((entry) => entry.appName || entry.appId),
	]

	return {
		items: rank(entries.filter((entry) => !entry.failed && entry.attention)),
		failedApps: [...new Set(failedApps)].sort((a, b) => a.localeCompare(b)),
		sourceCount: sources.length + invalid.length,
	}
}

/**
 * The date a row's "when" column reads: the source's `whenField`, else the
 * widget's (REQ-ATT-WHEN-SOURCE-001).
 *
 * @param {object} item A feed item; a per-record item carries `record`.
 * @param {string} [fallback] The widget's `content.whenField`.
 * @return {Date|null} The date, or null without one.
 */
export function whenDate(item, fallback = '') {
	const field = item?.whenField || fallback
	const raw =
		typeof field === 'string' && field !== '' ? item?.record?.[field] : undefined
	if (!raw) {
		return null
	}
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
 * Where an item stands in the pick, or null when it does not belong today.
 * A record of a source with a `dueField`: overdue (tier 0), due today (1),
 * no due date (last, oldest first), due later (left out). Every other item:
 * the tier of its source's declared position, after the due tiers.
 *
 * @param {object} item A feed item.
 * @param {Date} now Now.
 * @return {{tier: number, at: number, overdue: boolean}|null} Its place.
 */
function firstPlace(item, now) {
	if (item?.dueField && item.record) {
		const raw = item.record[item.dueField]
		const due = raw ? new Date(raw) : null
		if (!due || Number.isNaN(due.getTime())) {
			return { tier: UNDATED_TIER, at: createdAt(item.record), overdue: false }
		}
		const at = due.getTime()
		if (at < midnight(now, 0)) {
			return { tier: 0, at, overdue: true }
		}
		return at < midnight(now, 1) ? { tier: 1, at, overdue: false } : null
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
 * (tickets waiting on you, today's agenda), earliest first within each; a
 * record without a due date only fills what is left, oldest first. A record
 * due on a later day is not for today and is left out. An overdue record is
 * marked urgent.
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
