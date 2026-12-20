<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<ActiveFiltersPanel
		v-if="panel"
		:card="true"
		:clauses="panel.clauses"
		:labels="panel.labels"
		:widgetNames="panel.widgetNames"
		:valueNames="panel.valueNames"
		:look="look"
		:followers="panel.followers || {}"
		:address="address"
		data-testid="active-filters-widget"
		@remove="panel.remove"
		@reset="panel.reset">
		<FilterBreadcrumb
			:inline="true"
			:hierarchies="panel.hierarchies"
			:clauses="panel.clauses"
			:labels="panel.labels"
			:valueNames="panel.valueNames"
			@pop="panel.pop" />
	</ActiveFiltersPanel>
</template>

<script>
import ActiveFiltersPanel, {
	ACTIVE_FILTERS_LOOKS,
} from '../../Workspace/ActiveFiltersPanel.vue'
import FilterBreadcrumb from '../../Workspace/FilterBreadcrumb.vue'
import { urlWithFilter } from '../../../composables/useFilterUrlSync.js'
import { OBJECT_PROP } from '../../../constants/propDefinitions.js'

/**
 * ActiveFiltersWidget: the `active-filters` widget, the dashboard's
 * active-filters panel as a card on the grid (LpDemoDrilldown: under the
 * counters, the chips, the drill-down path and Filters wissen in one row).
 * The page shows its own panel only on a dashboard without this widget.
 * It reads the filter session the dashboard page provides.
 *
 * `content.display` picks the look: 'drilldown' (default, LpDemoDrilldown)
 * or 'management' (LpManagement: "Filter", where it was chosen, how many
 * widgets follow it, Clear all, and the shareable address).
 *
 * @spec openspec/specs/cross-widget-filter/spec.md#requirement-req-cwf-007-filter-stack-ui-shows-every-active-clause-with-its-source
 */
export default {
	name: 'ActiveFiltersWidget',

	components: { ActiveFiltersPanel, FilterBreadcrumb },

	inject: {
		panel: { from: 'launchpadFilterPanel', default: null },
	},

	props: {
		/** Persisted content: `{display?: 'drilldown'|'management'}`. */
		content: OBJECT_PROP,
	},

	computed: {
		/**
		 * The card's look; anything unknown draws the Drilldown look.
		 *
		 * @return {string}
		 * @spec openspec/specs/cross-widget-filter/spec.md
		 */
		look() {
			return ACTIVE_FILTERS_LOOKS.includes(this.content?.display)
				? this.content.display
				: 'drilldown'
		},

		/**
		 * The page address with the current filter in it, without its
		 * scheme: the address the URL sync writes (debounced) for these
		 * clauses, so the card shows it at once.
		 *
		 * @return {string}
		 * @spec openspec/specs/cross-widget-filter/spec.md
		 */
		address() {
			if (
				this.look !== 'management'
				|| !this.panel
				|| this.panel.clauses.length === 0
			) {
				return ''
			}
			const href =
				typeof window !== 'undefined'
					? String(window.location?.href ?? '')
					: ''
			if (href === '') {
				return ''
			}
			return urlWithFilter(href, this.panel.clauses).replace(
				/^[a-z]+:\/\//i,
				'',
			)
		},
	},
}
</script>
