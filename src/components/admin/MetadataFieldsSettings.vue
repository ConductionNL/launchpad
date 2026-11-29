<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<!-- Board LpBeheerDetailvelden (REQ-ADM-037): one card, the fields as a
	     table with Edit and Remove, then "New detail field" with the add form
	     ending in "Add field". Edit opens the dialog shell. -->
	<CnSettingsSection
		:name="t('launchpad', 'Detail fields')"
		:description="t('launchpad', 'Fields every dashboard can fill in on its Details tab, such as the owning department. Select fields can be used to filter the dashboard list.')"
		class="metadata-fields"
		data-testid="metadata-fields-settings">
		<p
			v-if="error"
			class="metadata-fields__error"
			role="alert"
			data-testid="metadata-field-error">
			{{ error }}
		</p>

		<table v-if="fields.length" class="metadata-fields__table">
			<thead>
				<tr>
					<th v-for="column in columns" :key="column" scope="col">
						{{ column }}
					</th>
					<th scope="col">
						<span class="hidden-visually">{{ t('launchpad', 'Actions') }}</span>
					</th>
				</tr>
			</thead>
			<tbody>
				<tr
					v-for="field in fields"
					:key="field.id"
					data-testid="metadata-field-row">
					<td class="metadata-fields__label">
						{{ field.label }}
					</td>
					<td>{{ field.key }}</td>
					<td>{{ typeLabel(field.type) }}</td>
					<td>{{ Number(field.required) === 1 ? t('launchpad', 'Yes') : t('launchpad', 'No') }}</td>
					<td>{{ (field.options || []).join(', ') }}</td>
					<td class="metadata-fields__actions">
						<NcButton
							variant="secondary"
							data-testid="metadata-field-edit"
							@click="editing = field">
							{{ t('launchpad', 'Edit') }}
						</NcButton>
						<NcButton
							variant="secondary"
							class="metadata-fields__remove"
							data-testid="metadata-field-delete"
							@click="removing = field">
							{{ t('launchpad', 'Remove') }}
						</NcButton>
					</td>
				</tr>
			</tbody>
		</table>
		<p v-else class="metadata-fields__empty">
			{{ t('launchpad', 'No detail fields yet.') }}
		</p>

		<h3 class="metadata-fields__subheading">
			{{ t('launchpad', 'New detail field') }}
		</h3>
		<div class="metadata-fields__form">
			<div class="metadata-fields__row">
				<div class="metadata-fields__cell">
					<NcTextField
						:modelValue="form.label"
						:label="t('launchpad', 'Label')"
						data-testid="metadata-field-label"
						@update:modelValue="setLabel" />
					<p class="metadata-fields__hint">
						{{ t('launchpad', 'As the owner sees it') }}
					</p>
				</div>
				<div class="metadata-fields__cell">
					<NcTextField
						:modelValue="form.key"
						:label="t('launchpad', 'Key')"
						data-testid="metadata-field-key"
						@update:modelValue="setKey" />
					<p class="metadata-fields__hint">
						{{ t('launchpad', 'Lowercase letters and underscores, filled in automatically') }}
					</p>
				</div>
				<div class="metadata-fields__cell">
					<NcSelect
						v-model="form.type"
						:inputLabel="t('launchpad', 'Type')"
						:options="typeOptions"
						label="name"
						trackBy="id"
						:clearable="false" />
				</div>
			</div>
			<NcTextField
				v-if="needsOptions"
				v-model="form.options"
				:label="t('launchpad', 'Options, separated by commas')"
				data-testid="metadata-field-options" />
			<NcCheckboxRadioSwitch
				v-model="form.required"
				type="switch"
				data-testid="metadata-field-required">
				{{ t('launchpad', 'Required when publishing a dashboard') }}
			</NcCheckboxRadioSwitch>
			<div class="metadata-fields__foot">
				<NcButton
					variant="primary"
					data-testid="metadata-field-add"
					@click="add">
					{{ t('launchpad', 'Add field') }}
				</NcButton>
			</div>
		</div>

		<MetadataFieldDialog
			v-if="editing"
			:field="editing"
			:typeName="typeLabel(editing.type)"
			:saving="saving"
			:error="dialogError"
			@save="saveEdit"
			@close="closeEdit" />

		<CnConfirmDialog
			v-if="removing"
			:dialogTitle="t('launchpad', 'Remove detail field')"
			:message="removeQuestion"
			:confirmLabel="t('launchpad', 'Remove')"
			variant="error"
			data-testid="metadata-field-remove-confirm"
			@confirm="confirmRemove"
			@close="removing = null" />
	</CnSettingsSection>
