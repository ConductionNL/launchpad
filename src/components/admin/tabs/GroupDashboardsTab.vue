<!--
  - SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<!-- Board LpAdminGroupDashboards (REQ-ADM-037): one card with a group
	     filter and a table of groups, their group dashboards and actions. -->
	<CnSettingsSection
		:name="t('launchpad', 'Group dashboards')"
		:description="
			t(
				'launchpad',
				'A group dashboard is a normal dashboard shared with a group. Make one the default and it opens first for that group. The default of the whole organisation opens for everyone whose groups have none.',
			)
		"
		class="group-dashboards-tab"
		data-test="tab-group-dashboards">
		<NcEmptyContent
			v-if="loading"
			data-test="group-dashboards-loading"
			:name="t('launchpad', 'Loading groups')">
			<template #icon>
				<NcLoadingIcon />
			</template>
		</NcEmptyContent>

		<NcEmptyContent
			v-else-if="groups.length === 0"
			data-test="group-dashboards-empty"
			:name="t('launchpad', 'No groups configured')"
			:description="
				t(
					'launchpad',
					'Add Nextcloud groups via the Sharing tab to start managing per-group dashboards.',
				)
			">
			<template #icon>
				<AccountMultipleIcon :size="48" />
			</template>
		</NcEmptyContent>

		<template v-else>
			<NcTextField
				v-model="filter"
				:label="t('launchpad', 'Search group')"
				class="group-dashboards-tab__filter"
				data-test="group-dashboards-filter" />
			<AdminTable
				:columns="[
					t('launchpad', 'Group'),
					t('launchpad', 'Group dashboards'),
					t('launchpad', 'Default'),
				]"
				data-test="group-dashboards-list">
				<tr
					v-for="group in shownGroups"
					:key="group.id"
					:data-test="`group-dashboards-row-${group.id}`">
					<td class="group-dashboards-tab__row-name">
						{{ group.displayName }}
					</td>
					<td :data-test="`group-dashboards-count-${group.id}`">
						{{ countFor(group.id) }}
					</td>
					<td :data-test="`group-dashboards-default-${group.id}`">
						{{ defaultNameFor(group.id) }}
					</td>
					<td class="group-dashboards-tab__row-actions">
						<template v-if="countFor(group.id) > 0">
							<NcButton
								variant="secondary"
								:data-test="`group-dashboards-view-${group.id}`"
								@click="onView(group)">
								{{ t('launchpad', 'View') }}
							</NcButton>
							<NcButton
								variant="secondary"
								:data-test="`group-dashboards-manage-${group.id}`"
								@click="onManage(group)">
								{{ t('launchpad', 'Manage') }}
							</NcButton>
						</template>
						<NcButton
							variant="secondary"
							:data-test="`group-dashboards-create-${group.id}`"
							@click="onCreate(group)">
							{{ t('launchpad', 'Create group dashboard') }}
						</NcButton>
					</td>
				</tr>
				<tr v-if="shownGroups.length === 0">
					<td colspan="4" data-test="group-dashboards-filter-empty">
						{{ t('launchpad', 'No group matches this search.') }}
					</td>
				</tr>
			</AdminTable>
		</template>

		<CreateGroupDashboardModal
			v-if="createModalGroup"
			:group="createModalGroup"
			@close="createModalGroup = null"
			@created="onCreated" />

		<ManageGroupDashboardsModal
			v-if="manageModalGroup"
			:group="manageModalGroup"
			@close="manageModalGroup = null" />
	</CnSettingsSection>
</template>

<script>
import { CnSettingsSection } from '@conduction/nextcloud-vue'
import { NcButton, NcEmptyContent, NcLoadingIcon, NcTextField } from '@nextcloud/vue'
import AccountMultipleIcon from 'vue-material-design-icons/AccountMultiple.vue'
import CreateGroupDashboardModal from '../../../dialogs/CreateGroupDashboardModal.vue'
import ManageGroupDashboardsModal from '../../../dialogs/ManageGroupDashboardsModal.vue'
import AdminTable from '../AdminTable.vue'
import { useGroupDashboardsStore } from '../../../stores/groupDashboards.js'

