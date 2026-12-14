<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<!-- Board LpAdminSecurity (REQ-ADM-039): every card that decides what
	     Launchpad lets in or reaches outside, in the board's order. -->
	<div class="admin-security-tab" data-testid="admin-security-tab">
		<AllowedSitesSettings />
		<DiscoverableServicesSettings />
		<!-- A section is a card only as a direct child of the tab's wrapper
		     (nextcloud-vue look-board), so the anchors sit on the cards. -->
		<AppCatalogueTab :groups="groups" data-admin-section="app-catalogue" />
		<TileLaunchSettings />
		<CnSettingsSection
			:name="t('launchpad', 'Embed tokens')"
			:description="
				t(
					'launchpad',
					'Embed tokens let other websites show a dashboard or widget without a Nextcloud login. Each token names what it shows, which sites may frame it and what viewers may do.',
				)
			"
			data-admin-section="embeds">
			<EmbedsTab />
		</CnSettingsSection>
		<EmbedTelemetryToggle />
		<OfficeNetworksSettings />
	</div>
</template>

<script>
import { CnSettingsSection } from '@conduction/nextcloud-vue'
import { t } from '@nextcloud/l10n'
import AllowedSitesSettings from '../AllowedSitesSettings.vue'
import DiscoverableServicesSettings from '../DiscoverableServicesSettings.vue'
import EmbedTelemetryToggle from '../EmbedTelemetryToggle.vue'
import OfficeNetworksSettings from '../OfficeNetworksSettings.vue'
import TileLaunchSettings from '../TileLaunchSettings.vue'
import AppCatalogueTab from './AppCatalogueTab.vue'
import EmbedsTab from './EmbedsTab.vue'

/**
 * AdminSecurityTab — the Security tab of the admin page: Allowed websites,
 * Services to discover, App catalogue, Program and sign-on tiles, Embed
 * tokens, Embed usage and Office networks.
 *
 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-the-security-tab-clusters-what-reaches-outside-req-adm-039
 */
export default {
	name: 'AdminSecurityTab',

	components: {
		AllowedSitesSettings,
		AppCatalogueTab,
		CnSettingsSection,
		DiscoverableServicesSettings,
		EmbedTelemetryToggle,
		EmbedsTab,
		OfficeNetworksSettings,
		TileLaunchSettings,
	},

	inject: {
		groups: { from: 'allGroups', default: () => [] },
	},

	methods: { t },
}
</script>
