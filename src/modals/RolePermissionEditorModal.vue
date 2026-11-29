<!--
  - SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<!--
		In the dialog shell (CnDialog): the title is the dialog's accessible
		name with the close button in line, the fields are the body and the
		footer reads Cancel, then Save (REVIEW-LAUNCHPAD 37, dialog-shell 3.3).
	-->
	<CnDialog
		:name="title"
		size="normal"
		@closing="$emit('close')"
		@update:open="onOpenChange">
		<div class="launchpad-admin__editor">
			<!-- @nextcloud/vue@9: `value` + `update:value` became
			     `modelValue` + `update:modelValue`; the old pair is a
			     silent no-op under Vue 3. Listener stays camelCase. -->
			<NcTextField
				:modelValue="row.name"
				:label="t('launchpad', 'Name')"
				required
				@update:modelValue="updateRow('name', $event)" />
			<NcTextField
				:modelValue="row.groupId"
				:label="t('launchpad', 'Nextcloud group ID')"
				required
				:disabled="!!row.id"
				@update:modelValue="updateRow('groupId', $event)" />
			<NcTextField
				:modelValue="row.description"
				:label="t('launchpad', 'Description (optional)')"
				@update:modelValue="updateRow('description', $event)" />
			<NcTextField
				:modelValue="allowedWidgetsCsv"
				:label="t('launchpad', 'Allowed widget IDs (comma separated)')"
				@update:modelValue="$emit('update:allowedWidgetsCsv', $event)" />
			<NcTextField
				:modelValue="deniedWidgetsCsv"
				:label="t('launchpad', 'Denied widget IDs (comma separated)')"
				@update:modelValue="$emit('update:deniedWidgetsCsv', $event)" />
		</div>
		<template #actions>
			<NcButton variant="secondary" data-cn-dialog-cancel @click="$emit('close')">
				{{ t('launchpad', 'Cancel') }}
			</NcButton>
			<NcButton
				variant="primary"
				:disabled="saving || !row.name || !row.groupId"
				@click="$emit('save')">
				{{ t('launchpad', 'Save') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog, NcButton, NcTextField } from '@conduction/nextcloud-vue'

export default {
	name: 'RolePermissionEditorModal',

	components: {
		CnDialog,
		NcButton,
		NcTextField,
	},

	props: {
		row: {
			type: Object,
			required: true,
		},

		allowedWidgetsCsv: {
			type: String,
			default: '',
		},

		deniedWidgetsCsv: {
			type: String,
			default: '',
		},

		saving: {
			type: Boolean,
			default: false,
		},
	},

	emits: [
		'close',
		'save',
		'update:row',
		'update:allowedWidgetsCsv',
		'update:deniedWidgetsCsv',
	],

	computed: {
		/**
		 * The dialog title, Add for a new row and Edit for a stored one.
		 *
		 * @return {string}
		 * @spec openspec/specs/admin-roles/spec.md
		 */
		title() {
			return this.row.id
				? this.t('launchpad', 'Edit role permission')
				: this.t('launchpad', 'Add role permission')
		},
	},

	methods: {
		/**
		 * Close when the dialog shell reports it closed (Escape, backdrop or
		 * its close button).
		 *
		 * @param {boolean} open Whether the shell wants to be open.
		 * @return {void}
		 * @spec openspec/specs/admin-roles/spec.md
		 */
		onOpenChange(open) {
			if (!open) {
				this.$emit('close')
			}
		},

		/**
		 * Emit the edited row with one field replaced. The row prop is
		 * never mutated in place.
		 *
		 * @param {string} key Field to change.
		 * @param {string|number|boolean|string[]} value New value for that field.
		 * @spec openspec/specs/admin-roles/spec.md
		 */
		updateRow(key, value) {
			this.$emit('update:row', { ...this.row, [key]: value })
		},
	},
}
</script>

<style scoped>
.launchpad-admin__editor {
	display: flex;
	flex-direction: column;
	gap: var(--default-grid-baseline);
}
</style>
