<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<!-- REQ-ADM-037 / design D5: Edit on a detail field opens the form of
	     board LpBeheerDetailvelden in the dialog shell with the row's values.
	     Key and type stay as created (REQ-MDFL-002); label, options and
	     Required change. -->
	<CnDialog
		:name="t('launchpad', 'Edit detail field')"
		:kicker="t('launchpad', 'Detail fields')"
		size="normal"
		showClose
		:primaryLabel="t('launchpad', 'Save')"
		:primaryDisabled="saving || draft.label.trim() === ''"
		:loading="saving"
		:error="error"
		data-testid="metadata-field-dialog"
		@primary="save"
		@close="$emit('close')"
		@closing="$emit('close')">
		<div class="metadata-field-dialog">
			<NcTextField
				v-model="draft.label"
				:label="t('launchpad', 'Label')"
				data-testid="metadata-field-dialog-label" />
			<dl class="metadata-field-dialog__fixed">
				<div>
					<dt>{{ t('launchpad', 'Key') }}</dt>
					<dd><code>{{ field.key }}</code></dd>
				</div>
				<div>
					<dt>{{ t('launchpad', 'Type') }}</dt>
					<dd>{{ typeName }}</dd>
				</div>
			</dl>
			<NcTextField
				v-if="takesOptions"
				v-model="draft.options"
				:label="t('launchpad', 'Options, separated by commas')"
				data-testid="metadata-field-dialog-options" />
			<NcCheckboxRadioSwitch
				v-model="draft.required"
				type="switch"
				data-testid="metadata-field-dialog-required">
				{{ t('launchpad', 'Required when publishing a dashboard') }}
			</NcCheckboxRadioSwitch>
		</div>
	</CnDialog>
</template>

<script>
import { CnDialog, NcCheckboxRadioSwitch, NcTextField } from '@conduction/nextcloud-vue'
import { t } from '@nextcloud/l10n'

/**
 * MetadataFieldDialog — edits one detail field in the dialog shell. It owns a
 * copy of the field until Save and emits only what may change, so Cancel
 * leaves the row as it was.
 *
 * @spec openspec/changes/admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
 */
export default {
	name: 'MetadataFieldDialog',

	components: { CnDialog, NcCheckboxRadioSwitch, NcTextField },

	props: {
		/** The field as it is stored. */
		field: {
			type: Object,
			required: true,
		},

		/** The field's type, by name. */
		typeName: {
			type: String,
			default: '',
		},

		/** Whether the tab is storing the change. */
		saving: {
			type: Boolean,
			default: false,
		},

		/** The message of a failed save. */
		error: {
			type: String,
			default: '',
		},
	},

	emits: ['save', 'close'],

	data() {
		return {
			draft: {
				label: String(this.field.label ?? ''),
				options: (this.field.options || []).join(', '),
				required: Number(this.field.required) === 1,
			},
		}
	},

	computed: {
		/**
		 * @return {boolean} Whether the field's type takes options.
		 * @spec openspec/changes/admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
		 */
		takesOptions() {
			return this.field.type === 'select' || this.field.type === 'multi-select'
		},
	},

	methods: {
		t,

		/**
		 * Emit the changed attributes in the shape the update endpoint takes.
		 *
		 * @spec openspec/changes/admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
		 */
		save() {
			const patch = {
				label: this.draft.label.trim(),
				required: this.draft.required ? 1 : 0,
			}
			if (this.takesOptions) {
				patch.options = splitOptions(this.draft.options)
			}
			this.$emit('save', patch)
		},
	},
}

/**
 * The options typed as one comma-separated line, trimmed, without blanks.
 *
 * @param {string} line The typed options.
 * @return {Array<string>} The options.
 */
export function splitOptions(line) {
	return String(line ?? '')
		.split(',')
		.map((option) => option.trim())
		.filter((option) => option !== '')
}
</script>

<style scoped>
.metadata-field-dialog {
	display: flex;
	flex-direction: column;
	gap: 16px;
}

.metadata-field-dialog__fixed {
	display: flex;
	gap: 32px;
	margin: 0;
}

.metadata-field-dialog__fixed dt {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}

.metadata-field-dialog__fixed dd {
	margin: 2px 0 0;
}
</style>
