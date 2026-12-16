<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<table class="admin-table">
		<!-- REQ-ADM-037: an admin list is a table with a header row; the last
		     column holds the row's actions and is named for screen readers only.
		     The rows come from the slot. The comment sits inside the table: one
		     at the root would make a fragment, and the caller's attributes
		     (data-test, class) would not reach the table. -->
		<thead>
			<tr>
				<th v-for="column in columns" :key="column" scope="col">
					{{ column }}
				</th>
				<th scope="col">
					<span class="hidden-visually">{{
						t('launchpad', 'Actions')
					}}</span>
				</th>
			</tr>
		</thead>
		<tbody>
			<slot />
		</tbody>
	</table>
</template>

<script>
import { t } from '@nextcloud/l10n'
import { LIST_PROP } from '../../constants/propDefinitions.js'

/**
 * AdminTable — a table of an admin settings tab as the LpAdmin* boards draw
 * it: a muted header row, a rule under every row, the actions at the end of
 * the row. The rows (`<tr>`) come from the default slot.
 *
 * @spec openspec/changes/archive/2026-11-29-admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
 */
export default {
	name: 'AdminTable',

	props: {
		/** The column headings, in order, without the actions column. */
		columns: LIST_PROP,
	},

	methods: { t },
}
</script>

<style scoped>
.admin-table {
	width: 100%;
	border-collapse: collapse;
}

.admin-table th {
	padding: 8px 12px;
	background: var(--color-background-dark);
	color: var(--color-text-maxcontrast);
	font-weight: 600;
	text-align: start;
}

/* Core server.css sets `table { white-space: nowrap }`; body cells wrap
   inside the card as the admin boards draw them, header cells stay on one line. */
.admin-table th {
	white-space: nowrap;
}

.admin-table :slotted(td) {
	white-space: normal;
	padding: 8px 12px;
	border-bottom: 1px solid var(--color-border);
	vertical-align: middle;
}
</style>
