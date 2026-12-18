<!--
  - SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<CnChartWidget
		:type="chartType"
		:data-source="dataSource"
		:widgetId="widgetId"
		:selectable="publishing"
		:emptyLabel="emptyLabel"
		v-bind="passthroughProps"
		@select="onSelect"
		@data="onData"
		@loaded="$emit('loaded')" />
</template>

<script>
import { CnChartWidget } from '@conduction/nextcloud-vue'
import { showInfo, showWarning } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import { unref } from 'vue'
import { levelLabels as hierarchyLevelLabels } from '../../../composables/useDashboardFilterSession.js'
import { OBJECT_PROP } from '../../../constants/propDefinitions.js'
import { clickedRow, missingAncestors } from '../../../utils/clickedRow.js'
import { periodFieldOf, withPeriod } from '../../../utils/dashboardPeriod.js'
import { logger } from '../../../utils/logger.js'
import {
	busDeclarationsOf,
	chosenKeys,
	consumedFilter,
	filterBusOf,
	publishedClauses,
	refetchClock,
	withBusFilter,
} from '../../../utils/widgetBusConsumption.js'
import { validateBusDeclarations } from '../../../utils/widgetBusDeclarations.js'

// Chart config keys that a content-based placement may carry through to
// CnChartWidget verbatim (apexcharts passthrough). `dataSource` resolves the
// series when present, so these are optional overrides only — mirrors
// CnDashboardPage.CHART_PROP_KEYS for the in-app-editable (ADR-041) path.
const CHART_PROP_KEYS = [
	'series',
	'categories',
	'labels',
	'options',
	'colors',
	'toolbar',
	'legend',
	'height',
	'width',
	'stacked',
	'horizontal',
	'colorScheme',
	'legendValues',
	'legendPosition',
	'colorMap',
	// LpDemoDrilldown's filter lists (REQ-CHARTP-004).
	'barListFilter',
	'barListTotal',
	'footnote',
	// A bar list against a norm, read from an app endpoint (team lead start,
	// REQ-TLS-001): the endpoint, its number format, the track and the norm.
	'endpointSource',
	'valueFormat',
	'barMax',
	'barNorm',
	// An initials avatar before each bar-list row (nextcloud-vue barListAvatars).
	'barListAvatars',
	// Board conduction/LpCommercial: a weighted second bar per bar-list row,
	// target lines (one value, or one per category) and a link under the
	// empty state (nextcloud-vue barListWeighted, referenceLines, emptyAction).
	'barListWeighted',
	'referenceLines',
	'emptyAction',
]

/**
 * Whether manual series mix bars and lines (board LpManagement "Grafiek":
 * bars for applications, a line for decisions). ApexCharts draws a mixed
 * chart as type `line` with a `type` per series.
 *
 * @param {object} content The placement content.
 * @return {boolean}
 * @spec openspec/changes/chart-presets/specs/chart-presets/spec.md#requirement-a-graph-draws-bars-and-lines-req-chartp-002
 */
export function isMixedSeries(content) {
	const series =
		content?.source === 'manual' && Array.isArray(content.series)
			? content.series
			: []
	const types = new Set(series.map((entry) => entry?.type).filter(Boolean))
	return types.has('line') && types.has('column')
}

/**
 * Chart options with the donut's total written in its centre.
 *
 * @param {object|undefined} options The placement's own options.
 * @param {string} label The total's label.
 * @return {object}
 * @spec openspec/changes/chart-presets/specs/chart-presets/spec.md#requirement-a-pie-chart-is-a-donut-with-its-total-in-the-centre-req-chartp-001
 */
export function withDonutTotal(options, label) {
	const own = options && typeof options === 'object' ? options : {}
	const pie = own.plotOptions?.pie || {}
	const donut = pie.donut || {}
	return {
		...own,
		plotOptions: {
			...own.plotOptions,
			pie: {
				...pie,
				donut: {
					...donut,
					labels: {
						show: true,
						...donut.labels,
						total: { show: true, label, ...donut.labels?.total },
					},
				},
			},
		},
	}
}

