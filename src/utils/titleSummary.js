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
	if (
		!summary
		|| typeof summary !== 'object'
		|| typeof summary.text !== 'string'
		|| summary.text === ''
	) {
		return []
	}
	const raw = summary.counts
	let list = []
	if (Array.isArray(raw)) {
		list = raw
	} else if (raw && typeof raw === 'object') {
		list = Object.entries(raw).map(([name, count]) => ({
			...(count && typeof count === 'object' ? count : {}),
			name,
		}))
	}
	return list
		.filter(
			(c) =>
				c
				&& typeof c === 'object'
				&& typeof c.name === 'string'
				&& /^[A-Za-z0-9_]+$/.test(c.name)
				&& (c.type === 'nc-widget'
					? typeof c.widgetId === 'string' && c.widgetId !== ''
					: typeof c.register === 'string'
						&& c.register !== ''
						&& typeof c.schema === 'string'
						&& c.schema !== ''),
		)
		.map((c) => ({
			name: c.name,
			type: c.type === 'nc-widget' ? 'nc-widget' : 'register',
			register: c.type === 'nc-widget' ? '' : c.register,
			schema: c.type === 'nc-widget' ? '' : c.schema,
			widgetId: c.type === 'nc-widget' ? c.widgetId : '',
			limit:
				c.type === 'nc-widget' && Number.isInteger(c.limit) && c.limit > 0
					? c.limit
					: 0,
			filter: c.filter && typeof c.filter === 'object' ? c.filter : {},
			one: typeof c.one === 'string' ? c.one : '',
			other: typeof c.other === 'string' ? c.other : '',
		}))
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
