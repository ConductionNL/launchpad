<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<!-- Board LpBeheerBeveiliging (REQ-ADM-039): every card that decides what
	     Launchpad lets in or reaches outside, in the board's order. -->
	<div class="admin-security-tab" data-testid="admin-security-tab">
		<AllowedSitesSettings />
		<DiscoverableServicesSettings />
		<div data-admin-section="app-catalogue">
			<AppCatalogueTab :groups="groups" />
		</div>
		<TileLaunchSettings />
		<CnSettingsSection
			:name="t('launchpad', 'Embed tokens')"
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
 * @spec openspec/changes/admin-security-tab/specs/admin-settings/spec.md#requirement-the-security-tab-clusters-what-reaches-outside-req-adm-039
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
