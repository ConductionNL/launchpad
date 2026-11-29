<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<!--
		"Remove widget?" as board LpWidgetVerwijderen draws it (REVIEW-LAUNCHPAD
		37): the dashboard's name as kicker, the left-aligned question as title,
		which widget leaves which dashboard, that it is a change in the draft
		and how to get it back, then Cancel and Remove (primary, red). A tile
		and a container ask the same question in their own words; a container
		lists the tiles that go with it.
	-->
	<CnDialog
		v-if="open"
		:name="heading"
		:kicker="dashboardName"
		size="small"
		data-testid="widget-remove-dialog"
		@closing="$emit('close')">
		<div class="widget-remove">
			<p class="widget-remove__what" data-testid="widget-remove-what">
				{{ lead }}
				<strong>{{ confirmation.title }}</strong>
				{{ rest }}
			</p>
			<ul
				v-if="confirmation.kind === 'container' && confirmation.rows.length"
				class="widget-remove__rows"
				data-testid="widget-remove-rows"
				:aria-label="t('launchpad', 'Tiles in this container')">
				<li v-for="row in confirmation.rows" :key="row.row" class="widget-remove__row">
					<span class="widget-remove__titles">{{ row.titles.join(', ') }}</span>
					<span class="widget-remove__row-label">{{ t('launchpad', 'row {row}', { row: row.row }) }}</span>
				</li>
			</ul>
			<p class="widget-remove__undo" data-testid="widget-remove-undo">
				{{ undo }}
			</p>
		</div>
		<template #actions>
			<NcButton
				variant="secondary"
				data-cn-dialog-cancel
				data-testid="widget-remove-cancel"
				@click="$emit('close')">
				{{ t('launchpad', 'Cancel') }}
			</NcButton>
			<NcButton
				variant="error"
				data-testid="widget-remove-confirm"
				@click="$emit('confirm')">
				{{ confirmLabel }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog, NcButton } from '@conduction/nextcloud-vue'
import { n, t } from '@nextcloud/l10n'
import { FLAG_PROP } from '../constants/propDefinitions.js'

/**
 * WidgetRemoveDialog: asks before a widget, tile or container leaves the
 * dashboard being edited (board LpWidgetVerwijderen).
 *
 * Props:
 *  - `open` (boolean): shown while the parent holds a placement to remove.
 *  - `confirmation` (object): `removeConfirmation()` of that placement.
 *  - `dashboardName` (string): the dashboard the widget leaves.
 *
 * Emits:
 *  - `confirm`: Remove was chosen; the parent removes the placement.
 *  - `close`: Cancel, Escape or the close button; nothing changes.
 *
 * @spec openspec/specs/widgets/spec.md#requirement-right-click-context-menu-in-edit-mode-req-wdg-015
 */
export default {
	name: 'WidgetRemoveDialog',

	components: {
		CnDialog,
		NcButton,
	},

	props: {
		open: FLAG_PROP,

		confirmation: {
			type: Object,
			default: () => ({ kind: 'widget', title: '', rows: [], count: 0 }),
		},

		dashboardName: {
			type: String,
			default: '',
		},
	},

	emits: ['confirm', 'close'],

	computed: {
		/**
		 * The question, per kind.
		 *
		 * @return {string}
		 * @spec openspec/specs/widgets/spec.md#requirement-right-click-context-menu-in-edit-mode-req-wdg-015
		 */
		heading() {
			switch (this.confirmation.kind) {
			case 'tile':
				return t('launchpad', 'Remove tile?')
			case 'container':
				return t('launchpad', 'Remove container?')
			default:
				return t('launchpad', 'Remove widget?')
			}
		},

		/**
		 * The words before the widget's name.
		 *
		 * @return {string}
		 * @spec openspec/specs/widgets/spec.md#requirement-right-click-context-menu-in-edit-mode-req-wdg-015
		 */
		lead() {
			switch (this.confirmation.kind) {
			case 'tile':
				return t('launchpad', 'The tile')
			case 'container':
				return t('launchpad', 'The container')
			default:
				return t('launchpad', 'The widget')
			}
		},

		/**
		 * The words after the widget's name: where it leaves and what goes with it.
		 *
		 * @return {string}
		 * @spec openspec/specs/widgets/spec.md#requirement-right-click-context-menu-in-edit-mode-req-wdg-015
		 */
		rest() {
			const dashboard = this.dashboardName || t('launchpad', 'this dashboard')
			switch (this.confirmation.kind) {
			case 'tile':
				return t('launchpad', 'leaves {dashboard}. The app itself stays reachable from the app menu and All apps.', { dashboard })
			case 'container':
				if (this.confirmation.count === 0) {
					return t('launchpad', 'leaves {dashboard}. It holds no tiles.', { dashboard })
				}
				return n('launchpad', 'holds %n tile. It goes with it.', 'holds %n tiles. They go with it.', this.confirmation.count)
			default:
				return t('launchpad', 'leaves {dashboard}, with its own settings.', { dashboard })
			}
		},

		/**
		 * How to get the widget back.
		 *
		 * @return {string}
		 * @spec openspec/specs/widgets/spec.md#requirement-right-click-context-menu-in-edit-mode-req-wdg-015
		 */
		undo() {
			switch (this.confirmation.kind) {
			case 'tile':
				return t('launchpad', 'This is a change in your draft. Until you save, Cancel in the edit bar brings the tile back.')
			case 'container':
				return this.confirmation.count > 0
					? t('launchpad', 'Want to keep the tiles? Drag them out of the container first.')
					: t('launchpad', 'This is a change in your draft. Until you save, Cancel in the edit bar brings the container back.')
			default:
				return t('launchpad', 'This is a change in your draft. Until you save, Cancel in the edit bar brings the widget back; after that, use Dashboard settings, tab Versions.')
			}
		},

		/**
		 * The primary button: "Remove", or "Remove with N tiles" for a full container.
		 *
		 * @return {string}
		 * @spec openspec/specs/widgets/spec.md#requirement-right-click-context-menu-in-edit-mode-req-wdg-015
		 */
		confirmLabel() {
			if (this.confirmation.kind === 'container' && this.confirmation.count > 0) {
				return n('launchpad', 'Remove with %n tile', 'Remove with %n tiles', this.confirmation.count)
			}
			return t('launchpad', 'Remove')
		},
	},

	methods: {
		t,
	},
}
</script>

<style scoped>
.widget-remove {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline, 4px) * 3);
}

.widget-remove p {
	margin: 0;
}

.widget-remove__rows {
	margin: 0;
	padding: 0;
	list-style: none;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
}

.widget-remove__row {
	display: flex;
	justify-content: space-between;
	gap: calc(var(--default-grid-baseline, 4px) * 2);
	padding: calc(var(--default-grid-baseline, 4px) * 2) calc(var(--default-grid-baseline, 4px) * 3);
}

.widget-remove__row + .widget-remove__row {
	border-top: 1px solid var(--color-border);
}

.widget-remove__row-label,
.widget-remove__undo {
	color: var(--color-text-maxcontrast);
}
</style>
