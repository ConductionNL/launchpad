<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<!-- launcher-tile-internal-address REQ-TIA-001: the office networks a
	     tile's office-network address is used on. Saved on its own, so a
	     malformed range never blocks the other settings. -->
	<CnSettingsSection
		:name="t('launchpad', 'Office networks')"
		data-testid="admin-office-networks">
		<p class="office-networks__hint">
			{{
				t(
					'launchpad',
					'On these networks a tile with an address on the office network opens that address. One IPv4 or IPv6 range per line, such as 10.20.0.0/16.',
				)
			}}
		</p>
		<label class="office-networks__label" for="launchpad-office-networks">
			{{ t('launchpad', 'Office network ranges') }}
		</label>
		<!-- Not typed into while the stored ranges load: the load would overwrite them. -->
		<textarea
			id="launchpad-office-networks"
			v-model="text"
			class="office-networks__textarea"
			rows="4"
			:disabled="loading"
			data-testid="admin-office-networks-input" />
		<p
			v-if="error"
			class="office-networks__error"
			role="alert"
			data-testid="admin-office-networks-error">
			{{ error }}
		</p>
		<p class="office-networks__hint" data-testid="admin-office-networks-current">
			{{ currentAddressLine }}
		</p>
		<AdminCardSave
			testid="admin-office-networks-save"
			:disabled="loading || saving"
			@save="save" />
	</CnSettingsSection>
</template>

<script>
import { CnSettingsSection } from '@conduction/nextcloud-vue'
import { t } from '@nextcloud/l10n'
import AdminCardSave from './AdminCardSave.vue'
import { api } from '../../services/api.js'
import { logger } from '../../utils/logger.js'

/**
 * OfficeNetworksSettings — the Office networks card of the Security tab
 * (board LpAdminSecurity): the ranges one per line, stored on the
 * card's Save, and whether the administrator's own address is inside.
 *
 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-the-security-tab-clusters-what-reaches-outside-req-adm-039
 */
export default {
	name: 'OfficeNetworksSettings',

	components: { AdminCardSave, CnSettingsSection },

	data() {
		return {
			text: '',
			error: '',
			currentAddress: '',
			inside: false,
			loading: true,
			saving: false,
		}
	},

	computed: {
		/**
		 * The administrator's own address and whether it is inside the
		 * office networks, so a wrong proxy setup shows at once.
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-19-launcher-tile-internal-address/specs/tiles/spec.md#requirement-administrators-declare-the-office-networks-req-tia-001
		 */
		currentAddressLine() {
			const address = this.currentAddress
			if (address === '') {
				return ''
			}
			if (this.inside) {
				return t(
					'launchpad',
					'Your current address is {address}, which is inside the office networks.',
					{ address },
				)
			}
			return t(
				'launchpad',
				'Your current address is {address}, which is outside the office networks.',
				{ address },
			)
		},
	},

	/** @spec openspec/changes/archive/2026-11-19-launcher-tile-internal-address/specs/tiles/spec.md#requirement-administrators-declare-the-office-networks-req-tia-001 */
	created() {
		this.load()
	},

	methods: {
		t,

		/**
		 * Read the stored ranges and the server's verdict on the
		 * administrator's own address.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-19-launcher-tile-internal-address/specs/tiles/spec.md#requirement-administrators-declare-the-office-networks-req-tia-001
		 */
		async load() {
			this.loading = true
			try {
				const response = await api.getAdminSettings()
				const data = response.data?.data ?? response.data ?? {}
				this.text = (
					Array.isArray(data.officeNetworks) ? data.officeNetworks : []
				).join('\n')
				this.currentAddress =
					typeof data.currentAddress === 'string'
						? data.currentAddress
						: ''
				this.inside = data.currentAddressInOfficeNetworks === true
			} catch (error) {
				logger.error('Failed to load the office networks:', error)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Save the office networks, one range per line. A malformed range is
		 * refused by the server and nothing is stored.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-19-launcher-tile-internal-address/specs/tiles/spec.md#requirement-administrators-declare-the-office-networks-req-tia-001
		 */
		async save() {
			this.error = ''
			const ranges = this.text
				.split(/[\n,]+/)
				.map((range) => range.trim())
				.filter((range) => range !== '')
			this.saving = true
			try {
				await api.updateAdminSettings({ officeNetworks: ranges })
			} catch (error) {
				this.error = t('launchpad', 'This is not a valid network range')
				// The server names the range it refused after a colon; keep the
				// translated sentence and add that range to it.
				const detail =
					error?.response?.data?.error || error?.response?.data?.message
				const named =
					typeof detail === 'string'
						? detail.match(/^This is not a valid network range: (.+)$/)
						: null
				if (named) {
					this.error += ': ' + named[1]
				}
				return
			} finally {
				this.saving = false
			}
			await this.load()
		},
	},
}
</script>

<style scoped>
.office-networks__hint {
	color: var(--color-text-maxcontrast);
	margin-bottom: 16px;
}

.office-networks__label {
	display: block;
	margin-top: 8px;
	font-weight: bold;
}

.office-networks__textarea {
	width: 100%;
	max-width: 480px;
	font-family: monospace;
}

.office-networks__error {
	color: var(--color-error-text);
}
</style>
