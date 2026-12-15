/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * widgetBusConsumption — how a placed widget takes part in the dashboard's
 * filter bus (drill-down-cross-widget-filter REQ-CWF-002, REQ-CWF-008).
 *
 * A widget declares its part in its placement content, next to its
 * `dataSource` (top level, or under `props` like the other chart settings):
 *
 *   consumes:  ['gemeenteCode', { dimension: 'wijkCode', field: 'wijk' }]
 *   publishes: [{ dimension: 'gemeenteCode', fromField: 'gemeente' }]
 *
 * A consumed dimension filters the widget's data on `field` (the dimension
 * itself by default). The hierarchies are the dashboard's own. A widget that
 * declares nothing is not on the bus and renders as before.
 */

/** The operators a consumed clause can filter a data source with. */
const CONSUMABLE_OPERATORS = ['eq', 'in']

/**
 * A declaration list as objects with a `dimension`; a bare string is one.
 *
 * @param {unknown} list The declared list.
 * @return {Array<object>}
 */
function entriesOf(list) {
	if (!Array.isArray(list)) {
		return []
	}
	return list
		.map((entry) => (typeof entry === 'string' ? { dimension: entry } : entry))
		.filter(
			(entry) =>
				entry
				&& typeof entry.dimension === 'string'
				&& entry.dimension !== '',
		)
}

/**
 * A value when it is an object (not null), else an empty object.
 *
 * @param {unknown} value The value.
 * @return {object}
 */
function objectOr(value) {
	return value && typeof value === 'object' ? value : {}
}

/**
 * The bus declarations of a placement's content.
 *
 * @param {object|null} content The placement's content.
 * @return {{publishes: Array<object>, consumes: Array<object>}}
 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/tasks.md#task-8
 */
export function busDeclarationsOf(content) {
	const source = objectOr(content)
	const props = objectOr(source.props)
	return {
		publishes: entriesOf(source.publishes ?? props.publishes),
		consumes: entriesOf(source.consumes ?? props.consumes),
	}
}

/**
 * The data-source filter the bus's clauses make for a widget: one entry per
 * consumed dimension with a clause, on the declared field. Only `eq` (a
 * value) and `in` (a list) translate into a data-source filter; a clause with
 * another operator is left out rather than filtering wrongly.
 *
 * @param {Array<object>} clauses The bus's clauses.
 * @param {Array<object>} consumes The widget's consumed dimensions.
 * @return {{[field: string]: unknown}}
 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/tasks.md#task-10
 */
export function consumedFilter(clauses, consumes) {
	const filter = {}
	const list = Array.isArray(clauses) ? clauses : []
	for (const entry of entriesOf(consumes)) {
		const clause = list.find(
			(candidate) => candidate?.dimension === entry.dimension,
		)
		if (isConsumable(clause)) {
			filter[fieldOf(entry)] = clause.value
		}
	}
	return filter
}

/**
 * Whether a clause translates into a data-source filter: an `eq` clause, or
 * an `in` clause with a list.
 *
 * @param {object|undefined} clause The clause, if any.
 * @return {boolean}
 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/tasks.md#task-10
 */
function isConsumable(clause) {
	if (!clause) {
		return false
	}
	const operator = clause.operator ?? 'eq'
	return (
		CONSUMABLE_OPERATORS.includes(operator)
		&& (operator !== 'in' || Array.isArray(clause.value))
	)
}

/**
 * The data-source field a consumed dimension filters on.
 *
 * @param {object} entry The consumed dimension.
 * @return {string}
 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/tasks.md#task-10
 */
function fieldOf(entry) {
	return typeof entry.field === 'string' && entry.field !== ''
		? entry.field
		: entry.dimension
}

/**
 * A data source with the bus's filter added; the same object when there is
 * nothing to add, so an unfiltered widget does not refetch.
 *
 * @param {object|null} dataSource The widget's data source.
 * @param {{[field: string]: unknown}} busFilter The filter from {@link consumedFilter}.
 * @return {object|null}
 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/tasks.md#task-10
 */
export function withBusFilter(dataSource, busFilter) {
	if (
		!dataSource
		|| typeof dataSource !== 'object'
		|| Object.keys(busFilter).length === 0
	) {
		return dataSource
	}
	return {
		...dataSource,
		filter: { ...objectOr(dataSource.filter), ...busFilter },
	}
}

/**
 * The clauses a reader's pick on a widget publishes: one `widgetClick`
 * clause per published dimension whose `fromField` is the picked field. A
 * declaration without `fromField` publishes from any field, so a chart that
 * names only its dimension still publishes.
 *
 * @param {Array<object>} publishes The widget's published dimensions.
 * @param {{field?: string, value: unknown}|null} selection The pick: the grouped field and the raw key.
 * @param {string} widgetId The publishing widget.
 * @return {Array<object>}
 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/tasks.md#task-7
 */
export function publishedClauses(publishes, selection, widgetId) {
	if (!hasPickedValue(selection)) {
		return []
	}
	return entriesOf(publishes)
		.filter((entry) => publishesFrom(entry, selection.field))
		.map((entry) => ({
			dimension: entry.dimension,
			operator: 'eq',
			value: selection.value,
			source: 'widgetClick',
			sourceWidgetId: widgetId,
		}))
}

/**
 * Whether a pick carries a value.
 *
 * @param {{value: unknown}|null} selection The pick.
 * @return {boolean}
 */
function hasPickedValue(selection) {
	const value = selection?.value
	return value !== undefined && value !== null && value !== ''
}

