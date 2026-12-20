<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<CnDialog
		:name="t('launchpad', 'Delete dashboard?')"
		:kicker="t('launchpad', 'Dashboard settings')"
		variant="danger"
		:open="open"
		width="confirm"
		@update:open="$emit('update:open', $event)">
		<template #default>
			<p data-testid="delete-dashboard-message">
				{{
					t('launchpad', '{name} disappears for everyone who sees it.', {
						name,
					})
				}}
			</p>
			<p v-if="childCount > 0" data-testid="delete-dashboard-children">
				{{
					t(
						'launchpad',
						'Dashboards under {name}: {count}. They are deleted with it.',
						{ name, count: childCount },
					)
				}}
			</p>
			<p class="delete-dashboard__note">
				{{
					t(
						'launchpad',
						'This cannot be undone. Versions, share links, embed tokens and scheduled exports of the dashboard go too.',
					)
				}}
			</p>
		</template>
		<template #actions>
			<NcButton
				variant="secondary"
				data-cn-dialog-cancel
				@click="$emit('update:open', false)">
				{{ t('launchpad', 'Cancel') }}
			</NcButton>
			<NcButton
				variant="error"
				data-testid="delete-dashboard-confirm"
				@click="$emit('confirm')">
				<!-- Board LpDeleteDashboard: the danger answer carries the trash icon. -->
				<template #icon>
					<Delete :size="20" />
				</template>
				{{
					childCount > 0
						? n(
								'launchpad',
								'Delete with {count} dashboard',
								'Delete with {count} dashboards',
								childCount,
								{ count: childCount },
							)
						: t('launchpad', 'Delete')
				}}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog, NcButton } from '@conduction/nextcloud-vue'
import { n, t } from '@nextcloud/l10n'
import Delete from 'vue-material-design-icons/Delete.vue'
import { REQUIRED_FLAG_PROP, TEXT_PROP } from '../constants/propDefinitions.js'

/**
 * DeleteDashboardDialog: the confirmation before a dashboard is deleted.
 * When the server said it has dashboards under it (409 with `childCount`),
 * it says how many go with it (ADR-004 modal isolation; replaces a
 * `window.confirm`).
 *
 * @spec openspec/specs/dashboards/spec.md
 */
export default {
	name: 'DeleteDashboardDialog',

	components: {
		NcButton,
		CnDialog,
		Delete,
	},

	props: {
		open: REQUIRED_FLAG_PROP,

		name: TEXT_PROP,

		/** Dashboards under this one, once the server has told us. */
		childCount: {
			type: Number,
			default: 0,
		},
	},

	emits: ['update:open', 'confirm'],

	methods: {
		n,
		t,
	},
}
</script>

<style scoped>
.delete-dashboard__note {
	color: var(--color-text-maxcontrast);
}
</style>
