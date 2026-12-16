<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div
		class="chart-source-choice"
		role="radiogroup"
		:aria-label="t('launchpad', 'Data source')">
		<NcCheckboxRadioSwitch
			:modelValue="modelValue"
			value="register"
			:name="name"
			type="radio"
			data-testid="chart-source-register"
			@update:modelValue="$emit('update:modelValue', 'register')">
			{{ t('launchpad', 'A register query') }}
		</NcCheckboxRadioSwitch>
		<NcCheckboxRadioSwitch
			:modelValue="modelValue"
			value="manual"
			:name="name"
			type="radio"
			data-testid="chart-source-manual"
			@update:modelValue="$emit('update:modelValue', 'manual')">
			{{ t('launchpad', 'Values you enter') }}
		</NcCheckboxRadioSwitch>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { NcCheckboxRadioSwitch } from '@nextcloud/vue'

/**
 * The choice between a register query and values the author enters, for a
 * Graph or Pie chart. It sits inside the one Data source section: in
 * CnChartWidgetForm's `source` slot for a register query, under the form's
 * own Data source heading for entered values (#3738).
 *
 * @spec openspec/specs/chart-presets/spec.md#requirement-a-chart-reads-a-register-query-or-entered-values-req-chartp-003
 */
export default {
	name: 'ChartSourceChoice',

	components: { NcCheckboxRadioSwitch },

	props: {
		/** `'register'` or `'manual'`. */
		modelValue: {
			type: String,
			default: 'register',
		},

		/** The radio group's name, unique per form. */
		name: {
			type: String,
			required: true,
		},
	},

	emits: ['update:modelValue'],

	methods: { t },
}
</script>
