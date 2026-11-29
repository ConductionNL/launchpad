<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<CnSegmentedControl
		:modelValue="period"
		:options="periodOptions"
		:ariaLabel="t('launchpad', 'Period')"
		size="compact"
		data-testid="dashboard-period"
		@update:modelValue="$emit('update:period', $event)" />
</template>

<script>
import { CnSegmentedControl } from '@conduction/nextcloud-vue'
import { t } from '@nextcloud/l10n'

/**
 * DashboardPeriodControl: the period the dated widgets follow, This month
 * first. Beside More in the page title row, or in the title widget when the
 * dashboard has one.
 *
 * @spec openspec/changes/archive/2026-11-25-dashboard-period-and-download/specs/dashboards/spec.md#requirement-a-dashboard-can-have-a-period-that-its-figures-follow-req-dpd-002
 * @spec openspec/changes/archive/2026-11-29-title-widget-holds-more/specs/dashboard-title-widget/spec.md#requirement-every-route-renders-the-title-widget-the-same-req-ttl-007
 */
export default {
	name: 'DashboardPeriodControl',

	components: { CnSegmentedControl },

	props: {
		/** The chosen period: `month`, `quarter` or `year`. */
		period: {
			type: String,
			default: 'month',
		},
	},

	emits: ['update:period'],

	computed: {
		/**
		 * The period choices, This month first.
		 *
		 * @return {Array<{value: string, label: string}>}
		 * @spec openspec/changes/archive/2026-11-25-dashboard-period-and-download/specs/dashboards/spec.md#requirement-a-dashboard-can-have-a-period-that-its-figures-follow-req-dpd-002
		 */
		periodOptions() {
			return [
				{ value: 'month', label: t('launchpad', 'This month') },
				{ value: 'quarter', label: t('launchpad', 'Quarter') },
				{ value: 'year', label: t('launchpad', 'Year') },
			]
		},
	},

	methods: {
		t,
	},
}
</script>
