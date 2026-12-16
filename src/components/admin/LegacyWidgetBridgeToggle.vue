<!--
  - SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<CnSettingsSection
		:name="t('launchpad', 'Legacy Nextcloud widgets')"
		class="bridge-toggle"
		data-test="legacy-widget-bridge-toggle">
		<NcCheckboxRadioSwitch
			type="switch"
			:modelValue="enabled"
			:disabled="loading || saving"
			data-test="bridge-toggle-switch"
			@update:modelValue="enabled = $event">
			{{ t('launchpad', 'Enable the legacy widget bridge') }}
		</NcCheckboxRadioSwitch>
		<p class="bridge-toggle__hint">
			{{
				t(
					'launchpad',
					'When disabled, existing dashboards that embed bridged Nextcloud widgets render an "Unavailable" state until the bridge is re-enabled.',
				)
			}}
		</p>
		<!-- REQ-ADM-037 / REQ-ASET-008: the switch is held until the card's Save. -->
		<AdminCardSave
			testid="admin-legacy-bridge-save"
			:disabled="loading || saving"
			@save="save" />
	</CnSettingsSection>
</template>

<script>
import { CnSettingsSection, NcCheckboxRadioSwitch } from '@conduction/nextcloud-vue'
import { t } from '@nextcloud/l10n'
import AdminCardSave from './AdminCardSave.vue'
import { api } from '../../services/api.js'
import { logger } from '../../utils/logger.js'
import { saveWithNotice } from '../../utils/saveWithNotice.js'

/**
 * LegacyWidgetBridgeToggle — Beheer ▸ Operations enable/disable switch for
 * the legacy widget bridge (legacy-widget-bridge spec, Bridge Toggle
 * requirement). Persists via the admin settings API on the card's Save and
 * warns about the impact on existing bridged placements.
 */
export default {
	name: 'LegacyWidgetBridgeToggle',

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

	/** @spec openspec/specs/legacy-widget-bridge/spec.md */
	created() {
		this.load()
	},

	methods: {
		t,

		/** @spec openspec/specs/legacy-widget-bridge/spec.md */
		async load() {
			this.loading = true
			try {
				const { data } = await api.getAdminSettings()
				const settings = data?.data ?? data ?? {}
				this.enabled = settings.legacyWidgetBridgeEnabled !== false
			} catch (error) {
				logger.error('Failed to load bridge setting:', error)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Store the switch's state: the card's Save stores this card's
		 * setting and nothing else (REQ-ADM-037, REQ-ASET-008).
		 *
		 * @spec openspec/changes/archive/2026-11-29-admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
		 */
		async save() {
			this.saving = true
			await saveWithNotice(
				() =>
					api.updateAdminSettings({
						legacyWidgetBridgeEnabled: this.enabled,
					}),
				'Failed to save bridge setting:',
			)
			this.saving = false
		},
	},
}
</script>

<style scoped>
.bridge-toggle__hint {
	color: var(--color-text-maxcontrast);
	margin-top: 8px;
	font-size: 13px;
}
</style>
