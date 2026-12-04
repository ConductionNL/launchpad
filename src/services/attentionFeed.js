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
	const query = toQuery(filterPairs(source.source.filter))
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
	const entry = {
		key: `${source.appId}/${source.id}`,
		id: source.id,
		appId: source.appId,
		appName: source.appName,
		title: source.title,
		severity: source.severity,
		actionLabel: source.action.label,
		href: generateUrl(actionPath(source)),
	}
	try {
		const { data } = await axios.get(generateUrl(countPath(source, ctx)))
		const total = data?.total
		if (typeof total !== 'number' || !Number.isFinite(total)) {
			throw new Error('the answer has no numeric total')
		}
		return {
			...entry,
			failed: false,
			count: total,
			attention: needsAttention(total, source.op, source.value),
			reason: source.reason.replace(/\{value\}/g, String(total)),
			recordReason: typeof source.recordReason === 'string' ? source.recordReason : '',
			recordTitle: typeof source.recordTitle === 'string' ? source.recordTitle : '',
			whenField: typeof source.whenField === 'string' ? source.whenField : '',
			whenPrecision: source.whenPrecision === 'day' ? 'day' : '',
			recordPath: typeof source.recordPath === 'string' ? source.recordPath : '',
			objects: Array.isArray(data?.results) ? data.results : [],
			itemPath: source.action.path,
			schema: source.source.schema,
		}
	} catch (error) {
		return { ...entry, failed: true, error: error?.message || String(error) }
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
export function recordLine(template, record, locale = (typeof document !== 'undefined' && document.documentElement.lang) || undefined) {
	if (typeof template !== 'string' || template.trim() === '' || !record || typeof record !== 'object') {
		return ''
	}
	let filled = false
	const line = template.replace(/\{([A-Za-z0-9_.]+)(?:\|([a-z]+))?\}/g, (whole, path, format) => {
		const value = path.split('.').reduce((at, key) => (at && typeof at === 'object' ? at[key] : undefined), record)
		if (value === undefined || value === null || value === '') {
			return ''
		}
		if (format === 'longdate') {
			const date = new Date(value)
			if (Number.isNaN(date.getTime())) {
				return ''
			}
			filled = true
			try {
				return new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'long' }).format(date)
			} catch {
				return new Intl.DateTimeFormat(undefined, { day: 'numeric', month: 'long' }).format(date)
			}
		}
		if (typeof value === 'object') {
			return ''
		}
		filled = true
		return String(value)
	})
	return filled ? line.trim() : ''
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
		const path = entry.recordPath.replace(/\{([A-Za-z0-9_.]+)\}/g, (whole, field) => {
			const value = field.split('.').reduce((at, key) => (at && typeof at === 'object' ? at[key] : undefined), record)
			if (value === undefined || value === null || value === '' || typeof value === 'object') {
				complete = false
				return ''
			}
			return encodeURIComponent(String(value))
		})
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
		const records = (entry.objects || []).filter((record) => record && (record.id || record.uuid))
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
				title: recordLine(entry.recordTitle, record) || String(record.title || record.name || id),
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
const APP_PATH = /^(\/[A-Za-z0-9._~-]+)+\/?$/
const FIELD = /^[A-Za-z0-9_.]{1,128}$/
const RECORD_PATH = /^(\/([A-Za-z0-9._~-]|\{[A-Za-z0-9_.]+\})+)+\/?$/

/**
 * Whether a filter value is flat: a text, number or boolean, or a non-empty
 * list of those. The count and the link are written from the same filter.
 *
 * @param {unknown} value The value.
 * @return {boolean} True when it is flat.
 */
