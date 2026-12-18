<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="active-filters-widget-form" data-testid="active-filters-form">
		<fieldset class="active-filters-widget-form__display">
			<legend>{{ t('launchpad', 'Look') }}</legend>
			<NcCheckboxRadioSwitch
				v-for="option in displayOptions"
				:key="option.value"
				:modelValue="display"
				:value="option.value"
				type="radio"
				name="active-filters-display"
				:data-test="`active-filters-display-${option.value}`"
				@update:modelValue="setDisplay">
				{{ option.label }}
			</NcCheckboxRadioSwitch>
		</fieldset>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { NcCheckboxRadioSwitch } from '@nextcloud/vue'
import { ACTIVE_FILTERS_LOOKS } from '../../Workspace/ActiveFiltersPanel.vue'
import {
	NULLABLE_OBJECT_PROP,
	objectProp,
} from '../../../constants/propDefinitions.js'

/**
 * ActiveFiltersWidgetForm: the `active-filters` widget's one setting, its
 * look: Drilldown (the default, board LpDemoDrilldown) or Management (board
 * LpManagement). Emits `update:content` with `{display}` on every change.
 *
 * @spec openspec/specs/cross-widget-filter/spec.md#requirement-req-cwf-007-filter-stack-ui-shows-every-active-clause-with-its-source
 */
export default {
	name: 'ActiveFiltersWidgetForm',

	components: { NcCheckboxRadioSwitch },

	props: {
		/** The placement being edited, or `null` in create mode. */
		editingWidget: NULLABLE_OBJECT_PROP,

		/** Initial content values (registry defaults when not editing). */
		value: objectProp({}),
	},

	emits: ['update:content'],

	data() {
		const initial = this.editingWidget?.content || this.value || {}
		return {
			display: ACTIVE_FILTERS_LOOKS.includes(initial.display)
				? initial.display
				: 'drilldown',
		}
	},

	computed: {
		/**
		 * @return {Array<{value: string, label: string}>} The look choices.
		 *
		 * @spec openspec/specs/cross-widget-filter/spec.md
		 */
		displayOptions() {
			return [
				{ value: 'drilldown', label: t('launchpad', 'Drilldown') },
				{ value: 'management', label: t('launchpad', 'Management') },
			]
		},
	},

	mounted() {
		this.emitUpdate()
	},

	methods: {
		t,

		/**
		 * @param {string} value `drilldown` or `management`.
		 * @spec openspec/specs/cross-widget-filter/spec.md#requirement-req-cwf-007-filter-stack-ui-shows-every-active-clause-with-its-source
		 */
		setDisplay(value) {
			this.display = ACTIVE_FILTERS_LOOKS.includes(value) ? value : 'drilldown'
			this.emitUpdate()
		},

		/**
		 * Every look is valid, so the widget can always be added.
		 *
		 * @return {Array<string>} No errors.
		 *
		 * @spec openspec/specs/cross-widget-filter/spec.md
		 */
		validate() {
			return []
		},

		/**
		 * Emit the content: the look, and only when it is not the default,
		 * so an existing card keeps an empty content.
		 *
		 * @spec openspec/specs/cross-widget-filter/spec.md#requirement-req-cwf-007-filter-stack-ui-shows-every-active-clause-with-its-source
		 */
		emitUpdate() {
			const base = { ...(this.editingWidget?.content || {}) }
			delete base.display
			this.$emit(
				'update:content',
				this.display === 'drilldown'
					? base
					: { ...base, display: this.display },
			)
		},
	},
}
</script>

<style scoped>
.active-filters-widget-form {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.active-filters-widget-form__display {
	border: 0;
	margin: 0;
	padding: 0;
}

.active-filters-widget-form__display legend {
	font-weight: 600;
}
</style>
