<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<CnDialog
		:name="heading"
		:kicker="dashboardName"
		variant="danger"
		:open="true"
		width="confirm"
		data-testid="remove-widget-dialog"
		@update:open="onOpen">
		<p data-testid="remove-widget-message">
			{{ message }}
		</p>
		<ul v-if="kind === 'container' && tiles.length > 0" class="remove-widget__tiles" data-testid="remove-widget-tiles">
			<li v-for="(tile, index) in tiles" :key="index">
				{{ tile }}
			</li>
		</ul>
		<p class="remove-widget__note">
			{{ note }}
		</p>
		<template #actions>
			<NcButton
				variant="secondary"
				data-cn-dialog-cancel
				data-testid="remove-widget-cancel"
				@click="$emit('choose', false)">
				{{ t('launchpad', 'Cancel') }}
			</NcButton>
			<NcButton
				variant="error"
				data-testid="remove-widget-confirm"
				@click="$emit('choose', true)">
				{{ confirmLabel }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog, NcButton } from '@conduction/nextcloud-vue'
import { n, t } from '@nextcloud/l10n'

/**
 * RemoveWidgetDialog: the question before a widget, a tile or a container
 * leaves the dashboard (board LpRemoveWidget). The text says what goes
 * with it: a widget its own settings, a container its tiles. Cancel and
 * closing keep it.
 *
 * @spec openspec/specs/dashboards/spec.md
 */
export default {
	name: 'RemoveWidgetDialog',

	components: { CnDialog, NcButton },

	props: {
		/** What is removed: `widget`, `tile` or `container`. */
		kind: {
			type: String,
			default: 'widget',
			validator: (value) => ['widget', 'tile', 'container'].includes(value),
		},

		/** The name of what is removed. */
		name: {
			type: String,
			default: '',
		},

		/** The dashboard it is removed from, the kicker above the title. */
		dashboardName: {
			type: String,
			default: '',
		},

		/** For a container: the names of the tiles in it. */
		tiles: {
			type: Array,
			default: () => [],
		},
	},

	emits: ['choose'],

	computed: {
		/**
		 * @return {string} The dialog title.
		 * @spec openspec/specs/dashboards/spec.md
		 */
		heading() {
			if (this.kind === 'tile') {
				return t('launchpad', 'Remove tile?')
			}
			if (this.kind === 'container') {
				return t('launchpad', 'Remove container?')
			}
			return t('launchpad', 'Remove widget?')
		},

		/**
		 * @return {string} What disappears, and what goes with it.
		 * @spec openspec/specs/dashboards/spec.md
		 */
		message() {
			const name = this.name
			const dashboard = this.dashboardName
			if (this.kind === 'tile') {
				return dashboard
					? t('launchpad', 'The tile {name} disappears from {dashboard}. The app itself stays available in the app menu.', { name, dashboard })
					: t('launchpad', 'The tile {name} disappears from this dashboard. The app itself stays available in the app menu.', { name })
			}
			if (this.kind === 'container') {
				const count = this.tiles.length
				if (count === 0) {
					return t('launchpad', 'The container {name} is empty.', { name })
				}
				return n('launchpad', 'The container {name} holds {count} tile. It disappears with it.', 'The container {name} holds {count} tiles. They disappear with it.', count, { name, count })
			}
			return dashboard
				? t('launchpad', 'The widget {name} disappears from {dashboard}, with its own settings.', { name, dashboard })
				: t('launchpad', 'The widget {name} disappears from this dashboard, with its own settings.', { name })
		},

		/**
		 * @return {string} How to get it back, or how to keep the tiles.
		 * @spec openspec/specs/dashboards/spec.md
		 */
		note() {
			if (this.kind === 'container' && this.tiles.length > 0) {
				return t('launchpad', 'Want to keep the tiles? Drag them out of the container first.')
			}
			return t('launchpad', 'This is a change in your draft. Until you save, Cancel in the edit bar brings it back; after that, the Versions tab in Dashboard settings.')
		},

		/**
		 * @return {string} The confirm button.
		 * @spec openspec/specs/dashboards/spec.md
		 */
		confirmLabel() {
			const count = this.tiles.length
			if (this.kind === 'container' && count > 0) {
				return n('launchpad', 'Remove with {count} tile', 'Remove with {count} tiles', count, { count })
			}
			return t('launchpad', 'Remove')
		},
	},

	methods: {
		t,

		/**
		 * Closing the dialog (Escape, the close button) keeps what was asked about.
		 *
		 * @param {boolean} open The new open state.
		 * @return {void}
		 * @spec openspec/specs/dashboards/spec.md
		 */
		onOpen(open) {
			if (!open) {
				this.$emit('choose', false)
			}
		},
	},
}
</script>

<style scoped>
.remove-widget__tiles {
	margin: 8px 0;
	padding-inline-start: 20px;
	list-style: disc;
}

.remove-widget__note {
	color: var(--color-text-maxcontrast);
}
</style>
