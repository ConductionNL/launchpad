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
import ActiveFiltersPanel from '../../Workspace/ActiveFiltersPanel.vue'
import FilterBreadcrumb from '../../Workspace/FilterBreadcrumb.vue'

/**
 * ActiveFiltersWidget: the `active-filters` widget, the dashboard's
 * active-filters panel as a card on the grid (LpDemoDrilldown: under the
 * counters, the chips, the drill-down path and Filters wissen in one row).
 * The page shows its own panel only on a dashboard without this widget.
 * It reads the filter session the dashboard page provides.
 *
 * @spec openspec/specs/cross-widget-filter/spec.md#requirement-req-cwf-007-filter-stack-ui-shows-every-active-clause-with-its-source
 */
export default {
	name: 'ActiveFiltersWidget',

	components: { ActiveFiltersPanel, FilterBreadcrumb },

	inject: {
		panel: { from: 'launchpadFilterPanel', default: null },
	},
}
</script>
