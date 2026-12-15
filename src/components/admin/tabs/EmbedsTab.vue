<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="embeds-tab" data-test="embeds-tab">
		<EmbedTokenManager :defaults="defaults" hideHeading />
		<div class="embeds-tab__section">
			<TenantThemeManager />
		</div>
	</div>
</template>

<script>
import { t } from '@nextcloud/l10n'
import EmbedTokenManager from '../embed/EmbedTokenManager.vue'
import TenantThemeManager from '../embed/TenantThemeManager.vue'
import { embedDefaultsFrom } from '../../../utils/embedToken.js'

/**
 * EmbedsTab — Beheer ▸ Embeds: the embed token manager and the tenant
 * theme manager (embedded-analytics task 40). The telemetry switch stays
 * under Operations. A link from a dashboard or widget (`embedType`,
 * `embedId`, `embedDashboard`) opens the create form for that subject.
 *
 * @spec openspec/changes/embedded-analytics/tasks.md#task-40
 */
export default {
	name: 'EmbedsTab',

	components: {
		EmbedTokenManager,
		TenantThemeManager,
	},

	data() {
		return {
			defaults: embedDefaultsFrom(
				typeof window === 'undefined' ? '' : window.location.search,
			),
		}
	},

	methods: {
		t,
	},
}
</script>

<style scoped>
.embeds-tab {
	display: flex;
	flex-direction: column;
	gap: 24px;
}

.embeds-tab__section {
	border-top: 1px solid var(--color-border);
	padding-top: 16px;
}

.embeds-tab :deep(h3) {
	margin: 0 0 4px;
	font-size: var(--default-font-size);
	font-weight: bold;
}
</style>
