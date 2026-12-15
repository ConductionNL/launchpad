<!-- SPDX-License-Identifier: EUPL-1.2 -->
<template>
	<div class="launchpad-admin__section">
		<h2>{{ t('launchpad', 'Starting layout per role') }}</h2>
		<p class="launchpad-admin__hint">
			{{
				t(
					'launchpad',
					'New dashboards of someone with this role start with this layout.',
				)
			}}
		</p>

		<div v-if="store.error" class="launchpad-admin__error" role="alert">
			{{ store.error }}
		</div>

		<NcEmptyContent
			v-if="!store.loading && store.layoutDefaults.length === 0"
			:name="t('launchpad', 'No layout defaults configured')"
			:description="
				t(
					'launchpad',
					'Add layout default rows to seed role-based starting dashboards for new users.',
				)
			">
			<template #icon>
				<ViewDashboard :size="40" />
			</template>
		</NcEmptyContent>

		<ul v-else class="launchpad-admin__layout-roles">
			<li
				v-for="role in roles"
				:key="role.groupId"
				class="launchpad-admin__layout-role"
				data-testid="admin-layout-role">
				<div class="launchpad-admin__layout-role-line">
					<span class="launchpad-admin__layout-role-meta">
						<span class="launchpad-admin__layout-role-name">{{
							role.groupId
						}}</span>
						<span class="launchpad-admin__layout-role-summary">{{
							layoutSummary(role)
						}}</span>
					</span>
					<NcButton
						variant="secondary"
						:aria-expanded="
							expandedRole === role.groupId ? 'true' : 'false'
						"
						data-testid="admin-layout-role-edit"
						@click="toggleRole(role.groupId)">
						{{ t('launchpad', 'Edit') }}
					</NcButton>
				</div>
				<div
					v-if="expandedRole === role.groupId"
					class="launchpad-admin__role-list">
					<div
						v-for="row in role.rows"
						:key="row.id"
						class="launchpad-admin__role-row">
						<div class="launchpad-admin__role-meta">
							<strong>{{ row.name }}</strong>
							<span class="launchpad-admin__role-group"
								>{{ row.groupId }} / {{ row.widgetId }}</span
							>
						</div>
						<div class="launchpad-admin__role-widgets">
							<span class="launchpad-admin__chip">
								{{
									t('launchpad', '{x},{y} {w}×{h}', {
										x: row.gridX,
										y: row.gridY,
										w: row.gridWidth,
										h: row.gridHeight,
									})
								}}
							</span>
							<span
								v-if="row.isCompulsory"
								class="launchpad-admin__chip launchpad-admin__chip--compulsory">
								{{ t('launchpad', 'Compulsory') }}
							</span>
						</div>
						<div class="launchpad-admin__role-actions">
							<NcButton
								variant="tertiary"
								:aria-label="t('launchpad', 'Edit')"
								@click="openEdit(row)">
								<template #icon>
									<Pencil :size="20" />
								</template>
							</NcButton>
							<NcButton
								variant="tertiary"
								:aria-label="t('launchpad', 'Delete')"
								@click="openDeleteDialog(row)">
								<template #icon>
									<Delete :size="20" />
								</template>
							</NcButton>
						</div>
					</div>
					<div>
						<NcButton
							variant="tertiary"
							@click="openCreate(role.groupId)">
							<template #icon>
								<Plus :size="20" />
							</template>
							{{ t('launchpad', 'Add widget position') }}
						</NcButton>
					</div>
				</div>
			</li>
		</ul>

		<div class="launchpad-admin__section-actions">
			<NcButton
				variant="secondary"
				data-testid="admin-add-layout-default"
				@click="openCreate()">
				<template #icon>
					<Plus :size="20" />
				</template>
				{{ t('launchpad', 'Add starting layout') }}
			</NcButton>
		</div>

		<!-- Editor dialog (extracted per ADR-004 modal-isolation) -->
		<RoleLayoutDefaultEditorDialog
			v-if="showEditor"
			:open="showEditor"
			:row="editorRow"
			:saving="store.saving"
			@update:open="showEditor = $event"
			@update:row="editorRow = $event"
			@save="save" />

		<!-- Delete confirmation dialog -->
		<CnConfirmDialog
			v-if="showDeleteDialog"
			ref="deleteDialog"
			:dialogTitle="t('launchpad', 'Delete layout default')"
			:message="deleteMessage"
			:confirmLabel="t('launchpad', 'Delete')"
			variant="error"
			@confirm="confirmDelete"
			@close="showDeleteDialog = false" />
	</div>
</template>

<script>
import { CnConfirmDialog, NcButton, NcEmptyContent } from '@conduction/nextcloud-vue'
import { n, t } from '@nextcloud/l10n'
import Delete from 'vue-material-design-icons/Delete.vue'
import Pencil from 'vue-material-design-icons/Pencil.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import ViewDashboard from 'vue-material-design-icons/ViewDashboard.vue'
import RoleLayoutDefaultEditorDialog from '../../dialogs/RoleLayoutDefaultEditorDialog.vue'
import { useRoleFeaturePermissionStore } from '../../stores/roleFeaturePermissions.js'
import { logger } from '../../utils/logger.js'

