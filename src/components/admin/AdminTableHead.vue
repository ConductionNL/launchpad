<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<!-- REQ-ADM-037: an admin list is a table with a header row; the last
	     column holds the row's actions and is named for screen readers only. -->
	<thead>
		<tr>
			<th v-for="column in columns" :key="column" scope="col">
				{{ column }}
			</th>
			<th scope="col">
				<span class="hidden-visually">{{ t('launchpad', 'Actions') }}</span>
			</th>
		</tr>
	</thead>
</template>

<script>
import { t } from '@nextcloud/l10n'
import { LIST_PROP } from '../../constants/propDefinitions.js'

/**
 * AdminTableHead — the header row of an admin settings table (boards
 * LpBeheer*): one heading per column, then the actions column.
 *
 * @spec openspec/changes/admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
 */
export default {
	name: 'AdminTableHead',

	props: {
		/** The column headings, in order, without the actions column. */
		columns: LIST_PROP,
	},

	methods: { t },
}
</script>
