<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<!-- REQ-ASET-021 (board LpAdminSecurity): the mode, and in list mode
	     the outside websites widgets may embed or fetch from. The server
	     normalises every host and refuses an entry that is not one; its
	     message shows here. -->
	<CnSettingsSection
		:name="t('launchpad', 'Allowed websites')"
		data-testid="admin-allowed-sites">
		<p class="allowed-sites__hint">
			{{
				t(
					'launchpad',
					'Which websites widgets may embed, show as an image or fetch data from.',
				)
			}}
		</p>

		<fieldset
			class="allowed-sites__modes"
			data-testid="admin-allowed-sites-mode">
			<legend class="allowed-sites__legend">
				{{ t('launchpad', 'Websites') }}
			</legend>
			<div
				v-for="option in modeOptions"
				:key="option.id"
				class="allowed-sites__mode">
				<NcCheckboxRadioSwitch
					type="radio"
					name="launchpad-allowed-sites-mode"
					:value="option.id"
					:modelValue="mode"
					:disabled="!loaded || saving"
					:data-testid="`admin-allowed-sites-mode-${option.id}`"
					@update:modelValue="mode = $event">
					{{ option.label }}
				</NcCheckboxRadioSwitch>
				<p class="allowed-sites__mode-hint">
					{{ option.hint }}
				</p>
			</div>
		</fieldset>

		<template v-if="mode === 'list'">
			<table
				v-if="rows.length > 0"
				class="allowed-sites__table"
				data-testid="admin-allowed-sites-list">
				<thead>
					<tr>
						<th scope="col">
							{{ t('launchpad', 'Website') }}
						</th>
						<th scope="col">
							{{ t('launchpad', 'Purpose') }}
						</th>
						<th scope="col">
							<span class="hidden-visually">{{
								t('launchpad', 'Actions')
							}}</span>
						</th>
					</tr>
				</thead>
				<tbody>
					<tr
						v-for="row in rows"
						:key="row.host"
						data-testid="admin-allowed-site">
						<td>
							<code class="allowed-sites__host">{{ row.host }}</code>
						</td>
						<td>
							<NcSelect
								:modelValue="optionFor(row.purpose)"
								:options="purposeOptions"
								:clearable="false"
								:disabled="!loaded || saving"
								:aria-label-combobox="
									t('launchpad', 'Purpose of {host}', {
										host: row.host,
									})
								"
								label="label"
								class="allowed-sites__purpose"
								@update:modelValue="
									(option) => setPurpose(row.host, option)
								" />
						</td>
						<td class="allowed-sites__row-actions">
							<NcButton
								variant="tertiary"
								:aria-label="
									t('launchpad', 'Remove {host}', {
										host: row.host,
									})
								"
								:disabled="saving"
								@click="removeRow(row.host)">
								{{ t('launchpad', 'Remove') }}
							</NcButton>
						</td>
					</tr>
				</tbody>
			</table>
			<p
				v-else-if="loaded"
				class="allowed-sites__hint"
				data-testid="admin-allowed-sites-empty">
				{{ t('launchpad', 'No websites on this list yet.') }}
			</p>

			<form class="allowed-sites__add" @submit.prevent="add">
				<div class="allowed-sites__add-fields">
					<NcTextField
						v-model="newHost"
						:label="t('launchpad', 'Website')"
						:helperText="
							t(
								'launchpad',
								'A host such as www.example.com, without https:// or a path.',
							)
						"
						data-testid="admin-allowed-site-input" />
					<NcSelect
						v-model="newPurpose"
						:options="purposeOptions"
						:clearable="false"
						:inputLabel="t('launchpad', 'Purpose')"
						label="label"
						class="allowed-sites__purpose"
						data-testid="admin-allowed-site-purpose" />
				</div>
				<NcButton
					type="submit"
					:disabled="newHost.trim() === '' || saving"
					data-testid="admin-allowed-site-add">
					{{ t('launchpad', 'Add website') }}
				</NcButton>
			</form>
		</template>

		<p class="allowed-sites__hint">
			{{
				t(
					'launchpad',
					'A widget that points at a blocked website says on the dashboard why it shows nothing.',
				)
			}}
		</p>

		<p
			v-if="error"
			class="allowed-sites__error"
			role="alert"
			data-testid="admin-allowed-sites-error">
			{{ error }}
		</p>
		<div class="allowed-sites__actions">
			<NcButton
				variant="primary"
				:disabled="!loaded || saving"
				data-testid="admin-allowed-sites-save"
				@click="save">
				{{ t('launchpad', 'Save') }}
			</NcButton>
		</div>
	</CnSettingsSection>
</template>

<script>
import {
	CnSettingsSection,
	NcButton,
	NcCheckboxRadioSwitch,
	NcSelect,
	NcTextField,
} from '@conduction/nextcloud-vue'
import { showSuccess } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { api } from '../../services/api.js'
import {
	addRow,
	modeFrom,
	PURPOSES,
	rowsFrom,
	siteFor,
} from '../../utils/allowedSites.js'
import { logger } from '../../utils/logger.js'

/**
 * AllowedSitesSettings — the Security tab's "Allowed websites" card
 * (REQ-ASET-021): the mode (Allow all, Allow none, Only this list) and, in
 * list mode, the hosts with their purpose, Add website and Save.
 *
 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-behind-a-mode-req-aset-021
 */