/**
 * Whether a published dimension publishes a pick on `field`: a declaration
 * without `fromField` publishes from any field.
 *
 * @param {object} entry The published dimension.
 * @param {string|undefined} field The picked field.
 * @return {boolean}
 */
function publishesFrom(entry, field) {
	return (
		typeof entry.fromField !== 'string'
		|| entry.fromField === ''
		|| entry.fromField === field
	)
}

/**
 * The raw keys a publishing chart shows as chosen: the `eq` values of the bus
 * clauses on the dimensions it publishes, inferred ancestors included (Utrecht
 * stays chosen once Zeist is picked).
 *
 * @param {Array<object>} clauses The bus's clauses.
 * @param {Array<object>} publishes The widget's published dimensions.
 * @return {Array<string|number>}
 * @spec openspec/changes/chart-bar-list-filter/specs/chart-presets/spec.md#requirement-a-bar-list-can-draw-as-a-filter-list-with-its-total-req-chartp-004
 */
export function chosenKeys(clauses, publishes) {
	const dimensions = entriesOf(publishes).map((entry) => entry.dimension)
	return (Array.isArray(clauses) ? clauses : [])
		.filter(
			(clause) =>
				clause?.operator === 'eq' && dimensions.includes(clause.dimension),
		)
		.map((clause) => clause.value)
		.filter((value) => typeof value === 'string' || typeof value === 'number')
}

/** Above this many ms between a filter change and a widget's new data, the host logs a warning. */
export const SLOW_REFETCH_MS = 200

/**
 * The dashboard's filter bus from what a host injected: the bus itself or a
 * ref to it; null without a bus.
 *
 * @param {object|null} injected The injected `dashboardFilterBus`.
 * @return {object|null}
 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/tasks.md#task-10
 */
export function filterBusOf(injected) {
	const bus =
		injected && typeof injected.publish !== 'function' && 'value' in injected
			? injected.value
			: injected
	return bus && typeof bus.publish === 'function' ? bus : null
}

/**
 * Record a settled refetch as a `launchpad:filter-refetch` performance measure.
 *
 * @param {number} start When the refetch started, in ms.
 * @param {number} duration How long it took, in ms.
 * @param {object} detail The widget and the filter.
 * @return {void}
 */
function measureRefetch(start, duration, detail) {
	if (
		typeof performance === 'undefined'
		|| typeof performance.measure !== 'function'
	) {
		return
	}
	try {
		performance.measure('launchpad:filter-refetch', { start, duration, detail })
	} catch {
		// a clock that is not performance.now() cannot place the measure
	}
}

/**
 * Times a widget's refetch after a filter change: `start()` when the bus
 * changes the widget's filter, `settle()` when its new data arrives. A
 * settle more than {@link SLOW_REFETCH_MS} after the start logs a warning
 * with the time, the widget and the filter (REQ-CWF-002, Task 35), and every
 * settled refetch is a `launchpad:filter-refetch` performance measure.
 *
 * @param {object} options The clock's options.
 * @param {() => string} options.widgetId The widget being timed.
 * @param {(message: string) => void} options.warn Where a slow refetch is reported.
 * @param {() => number} [options.now] The clock, in ms.
 * @return {{start: (filter: object) => void, settle: () => number|null}}
 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/tasks.md#task-35
 */
export function refetchClock({ widgetId, warn, now = () => performance.now() }) {
	let pending = null
	return {
		start(filter) {
			pending = { at: now(), filter }
		},
		settle() {
			if (pending === null) {
				return null
			}
			const { at, filter } = pending
			pending = null
			const elapsed = Math.round(now() - at)
			measureRefetch(at, elapsed, { widget: widgetId(), filter })
			if (elapsed > SLOW_REFETCH_MS) {
				warn(
					`[launchpad] widget ${widgetId()} took ${elapsed} ms to show its data after a filter change (over ${SLOW_REFETCH_MS} ms): ${JSON.stringify(filter)}`,
				)
			}
			return elapsed
		},
	}
}

/**
 * The distinct dimensions a placement's content consumes.
 *
 * @param {object} content The content.
 * @return {Set<string>}
 */
function consumedDimensions(content) {
	return new Set(
		busDeclarationsOf(content).consumes.map((entry) => entry.dimension),
	)
}

/**
 * The placement lists inside a well or tabs widget.
 *
 * @param {object} content The content.
 * @return {Array<unknown>}
 */
function innerPlacementLists(content) {
	const tabs = Array.isArray(content.tabs) ? content.tabs : []
	return [
		content.placements,
		content.children,
		...tabs.map((tab) => tab?.placements),
	]
}

/**
 * How many widgets consume each dimension: the placements and the widgets
 * inside a well or tabs widget (`content.placements`, `content.children`,
 * `content.tabs[].placements`). The active-filters card's Management look
 * says "N widgets follow the filter" from it, so it counts only widgets that
 * really narrow their data by the filter (REQ-CWF-007).
 *
 * @param {Array<object>} placements The dashboard's placements.
 * @return {{[dimension: string]: number}}
 * @spec openspec/specs/cross-widget-filter/spec.md#requirement-req-cwf-007-filter-stack-ui-shows-every-active-clause-with-its-source
 */
export function consumersPerDimension(placements) {
	const counts = {}
	const visit = (list, depth) => {
		if (!Array.isArray(list) || depth > 4) {
			return
		}
		for (const placement of list) {
			const content = objectOr(placement?.content)
			for (const dimension of consumedDimensions(content)) {
				counts[dimension] = (counts[dimension] ?? 0) + 1
			}
			for (const inner of innerPlacementLists(content)) {
				visit(inner, depth + 1)
			}
		}
	}
	visit(placements, 0)
	return counts
}
