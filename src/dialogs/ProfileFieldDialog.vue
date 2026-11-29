<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<!-- REQ-ADM-037 / design D5: Edit on a profile field opens the form of
	     board LpBeheerProfielvelden in the dialog shell, with the row's
	     values: kicker, title at the left, close in line, Cancel and Save. -->
	<CnDialog
		:name="t('launchpad', 'Edit profile field')"
		:kicker="t('launchpad', 'Profile fields')"
		size="normal"
		showClose
		:primaryLabel="t('launchpad', 'Save')"
		:primaryDisabled="saving || !valid"
		:loading="saving"
		:error="error"
		data-testid="profile-field-dialog"
		@primary="$emit('save', draft)"
		@close="$emit('close')"
		@closing="$emit('close')">
		<ProfileFieldForm v-model="draft" />
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { t } from '@nextcloud/l10n'
import ProfileFieldForm from '../components/admin/ProfileFieldForm.vue'
import { FLAG_PROP, REQUIRED_OBJECT_PROP, TEXT_PROP } from '../constants/propDefinitions.js'

/**
 * ProfileFieldDialog — edits one profile field in the dialog shell. The tab
 * owns the list and the save; this dialog owns a copy of the field until
 * Save, so Cancel leaves the row as it was.
 *
 * @spec openspec/changes/admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
 */
export default {
	name: 'ProfileFieldDialog',

	components: { CnDialog, ProfileFieldForm },

	props: {
		/** The field as it is stored. */
		field: REQUIRED_OBJECT_PROP,

		/** Whether the tab is storing the change. */
		saving: FLAG_PROP,

		/** The message of a failed save. */
		error: TEXT_PROP,
	},

	emits: ['save', 'close'],

	data() {
		return {
			draft: { ...this.field },
		}
	},

	computed: {
		/**
		 * @return {boolean} Whether the field has what the server needs.
		 * @spec openspec/changes/admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
		 */
		valid() {
			return isCompleteField(this.draft)
		},
	},

	methods: { t },
}

/**
 * Whether a profile field has a label, a valid key and, when it comes from
 * LDAP, an attribute (the rules the server checks, REQ-PEX-001).
 *
 * @param {object} field The field.
 * @return {boolean} Complete or not.
 */
export function isCompleteField(field) {
	return String(field?.label ?? '').trim() !== ''
		&& /^[a-z][a-z0-9_]{0,31}$/.test(String(field?.key ?? ''))
		&& (field?.source !== 'ldap' || String(field?.ldapAttribute ?? '').trim() !== '')
}
</script>
