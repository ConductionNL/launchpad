/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The period a dashboard's figures follow (REQ-DPD-002): This month, Quarter
 * or Year, kept in the address as `?period=`, and added to the query of every
 * widget whose source names the date field of its records. Read-only: the
 * period never changes the stored dashboard.
 */

/** The periods, This month first. */
export const PERIODS = ['month', 'quarter', 'year']

/** The period a dashboard opens with when the address names none. */
export const DEFAULT_PERIOD = 'month'

/**
 * The period the address asks for, or This month.
 *
 * @param {string} search A `location.search` string.
 * @return {string} `month`, `quarter` or `year`.
 * @spec openspec/changes/archive/2026-11-25-dashboard-period-and-download/specs/dashboards/spec.md#requirement-a-dashboard-can-have-a-period-that-its-figures-follow-req-dpd-002
 */
export function readPeriod(search) {
	const asked = new URLSearchParams(search || '').get('period')
	return PERIODS.includes(asked) ? asked : DEFAULT_PERIOD
}

/**
 * The address with the period in its query, the rest kept.
 *
 * @param {string} href The current address.
 * @param {string} period The chosen period.
 * @return {string} The new address.
 * @spec openspec/changes/archive/2026-11-25-dashboard-period-and-download/specs/dashboards/spec.md#requirement-a-dashboard-can-have-a-period-that-its-figures-follow-req-dpd-002
 */
export function addressWithPeriod(href, period) {
	const url = new URL(href)
	url.searchParams.set(
		'period',
		PERIODS.includes(period) ? period : DEFAULT_PERIOD,
	)
	return url.pathname + url.search + url.hash
}

/**
 * The first day of the period that holds `now`, at midnight.
 *
 * @param {string} period `month`, `quarter` or `year`.
 * @param {Date} now The current moment.
 * @return {Date} The period's start.
 * @spec openspec/changes/archive/2026-11-25-dashboard-period-and-download/specs/dashboards/spec.md#requirement-a-dashboard-can-have-a-period-that-its-figures-follow-req-dpd-002
 */
export function periodStart(period, now) {
	if (period === 'year') {
		return new Date(now.getFullYear(), 0, 1)
	}
	if (period === 'quarter') {
		return new Date(now.getFullYear(), Math.floor(now.getMonth() / 3) * 3, 1)
	}
	return new Date(now.getFullYear(), now.getMonth(), 1)
}

/**
 * A date as `YYYY-MM-DD` in local time.
 *
 * @param {Date} date The date.
 * @return {string}
 */
function isoDay(date) {
	const month = String(date.getMonth() + 1).padStart(2, '0')
	const day = String(date.getDate()).padStart(2, '0')
	return `${date.getFullYear()}-${month}-${day}`
}

/**
 * The date field a widget's register source names for the period, or ''.
 * The source is `content.source` when it is an object, else the chart's
 * `content.dataSource`.
 *
 * @param {object|null} content The placement content.
 * @return {string} The field name, or ''.
 * @spec openspec/changes/archive/2026-11-25-dashboard-period-and-download/specs/dashboards/spec.md#requirement-a-dashboard-can-have-a-period-that-its-figures-follow-req-dpd-002
 */
export function periodFieldOf(content) {
	for (const source of registerSourcesOf(content)) {
		const field = ownPeriodField(source)
		if (field !== '') {
			return field
		}
	}
	for (const child of childPlacementsOf(content)) {
		const field = periodFieldOf(child?.content)
		if (field !== '') {
			return field
		}
	}
	return ''
}

/**
 * The widgets a container holds in its own content (`content.placements`),
 * so a container of stat cards follows the period like the cards would on
 * their own.
 *
 * @param {object|null} content The placement content.
 * @return {Array<object>} The child placements, objects only.
 */
function childPlacementsOf(content) {
	if (
		!content
		|| typeof content !== 'object'
		|| !Array.isArray(content.placements)
	) {
		return []
	}
	return content.placements.filter((child) => child && typeof child === 'object')
}

/**
 * The period field one source names itself, or ''.
 *
 * @param {object|null} source A register source.
 * @return {string} The field name, or ''.
 */
function ownPeriodField(source) {
	if (
		source
		&& typeof source === 'object'
		&& typeof source.periodField === 'string'
	) {
		return source.periodField.trim()
	}
	return ''
}

/**
 * The register sources a widget's content carries: the stat card's
 * `content.source`, the chart's `content.dataSource` (also under `props`),
 * and the table's content itself, which names `register` and `filter` at
 * its top level.
 *
 * @param {object|null} content The placement content.
 * @return {Array<object>} The sources, objects only.
 */
function registerSourcesOf(content) {
	if (!content || typeof content !== 'object') {
		return []
	}
	const sources = [content.source, content.dataSource, content.props?.dataSource]
	if (typeof content.register === 'string') {
		sources.push(content)
	}
	return sources.filter((source) => source && typeof source === 'object')
}