export default {
	name: 'AllowedSitesSettings',

	components: {
		CnSettingsSection,
		NcButton,
		NcCheckboxRadioSwitch,
		NcSelect,
		NcTextField,
	},

	data() {
		return {
			rows: [],
			// No mode until the stored one is read, so the page never shows
			// "Only this list" for an instance that allows all (#3472).
			mode: null,
			newHost: '',
			newPurpose: null,
			error: '',
			loaded: false,
			saving: false,
		}
	},

	computed: {
		/**
		 * @return {Array<{id: string, label: string, hint: string}>} The three modes, translated.
		 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-behind-a-mode-req-aset-021
		 */
		modeOptions() {
			return [
				{
					id: 'all',
					label: t('launchpad', 'Allow all'),
					hint: t(
						'launchpad',
						'The default on a new install. Launchpad itself never fetches from private, loopback or link-local addresses.',
					),
				},
				{
					id: 'none',
					label: t('launchpad', 'Allow none'),
					hint: t(
						'launchpad',
						'Widgets embed no pages and fetch no data from outside.',
					),
				},
				{
					id: 'list',
					label: t('launchpad', 'Only this list'),
					hint: t(
						'launchpad',
						'Per website you choose embed, fetch or both. An existing install keeps its list.',
					),
				},
			]
		},

		/**
		 * @return {Array<{id: string, label: string}>} The purposes, translated.
		 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
		 */
		purposeOptions() {
			const labels = {
				embed: t('launchpad', 'Embed'),
				fetch: t('launchpad', 'Fetch'),
				both: t('launchpad', 'Embed and fetch'),
			}
			return PURPOSES.map((id) => ({ id, label: labels[id] }))
		},
	},

	/** @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021 */
	created() {
		this.newPurpose = this.optionFor('embed')
		this.load()
	},

	methods: {
		t,

		/**
		 * @param {string} purpose The purpose id.
		 * @return {{id: string, label: string}} Its select option.
		 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
		 */
		optionFor(purpose) {
			return (
				this.purposeOptions.find((option) => option.id === purpose)
				?? this.purposeOptions[0]
			)
		},

		/**
		 * Read the stored list.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
		 */
		async load() {
			try {
				const { data } = await api.getAllowedSites()
				this.rows = rowsFrom(data)
				this.mode = modeFrom(data)
			} catch (error) {
				logger.error('Failed to load the allowed websites:', error)
				this.mode = 'list'
			} finally {
				this.loaded = true
			}
		},

		/**
		 * Add the entered host with the chosen purpose (saved with Save).
		 *
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
		 */
		add() {
			this.rows = addRow(
				this.rows,
				this.newHost,
				this.newPurpose?.id ?? 'embed',
			)
			this.newHost = ''
		},

		/**
		 * @param {string} host The row's host.
		 * @param {{id: string}|null} option The chosen purpose.
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
		 */
		setPurpose(host, option) {
			this.rows = addRow(this.rows, host, option?.id ?? 'embed')
		},

		/**
		 * @param {string} host The row's host.
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
		 */
		removeRow(host) {
			this.rows = this.rows.filter((row) => row.host !== host)
		},

		/**
		 * Save the mode and the list; the list is kept in every mode, so
		 * switching back to list mode loses nothing. The server's refusal is
		 * shown as it is.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-24-allowed-websites-list/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-req-aset-021
		 */
		async save() {
			this.saving = true
			this.error = ''
			try {
				const { data } = await api.updateAllowedSites(
					this.rows.map((row) => siteFor(row.host, row.purpose)),
					this.mode,
				)
				this.rows = rowsFrom(data)
				this.mode = modeFrom(data)
				showSuccess(t('launchpad', 'Allowed websites saved.'))
			} catch (error) {
				logger.error('Failed to save the allowed websites:', error)
				this.error =
					error?.response?.data?.message
					|| t('launchpad', 'The allowed websites could not be saved.')
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.allowed-sites__hint {
	color: var(--color-text-maxcontrast);
	margin-bottom: 12px;
}

.allowed-sites__table {
	width: 100%;
	border-collapse: collapse;
	margin-bottom: 16px;
}

.allowed-sites__table th,
.allowed-sites__table td {
	padding: 6px 8px;
	border-bottom: 1px solid var(--color-border);
	text-align: start;
	vertical-align: middle;
}

.allowed-sites__row-actions {
	text-align: end;
}

.allowed-sites__add {
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: 10px;
}

.allowed-sites__add-fields {
	align-self: stretch;
	display: flex;
	flex-wrap: wrap;
	gap: 12px;
}

.allowed-sites__add-fields > * {
	flex: 1 1 180px;
	min-width: 0;
}

.allowed-sites__host {
	flex: 1 1 200px;
	overflow-wrap: anywhere;
}

.allowed-sites__purpose {
	min-width: 180px;
}

.allowed-sites__modes {
	margin-bottom: 16px;
	border: 0;
	padding: 0;
}

.allowed-sites__legend {
	font-weight: bold;
	margin-bottom: 4px;
}

.allowed-sites__mode-hint {
	color: var(--color-text-maxcontrast);
	margin: 0 0 8px 36px;
}

.allowed-sites__error {
	color: var(--color-error-text);
	margin-top: 8px;
}

/* Board LpAdminGeneral: Save at the right foot of the card. */
.allowed-sites__actions {
	display: flex;
	justify-content: flex-end;
	margin-top: 16px;
}
</style>
