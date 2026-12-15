<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<!-- `section-weather-provider` is the anchor lib/Settings/connections.json
	     links the Weather provider row to. Keep the id stable. -->
	<CnSettingsSection
		id="section-weather-provider"
		:name="t('launchpad', 'Weather provider')"
		:description="
			t(
				'launchpad',
				'Weather widgets with their own location read this provider. Widgets without a location use Nextcloud\'s weather status.',
			)
		"
		data-test="weather-provider-settings">
		<form class="weather-provider__form" @submit.prevent="save">
			<div class="weather-provider__field">
				<NcTextField
					v-model="providerUrl"
					:label="t('launchpad', 'Provider URL')"
					:helperText="
						t(
							'launchpad',
							'An http or https address. {location}, {apiKey}, {units} and {lang} are filled in for each reading.',
						)
					"
					autocomplete="off"
					:disabled="!loaded || saving"
					data-test="weather-provider-url" />
			</div>
			<div class="weather-provider__field">
				<!-- WRITE-ONLY: the server answers only whether a key is set. -->
				<NcPasswordField
					v-model="apiKeyInput"
					:label="t('launchpad', 'API key')"
					autocomplete="new-password"
					:disabled="!loaded || saving"
					data-test="weather-provider-key" />
				<p
					class="weather-provider__hint"
					data-test="weather-provider-key-status">
					{{
						apiKeyConfigured
							? t(
									'launchpad',
									'A key is set. Enter a new one to replace it.',
								)
							: t(
									'launchpad',
									'No key is set. Add one if the provider asks for it.',
								)
					}}
				</p>
			</div>
			<div class="weather-provider__actions">
				<NcButton
					type="submit"
					variant="primary"
					:disabled="!loaded || saving"
					data-test="weather-provider-save">
					{{ t('launchpad', 'Save') }}
				</NcButton>
				<NcButton
					v-if="apiKeyConfigured"
					variant="tertiary"
					:disabled="!loaded || saving"
					data-test="weather-provider-remove-key"
					@click="removeKey">
					{{ t('launchpad', 'Remove key') }}
				</NcButton>
			</div>
		</form>
	</CnSettingsSection>
</template>

<script>
import {
	CnSettingsSection,
	NcButton,
	NcPasswordField,
	NcTextField,
} from '@conduction/nextcloud-vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { api } from '../../services/api.js'
import { logger } from '../../utils/logger.js'

/**
 * WeatherProviderSettings — the weather provider an administrator sets, so a
 * weather widget with its own location has a provider without occ (#3790).
 * The values live in Nextcloud's app config, where WeatherService reads them.
 *
 * The API key is WRITE-ONLY: the server answers `apiKeyConfigured`, this form
 * sends a key only when one was typed, and removing it is its own button.
 *
 * @spec openspec/specs/clock-weather-widgets/spec.md#requirement-req-weather-002-resolve-provider-fetch-and-cache
 */
export default {
	name: 'WeatherProviderSettings',

	components: { CnSettingsSection, NcButton, NcPasswordField, NcTextField },

	data() {
		return {
			providerUrl: '',
			apiKeyInput: '',
			apiKeyConfigured: false,
			loaded: false,
			saving: false,
		}
	},

	created() {
		this.load()
	},

	methods: {
		t,

		/**
		 * Read the redacted provider and fill the form from it.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/clock-weather-widgets/spec.md#requirement-req-weather-002-resolve-provider-fetch-and-cache
		 */
		async load() {
			try {
				const { data } = await api.getWeatherProvider()
				this.apply(data)
			} catch (error) {
				logger.error('Failed to load the weather provider:', error)
			} finally {
				this.loaded = true
			}
		},

		/**
		 * Save the URL, and the key only when one was typed.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/clock-weather-widgets/spec.md#requirement-req-weather-002-resolve-provider-fetch-and-cache
		 */
		async save() {
			const payload = { providerUrl: this.providerUrl.trim() }
			if (this.apiKeyInput !== '') {
				payload.apiKey = this.apiKeyInput
			}
			await this.write(payload, t('launchpad', 'Weather provider saved.'))
		},

		/**
		 * Clear the stored key, and nothing else.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/clock-weather-widgets/spec.md#requirement-req-weather-002-resolve-provider-fetch-and-cache
		 */
		async removeKey() {
			await this.write({ apiKey: '' }, t('launchpad', 'Key removed.'))
		},

		/**
		 * Send one update and apply the redacted answer.
		 *
		 * @param {object} payload The values to change.
		 * @param {string} message The toast on success.
		 * @return {Promise<void>}
		 * @spec openspec/specs/clock-weather-widgets/spec.md#requirement-req-weather-002-resolve-provider-fetch-and-cache
		 */
		async write(payload, message) {
			this.saving = true
			try {
				const { data } = await api.updateWeatherProvider(payload)
				this.apply(data)
				showSuccess(message)
			} catch (error) {
				logger.error('Failed to save the weather provider:', error)
				showError(
					error?.response?.status === 400
						? t(
								'launchpad',
								'The provider URL must start with https:// or http://.',
							)
						: t('launchpad', 'The weather provider could not be saved.'),
				)
			} finally {
				this.saving = false
			}
		},

		/**
		 * Fill the form from a server answer; the key field always empties.
		 *
		 * @param {object} data The redacted provider.
		 * @spec openspec/specs/clock-weather-widgets/spec.md#requirement-req-weather-002-resolve-provider-fetch-and-cache
		 */
		apply(data) {
			this.providerUrl =
				typeof data?.providerUrl === 'string' ? data.providerUrl : ''
			this.apiKeyConfigured = data?.apiKeyConfigured === true
			this.apiKeyInput = ''
		},
	},
}
</script>

<style scoped>
.weather-provider__hint {
	margin-bottom: 16px;
	color: var(--color-text-maxcontrast);
}

.weather-provider__field {
	max-width: 480px;
	margin-bottom: 16px;
}

.weather-provider__actions {
	display: flex;
	flex-direction: row-reverse;
	justify-content: flex-start;
	gap: 8px;
}
</style>
