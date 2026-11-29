<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="profile-fields-tab" data-testid="profile-fields-tab">
		<!-- Board LpBeheerProfielvelden (REQ-ADM-037): one card, the fields as a
		     table with Edit and Remove, then "New profile field" with the add
		     form ending in "Add field". Edit opens the dialog shell. -->
		<CnSettingsSection
			:name="t('launchpad', 'Profile fields')"
			:description="t('launchpad', 'Extra fields on colleague cards in the people widget, such as office location or expertise. People fill them in on their personal settings, or they come from an LDAP attribute.')"
			data-testid="profile-fields-card">
			<p v-if="loading">
				{{ t('launchpad', 'Loading…') }}
			</p>
			<template v-else>
				<p v-if="error" class="profile-fields-tab__error" role="alert">
					{{ error }}
				</p>

				<table v-if="fields.length > 0" class="profile-fields-tab__table" data-testid="profile-fields-table">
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
							v-for="(field, index) in fields"
							:key="field.key || index"
							data-testid="profile-field-row">
							<td class="profile-fields-tab__label">
								{{ field.label }}
							</td>
							<td>{{ field.key }}</td>
							<td>{{ typeLabel(field.type) }}</td>
							<td>{{ sourceLabel(field) }}</td>
							<td>{{ visibilityLabel(field.visibility) }}</td>
							<td>{{ widgetUse(field) }}</td>
							<td class="profile-fields-tab__actions">
								<NcButton
									variant="secondary"
									:disabled="saving"
									data-testid="profile-field-edit"
									@click="editIndex = index">
									{{ t('launchpad', 'Edit') }}
								</NcButton>
								<NcButton
									variant="secondary"
									class="profile-fields-tab__remove"
									:disabled="saving"
									data-testid="profile-field-remove"
									@click="removeIndex = index">
									{{ t('launchpad', 'Remove') }}
								</NcButton>
							</td>
						</tr>
					</tbody>
				</table>
				<p v-else class="profile-fields-tab__empty" data-testid="profile-fields-empty">
					{{ t('launchpad', 'No profile fields yet.') }}
				</p>

				<template v-if="fields.length < maxFields">
					<h3 class="profile-fields-tab__subheading">
						{{ t('launchpad', 'New profile field') }}
					</h3>
					<ProfileFieldForm v-model="newField" autoKey />
					<div class="profile-fields-tab__foot">
						<NcButton
							variant="primary"
							:disabled="saving || !newFieldComplete"
							data-testid="profile-field-add"
							@click="add">
							{{ t('launchpad', 'Add field') }}
						</NcButton>
					</div>
				</template>
				<p v-else class="profile-fields-tab__hint" data-testid="profile-fields-full">
					{{ t('launchpad', 'Up to ten profile fields. Remove one to add another.') }}
				</p>
			</template>
		</CnSettingsSection>

		<ProfileFieldDialog
			v-if="editIndex !== null"
			:field="fields[editIndex]"
			:saving="saving"
			:error="dialogError"
			@save="saveEdit"
			@close="closeEdit" />

		<CnConfirmDialog
			v-if="removeIndex !== null"
			:dialogTitle="t('launchpad', 'Remove profile field')"
			:message="removeQuestion"
			:confirmLabel="t('launchpad', 'Remove')"
			variant="error"
			data-testid="profile-field-remove-confirm"
			@confirm="confirmRemove"
			@close="removeIndex = null" />
	</div>
</template>

<script>
import { CnConfirmDialog, CnSettingsSection, NcButton } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import ProfileFieldDialog, { isCompleteField } from '../../../dialogs/ProfileFieldDialog.vue'
import ProfileFieldForm from '../ProfileFieldForm.vue'

const MAX_FIELDS = 10
const URL = '/apps/launchpad/api/profile-fields/definitions'

/** @return {object} An empty profile field with the board's defaults. */
function emptyField() {
	return {
		key: '',
		label: '',
		type: 'text',
		source: 'self',
		ldapAttribute: '',
		searchable: true,
		shownInWidget: true,
		visibility: 'everyone',
		department: false,
		startDate: false,
	}
}

/**
 * Put one field at a position and keep the two single markers single: a
 * field marked as the department (REQ-ACK-010) or as the start date
 * (REQ-PEX-005) unmarks every other field.
 *
 * @param {Array<object>} fields The current list.
 * @param {number} index Where the field goes (fields.length appends).
 * @param {object} field The field.
 * @return {Array<object>} The new list.
 */
export function placeField(fields, index, field) {
	const next = [...fields]
	next.splice(index, index < fields.length ? 1 : 0, field)
	return next.map((entry, position) => position === index
		? entry
		: {
				...entry,
				department: field.department === true ? false : entry.department === true,
				startDate: field.startDate === true ? false : entry.startDate === true,
			})
}

/**
 * ProfileFieldsTab: the administrator defines up to ten custom profile
 * fields for the people widget (REQ-PEX-001), drawn as board
 * LpBeheerProfielvelden draws it (REQ-ADM-037). Adding, editing and removing
 * a field store the list at once; Remove asks first.
 *
 * @spec openspec/specs/people-widget/spec.md
 * @spec openspec/changes/admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
 */
