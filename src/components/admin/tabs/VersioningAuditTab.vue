<!--
  - SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<!-- Board LpAdminAnalytics: the view analytics first, the widgets with
	     visibility rules last. AdminAnalytics is the tab's one wrapper, so
	     every block is a direct child the settings shell frames as a card. -->
	<AdminAnalytics class="versioning-audit-tab" data-test="versioning-audit-tab">
		<AnalyticsRetentionSettings />
		<ConditionalVisibilityOverview />
	</AdminAnalytics>
</template>

<script>
import AdminAnalytics from '../AdminAnalytics.vue'
import AnalyticsRetentionSettings from '../AnalyticsRetentionSettings.vue'
import ConditionalVisibilityOverview from '../ConditionalVisibilityOverview.vue'

/**
 * VersioningAuditTab — Beheer ▸ Versioning & Audit tab. Surfaces the
 * per-widget conditional-visibility overview (conditional-visibility spec)
 * alongside the relocated dashboard view-analytics (already audit-like).
 */
export default {
	name: 'VersioningAuditTab',

	components: {
		ConditionalVisibilityOverview,
		AdminAnalytics,
		AnalyticsRetentionSettings,
	},
}
</script>

<style scoped>
.versioning-audit-tab {
	display: flex;
	flex-direction: column;
	gap: 20px;
}
</style>
