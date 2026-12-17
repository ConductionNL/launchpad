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
			<!-- Group and widgets are chosen from what exists, not typed as
			     raw ids (#3467). -->
			<NcSelect
				:modelValue="groupOption"
				:inputLabel="t('launchpad', 'Group')"
				:options="groupOptions"
				:loading="loadingChoices"
				:disabled="!!row.id"
				label="label"
				trackBy="id"
				required
				data-testid="role-permission-group"
				@update:modelValue="updateRow('groupId', $event ? $event.id : '')" />
			<NcTextField
				:modelValue="row.description"
				:label="t('launchpad', 'Description (optional)')"
				@update:modelValue="updateRow('description', $event)" />
			<NcSelect
				:modelValue="allowedOptions"
				:inputLabel="t('launchpad', 'Allowed widgets')"
				:options="widgetOptions"
				:loading="loadingChoices"
				label="label"
				trackBy="id"
				multiple
				data-testid="role-permission-allowed"
				@update:modelValue="
					$emit('update:allowedWidgetsCsv', toCsv($event))
				" />
			<NcSelect
				:modelValue="deniedOptions"
				:inputLabel="t('launchpad', 'Denied widgets')"
				:options="widgetOptions"
				:loading="loadingChoices"
				label="label"
				trackBy="id"
				multiple
				data-testid="role-permission-denied"
				@update:modelValue="
					$emit('update:deniedWidgetsCsv', toCsv($event))
				" />
		</div>
		<template #actions>
			<NcButton
				variant="secondary"
				data-cn-dialog-cancel
				@click="$emit('close')">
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
import { CnDialog, NcButton, NcSelect, NcTextField } from '@conduction/nextcloud-vue'
import {
	choiceOption,
	choiceOptions,
	csvIds,
	csvOptions,
	loadGroupChoices,
} from '../utils/adminChoices.js'
import { logger } from '../utils/logger.js'
import { loadWidgetCatalogueNames } from '../utils/widgetCatalogueNames.js'

export default {
	name: 'RolePermissionEditorModal',

	components: {
		CnDialog,
		NcButton,
		NcSelect,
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

	data() {
		return {
			groups: [],
			widgets: [],
			loadingChoices: false,
		}
	},

	computed: {
		/**
		 * The group picker's options; a stored group that no longer exists
		 * stays listed by its id.
		 *
		 * @return {Array<{id: string, label: string}>}
		 * @spec openspec/specs/admin-roles/spec.md
		 */
		groupOptions() {
			return choiceOptions(this.groups, this.row.groupId)
		},

		/**
		 * @return {object|null} The chosen group option.
		 * @spec openspec/specs/role-feature-permissions/spec.md
		 */
		groupOption() {
			return choiceOption(this.groupOptions, this.row.groupId)
		},

		/**
		 * The widget pickers' options: the catalogue by name, plus any id the
		 * rule holds that the catalogue does not.
		 *
		 * @return {Array<{id: string, label: string}>}
		 * @spec openspec/specs/admin-roles/spec.md
		 */
		widgetOptions() {
			return choiceOptions(this.widgets, [
				...csvIds(this.allowedWidgetsCsv),
				...csvIds(this.deniedWidgetsCsv),
			])
		},

		/**
		 * @return {Array<object>} The allowed widgets as options.
		 * @spec openspec/specs/role-feature-permissions/spec.md
		 */
		allowedOptions() {
			return csvOptions(this.widgetOptions, this.allowedWidgetsCsv)
		},

		/**
		 * @return {Array<object>} The denied widgets as options.
		 * @spec openspec/specs/role-feature-permissions/spec.md
		 */
		deniedOptions() {
			return csvOptions(this.widgetOptions, this.deniedWidgetsCsv)
		},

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

	/** @spec openspec/specs/admin-roles/spec.md */
	async mounted() {
		this.loadingChoices = true
		try {
			const [groups, widgets] = await Promise.all([
				loadGroupChoices(),
				loadWidgetCatalogueNames().catch(() => []),
			])
			this.groups = groups
			this.widgets = widgets
		} catch (e) {
			logger.error('Failed to load the groups and widgets', e)
		} finally {
			this.loadingChoices = false
		}
	},

	methods: {
		/**
		 * The parent keeps the lists as comma-separated ids.
		 *
		 * @param {Array<{id: string}>|null} options The chosen options.
		 * @return {string} The ids, comma separated.
		 * @spec openspec/specs/admin-roles/spec.md
		 */
		toCsv(options) {
			return (options ?? []).map((option) => option.id).join(',')
		},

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
