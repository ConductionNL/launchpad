<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<CnSettingsSection
		:name="t('launchpad', 'Embed usage')"
		class="embed-telemetry-toggle"
		data-test="embed-telemetry-toggle">
		<NcCheckboxRadioSwitch
			type="switch"
			:modelValue="enabled"
			:disabled="loading || saving"
			data-test="embed-telemetry-switch"
			@update:modelValue="enabled = $event">
			{{ t('launchpad', 'Collect embed usage telemetry') }}
		</NcCheckboxRadioSwitch>
		<p class="embed-telemetry-toggle__hint">
			{{
				t(
					'launchpad',
					'Counts views and interactions of embedded widgets and dashboards per token, without IP addresses or visitor identifiers. When off, no usage is recorded.',
				)
			}}
		</p>
		<!-- REQ-ADM-037 / REQ-ASET-008: the switch is held until the card's Save. -->
		<AdminCardSave
			testid="admin-embed-telemetry-save"
			:disabled="loading || saving"
			@save="save" />
	</CnSettingsSection>
</template>

<script>
import { CnSettingsSection, NcCheckboxRadioSwitch } from '@conduction/nextcloud-vue'
import { t } from '@nextcloud/l10n'
import AdminCardSave from './AdminCardSave.vue'
import { embedApi } from '../../services/embedApi.js'
import { logger } from '../../utils/logger.js'
import { saveWithNotice } from '../../utils/saveWithNotice.js'

/**
 * EmbedTelemetryToggle — Beheer ▸ Operations switch for embed usage
 * telemetry (embedded-analytics task 30). The server writes the change to
 * the audit log; the switch is stored on the card's Save.
 *
 * @spec openspec/changes/embedded-analytics/tasks.md#task-30
 */
export default {
	name: 'EmbedTelemetryToggle',

	components: {
		AdminCardSave,
		CnSettingsSection,
		NcCheckboxRadioSwitch,
	},

	data() {
		return {
			enabled: true,
			loading: true,
			saving: false,
		}
	},

	/** @spec openspec/changes/embedded-analytics/tasks.md#task-30 */
	created() {
		this.load()
	},

	methods: {
		t,

		/** @spec openspec/changes/embedded-analytics/tasks.md#task-30 */
		async load() {
			this.loading = true
			try {
				this.enabled = await embedApi.telemetryEnabled()
			} catch (error) {
				logger.error('Failed to load embed telemetry setting:', error)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Store the switch's state on the card's Save (REQ-ADM-037, REQ-ASET-008);
		 * the switch shows what the server stored afterwards.
		 *
		 * @spec openspec/changes/archive/2026-11-29-admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
		 */
		async save() {
			this.saving = true
			await saveWithNotice(async () => {
				this.enabled = await embedApi.setTelemetryEnabled(this.enabled)
			}, 'Failed to save embed telemetry setting:')
			this.saving = false
		},
	},
}
</script>

<style scoped>
.embed-telemetry-toggle__hint {
	color: var(--color-text-maxcontrast);
	margin-top: 8px;
	font-size: 13px;
}
</style>