</template>

<script>
import {
	CnConfirmDialog,
	CnSettingsSection,
	NcButton,
	NcCheckboxRadioSwitch,
	NcSelect,
	NcTextField,
} from '@conduction/nextcloud-vue'
import { t } from '@nextcloud/l10n'
import MetadataFieldDialog, { splitOptions } from '../../dialogs/MetadataFieldDialog.vue'
import { keyFromLabel } from './ProfileFieldForm.vue'
import { api } from '../../services/api.js'

/**
 * MetadataFieldsSettings: administrators define the detail fields
 * (text, number, date, select, multi-select, yes or no) through the
 * existing admin endpoints, drawn as board LpBeheerDetailvelden draws it
 * (REQ-ADM-037). The service's refusal, for example a select field without
 * options, is shown as it answers.
 *
 * @spec openspec/specs/dashboard-metadata-fields/spec.md
 * @spec openspec/changes/admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
 */
export default {
	name: 'MetadataFieldsSettings',

	components: {
		CnConfirmDialog,
		CnSettingsSection,
		MetadataFieldDialog,
		NcButton,
		NcCheckboxRadioSwitch,
		NcSelect,
		NcTextField,
	},

	/** @spec openspec/specs/dashboard-metadata-fields/spec.md */
	data() {
		return {
			fields: [],
			error: '',
			dialogError: '',
			saving: false,
			editing: null,
			removing: null,
			keyTyped: false,
			form: { label: '', key: '', type: null, options: '', required: false },
		}
	},

	computed: {
		/**
		 * @return {Array<string>} The table's column headings, as the board draws them.
		 * @spec openspec/changes/admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
		 */
		columns() {
			return [
				t('launchpad', 'Label'),
				t('launchpad', 'Key'),
				t('launchpad', 'Type'),
				t('launchpad', 'Required'),
				t('launchpad', 'Options'),
			]
		},

		/**
		 * @return {string} The question of the remove confirmation.
		 * @spec openspec/changes/admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
		 */
		removeQuestion() {
			return t('launchpad', 'Remove the detail field "{label}"? Dashboards no longer show it.', { label: this.removing?.label ?? '' })
		},

		/**
		 * @return {Array<{id: string, name: string}>} The field types.
		 * @spec openspec/specs/dashboard-metadata-fields/spec.md
		 */
		typeOptions() {
			return [
				'text',
				'number',
				'date',
				'select',
				'multi-select',
				'boolean',
			].map((id) => ({ id, name: this.typeLabel(id) }))
		},

		/**
		 * @return {boolean} Whether the chosen type takes options.
		 * @spec openspec/specs/dashboard-metadata-fields/spec.md
		 */
		needsOptions() {
			return (
				this.form.type?.id === 'select'
				|| this.form.type?.id === 'multi-select'
			)
		},
	},

	/** @spec openspec/specs/dashboard-metadata-fields/spec.md */
	created() {
		this.form.type = this.typeOptions[0]
		this.load()
	},

	methods: {
		t,

		/**
		 * @param {string} type Field type.
		 * @return {string} Its name.
		 * @spec openspec/specs/dashboard-metadata-fields/spec.md
		 */
		typeLabel(type) {
			return (
				{
					text: t('launchpad', 'Text'),
					number: t('launchpad', 'Number'),
					date: t('launchpad', 'Date'),
					select: t('launchpad', 'One choice'),
					'multi-select': t('launchpad', 'Several choices'),
					boolean: t('launchpad', 'Yes or no'),
				}[type] ?? type
			)
		},

		/**
		 * The typed label; the key follows it until the key is typed.
		 *
		 * @param {string} value The label.
		 * @spec openspec/changes/admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
		 */
		setLabel(value) {
			this.form.label = value
			if (!this.keyTyped) {
				this.form.key = keyFromLabel(value)
			}
		},

		/**
		 * @param {string} value The typed key.
		 * @spec openspec/changes/admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
		 */
		setKey(value) {
			this.keyTyped = true
			this.form.key = value
		},

		/**
		 * Read the fields.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboard-metadata-fields/spec.md
		 */
		async load() {
			try {
				const { data } = await api.getMetadataFields()
				this.fields = Array.isArray(data?.fields) ? data.fields : []
			} catch {
				this.error = t('launchpad', 'The detail fields could not be loaded.')
			}
		},

		/**
		 * Create the field; show the service's refusal when it answers 400.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboard-metadata-fields/spec.md
		 */
		async add() {
			this.error = ''
			const body = {
				key: this.form.key.trim(),
				label: this.form.label.trim(),
				type: this.form.type?.id ?? 'text',
				required: this.form.required ? 1 : 0,
			}
			if (this.needsOptions) {
				body.options = splitOptions(this.form.options)
			}
			try {
				await api.createMetadataField(body)
				this.form = {
					label: '',
					key: '',
					type: this.typeOptions[0],
					options: '',
					required: false,
				}
				this.keyTyped = false
				await this.load()
			} catch (e) {
				this.error =
					e?.response?.data?.message
					|| t('launchpad', 'The field could not be saved.')
			}
		},

		/**
		 * Store the dialog's changes to the field being edited.
		 *
		 * @param {object} patch Label, required and, for a select, options.
		 * @return {Promise<void>}
		 * @spec openspec/changes/admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
		 */
		async saveEdit(patch) {
			this.saving = true
			this.dialogError = ''
			try {
				await api.updateMetadataField(this.editing.id, patch)
				this.closeEdit()
				await this.load()
			} catch (e) {
				this.dialogError =
					e?.response?.data?.message
					|| t('launchpad', 'The field could not be saved.')
			} finally {
				this.saving = false
			}
		},

		/** @spec openspec/changes/admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037 */
		closeEdit() {
			this.editing = null
			this.dialogError = ''
		},

		/**
		 * Delete the field asked about, after the confirmation.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboard-metadata-fields/spec.md
		 */
		async confirmRemove() {
			const field = this.removing
			this.removing = null
			if (!field) {
				return
			}
			try {
				await api.deleteMetadataField(field.id)
				await this.load()
			} catch {
				this.error = t('launchpad', 'The field could not be deleted.')
			}
		},
	},
}
</script>

