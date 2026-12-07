<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<p class="active-filters-widget-form" data-testid="active-filters-form">
		{{ t('launchpad', 'Shows the filters a click in a chart sets, and the drill-down path. Place it where the dashboard should show them; nothing to set.') }}
	</p>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'

/**
 * ActiveFiltersWidgetForm: the `active-filters` widget has nothing to set;
 * the form says what it shows.
 *
 * @spec openspec/specs/cross-widget-filter/spec.md#requirement-req-cwf-007-filter-stack-ui-shows-every-active-clause-with-its-source
 */
export default {
	name: 'ActiveFiltersWidgetForm',

	emits: ['update:content'],

	mounted() {
		this.$emit('update:content', {})
	},

	methods: {
		t,
		/**
		 * Nothing to set, so the widget can always be added.
		 *
		 * @return {Array<string>} No errors.
		 */
		validate() {
			return []
		},
	},
}
</script>

<style scoped>
.active-filters-widget-form {
	margin: 0;
	color: var(--color-text-maxcontrast);
}
</style>
