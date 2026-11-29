<!--
  - SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="operations-tab" data-test="operations-tab">
		<div class="operations-tab__row">
			<HealthPanel />
		</div>
		<div class="operations-tab__section">
			<PrometheusMetricsPanel />
		</div>
		<!-- Board LpBeheerOnderhoud order: Health, Prometheus metrics, Export
		     and import, Bulk actions, Import from Confluence, Legacy Nextcloud
		     widgets, Clean-up; the undrawn sections follow. -->
		<div class="operations-tab__section">
			<DashboardExportImport />
		</div>
		<div class="operations-tab__section" data-testid="admin-bulk-section">
			<DashboardBulkOperations />
		</div>
		<div class="operations-tab__section">
			<ConfluenceImport />
		</div>
		<div class="operations-tab__section">
			<LegacyWidgetBridgeToggle />
		</div>
		<!-- REQ-SHARE-016 (board LpBeheerOnderhoud): the Clean up block. -->
		<div class="operations-tab__section">
			<LeaverHandoverSettings />
		</div>
		<div class="operations-tab__section">
			<EmbedTelemetryToggle />
		</div>
		<div class="operations-tab__section">
			<ImageHostSettings />
		</div>
	</div>
</template>

<script>
import ConfluenceImport from '../ConfluenceImport.vue'
import DashboardBulkOperations from '../DashboardBulkOperations.vue'
import DashboardExportImport from '../DashboardExportImport.vue'
import EmbedTelemetryToggle from '../EmbedTelemetryToggle.vue'
import HealthPanel from '../HealthPanel.vue'
import ImageHostSettings from '../ImageHostSettings.vue'
import LeaverHandoverSettings from '../LeaverHandoverSettings.vue'
import LegacyWidgetBridgeToggle from '../LegacyWidgetBridgeToggle.vue'
import PrometheusMetricsPanel from '../PrometheusMetricsPanel.vue'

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
		EmbedTelemetryToggle,
		ImageHostSettings,
		DashboardExportImport,
		DashboardBulkOperations,
		ConfluenceImport,
		LeaverHandoverSettings,
	},
}
</script>

<style scoped>
.operations-tab__row {
	margin-bottom: 24px;
}

.operations-tab__section {
	margin-bottom: 32px;
	padding-bottom: 32px;
	border-bottom: 1px solid var(--color-border);
}

.operations-tab__section:last-child {
	border-bottom: 0;
}
</style>
