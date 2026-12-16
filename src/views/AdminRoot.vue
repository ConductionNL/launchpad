<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="launchpad-admin-root" data-testid="AdminRoot">
		<AdminSettings
			:tab="currentTab"
			:section="currentSection"
			:heldTabs="tabs"
			:tabCounts="adminTabCounts"
			@tabChange="onTabChange" />
	</div>
</template>

<script>
import AdminSettings from '../components/admin/AdminSettings.vue'
import {
	heldTab,
	heldTabs,
	parseAdminFragment,
	renamedAdminFragment,
} from '../utils/adminPage.js'

/**
 * Launchpad's admin page inside Nextcloud's settings framework,
 * `/settings/admin/launchpad` (admin-settings REQ-ADM-032). Nextcloud draws
 * its settings shell around it, with its admin menu on the left. The open
 * tab is the URL fragment (`#templates`), which the admin shell keeps
 * (`tabInFragment`). This root reads only the fragments the shell does not
 * know as a tab: a former tab (`#embeds`, `#operations`) opens the tab that
 * holds it, and `#<tab>/<rest>` (`#sharing/section-dashboard-registry`,
 * `#announcements/<uuid>`) opens that tab. The page shows only the tabs the
 * viewer holds (REQ-ADM-034).
 */
export default {
	name: 'AdminRoot',

	components: {
		AdminSettings,
	},

	inject: {
		adminTabs: { from: 'adminTabs', default: () => [] },
		adminTabCounts: { from: 'adminTabCounts', default: () => ({}) },
	},

	/** @spec openspec/changes/archive/2026-11-28-admin-page-in-nextcloud-settings/specs/admin-settings/spec.md#requirement-the-admin-page-lives-in-nextclouds-settings-framework-req-adm-036 */
	data() {
		return {
			hash: globalThis.location?.hash ?? '',
		}
	},

	computed: {
		/**
		 * The tabs the viewer holds, in the page's order.
		 *
		 * @return {string[]}
		 * @spec openspec/changes/archive/2026-11-28-admin-page-in-nextcloud-settings/specs/admin-settings/spec.md#requirement-delegated-admin-settings-per-area-req-adm-034
		 */
		tabs() {
			return heldTabs(this.adminTabs)
		},

		/**
		 * The open tab: the fragment's, when the viewer holds it, else the
		 * first held tab.
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-28-admin-page-in-nextcloud-settings/specs/admin-settings/spec.md#requirement-the-admin-page-lives-in-nextclouds-settings-framework-req-adm-036
		 */
		currentTab() {
			return heldTab(parseAdminFragment(this.hash).tab, this.tabs)
		},

		/**
		 * The former tab the fragment names (`#embeds`), or ''.
		 *
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-28-admin-page-in-nextcloud-settings/specs/admin-settings/spec.md#requirement-the-admin-page-lives-in-nextclouds-settings-framework-req-adm-036
		 */
		currentSection() {
			return parseAdminFragment(this.hash).section
		},
	},

	/**
	 * Put a former tab name in the address under its current one before the
	 * shell reads it (`#operations` becomes `#controls`).
	 *
	 * @spec openspec/changes/archive/2026-11-29-admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-the-admin-page-lives-in-nextclouds-settings-framework-req-adm-036
	 */
	created() {
		this.renameFragment()
	},

	mounted() {
		globalThis.addEventListener?.('hashchange', this.onHashChange)
	},

	beforeUnmount() {
		globalThis.removeEventListener?.('hashchange', this.onHashChange)
	},

	methods: {
		/**
		 * Follow the fragment when it changes (a link, Back, Forward).
		 *
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-28-admin-page-in-nextcloud-settings/specs/admin-settings/spec.md#requirement-the-admin-page-lives-in-nextclouds-settings-framework-req-adm-036
		 */
		onHashChange() {
			this.renameFragment()
		},

		/**
		 * Read the fragment, replacing a former tab name in the address
		 * without a new history entry.
		 *
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-29-admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-the-admin-page-lives-in-nextclouds-settings-framework-req-adm-036
		 */
		renameFragment() {
			const hash = globalThis.location?.hash ?? ''
			const renamed = renamedAdminFragment(hash)
			if (renamed !== hash && globalThis.history?.replaceState) {
				globalThis.history.replaceState(
					globalThis.history.state,
					'',
					renamed,
				)
			}
			this.hash = renamed
		},

		/**
		 * Keep the fragment the page reads in step with the tab the shell
		 * opened, so a later link to the previous tab opens it again. The
		 * shell writes the address itself.
		 *
		 * @param {string} id The tab's id.
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-29-admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-the-admin-page-lives-in-nextclouds-settings-framework-req-adm-036
		 */
		onTabChange(id) {
			this.hash = `#${id}`
		},
	},
}
</script>

<style scoped>
.launchpad-admin-root {
	width: 100%;
}
</style>

<style>
/* Board look (LpAdmin*): the page header stands 28px under the top bar.
   Nextcloud's settings page adds 22px above every app section, so the
   header stood 22px lower than drawn; the board look takes it out. */
.settings-content:has(.launchpad-admin-root .cn-admin-settings-shell.cn-look-board) {
	padding-top: 0;
}
</style>