/**
 * A widget's content with the period added to every register source that
 * names a period field: the stat card's, the stats block's, the chart's, the
 * table's and those of the widgets a container holds (REQ-DPD-002). Content without one is returned as it is, so a
 * widget that does not follow the period never claims to.
 *
 * @param {object} content The placement content.
 * @param {string} period The chosen period.
 * @param {Date} now The current moment.
 * @return {object} The content, a copy when a source changed.
 * @spec openspec/changes/archive/2026-11-25-dashboard-period-and-download/specs/dashboards/spec.md#requirement-a-dashboard-can-have-a-period-that-its-figures-follow-req-dpd-002
 */
export function contentWithPeriod(content, period, now) {
	if (!content || typeof content !== 'object' || !PERIODS.includes(period)) {
		return content
	}
	let next = content
	next = withDatedKey(next, 'source', content.source, period, now)
	next = withDatedKey(next, 'dataSource', content.dataSource, period, now)
	next = withDatedProps(next, content, period, now)
	next = withDatedOwnFilter(next, content, period, now)
	return withDatedChildren(next, content, period, now)
}

/**
 * `next` with `key` set to the dated source, or `next` itself when the
 * source names no period field.
 *
 * @param {object} next The content so far.
 * @param {string} key The key the source sits under.
 * @param {object|undefined} source The source.
 * @param {string} period The chosen period.
 * @param {Date} now The current moment.
 * @return {object} The content.
 */
function withDatedKey(next, key, source, period, now) {
	const field = ownPeriodField(source)
	return field === ''
		? next
		: { ...next, [key]: withPeriod(source, field, period, now) }
}

/**
 * `next` with `props.dataSource` dated, when that names a period field.
 *
 * @param {object} next The content so far.
 * @param {object} content The original content.
 * @param {string} period The chosen period.
 * @param {Date} now The current moment.
 * @return {object} The content.
 */
function withDatedProps(next, content, period, now) {
	const source = content.props?.dataSource
	const field = ownPeriodField(source)
	if (field === '') {
		return next
	}
	return {
		...next,
		props: {
			...content.props,
			dataSource: withPeriod(source, field, period, now),
		},
	}
}

/**
 * `next` with its own filter dated, for content that is a register source.
 *
 * @param {object} next The content so far.
 * @param {object} content The original content.
 * @param {string} period The chosen period.
 * @param {Date} now The current moment.
 * @return {object} The content.
 */
function withDatedOwnFilter(next, content, period, now) {
	const field = typeof content.register === 'string' ? ownPeriodField(content) : ''
	return field === ''
		? next
		: { ...next, filter: withPeriod(content, field, period, now).filter }
}

/**
 * `next` with the widgets a container holds dated, when one names a period field.
 *
 * @param {object} next The content so far.
 * @param {object} content The original content.
 * @param {string} period The chosen period.
 * @param {Date} now The current moment.
 * @return {object} The content.
 */
function withDatedChildren(next, content, period, now) {
	if (
		!childPlacementsOf(content).some(
			(child) => periodFieldOf(child.content) !== '',
		)
	) {
		return next
	}
	return {
		...next,
		placements: content.placements.map((child) =>
			datedChild(child, period, now),
		),
	}
}

/**
 * A child placement with its content dated; the child itself when nothing changed.
 *
 * @param {object} child The child placement.
 * @param {string} period The chosen period.
 * @param {Date} now The current moment.
 * @return {object} The child.
 */
function datedChild(child, period, now) {
	const dated =
		child && typeof child === 'object'
			? contentWithPeriod(child.content, period, now)
			: child?.content
	return dated === child?.content ? child : { ...child, content: dated }
}

/**
 * Whether any placement on the dashboard names a period field, so the
 * header offers the period choice.
 *
 * @param {Array<object>} placements The dashboard's shown placements.
 * @return {boolean}
 * @spec openspec/changes/archive/2026-11-25-dashboard-period-and-download/specs/dashboards/spec.md#requirement-a-dashboard-can-have-a-period-that-its-figures-follow-req-dpd-002
 */
export function namesPeriod(placements) {
	return (Array.isArray(placements) ? placements : []).some(
		(placement) => periodFieldOf(placement?.content) !== '',
	)
}

/**
 * The filter a data source declares, or an empty one.
 *
 * @param {object} dataSource The data source.
 * @return {object}
 */
function declaredFilter(dataSource) {
	return dataSource.filter && typeof dataSource.filter === 'object'
		? dataSource.filter
		: {}
}

/**
 * A data source with the period added to its filter: the period field
 * between the period's start and now. A source without a period field, or no source, is
 * returned as it is.
 *
 * @param {object|null} dataSource The widget's data source.
 * @param {string} field The period field, '' for none.
 * @param {string} period The chosen period.
 * @param {Date} now The current moment.
 * @return {object|null} The data source.
 * @spec openspec/changes/archive/2026-11-25-dashboard-period-and-download/specs/dashboards/spec.md#requirement-a-dashboard-can-have-a-period-that-its-figures-follow-req-dpd-002
 */
export function withPeriod(dataSource, field, period, now) {
	if (!dataSource || typeof dataSource !== 'object' || field === '') {
		return dataSource
	}
	return {
		...dataSource,
		filter: {
			...declaredFilter(dataSource),
			[`${field}[gte]`]: isoDay(periodStart(period, now)),
			[`${field}[lte]`]: now.toISOString(),
		},
	}
}
