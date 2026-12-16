<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<NcNoteCard
		v-if="dashboard.dashboardUuid !== ''"
		type="info"
		data-testid="admin-org-menu-moved">
		<p>
			{{ before
			}}<a :href="dashboardUrl" data-testid="admin-org-menu-moved-link">{{
				dashboardLabel
			}}</a
			>{{ after }}
		</p>
	</NcNoteCard>
</template>

<script>
import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcNoteCard } from '@nextcloud/vue'
import { api } from '../../services/api.js'
import { logger } from '../../utils/logger.js'

const NAME_TOKEN = '{name}'

/**
 * Says where the former organisation menu went: the Menu widget on the
 * dashboard the migration placed it on, with a link to that dashboard.
 * Renders nothing when no menu was migrated.
 *
 * @spec openspec/changes/archive/2026-11-30-menu-widget/tasks.md#task-6
 */
export default {
	name: 'OrgMenuMovedNotice',

	components: { NcNoteCard },

	data() {
		return {
			dashboard: { dashboardUuid: '', dashboardName: '', dashboardSlug: '' },
		}
	},

	computed: {
		/** @return {string} The sentence with `{name}` still in it. */
		sentence() {
			return t(
				'launchpad',
				'The organisation menu is now the Menu widget on the dashboard {name}',
				{ name: NAME_TOKEN },
			)
		},

		/** @return {string} The text before the dashboard's name. */
		before() {
			const at = this.sentence.indexOf(NAME_TOKEN)
			return at === -1 ? this.sentence + ' ' : this.sentence.slice(0, at)
		},

		/** @return {string} The text after the dashboard's name. */
		after() {
			const at = this.sentence.indexOf(NAME_TOKEN)
			return at === -1 ? '' : this.sentence.slice(at + NAME_TOKEN.length)
		},

		/** @return {string} The dashboard's name, its uuid when it has none. */
		dashboardLabel() {
			return this.dashboard.dashboardName || this.dashboard.dashboardUuid
		},

		/** @return {string} The dashboard's address. */
		dashboardUrl() {
			const slug = this.dashboard.dashboardSlug
			return slug
				? generateUrl('/apps/launchpad/{slug}', { slug })
				: generateUrl('/apps/launchpad/')
		},
	},

	async mounted() {
		try {
			this.dashboard = await api.getOrgMenuDashboard()
		} catch (error) {
			logger.error('Could not read where the organisation menu went', {
				error,
			})
		}
	},
}
</script>
