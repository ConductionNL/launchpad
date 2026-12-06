<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="announcements-widget-form">
		<NcTextField
			:modelValue="category"
			:label="t('launchpad', 'Show one category (empty for all)')"
			@update:modelValue="set('category', $event)" />
		<NcTextField
			:modelValue="String(limit)"
			type="number"
			:label="t('launchpad', 'Number of announcements (1–50)')"
			@update:modelValue="setLimit($event)" />
		<fieldset class="announcements-widget-form__display">
			<legend>{{ t('launchpad', 'Display') }}</legend>
			<NcCheckboxRadioSwitch
				v-for="option in displayOptions"
				:key="option.value"
				:modelValue="display"
				:value="option.value"
				type="radio"
				name="announcements-display"
				:data-test="`announcements-display-${option.value}`"
				@update:modelValue="setDisplay">
				{{ option.label }}
			</NcCheckboxRadioSwitch>
		</fieldset>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { NcCheckboxRadioSwitch, NcTextField } from '@nextcloud/vue'
import { NULLABLE_OBJECT_PROP, objectProp } from '../../../constants/propDefinitions.js'

export const DEFAULT_CONTENT = Object.freeze({ category: '', limit: 10, display: 'full' })

/** The displays of REQ-ANN-010; 'cards' is kept when set in the content but not offered (no translations yet). */
export const DISPLAYS = Object.freeze(['full', 'compact', 'cards'])

/**
 * AnnouncementsWidgetForm — the initial category filter and the number of
 * announcements of an Announcements widget (engagement-announcements task 7),
 * and its display, normal or compact (REQ-ANN-010).
 * Emits `update:content` on every change.
 *
 * @spec openspec/changes/engagement-announcements/tasks.md#task-7
 */
export default {
	name: 'AnnouncementsWidgetForm',

	components: { NcCheckboxRadioSwitch, NcTextField },

	props: {
		/** The placement being edited, or `null` in create mode. */
		editingWidget: NULLABLE_OBJECT_PROP,

		/** Initial content values (registry defaults when not editing). */
		value: objectProp(DEFAULT_CONTENT),
	},

	emits: ['update:content'],

	data() {
		const initial = this.editingWidget?.content || this.value || {}
		return {
			category: typeof initial.category === 'string' ? initial.category : '',
			limit: Number(initial.limit) > 0 ? Math.min(50, Number(initial.limit)) : DEFAULT_CONTENT.limit,
			display: DISPLAYS.includes(initial.display) ? initial.display : DEFAULT_CONTENT.display,
		}
	},

	computed: {
		/** @return {Array<{value: string, label: string}>} The display choices. */
		displayOptions() {
			return [
				{ value: 'full', label: t('launchpad', 'Normal') },
				{ value: 'compact', label: t('launchpad', 'Compact') },
			]
		},
	},

	methods: {
		t,

		/**
		 * @param {string} field The field.
		 * @param {string} value The value.
		 * @spec openspec/changes/engagement-announcements/tasks.md#task-7
		 */
		set(field, value) {
			this[field] = String(value ?? '').trim()
			this.emitUpdate()
		},

		/**
		 * @param {string} value The typed number.
		 * @spec openspec/changes/engagement-announcements/tasks.md#task-7
		 */
		setLimit(value) {
			const parsed = parseInt(value, 10)
			this.limit = Number.isNaN(parsed) ? DEFAULT_CONTENT.limit : Math.min(50, Math.max(1, parsed))
			this.emitUpdate()
		},

		/**
		 * @param {string} value `full` or `compact`.
		 * @spec openspec/changes/archive/2026-11-30-announcements-compact-display/tasks.md#task-2
		 */
		setDisplay(value) {
			this.display = DISPLAYS.includes(value) ? value : DEFAULT_CONTENT.display
			this.emitUpdate()
		},

		/**
		 * The add-widget modal's submit gate. Every value is valid: the
		 * category may be empty and the limit is clamped to 1-50.
		 *
		 * @return {string[]} No errors.
		 * @spec openspec/changes/engagement-announcements/tasks.md#task-7
		 */
		validate() {
			return []
		},

		/** @spec openspec/changes/engagement-announcements/tasks.md#task-7 */
		emitUpdate() {
			this.$emit('update:content', { category: this.category, limit: this.limit, display: this.display })
		},
	},
}
</script>

<style scoped>
.announcements-widget-form {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.announcements-widget-form__display {
	border: 0;
	margin: 0;
	padding: 0;
}

.announcements-widget-form__display legend {
	font-weight: 600;
}
</style>
