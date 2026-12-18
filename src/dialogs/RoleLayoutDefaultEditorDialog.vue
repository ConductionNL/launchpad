<!--
  - SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<CnDialog
		:name="
			row.id
				? t('launchpad', 'Edit starting layout')
				: t('launchpad', 'Add starting layout')
		"
		:open="open"
		@update:open="$emit('update:open', $event)">
		<template #default>
			<div class="launchpad-admin__editor">
				<!-- @nextcloud/vue@9 renamed `value`/`checked` +
				     `update:value`/`update:checked` to `modelValue` +
				     `update:modelValue`. Under Vue 3 the old names fail
				     silently, so every field here rendered but never
				     emitted. The listener must stay camelCase. -->
				<NcTextField
					:modelValue="row.name"
					:label="t('launchpad', 'Name')"
					:placeholder="t('launchpad', 'Manager dashboard')"
					@update:modelValue="
						$emit('update:row', { ...row, name: $event })
					" />
				<!-- Group and widget are chosen from what exists, not typed
				     as raw ids (#3467). -->
				<NcSelect
					:modelValue="groupOption"
					:inputLabel="t('launchpad', 'Group')"
					:options="groupOptions"
					:loading="loadingChoices"
					label="label"
					trackBy="id"
					data-testid="layout-default-group"
					@update:modelValue="
						$emit('update:row', {
							...row,
							groupId: $event ? $event.id : '',
						})
					" />
				<NcSelect
					:modelValue="widgetOption"
					:inputLabel="t('launchpad', 'Widget')"
					:options="widgetOptions"
					:loading="loadingChoices"
					label="label"
					trackBy="id"
					data-testid="layout-default-widget"
					@update:modelValue="
						$emit('update:row', {
							...row,
							widgetId: $event ? $event.id : '',
						})
					" />
				<div class="launchpad-admin__editor-row">
					<NcTextField
						:modelValue="String(row.gridX)"
						:label="t('launchpad', 'Grid X')"
						type="number"
						@update:modelValue="
							$emit('update:row', { ...row, gridX: Number($event) })
						" />
					<NcTextField
						:modelValue="String(row.gridY)"
						:label="t('launchpad', 'Grid Y')"
						type="number"
						@update:modelValue="
							$emit('update:row', { ...row, gridY: Number($event) })
						" />
				</div>
				<div class="launchpad-admin__editor-row">
					<NcTextField
						:modelValue="String(row.gridWidth)"
						:label="t('launchpad', 'Width (columns)')"
						type="number"
						@update:modelValue="
							$emit('update:row', {
								...row,
								gridWidth: Number($event),
							})
						" />
					<NcTextField
						:modelValue="String(row.gridHeight)"
						:label="t('launchpad', 'Height (rows)')"
						type="number"
						@update:modelValue="
							$emit('update:row', {
								...row,
								gridHeight: Number($event),
							})
						" />
				</div>
				<NcTextField
					:modelValue="String(row.sortOrder)"
					:label="t('launchpad', 'Sort order')"
					type="number"
					@update:modelValue="
						$emit('update:row', { ...row, sortOrder: Number($event) })
					" />
				<NcCheckboxRadioSwitch
					:modelValue="Boolean(row.isCompulsory)"
					@update:modelValue="
						$emit('update:row', { ...row, isCompulsory: $event })
					">
					{{
						t('launchpad', 'Compulsory (user cannot remove this widget)')
					}}
				</NcCheckboxRadioSwitch>
				<NcTextField
					:modelValue="row.description || ''"
					:label="t('launchpad', 'Description (optional)')"
					@update:modelValue="
						$emit('update:row', { ...row, description: $event })
					" />
			</div>
		</template>
		<template #actions>
			<NcButton
				:disabled="saving"
				variant="tertiary"
				@click="$emit('update:open', false)">
				{{ t('launchpad', 'Cancel') }}
			</NcButton>
			<NcButton :disabled="saving" variant="primary" @click="$emit('save')">
				{{ saving ? t('launchpad', 'Saving…') : t('launchpad', 'Save') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import {
	CnDialog,
	NcButton,
	NcCheckboxRadioSwitch,
	NcSelect,
	NcTextField,
} from '@conduction/nextcloud-vue'
import {
	choiceOption,
	choiceOptions,
	loadGroupChoices,
} from '../utils/adminChoices.js'
import { logger } from '../utils/logger.js'
import { loadWidgetCatalogueNames } from '../utils/widgetCatalogueNames.js'

/**
 * RoleLayoutDefaultEditorDialog — editor extracted from
 * `RoleLayoutDefaultsSection.vue` per ADR-004 modal-isolation rule.
 * State is owned by the parent; this dialog emits update:row /
 * update:open / save and stays presentation-only.
 *
 * @spec openspec/specs/admin-roles/spec.md
 */
export default {
	name: 'RoleLayoutDefaultEditorDialog',

	components: {
		NcButton,
		NcCheckboxRadioSwitch,
		CnDialog,
		NcSelect,
		NcTextField,
	},

	props: {
		open: { type: Boolean, required: true },
		row: { type: Object, required: true },
		saving: { type: Boolean, default: false },
	},

	emits: ['update:open', 'update:row', 'save'],

	data() {
		return {
			groups: [],
			widgets: [],
			loadingChoices: false,
			choicesLoaded: false,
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
		 * The widget picker's options, the catalogue by name.
		 *
		 * @return {Array<{id: string, label: string}>}
		 * @spec openspec/specs/admin-roles/spec.md
		 */
		widgetOptions() {
			return choiceOptions(this.widgets, this.row.widgetId)
		},

		/**
		 * @return {object|null} The chosen group option.
		 *
		 * @spec openspec/specs/admin-roles/spec.md
		 */
		groupOption() {
			return choiceOption(this.groupOptions, this.row.groupId)
		},

		/**
		 * @return {object|null} The chosen widget option.
		 *
		 * @spec openspec/specs/admin-roles/spec.md
		 */
		widgetOption() {
			return choiceOption(this.widgetOptions, this.row.widgetId)
		},
	},

	watch: {
		open: {
			immediate: true,
			/**
			 * React to the dialog opening or closing.
			 *
			 * @param {boolean} open Whether the dialog is open.
			 * @spec openspec/specs/admin-roles/spec.md
			 */
			handler(open) {
				if (open) {
					this.loadChoices()
				}
			},
		},
	},

	methods: {
		/**
		 * Load the groups and the widget catalogue once, the first time the
		 * dialog opens.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/admin-roles/spec.md
		 */
		async loadChoices() {
			if (this.choicesLoaded || this.loadingChoices) {
				return
			}
			this.loadingChoices = true
			try {
				const [groups, widgets] = await Promise.all([
					loadGroupChoices(),
					loadWidgetCatalogueNames().catch(() => []),
				])
				this.groups = groups
				this.widgets = widgets
				this.choicesLoaded = true
			} catch (e) {
				logger.error('Failed to load the groups and widgets', e)
			} finally {
				this.loadingChoices = false
			}
		},
	},
}
</script>

<style scoped>
.launchpad-admin__editor {
	display: flex;
	flex-direction: column;
	gap: 12px;
	min-width: 360px;
}

.launchpad-admin__editor-row {
	display: flex;
	gap: 12px;
}
</style>
