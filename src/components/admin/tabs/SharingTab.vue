<!--
  - SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="sharing-tab" data-test="sharing-tab">
		<!-- Board LpBeheerDelen: every block is a card of the board look
		     (CnSettingsSection with its title and hint), as on the other tabs;
		     no bare h3 blocks with spacers between them (REVIEW-LAUNCHPAD 53). -->
		<DashboardSharingPolicy :groups="groups" />
		<CnSettingsSection
			:name="t('launchpad', 'Order of groups')"
			:description="t('launchpad', 'Drag groups between the columns to control which Nextcloud groups LaunchPad uses, and in what order. The first active group becomes the user\'s primary workspace.')"
			data-test="sharing-group-priority">
			<GroupPriorityOrder :initialActive="configuredGroups" hideHeading />
		</CnSettingsSection>
		<DashboardRegistrySettings />
		<PublicStartPageSettings />
	</div>
</template>

<script>
import { CnSettingsSection } from '@conduction/nextcloud-vue'
import { t } from '@nextcloud/l10n'
import DashboardRegistrySettings from '../DashboardRegistrySettings.vue'
import DashboardSharingPolicy from '../DashboardSharingPolicy.vue'
import GroupPriorityOrder from '../GroupPriorityOrder.vue'
import PublicStartPageSettings from '../PublicStartPageSettings.vue'

/**
 * SharingTab — Beheer ▸ Sharing tab (dashboard-sharing spec). Hosts the
 * org-wide sharing defaults plus the relocated `GroupPriorityOrder` editor
 * (group resolution order is a sharing concern), and the dashboard registry
 * connection, which is how dashboards are shared ACROSS instances
 * (dashboard-store spec), and the public start page signed-out visitors
 * see instead of the login form (sharing-public-start-page).
 */
export default {
	name: 'SharingTab',

	components: {
		CnSettingsSection,
		DashboardRegistrySettings,
		DashboardSharingPolicy,
		GroupPriorityOrder,
		PublicStartPageSettings,
	},

	props: {
		/** Group ids offered in the forced-share-group picker. */
		groups: {
			type: Array,
			default: () => [],
		},

		/** Initial configured groups seed for GroupPriorityOrder. */
		configuredGroups: {
			type: Array,
			default: () => [],
		},
	},

	methods: {
		t,
	},
}
</script>

<style scoped>
.sharing-tab {
	display: flex;
	flex-direction: column;
	gap: 20px;
}
</style>