export default {
	name: 'RoleLayoutDefaultsSection',

	components: {
		NcButton,
		NcEmptyContent,
		ViewDashboard,
		Plus,
		Pencil,
		Delete,
		RoleLayoutDefaultEditorDialog,
		CnConfirmDialog,
	},

	/** @spec openspec/changes/role-based-content/tasks.md#task-6 */
	setup() {
		const store = useRoleFeaturePermissionStore()
		return { store }
	},

	data() {
		return {
			showEditor: false,
			showDeleteDialog: false,
			editorRow: this.emptyRow(),
			deleteTarget: null,
			expandedRole: null,
		}
	},

	computed: {
		/**
		 * The layout defaults grouped per role (Nextcloud group), in the
		 * order the groups first appear: one line per role on board
		 * LpAdminRoles ('Starting layout per role').
		 *
		 * @return {Array<{groupId: string, rows: object[]}>} One entry per group.
		 * @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-008-admin-crud-for-role-layout-defaults
		 */
		roles() {
			const byGroup = new Map()
			for (const row of this.store.layoutDefaults) {
				const key = row.groupId ?? ''
				if (!byGroup.has(key)) {
					byGroup.set(key, [])
				}
				byGroup.get(key).push(row)
			}
			return [...byGroup.entries()].map(([groupId, rows]) => ({
				groupId,
				rows,
			}))
		},

		/**
		 * The question in the delete confirmation.
		 *
		 * @return {string} The translated question.
		 * @spec openspec/changes/role-based-content/tasks.md#task-6
		 */
		deleteMessage() {
			return t(
				'launchpad',
				'Delete layout default for "{group}" / "{widget}"?',
				{
					group: this.deleteTarget ? this.deleteTarget.groupId : '',
					widget: this.deleteTarget ? this.deleteTarget.widgetId : '',
				},
			)
		},
	},

	/** @spec openspec/changes/role-based-content/tasks.md#task-6 */
	async mounted() {
		try {
			await this.store.loadLayoutDefaults()
		} catch (e) {
			logger.error('Failed to load layout defaults', e)
		}
	},

	methods: {
		/** @spec openspec/changes/role-based-content/tasks.md#task-6 */
		emptyRow() {
			return {
				id: null,
				name: '',
				groupId: '',
				widgetId: '',
				gridX: 0,
				gridY: 0,
				gridWidth: 4,
				gridHeight: 4,
				sortOrder: 0,
				isCompulsory: false,
				description: '',
			}
		},

		/**
		 * Open the editor on a blank row, for a role when one is given.
		 *
		 * @param {string} groupId The role's group, empty for a new role.
		 * @spec openspec/changes/role-based-content/tasks.md#task-6
		 */
		openCreate(groupId = '') {
			this.editorRow = { ...this.emptyRow(), groupId }
			this.showEditor = true
		},

		/**
		 * The line under a role's name: its layout's widget count.
		 *
		 * @param {{rows: object[]}} role The grouped role.
		 * @return {string} The translated summary.
		 * @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-008-admin-crud-for-role-layout-defaults
		 */
		layoutSummary(role) {
			return n(
				'launchpad',
				'Custom layout · %n widget',
				'Custom layout · %n widgets',
				role.rows.length,
			)
		},

		/**
		 * Open or close a role's widget positions (the role line's Edit).
		 *
		 * @param {string} groupId The role's group.
		 * @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-008-admin-crud-for-role-layout-defaults
		 */
		toggleRole(groupId) {
			this.expandedRole = this.expandedRole === groupId ? null : groupId
		},

		/**
		 * Open the editor on a copy of an existing row, so edits are only
		 * committed on save.
		 *
		 * @param {object} row The row to edit.
		 * @spec openspec/changes/role-based-content/tasks.md#task-6
		 */
		openEdit(row) {
			this.editorRow = { ...row }
			this.showEditor = true
		},

		/**
		 * Stage a row for deletion and open the confirmation dialog.
		 *
		 * @param {object} row The row to delete.
		 * @spec openspec/changes/role-based-content/tasks.md#task-6
		 */
		openDeleteDialog(row) {
			this.deleteTarget = row
			this.showDeleteDialog = true
		},

		/** @spec openspec/changes/role-based-content/tasks.md#task-6 */
		async save() {
			try {
				await this.store.saveLayoutDefault(this.editorRow)
				this.showEditor = false
			} catch (e) {
				logger.error('Failed to save layout default', e)
			}
		},

		/** @spec openspec/changes/role-based-content/tasks.md#task-6 */
		async confirmDelete() {
			if (this.deleteTarget === null) {
				return
			}
			try {
				await this.store.deleteLayoutDefault(this.deleteTarget.id)
				this.showDeleteDialog = false
				this.deleteTarget = null
			} catch (e) {
				logger.error('Failed to delete layout default', e)
				this.$refs.deleteDialog?.setResult({ error: this.store.error })
			}
		},
	},
}
</script>

<style scoped src="./roleSection.css"></style>

<style scoped>
.launchpad-admin__chip--compulsory {
	background: var(--color-warning);
}

.launchpad-admin__editor-row {
	display: flex;
	gap: var(--default-grid-baseline);
}

.launchpad-admin__editor-row > * {
	flex: 1;
}
</style>
