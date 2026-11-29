<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<!-- Board LpBeheerKiosk (REQ-KIOSK-008, REQ-ADM-037): a table with a
	     header row, the kiosk link with Copy, and the row's actions as small
	     secondary buttons in the last column, Revoke in the error colour. -->
	<table class="kiosk-links-table">
		<thead>
			<tr>
				<th v-for="heading in headings" :key="heading.label" scope="col">
					<span :class="{ 'hidden-visually': heading.hidden }">{{ heading.label }}</span>
				</th>
			</tr>
		</thead>
		<tbody>
			<tr v-for="row in rows" :key="row.id" :data-testid="rowTestid">
				<td
					v-for="(cell, index) in row.cells"
					:key="index"
					:class="{ 'kiosk-links-table__name': index === 0 }"
					:data-testid="cell.testid">
					{{ cell.text }}
				</td>
				<td>
					<span class="kiosk-links-table__link">
						<code>{{ row.link }}</code>
						<NcButton
							variant="secondary"
							:aria-label="t('launchpad', 'Copy the link to {name}', { name: row.name })"
							data-testid="kiosk-copy"
							@click="$emit('copy', row.id)">
							{{ t('launchpad', 'Copy') }}
						</NcButton>
					</span>
				</td>
				<td class="kiosk-links-table__actions">
					<NcButton
						v-for="action in actions"
						:key="action.id"
						variant="secondary"
						:class="{ 'kiosk-links-table__danger': action.danger }"
						:data-testid="`kiosk-${action.id}`"
						@click="$emit('action', action.id, row.id)">
						{{ action.label }}
					</NcButton>
				</td>
			</tr>
		</tbody>
	</table>
</template>

<script>
import { NcButton } from '@conduction/nextcloud-vue'
import { t } from '@nextcloud/l10n'
import { LIST_PROP, TEXT_PROP } from '../../constants/propDefinitions.js'

/**
 * KioskLinksTable: the playlists or the screen links of the Kiosk tab.
 * Each row is `{id, name, link, cells: [{text, testid?}]}`; each action
 * `{id, label, danger?}` becomes a button with `data-testid="kiosk-<id>"`.
 * Emits `copy(rowId)` and `action(actionId, rowId)`.
 *
 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
 */
export default {
	name: 'KioskLinksTable',

	components: { NcButton },

	props: {
		/** The column headings before Link and Actions. */
		columns: LIST_PROP,
		/** The rows. */
		rows: LIST_PROP,
		/** The row actions. */
		actions: LIST_PROP,
		/** The rows' data-testid. */
		rowTestid: TEXT_PROP,
	},

	emits: ['copy', 'action'],

	computed: {
		/**
		 * The column headings: the given ones, Link, and Actions for screen
		 * readers only.
		 *
		 * @return {Array<{label: string, hidden: boolean}>}
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
		 */
		headings() {
			return [
				...this.columns.map((label) => ({ label, hidden: false })),
				{ label: t('launchpad', 'Link'), hidden: false },
				{ label: t('launchpad', 'Actions'), hidden: true },
			]
		},
	},

	methods: {
		t,
	},
}
</script>

<style scoped>
.kiosk-links-table {
	width: 100%;
	border-collapse: collapse;
}

.kiosk-links-table th {
	padding: 8px 12px;
	background: var(--color-background-dark);
	color: var(--color-text-maxcontrast);
	font-weight: 600;
	text-align: start;
}

.kiosk-links-table td {
	padding: 8px 12px;
	border-bottom: 1px solid var(--color-border);
	vertical-align: middle;
}

.kiosk-links-table__name {
	font-weight: 600;
}

.kiosk-links-table__link {
	display: flex;
	gap: 8px;
	align-items: center;
	word-break: break-all;
}

.kiosk-links-table__actions {
	display: flex;
	justify-content: flex-end;
	gap: 8px;
	white-space: nowrap;
}

.kiosk-links-table__danger :deep(.button-vue__text),
.kiosk-links-table__danger {
	color: var(--color-error-text);
}
</style>