/**
 * A donut's grouped source with the categories past its Top N folded into one
 * "Other" slice, so the slices add up to the data's total (#3739, Ruben 8 Dec).
 * A source that sets `otherBucket` itself keeps its own choice.
 *
 * @param {object|null} source The chart's data source.
 * @param {string} chartType The apexcharts type the chart draws.
 * @return {object|null}
 * @spec openspec/specs/chart-presets/spec.md#requirement-a-pie-chart-is-a-donut-with-its-total-in-the-centre-req-chartp-001
 */
export function withOtherSlice(source, chartType) {
	const groupBy = source?.groupBy
	if (
		!['donut', 'pie'].includes(chartType)
		|| !groupBy
		|| typeof groupBy !== 'object'
		|| groupBy.otherBucket !== undefined
	) {
		return source
	}
	return { ...source, groupBy: { ...groupBy, otherBucket: true } }
}

/**
 * ChartHost — thin LaunchPad wrapper adapting the registry's `content` shape
 * ({ chartKind, dataSource, ...apexcharts overrides }) onto CnChartWidget's
 * prop interface (apexcharts `type` + a self-fetching `dataSource`). Mirrors
 * CnDashboardPage's `getChartProps`/`getWidgetDataSource` mapping so a chart
 * placement renders identically in LaunchPad's generic WidgetRenderer.
 *
 * On a dashboard with a filter bus, a chart that declares `consumes` has the
 * bus's clauses for those dimensions added to its `dataSource.filter`, and
 * CnChartWidget refetches when that filter changes (drill-down-cross-widget-
 * filter REQ-CWF-002). A declaration that does not fit the dashboard's
 * hierarchies keeps the chart off the bus, with a warning (REQ-CWF-008).
 * A chart that shows its new data more than 200 ms after a filter change
 * logs a warning with the time (Task 35).
 *
 * A chart that declares `publishes` lets the reader pick a bar or slice:
 * CnChartWidget's `select` names the grouped field and the raw key, and the
 * host publishes a `widgetClick` clause for each dimension published from
 * that field (REQ-CWF-001). A replaced filter from another widget is named
 * in a toast (REQ-CWF-005). A pick on a hierarchy level whose ancestors the
 * click does not name reads them from one record of that category first, so
 * the bus can infer the levels above it (REQ-CWF-004).
 */