function isFlat(value) {
	const scalar = (entry) => ['string', 'number', 'boolean'].includes(typeof entry)
	return scalar(value) || (Array.isArray(value) && value.length > 0 && value.every(scalar))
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
	const item = raw && typeof raw === 'object' && !Array.isArray(raw) ? raw : {}
	if (typeof item.appId !== 'string' || !APP_ID.test(item.appId)) {
		throw new Error('"appId" must be an app id')
	}
	if (typeof item.id !== 'string' || !ITEM_ID.test(item.id)) {
		throw new Error('"id" must be lower-case letters, digits and hyphens')
	}
	for (const [name, text] of [['title', item.title], ['reason', item.reason], ['action.label', item.action?.label]]) {
		if (typeof text !== 'string' || text.trim() === '') {
			throw new Error(`"${name}" must be a text`)
		}
	}
	const severity = item.severity ?? 'info'
	if (!SEVERITIES.includes(severity)) {
		throw new Error('"severity" must be error, warning or info')
	}
	const op = item.op ?? 'gt'
	if (!Object.hasOwn(OPERATORS, op)) {
		throw new Error('"op" must be gt, gte, lt, lte, eq or neq')
	}
	const value = item.value ?? 0
	if (typeof value !== 'number' || !Number.isFinite(value)) {
		throw new Error('"value" must be a number')
	}
	const source = item.source && typeof item.source === 'object' ? item.source : {}
	for (const field of ['register', 'schema']) {
		if (typeof source[field] !== 'string' || !SLUG.test(source[field])) {
			throw new Error(`"source.${field}" must be a slug`)
		}
	}
	const filter = source.filter ?? {}
	if (typeof filter !== 'object' || filter === null || Array.isArray(filter)) {
		throw new Error('"source.filter" must be an object')
	}
	for (const [key, entry] of Object.entries(filter)) {
		if (!isFlat(entry)) {
			throw new Error(`filter "${key}" must be a text, number, boolean or a list of those`)
		}
	}
	const path = item.action.path
	if (typeof path !== 'string' || !APP_PATH.test(path) || path.includes('..')) {
		throw new Error('"action.path" must be a path inside the app, such as "/cases"')
	}
	return {
		appId: item.appId,
		appName: typeof item.appName === 'string' && item.appName.trim() !== '' ? item.appName : item.appId,
		id: item.id,
		title: item.title,
		reason: item.reason,
		...(typeof item.recordReason === 'string' && item.recordReason.trim() !== '' ? { recordReason: item.recordReason } : {}),
		// A row's own title from the record (REQ-ATT-RECORD-TITLE-001) and the
		// date its "when" column reads (REQ-ATT-WHEN-SOURCE-001).
		...(typeof item.recordTitle === 'string' && item.recordTitle.trim() !== '' ? { recordTitle: item.recordTitle } : {}),
		...(typeof item.whenField === 'string' && FIELD.test(item.whenField) ? { whenField: item.whenField } : {}),
		...(item.whenPrecision === 'day' ? { whenPrecision: 'day' } : {}),
		// Where a record's row links to, inside the app (REQ-ATT-RECORD-PATH-001):
		// "/clients/{customerId}" for a record without a page of its own.
		...(typeof item.recordPath === 'string' && RECORD_PATH.test(item.recordPath) && !item.recordPath.includes('..') ? { recordPath: `/apps/${item.appId}${item.recordPath}` } : {}),
		severity,
		source: { register: source.register, schema: source.schema, filter },
		op,
		value,
		action: { label: item.action.label, path: `/apps/${item.appId}${path}` },
	}
}

/**
 * Load the whole feed: the declared sources, each one counted.
 *
 * Rejects only when the sources endpoint itself fails; the widget then says
 * the list could not be loaded.
 *
 * @param {{now?: Date, perSource?: number, sources?: Array<object>, appSources?: boolean}} [ctx] When (default now), how many records to list per source (default 1, only counted), the sources the widget itself declares (`content.sources`, after the apps' own), and whether the apps' own sources count (default true). Who asks comes from the endpoint.
 * @return {Promise<{items: Array<object>, failedApps: Array<string>, sourceCount: number}>} The ranked items that need attention, the names of apps whose count failed or whose declaration is invalid, and how many sources were declared.
 * @spec openspec/specs/attention-feed/spec.md#req-att-005
 */
export async function loadAttentionFeed(ctx = {}) {
	const { data } = await axios.get(
		generateUrl('/apps/launchpad/api/attention/sources'),
	)
	const context = { userId: data?.userId || '', now: ctx.now || new Date(), perSource: ctx.perSource || 1 }
	// `appSources: false` (REQ-ATT-WIDGET-ONLY-001): only the widget's own
	// sources count; the apps' declarations are left out, not failed.
	const withApps = ctx.appSources !== false
	const sources = withApps && Array.isArray(data?.sources) ? [...data.sources] : []
	const invalid = withApps && Array.isArray(data?.invalid) ? [...data.invalid] : []
	// The widget's own sources (content.sources): checked by the same rules,
	// an invalid one named as failed like an invalid app declaration.
	for (const raw of Array.isArray(ctx.sources) ? ctx.sources : []) {
		try {
			sources.push(widgetSource(raw))
		} catch (error) {
			const appId = typeof raw?.appId === 'string' ? raw.appId : ''
			invalid.push({ appId, appName: raw?.appName || appId || 'launchpad', message: error.message })
		}
	}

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
	const raw = typeof field === 'string' && field !== '' ? item?.record?.[field] : undefined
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
		.map((item, index) => ({ item, index, at: whenDate(item, fallback)?.getTime() ?? Infinity }))
		.sort((a, b) => a.at - b.at || a.index - b.index)
		.map(({ item }) => item)
}
