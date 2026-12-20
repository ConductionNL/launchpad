<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<section
		v-if="state !== 'hidden'"
		class="discussion-widget"
		:aria-label="t('launchpad', 'Discussion')"
		:data-state="state"
		data-testid="dashboard-discussion">
		<ul
			v-if="state === 'preview'"
			class="discussion-widget__sample"
			data-testid="discussion-sample">
			<li
				v-for="(message, index) in sampleMessages"
				:key="index"
				class="discussion-widget__message">
				<strong>{{ message.author }}</strong>
				{{ message.text }}
			</li>
		</ul>
		<CnIntegrationTab
			v-else-if="state === 'shown'"
			integrationId="talk"
			register="launchpad"
			schema="dashboard"
			:objectId="dashboard.uuid"
			:emptyLabel="
				t('launchpad', 'No conversation linked to this dashboard yet')
			" />
		<p
			v-else-if="state === 'switched-off'"
			class="discussion-widget__note"
			data-testid="discussion-switched-off">
			{{
				t(
					'launchpad',
					'The conversation of this dashboard is switched off in its Sharing tab.',
				)
			}}
		</p>
		<p
			v-else
			class="discussion-widget__note"
			data-testid="discussion-needs-share">
			{{
				t(
					'launchpad',
					'A discussion needs a shared dashboard. Share this dashboard with people or a group and its conversation appears here.',
				)
			}}
		</p>
	</section>
</template>

<script>
import { CnIntegrationTab } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import { unref } from 'vue'
import { OBJECT_PROP } from '../../../constants/propDefinitions.js'
import { api } from '../../../services/api.js'
import {
	conversationEnabled,
	discussionAvailable,
	isCollaborative,
} from '../../../utils/dashboardDiscussion.js'

/**
 * The `discussion` widget: the Talk conversation of the open dashboard
 * (dashboard-discussion-widget, REQ-LEAF-002, -003, -004). It replaces the
 * fixed panel the page used to show above the grid on every shared dashboard;
 * a dashboard has a discussion only where its owner places this widget.
 *
 * Access chain: the leaf reads `/apps/openregister/api/objects/launchpad/
 * dashboard/{uuid}/integrations/talk`, which resolves the dashboard's
 * discussion object under OpenRegister's read rule. LaunchPad writes that
 * object (`DashboardDiscussionMirror`) with the dashboard's audience as
 * `PermissionService::canViewDashboard()` derives it (owner, user and group
 * shares, the group of a group dashboard), and rewrites it on every share
 * change, so a revoked user is refused by OpenRegister and not only hidden
 * here. Nothing is requested on a dashboard that is not shared, nor without
 * OpenRegister and Talk; on a dashboard that is not shared the widget says
 * that a discussion needs one.
 *
 * The open dashboard comes from the page (`dashboardDiscussionContext`,
 * provided by Views): `{dashboard, sharedWithMe, currentUserId}`, or a ref to
 * it. Without it (a public page) the widget renders nothing.
 *
 * @spec openspec/changes/dashboard-discussion-widget/specs/dashboard-talk-leaf/spec.md#requirement-req-leaf-002-the-discussion-is-a-widget-on-shared-dashboards
 */