export default {
	name: 'ChartHost',

	components: { CnChartWidget },

	inject: {
		/** The open dashboard's filter bus (a ref to it), or null. */
		filterBus: { from: 'dashboardFilterBus', default: null },
		/** The period the dashboard's dated widgets follow (REQ-DPD-002), a ref, or null. */
		dashboardPeriod: { from: 'dashboardPeriod', default: null },
	},

	props: {
		/** The placement's content blob — `{ chartKind, dataSource, props? }`. */
		content: OBJECT_PROP,

		/** The placement record (used for a stable widget id). */
		placement: OBJECT_PROP,
	},

	// `loaded`: the library widget's first load settled (first-paint-skeleton
	// REQ-FPS-004); passed on so the card waits for it, not for the first render.
	// @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-each-widget-fills-its-own-frame-when-its-data-arrives-req-fps-004
	emits: ['data', 'loaded'],

	computed: {
		/**
		 * What a chart without data says instead of an empty axis (#3737).
		 *
		 * @return {string}
		 */
		emptyLabel() {
			return t('launchpad', 'No data yet.')
		},

		/**
		 * apexcharts chart type, from `chartKind` (content or nested props);
		 * `line` for entered bars and lines together.
		 *
		 * @spec openspec/changes/chart-presets/specs/chart-presets/spec.md#requirement-a-graph-draws-bars-and-lines-req-chartp-002
		 */
		chartType() {
			if (isMixedSeries(this.content)) {
				return 'line'
			}
			return this.content.chartKind || this.content.props?.chartKind || 'area'
		},

		/**
		 * The OpenRegister dataSource block CnChartWidget self-resolves, with the bus's filter when the chart consumes it,
		 * and the dashboard's period when its source names a period field. A donut folds what falls past its Top N into "Other".
		 *
		 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/tasks.md#task-9
		 * @spec openspec/changes/archive/2026-11-25-dashboard-period-and-download/specs/dashboards/spec.md#requirement-a-dashboard-can-have-a-period-that-its-figures-follow-req-dpd-002
		 */
		dataSource() {
			if (this.content.source === 'manual') {
				return null
			}
			const own = withOtherSlice(
				withBusFilter(
					this.content.dataSource
						|| this.content.props?.dataSource
						|| null,
					this.busFilter,
				),
				this.chartType,
			)
			const period = unref(this.dashboardPeriod)
			return period
				? withPeriod(own, periodFieldOf(this.content), period, new Date())
				: own
		},

		/**
		 * The filter the bus's clauses add to the chart's data source; empty off the bus.
		 *
		 * @return {{[field: string]: unknown}}
		 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/tasks.md#task-10
		 */
		busFilter() {
			if (this.bus === null || !this.busCheck.participates) {
				return {}
			}
			return consumedFilter(
				this.bus.clauses.value,
				this.busDeclarations.consumes,
			)
		},

		/**
		 * The bus filter as text, so a change of another dimension's clause is no change.
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/tasks.md#task-35
		 */
		busFilterKey() {
			return JSON.stringify(this.busFilter)
		},

		/**
		 * The filter bus itself, unwrapped from the injected ref.
		 *
		 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/tasks.md#task-9
		 */
		bus() {
			return filterBusOf(this.filterBus)
		},

		/**
		 * What the chart declares it publishes and consumes.
		 *
		 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/tasks.md#task-9
		 */
		busDeclarations() {
			return busDeclarationsOf(this.content)
		},

		/**
		 * Whether the declarations fit the dashboard, and why not.
		 *
		 * @return {{participates: boolean, findings: Array<object>}}
		 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/tasks.md#task-9
		 */
		busCheck() {
			const { publishes, consumes } = this.busDeclarations
			if (
				this.bus === null
				|| (publishes.length === 0 && consumes.length === 0)
			) {
				return { participates: false, findings: [] }
			}
			return validateBusDeclarations({
				widget: { publishes, consumes },
				hierarchies: this.bus.hierarchies,
				sampleRow: this.dataShapeRow,
			})
		},

		/**
		 * The shape of one row of the chart's data, for the `fromField` check
		 * (REQ-CWF-008 "Publishing from missing field"): a chart that reads a
		 * data source groups its rows by one field, and a pick publishes that
		 * field's value. A declaration without `fromField` publishes whatever
		 * field is picked, so its dimension counts as present. Null when the
		 * chart names no grouping (fixed categories): then nothing is checked.
		 *
		 * @return {object|null}
		 * @spec openspec/specs/cross-widget-filter/spec.md#requirement-req-cwf-008-widget-manifest-declares-publishesconsumes-dashboard-validates-compatibility
		 */
		dataShapeRow() {
			// The chart's own source, before the bus filter: the bus filter itself waits on this check.
			const source =
				this.content.source === 'manual'
					? null
					: this.content.dataSource
						|| this.content.props?.dataSource
						|| null
			const groupBy = source?.groupBy
			const field =
				typeof groupBy === 'string'
					? groupBy
					: typeof groupBy?.field === 'string'
						? groupBy.field
						: ''
			if (field === '') {
				return null
			}
			const row = { [field]: null }
			for (const entry of this.busDeclarations.publishes) {
				if (typeof entry?.fromField !== 'string' || entry.fromField === '') {
					row[entry?.dimension ?? entry] = null
				}
			}
			return row
		},

		/**
		 * Whether a click on the chart publishes to the bus.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/tasks.md#task-7
		 */
		publishing() {
			return (
				this.busCheck.participates
				&& this.busDeclarations.publishes.length > 0
			)
		},

		/**
		 * A display label per hierarchy level of the dashboard.
		 *
		 * @return {{[dimension: string]: string}}
		 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/tasks.md#task-7
		 */
		levelLabels() {
			return this.bus ? hierarchyLevelLabels(this.bus.hierarchies || []) : {}
		},

		/** Stable widget id for the chart's date-range wiring. */
		widgetId() {
			return String(this.placement?.id ?? this.placement?.widgetId ?? 'chart')
		},

		/**
		 * The bus values on what this chart publishes, which it draws as chosen.
		 *
		 * @return {Array<string|number>}
		 * @spec openspec/changes/chart-bar-list-filter/specs/chart-presets/spec.md#requirement-a-bar-list-can-draw-as-a-filter-list-with-its-total-req-chartp-004
		 */
		chosen() {
			if (!this.publishing) {
				return []
			}
			return chosenKeys(this.bus.clauses.value, this.busDeclarations.publishes)
		},

		/**
		 * Optional apexcharts overrides forwarded verbatim when present, and
		 * the donut's total in its centre when `showTotal` is set.
		 *
		 * @spec openspec/changes/chart-presets/specs/chart-presets/spec.md#requirement-a-pie-chart-is-a-donut-with-its-total-in-the-centre-req-chartp-001
		 */
		passthroughProps() {
			const src = { ...(this.content.props || {}), ...this.content }
			const out = {}
			for (const key of CHART_PROP_KEYS) {
				if (src[key] !== undefined) {
					out[key] = src[key]
				}
			}
			if (this.chosen.length > 0) {
				out.selected = this.chosen
			}
			if (src.showTotal === true && this.chartType === 'donut') {
				out.options = withDonutTotal(out.options, t('launchpad', 'Total'))
			}
			return out
		},
	},

	watch: {
		/**
		 * Start timing the refetch a changed bus filter causes.
		 *
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/tasks.md#task-35
		 */
		busFilterKey() {
			this.refetchClock.start(this.busFilter)
		},

		busCheck: {
			immediate: true,
			/**
			 * Log why a chart stays off the bus (REQ-CWF-008).
			 *
			 * @param {{findings: Array<object>}} check The check.
			 * @return {void}
			 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/tasks.md#task-9
			 */
			handler(check) {
				for (const finding of check.findings) {
					if (finding.level === 'error') {
						// A manifest-validation error: the chart publishes a field its data does not have (REQ-CWF-008).
						logger.error(
							`[launchpad] widget ${this.widgetId} is not on the filter bus: ${finding.code} (${finding.dimension} from ${finding.field})`,
						)
						continue
					}
					logger.warn(
						`[launchpad] widget ${this.widgetId} is not on the filter bus: ${finding.code} (${finding.dimension})`,
					)
				}
			},
		},
	},

	created() {
		this.refetchClock = refetchClock({
			widgetId: () => this.widgetId,
			warn: (message) => logger.warn(message),
		})
	},

	methods: {
		/**
		 * Pass the chart's data on, settling a refetch timed since a filter change.
		 *
		 * @param {object} data What the chart shows.
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/tasks.md#task-35
		 */
		onData(data) {
			this.refetchClock.settle()
			this.$emit('data', data)
		},

		/**
		 * Publish the reader's pick to the bus, and say so when it replaced
		 * another widget's filter or was refused.
		 *
		 * @param {{field: string, value: unknown, label: string}} selection CnChartWidget's `select` payload.
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/tasks.md#task-7
		 */
		onSelect(selection) {
			if (!this.publishing) {
				return
			}
			const clauses = publishedClauses(
				this.busDeclarations.publishes,
				selection,
				this.widgetId,
			)
			const row = { [selection.field]: selection.value }
			if (
				missingAncestors(this.bus.hierarchies || [], clauses, row).length
				=== 0
			) {
				this.publishPick(clauses, row)
				return
			}
			clickedRow({
				selection,
				clauses,
				hierarchies: this.bus.hierarchies || [],
				dataSource: this.dataSource,
			}).then((completed) => this.publishPick(clauses, completed))
		},

		/**
		 * Publish the clauses of a pick with the clicked row, and say so when
		 * one replaced another widget's filter or was refused.
		 *
		 * @param {Array<object>} clauses The clauses the pick publishes.
		 * @param {object} row The clicked row, ancestor levels included where known.
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/specs/cross-widget-filter/spec.md#requirement-req-cwf-004-drill-down-hierarchies-update-breadcrumb-and-descendant-filters
		 */
		publishPick(clauses, row) {
			const labels = this.levelLabels
			for (const clause of clauses) {
				const answer = this.bus.publish(clause, { row })
				const name = labels[clause.dimension] || clause.dimension
				if (answer.reason === 'forbidden') {
					showWarning(
						t('launchpad', 'You have no access to this scope: {name}', {
							name,
						}),
					)
				} else if (answer.audit && answer.audit.silent === false) {
					showInfo(
						t('launchpad', '{name} filter changed: {from} → {to}', {
							name,
							from: String(answer.audit.from),
							to: String(answer.audit.to),
						}),
					)
				}
			}
		},
	},
}
</script>