/**
 * GroupDashboardsTab — Beheer ▸ Group dashboards (admin-group-management
 * spec, Task 1+3). Lists every NC group plus the synthetic `default`
 * sentinel, with a count badge of group-shared dashboards and per-row
 * View / Create / Manage actions. Modals are owned by this component so
 * the tab is the single mount point for the slice.
 *
 * @spec openspec/changes/admin-group-management/tasks.md#task-1
 * @spec openspec/changes/admin-group-management/tasks.md#task-3
 */
export default {
	name: 'GroupDashboardsTab',

	components: {
		AdminTable,
		CnSettingsSection,
		NcButton,
		NcTextField,
		NcEmptyContent,
		NcLoadingIcon,
		AccountMultipleIcon,
		CreateGroupDashboardModal,
		ManageGroupDashboardsModal,
	},

	data() {
		return {
			store: useGroupDashboardsStore(),
			createModalGroup: null,
			manageModalGroup: null,
			filter: '',
		}
	},

	computed: {
		groups() {
			return this.store.groups
		},

		loading() {
			return this.store.loading
		},

		/**
		 * The groups whose name or id holds the filter text.
		 *
		 * @return {Array<{id: string, displayName: string}>}
		 * @spec openspec/changes/archive/2026-11-29-admin-sections-one-pattern/specs/admin-settings/spec.md#requirement-every-admin-tab-is-drawn-in-one-pattern-req-adm-037
		 */
		shownGroups() {
			const needle = this.filter.trim().toLocaleLowerCase()
			if (needle === '') {
				return this.groups
			}
			return this.groups.filter((group) =>
				`${group.displayName} ${group.id}`
					.toLocaleLowerCase()
					.includes(needle),
			)
		},
	},

	/**
	 * Load the group list and their dashboard counts on mount, so the tab's
	 * badges are populated on first paint.
	 *
	 * @spec openspec/specs/dashboards/spec.md#req-dash-046-admin-group-management-ui
	 * @return {Promise<void>}
	 */
	async created() {
		await this.store.fetchGroups()
		// Eagerly fetch dashboard counts so the badges render on first
		// paint. Per-group requests run in parallel; the per-group endpoint
		// is already paginated server side so this stays cheap.
		await Promise.all(
			this.groups.map((g) =>
				this.store.fetchGroupDashboards(g.id).catch(() => null),
			),
		)
	},

	methods: {
		countFor(groupId) {
			return this.store.countFor(groupId)
		},

		/**
		 * The name of the group's default dashboard: what opens first for its
		 * members (the organisation default on the `default` row).
		 *
		 * @param {string} groupId NC group id (or the `default` sentinel).
		 * @return {string} The default dashboard's name, or '' when none.
		 * @spec openspec/changes/organisation-default-is-a-normal-dashboard/tasks.md#task-6
		 */
		defaultNameFor(groupId) {
			const row = this.store
				.dashboardsFor(groupId)
				.find(
					(dash) =>
						Number(dash.isDefault) === 1 || dash.isDefault === true,
				)
			return row ? row.name : ''
		},

		onView(group) {
			// Deep-link into the visible dashboards filtered by group id.
			// Falls back to the manage modal when no route is wired yet
			// (handled gracefully by the modal's empty state).
			this.manageModalGroup = group
		},

		onCreate(group) {
			this.createModalGroup = group
		},

		onManage(group) {
			this.manageModalGroup = group
		},

		async onCreated() {
			// The store already optimistically inserted the row; refresh
			// counts in case the backend mutated server-side defaults.
			if (this.createModalGroup) {
				await this.store.fetchGroupDashboards(this.createModalGroup.id)
			}
			this.createModalGroup = null
		},
	},
}
</script>

<style scoped>
.group-dashboards-tab__filter {
	max-width: 320px;
	margin-bottom: 12px;
}

.group-dashboards-tab__row-name {
	font-weight: 600;
}

.group-dashboards-tab__row-actions {
	display: flex;
	justify-content: flex-end;
	gap: 8px;
}
</style>
