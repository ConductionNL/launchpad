<!--
  - SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="operations-tab" data-test="operations-tab">
		<!-- REQ-ADM-037: every block is a settings card (CnSettingsSection)
		     in one column; no rules or spacers between them. -->
		<HealthPanel />
		<PrometheusMetricsPanel />
		<!-- Board LpAdminMaintenance order: Health, Prometheus metrics, Export
		     and import, Bulk actions, Import from Confluence, Legacy Nextcloud
		     widgets, Clean-up; the undrawn sections follow. -->
		<DashboardExportImport />
		<DashboardBulkOperations data-testid="admin-bulk-section" />
		<ConfluenceImport />
		<LegacyWidgetBridgeToggle />
		<!-- REQ-SHARE-016 (board LpAdminMaintenance): the Clean up block. -->
		<LeaverHandoverSettings />
		<!-- Undrawn: the weather provider a weather widget with a location reads (#3790). -->
		<WeatherProviderSettings />
	</div>
</template>

<script>
import ConfluenceImport from '../ConfluenceImport.vue'
import DashboardBulkOperations from '../DashboardBulkOperations.vue'
import DashboardExportImport from '../DashboardExportImport.vue'
import HealthPanel from '../HealthPanel.vue'
import LeaverHandoverSettings from '../LeaverHandoverSettings.vue'
import LegacyWidgetBridgeToggle from '../LegacyWidgetBridgeToggle.vue'
import PrometheusMetricsPanel from '../PrometheusMetricsPanel.vue'
import WeatherProviderSettings from '../WeatherProviderSettings.vue'

/**
 * OperationsTab — Beheer ▸ Operations tab. Aggregates instance health
 * (prometheus-metrics spec), the Prometheus metrics panel, the legacy widget
 * bridge toggle (legacy-widget-bridge spec), the embed telemetry switch
 * (embedded-analytics), the external image host allow-list (REQ-IMG-006), and the relocated export/import,
 * bulk-operations, and Confluence-import surfaces previously stacked inside
 * the monolithic `AdminSettings.vue`.
 */
export default {
	name: 'OperationsTab',

	components: {
		HealthPanel,
		PrometheusMetricsPanel,
		LegacyWidgetBridgeToggle,
		DashboardExportImport,
		DashboardBulkOperations,
		ConfluenceImport,
		LeaverHandoverSettings,
		WeatherProviderSettings,
	},
}
</script>

<style scoped>
.operations-tab {
	display: flex;
	flex-direction: column;
	gap: 20px;
}
</style>
