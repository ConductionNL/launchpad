<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="profile-field-form" data-testid="profile-field-form">
		<div class="profile-field-form__row profile-field-form__row--three">
			<div class="profile-field-form__cell">
				<NcTextField
					:modelValue="modelValue.label"
					:label="t('launchpad', 'Label')"
					:maxlength="64"
					data-testid="profile-field-label"
					@update:modelValue="setLabel" />
			</div>
			<div class="profile-field-form__cell">
				<NcTextField
					:modelValue="modelValue.key"
					:label="t('launchpad', 'Key')"
					:maxlength="32"
					data-testid="profile-field-key"
					@update:modelValue="setKey" />
				<p class="profile-field-form__hint">
					{{
						t(
							'launchpad',
							'Lowercase letters and underscores, filled in automatically',
						)
					}}
				</p>
			</div>
			<div class="profile-field-form__cell">
				<NcSelect
					:modelValue="option(typeOptions, modelValue.type)"
					:inputLabel="t('launchpad', 'Type')"
					:options="typeOptions"
					label="label"
					trackBy="id"
					:clearable="false"
					data-testid="profile-field-type"
					@update:modelValue="set('type', $event && $event.id)" />
				<p class="profile-field-form__hint">
					{{ t('launchpad', 'Text, tags or date') }}
				</p>
			</div>
		</div>

		<div class="profile-field-form__row profile-field-form__row--two">
			<div class="profile-field-form__cell">
				<NcSelect
					:modelValue="option(sourceOptions, modelValue.source)"
					:inputLabel="t('launchpad', 'Filled by')"
					:options="sourceOptions"
					label="label"
					trackBy="id"
					:clearable="false"
					data-testid="profile-field-source"
					@update:modelValue="set('source', $event && $event.id)" />
				<p class="profile-field-form__hint">
					{{
						t(
							'launchpad',
							'Or an LDAP attribute; then the person cannot change it',
						)
					}}
				</p>
			</div>
			<div class="profile-field-form__cell">
				<NcSelect
					:modelValue="option(visibilityOptions, modelValue.visibility)"
					:inputLabel="t('launchpad', 'Visible to')"
					:options="visibilityOptions"
					label="label"
					trackBy="id"
					:clearable="false"
					data-testid="profile-field-visibility"
					@update:modelValue="set('visibility', $event && $event.id)" />
				<p class="profile-field-form__hint">
					{{ t('launchpad', 'Or only people in the same group') }}
				</p>
			</div>
		</div>

		<div
			v-if="modelValue.source === 'ldap'"
			class="profile-field-form__row profile-field-form__row--two">
			<div class="profile-field-form__cell">
				<NcTextField
					:modelValue="modelValue.ldapAttribute"
					:label="t('launchpad', 'LDAP attribute')"
					placeholder="physicalDeliveryOfficeName"
					data-testid="profile-field-ldap"
					@update:modelValue="set('ldapAttribute', $event)" />
			</div>
		</div>

		<!-- Design D4: plain check boxes for the field's options. -->
		<div class="profile-field-form__checks">
			<NcCheckboxRadioSwitch
				:modelValue="modelValue.searchable === true"
				data-testid="profile-field-searchable"
				@update:modelValue="set('searchable', $event)">
				{{ t('launchpad', 'Searchable in the people widget') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch
				:modelValue="modelValue.shownInWidget === true"
				data-testid="profile-field-shown"
				@update:modelValue="set('shownInWidget', $event)">
				{{ t('launchpad', 'Shown on the card') }}
			</NcCheckboxRadioSwitch>
			<!-- REQ-ACK-010: one field is the Department of read confirmations. -->
			<NcCheckboxRadioSwitch
				:modelValue="modelValue.department === true"
				data-testid="profile-field-department"
				@update:modelValue="set('department', $event)">
				{{ t('launchpad', 'Department in read confirmations') }}
			</NcCheckboxRadioSwitch>
			<p class="profile-field-form__hint profile-field-form__hint--check">
				{{ t('launchpad', 'Seen and confirmed then count per department.') }}
			</p>
			<!-- REQ-PEX-005: one date field is the start date of new colleagues. -->
			<NcCheckboxRadioSwitch
				v-if="modelValue.type === 'date'"
				:modelValue="modelValue.startDate === true"
				data-testid="profile-field-start-date"
				@update:modelValue="set('startDate', $event)">
				{{ t('launchpad', 'Start date of new colleagues') }}
			</NcCheckboxRadioSwitch>
		</div>
	</div>
</template>

<script>
import {
	NcCheckboxRadioSwitch,
	NcSelect,
	NcTextField,
} from '@conduction/nextcloud-vue'
import { t } from '@nextcloud/l10n'

/**
 * A profile field's key from its label: lowercase letters, digits and
 * underscores, starting with a letter, at most 32 characters (the rule the
 * server checks, REQ-PEX-001).
 *
 * @param {string} label The field's label.
 * @return {string} The key.
 */
export function keyFromLabel(label) {
	return String(label ?? '')
		.normalize('NFD')
		.replace(/[̀-ͯ]/g, '')
		.toLowerCase()
		.replace(/[^a-z0-9]+/g, '_')
		.replace(/^[^a-z]+/, '')
		.replace(/_+$/, '')
		.slice(0, 32)
}

/**
 * ProfileFieldForm — the controls of one profile field, as boards
 * LpAdminProfileFields ("New profile field") and the edit dialog draw them.
 * The parent owns the field; every change is emitted as a new object.
 *
 * @spec openspec/changes/archive/2026-11-29-admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
 */
export default {
	name: 'ProfileFieldForm',

	components: { NcCheckboxRadioSwitch, NcSelect, NcTextField },

	props: {
		/** The field being written. */
		modelValue: {
			type: Object,
			required: true,
		},

		/** Fill the key from the label until the key is typed (new fields only). */
		autoKey: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['update:modelValue'],

	data() {
		return {
			keyTyped: false,
		}
	},

	computed: {
		/**
		 * @return {Array<{id: string, label: string}>} The field types.
		 * @spec openspec/changes/archive/2026-11-29-admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
		 */
		typeOptions() {
			return [
				{ id: 'text', label: t('launchpad', 'Text') },
				{ id: 'tags', label: t('launchpad', 'Tags') },
				{ id: 'date', label: t('launchpad', 'Date') },
			]
		},

		/**
		 * @return {Array<{id: string, label: string}>} Who fills the field.
		 * @spec openspec/changes/archive/2026-11-29-admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
		 */
		sourceOptions() {
			return [
				{ id: 'self', label: t('launchpad', 'The person') },
				{ id: 'ldap', label: t('launchpad', 'LDAP attribute') },
			]
		},

		/**
		 * @return {Array<{id: string, label: string}>} Who may see the field.
		 * @spec openspec/changes/archive/2026-11-29-admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
		 */
		visibilityOptions() {
			return [
				{ id: 'everyone', label: t('launchpad', 'Everyone') },
				{ id: 'groups', label: t('launchpad', 'People in the same group') },
			]
		},
	},

	methods: {
		t,

		/**
		 * @param {Array<{id: string}>} options The options of a select.
		 * @param {string} id The stored value.
		 * @return {object|null} The option for the value.
		 * @spec openspec/changes/archive/2026-11-29-admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
		 */
		option(options, id) {
			return options.find((entry) => entry.id === id) ?? null
		},

		/**
		 * Emit the field with one property changed. A date marker only
		 * stays on a date field.
		 *
		 * @param {string} name The property.
		 * @param {string|boolean} value Its new value.
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-29-admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
		 */
		set(name, value) {
			const next = { ...this.modelValue, [name]: value }
			if (name === 'type' && value !== 'date') {
				next.startDate = false
			}
			this.$emit('update:modelValue', next)
		},

		/**
		 * @param {string} value The typed label.
		 * @spec openspec/changes/archive/2026-11-29-admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
		 */
		setLabel(value) {
			const next = { ...this.modelValue, label: value }
			if (this.autoKey && !this.keyTyped) {
				next.key = keyFromLabel(value)
			}
			this.$emit('update:modelValue', next)
		},

		/**
		 * @param {string} value The typed key.
		 * @spec openspec/changes/archive/2026-11-29-admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
		 */
		setKey(value) {
			this.keyTyped = true
			this.set('key', value)
		},
	},
}
</script>

<style scoped>
.profile-field-form {
	display: flex;
	flex-direction: column;
	gap: 16px;
}

.profile-field-form__row {
	display: grid;
	gap: 12px;
}

.profile-field-form__row--three {
	grid-template-columns: repeat(3, minmax(0, 1fr));
}

.profile-field-form__row--two {
	grid-template-columns: repeat(2, minmax(0, 1fr));
}

.profile-field-form__cell {
	min-width: 0;
}

.profile-field-form__hint {
	margin: 4px 0 0;
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}

.profile-field-form__hint--check {
	margin: -8px 0 0 36px;
}

.profile-field-form__checks {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

@media (max-width: 760px) {
	.profile-field-form__row--three,
	.profile-field-form__row--two {
		grid-template-columns: minmax(0, 1fr);
	}
}
</style>