<style scoped>
.metadata-fields__table {
	width: 100%;
	border-collapse: collapse;
}

.metadata-fields__table th {
	padding: 8px 12px;
	background: var(--color-background-dark);
	color: var(--color-text-maxcontrast);
	font-weight: 600;
	text-align: start;
}

.metadata-fields__table td {
	padding: 8px 12px;
	border-bottom: 1px solid var(--color-border);
	vertical-align: middle;
}

.metadata-fields__label {
	font-weight: 600;
}

.metadata-fields__actions {
	display: flex;
	justify-content: flex-end;
	gap: 8px;
	white-space: nowrap;
}

.metadata-fields__remove,
.metadata-fields__remove :deep(.button-vue__text) {
	color: var(--color-error-text);
}

.metadata-fields__subheading {
	margin: 24px 0 12px;
	font-size: 1.1em;
	font-weight: 600;
}

.metadata-fields__form {
	display: flex;
	flex-direction: column;
	gap: 16px;
}

.metadata-fields__row {
	display: grid;
	grid-template-columns: repeat(3, minmax(0, 1fr));
	gap: 12px;
}

.metadata-fields__cell {
	min-width: 0;
}

.metadata-fields__hint {
	margin: 4px 0 0;
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}

.metadata-fields__foot {
	display: flex;
	justify-content: flex-end;
}

.metadata-fields__empty {
	color: var(--color-text-maxcontrast);
}

.metadata-fields__error {
	color: var(--color-error-text);
}

@media (max-width: 760px) {
	.metadata-fields__row {
		grid-template-columns: minmax(0, 1fr);
	}
}
</style>