export default {
	name: 'DiscussionWidget',

	components: { CnIntegrationTab },

	inject: {
		/** The open dashboard and the reader: `{dashboard, sharedWithMe, currentUserId}`, or a ref to it. */
		dashboardDiscussionContext: {
			from: 'dashboardDiscussionContext',
			default: null,
		},
	},

	props: {
		/** Persisted content; the widget has no settings of its own. */
		content: OBJECT_PROP,

		/** Draw the sample conversation of `content.sampleMessages` for the add-widget miniature, without a request. */
		preview: { type: Boolean, default: false },
	},

	data() {
		return {
			ownShares: [],
		}
	},

	computed: {
		/**
		 * The page's context, unwrapped.
		 *
		 * @return {{dashboard?: object, sharedWithMe?: Array<object>, currentUserId?: string}}
		 * @spec openspec/changes/dashboard-discussion-widget/specs/dashboard-talk-leaf/spec.md#requirement-req-leaf-002-the-discussion-is-a-widget-on-shared-dashboards
		 */
		context() {
			return unref(this.dashboardDiscussionContext) || {}
		},

		/**
		 * The open dashboard.
		 *
		 * @return {object|null}
		 * @spec openspec/changes/dashboard-discussion-widget/specs/dashboard-talk-leaf/spec.md#requirement-req-leaf-002-the-discussion-is-a-widget-on-shared-dashboards
		 */
		dashboard() {
			return this.context.dashboard || null
		},

		/**
		 * The sample messages the miniature draws.
		 *
		 * @return {Array<{author: string, text: string}>}
		 * @spec openspec/changes/dashboard-discussion-widget/specs/dashboard-talk-leaf/spec.md#requirement-req-leaf-002-the-discussion-is-a-widget-on-shared-dashboards
		 */
		sampleMessages() {
			return Array.isArray(this.content?.sampleMessages)
				? this.content.sampleMessages
				: []
		},

		/**
		 * What the widget shows: `preview` (the miniature's sample), `hidden`
		 * (no page, or no OpenRegister and Talk), `needs-share`,
		 * `switched-off` or `shown`.
		 *
		 * @return {string}
		 * @spec openspec/changes/dashboard-discussion-widget/specs/dashboard-talk-leaf/spec.md#requirement-req-leaf-002-the-discussion-is-a-widget-on-shared-dashboards
		 * @spec openspec/changes/archive/2026-11-24-sharing-tab-embed-and-conversation/specs/dashboard-talk-leaf/spec.md#requirement-the-conversation-is-switched-on-from-the-sharing-tab-req-leaf-006
		 */
		state() {
			if (this.preview) {
				return 'preview'
			}
			if (!this.dashboard?.uuid || !discussionAvailable()) {
				return 'hidden'
			}
			const collaborative = isCollaborative({
				dashboard: this.dashboard,
				sharedWithMe: this.context.sharedWithMe || [],
				ownShares: this.ownShares,
			})
			if (!collaborative) {
				return 'needs-share'
			}
			return conversationEnabled(this.dashboard) ? 'shown' : 'switched-off'
		},

		/**
		 * Whether this user owns a personal dashboard, whose shares only they may list.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-11-22-openregister-leaf-integrations/tasks.md#task-4
		 */
		ownsPersonal() {
			const dashboard = this.dashboard
			const userId = this.context.currentUserId || ''
			return (
				Boolean(dashboard?.id)
				&& dashboard.type === 'user'
				&& userId !== ''
				&& dashboard.userId === userId
			)
		},
	},

	watch: {
		'dashboard.id': {
			immediate: true,
			/**
			 * Read the owner's shares of the open dashboard.
			 *
			 * @return {void}
			 * @spec openspec/changes/archive/2026-11-22-openregister-leaf-integrations/tasks.md#task-4
			 */
			handler() {
				this.loadOwnShares()
			},
		},
	},

	methods: {
		t,

		/**
		 * Read the shares of a dashboard this user owns; any failure reads as none.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-22-openregister-leaf-integrations/tasks.md#task-4
		 */
		async loadOwnShares() {
			this.ownShares = []
			if (this.preview || !this.ownsPersonal || !discussionAvailable()) {
				return
			}
			const id = this.dashboard.id
			try {
				const response = await api.listShares(id)
				if (this.dashboard?.id === id) {
					this.ownShares = Array.isArray(response?.data)
						? response.data
						: []
				}
			} catch {
				this.ownShares = []
			}
		},
	},
}
</script>

<style scoped>
.discussion-widget {
	height: 100%;
	overflow: auto;
}

.discussion-widget__sample {
	margin: 0;
	padding: 0;
	list-style: none;
}

.discussion-widget__message {
	padding: 4px 0;
}

.discussion-widget__note {
	margin: 0;
	color: var(--color-text-maxcontrast);
}
</style>