export default {
	name: 'ProfileFieldsTab',

	components: { CnConfirmDialog, CnSettingsSection, NcButton, ProfileFieldDialog, ProfileFieldForm },

	data() {
		return {
			fields: [],
			newField: emptyField(),
			loading: true,
			saving: false,
			error: '',
			dialogError: '',
			editIndex: null,
			removeIndex: null,
			maxFields: MAX_FIELDS,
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
				t('launchpad', 'Filled by'),
				t('launchpad', 'Visible to'),
				t('launchpad', 'In widget'),
			]
		},

		/**
		 * @return {boolean} Whether the add form has what the server needs.
		 * @spec openspec/changes/admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
		 */
		newFieldComplete() {
			return isCompleteField(this.newField)
		},

		/**
		 * @return {string} The question of the remove confirmation.
		 * @spec openspec/changes/admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
		 */
		removeQuestion() {
			const field = this.fields[this.removeIndex]
			return t('launchpad', 'Remove the profile field "{label}"? What people filled in for it is no longer shown.', { label: field?.label ?? '' })
		},
	},

	/** @spec openspec/specs/people-widget/spec.md */
	async mounted() {
		try {
			const response = await axios.get(generateUrl(URL))
			this.fields = response?.data?.fields || []
		} catch {
			this.error = t('launchpad', 'The profile fields could not be loaded.')
		} finally {
			this.loading = false
		}
	},

	methods: {
		t,

		/**
		 * @param {string} type The field type.
		 * @return {string} Its label.
		 * @spec openspec/changes/admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
		 */
		typeLabel(type) {
			return { text: t('launchpad', 'Text'), tags: t('launchpad', 'Tags'), date: t('launchpad', 'Date') }[type] ?? type
		},

		/**
		 * @param {object} field The field.
		 * @return {string} Who fills it, with the LDAP attribute.
		 * @spec openspec/changes/admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
		 */
		sourceLabel(field) {
			return field.source === 'ldap'
				? t('launchpad', 'LDAP attribute {attribute}', { attribute: field.ldapAttribute ?? '' })
				: t('launchpad', 'The person')
		},

		/**
		 * @param {string} visibility The stored visibility.
		 * @return {string} Who may see the field.
		 * @spec openspec/changes/admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
		 */
		visibilityLabel(visibility) {
			return visibility === 'groups' ? t('launchpad', 'Same group') : t('launchpad', 'Everyone')
		},

		/**
		 * @param {object} field The field.
		 * @return {string} How the people widget uses it, as one line.
		 * @spec openspec/changes/admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
		 */
		widgetUse(field) {
			const uses = []
			if (field.searchable) {
				uses.push(t('launchpad', 'Searchable'))
			}
			if (field.shownInWidget) {
				uses.push(t('launchpad', 'On the card'))
			}
			if (field.department) {
				uses.push(t('launchpad', 'Department in read confirmations'))
			}
			if (field.startDate) {
				uses.push(t('launchpad', 'Start date of new colleagues'))
			}
			return uses.length > 0 ? uses.join(' · ') : '–'
		},

		/**
		 * Store the whole list; the server answers what it stored.
		 *
		 * @param {Array<object>} fields The list to store.
		 * @return {Promise<string>} An empty string when stored, else the message.
		 * @spec openspec/specs/people-widget/spec.md
		 */
		async store(fields) {
			this.saving = true
			try {
				const response = await axios.put(generateUrl(URL), { fields })
				this.fields = response?.data?.fields || []
				return ''
			} catch (err) {
				return err?.response?.data?.error
					|| t('launchpad', 'The profile fields could not be saved.')
			} finally {
				this.saving = false
			}
		},

		/**
		 * Add the new field at the end and store the list at once.
		 *
		 * @spec openspec/changes/admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
		 */
		async add() {
			if (this.fields.length >= MAX_FIELDS || !this.newFieldComplete) {
				return
			}
			this.error = await this.store(placeField(this.fields, this.fields.length, this.newField))
			if (this.error === '') {
				this.newField = emptyField()
			}
		},

		/**
		 * @param {object} field The edited field from the dialog.
		 * @spec openspec/changes/admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
		 */
		async saveEdit(field) {
			this.dialogError = await this.store(placeField(this.fields, this.editIndex, field))
			if (this.dialogError === '') {
				this.closeEdit()
			}
		},

		/** @spec openspec/changes/admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037 */
		closeEdit() {
			this.editIndex = null
			this.dialogError = ''
		},

		/**
		 * Remove the asked-for field and store the list at once.
		 *
		 * @spec openspec/changes/admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
		 */
		async confirmRemove() {
			const index = this.removeIndex
			this.removeIndex = null
			if (index === null) {
				return
			}
			this.error = await this.store(this.fields.filter((_, position) => position !== index))
		},
	},
}
</script>

<style scoped>
.profile-fields-tab__table {
	width: 100%;
	border-collapse: collapse;
}

.profile-fields-tab__table th {
	padding: 8px 12px;
	background: var(--color-background-dark);
	color: var(--color-text-maxcontrast);
	font-weight: 600;
	text-align: start;
}

.profile-fields-tab__table td {
	padding: 8px 12px;
	border-bottom: 1px solid var(--color-border);
	vertical-align: middle;
}

.profile-fields-tab__label {
	font-weight: 600;
}

.profile-fields-tab__actions {
	display: flex;
	justify-content: flex-end;
	gap: 8px;
	white-space: nowrap;
}

.profile-fields-tab__remove :deep(.button-vue__text),
.profile-fields-tab__remove {
	color: var(--color-error-text);
}

.profile-fields-tab__subheading {
	margin: 24px 0 12px;
	font-size: 1.1em;
	font-weight: 600;
}

.profile-fields-tab__foot {
	display: flex;
	justify-content: flex-end;
	margin-top: 16px;
}

.profile-fields-tab__hint,
.profile-fields-tab__empty {
	color: var(--color-text-maxcontrast);
}

.profile-fields-tab__error {
	color: var(--color-error-text);
}
</style>
