<!--
  - SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="launchpad-admin__section" data-testid="admin-role-widgets-section">
		<h2>{{ t('launchpad', 'Allowed widgets per group') }}</h2>

		<div v-if="store.error" class="launchpad-admin__error" role="alert">
			{{ store.error }}
		</div>

		<NcEmptyContent
			v-if="!store.loading && store.permissions.length === 0"
			:name="t('launchpad', 'No role permissions configured')"
			:description="
				t(
					'launchpad',
					'Add a role-permission row to start filtering the widget catalogue per Nextcloud group.',
				)
			">
			<template #icon>
				<AccountGroup :size="40" />
			</template>
		</NcEmptyContent>

		<div v-else-if="selectedRow" class="launchpad-admin__role-widgets-form">
			<div class="launchpad-admin__role-widgets-fields">
				<div class="launchpad-admin__role-widgets-field">
					<NcSelect
						:modelValue="selectedOption"
						:inputLabel="t('launchpad', 'Group')"
						:options="groupOptions"
						label="label"
						trackBy="id"
						:clearable="false"
						data-testid="admin-role-widgets-group"
						@update:modelValue="
							selectGroup($event ? $event.id : null)
						" />
				</div>
				<div class="launchpad-admin__role-widgets-field">
					<NcTextField
						:modelValue="search"
						:label="t('launchpad', 'Search for a widget')"
						data-testid="admin-role-widgets-search"
						@update:modelValue="search = $event" />
				</div>
			</div>

			<ul
				v-if="search.trim() !== ''"
				class="launchpad-admin__role-widgets-matches"
				data-testid="admin-role-widgets-matches">
				<li v-for="widget in matches" :key="widget.id">
					<NcCheckboxRadioSwitch
						:modelValue="isAllowed(widget.id)"
						@update:modelValue="setAllowed(widget.id, $event)">
						{{ widget.name }}
					</NcCheckboxRadioSwitch>
				</li>
				<li v-if="matches.length === 0" class="launchpad-admin__hint">
					{{ t('launchpad', 'No widget matches this search.') }}
				</li>
			</ul>

			<p
				class="launchpad-admin__role-widgets-allowed"
				data-testid="admin-role-widgets-allowed">
				{{ allowedLine }}
			</p>
			<p
				v-if="notAllowedNames.length > 0"
				class="launchpad-admin__role-widgets-denied"
				data-testid="admin-role-widgets-denied">
				{{ notAllowedLine }}
			</p>
		</div>

		<div v-if="!store.loading" class="launchpad-admin__role-widgets-actions">
			<NcButton
				v-if="selectedRow"
				variant="tertiary"
				@click="confirmDelete(selectedRow)">
				{{ t('launchpad', 'Delete rule') }}
			</NcButton>
			<NcButton
				variant="secondary"
				data-testid="admin-add-role"
				@click="openCreate">
				<template #icon>
					<Plus :size="20" />
				</template>
				{{ t('launchpad', 'Add role permission') }}
			</NcButton>
			<NcButton
				v-if="selectedRow"
				variant="primary"
				data-testid="admin-role-widgets-save"
				:disabled="store.saving || !dirty"
				@click="saveAllowed">
				{{ t('launchpad', 'Save') }}
			</NcButton>
		</div>

		<RolePermissionEditorModal
			v-if="showEditor"
			:row="editorRow"
			:allowedWidgetsCsv="allowedWidgetsCsv"
			:deniedWidgetsCsv="deniedWidgetsCsv"
			:saving="store.saving"
			@update:row="editorRow = $event"
			@update:allowedWidgetsCsv="allowedWidgetsCsv = $event"
			@update:deniedWidgetsCsv="deniedWidgetsCsv = $event"
			@save="save"
			@close="closeEditor" />

		<!-- Delete confirmation dialog -->
		<CnConfirmDialog
			v-if="showDeleteDialog"
			ref="deleteDialog"
			:dialogTitle="t('launchpad', 'Delete role permission')"
			:message="deleteMessage"
			:confirmLabel="t('launchpad', 'Delete')"
			variant="error"
			@confirm="doDelete"
			@close="showDeleteDialog = false" />
	</div>
</template>

<script>
import {
	CnConfirmDialog,
	NcButton,
	NcCheckboxRadioSwitch,
	NcEmptyContent,
	NcSelect,
	NcTextField,
} from '@conduction/nextcloud-vue'
import { t } from '@nextcloud/l10n'
import AccountGroup from 'vue-material-design-icons/AccountGroup.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import RolePermissionEditorModal from '../../modals/RolePermissionEditorModal.vue'
import { useRoleFeaturePermissionStore } from '../../stores/roleFeaturePermissions.js'
import { logger } from '../../utils/logger.js'
import {
	disambiguate,
	loadWidgetCatalogueNames,
	nameFromId,
} from '../../utils/widgetCatalogueNames.js'

export default {
	name: 'RolePermissionsSection',

	components: {
		NcButton,
		NcCheckboxRadioSwitch,
		NcEmptyContent,
		NcSelect,
		NcTextField,
		AccountGroup,
		Plus,
		RolePermissionEditorModal,
		CnConfirmDialog,
	},

	inject: {
		launchpadTabCount: { default: null },
	},

	/** @spec openspec/specs/admin-roles/spec.md */
	setup() {
		const store = useRoleFeaturePermissionStore()
		return { store }
	},

	data() {
		return {
			permissionsLoaded: false,
			showEditor: false,
			showDeleteDialog: false,
			deleteTarget: null,
			editorRow: this.emptyRow(),
			allowedWidgetsCsv: '',
			deniedWidgetsCsv: '',
			selectedGroupId: null,
			search: '',
			draftAllowed: [],
			draftDenied: [],
			catalogue: [],
		}
	},

	computed: {
		/**
		 * This list's number for its tab pill, once loaded; null before (#3463).
		 *
		 * @return {number|null}
		 * @spec openspec/specs/admin-settings/spec.md#requirement-the-administration-shows-the-thirteen-drawn-tabs-req-adm-032
		 */
		tabCountReport() {
			return this.permissionsLoaded ? this.store.permissions.length : null
		},

		/**
		 * The group select's options: one per configured rule.
		 *
		 * @return {Array<{id: string, label: string}>} The options.
		 * @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-007-admin-crud-for-role-feature-permissions
		 */
		groupOptions() {
			return this.store.permissions.map((row) => ({
				id: row.groupId,
				label:
					row.name && row.name !== row.groupId
						? `${row.name} (${row.groupId})`
						: row.groupId,
			}))
		},

		/**
		 * The rule of the chosen group, the first rule when none is chosen.
		 *
		 * @return {object|null} The rule row.
		 * @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-007-admin-crud-for-role-feature-permissions
		 */
		selectedRow() {
			const rows = this.store.permissions
			return (
				rows.find((row) => row.groupId === this.selectedGroupId)
				?? rows[0]
				?? null
			)
		},

		/**
		 * The chosen option of the group select.
		 *
		 * @return {object|null} The option.
		 * @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-007-admin-crud-for-role-feature-permissions
		 */
		selectedOption() {
			const row = this.selectedRow
			return row
				? (this.groupOptions.find((option) => option.id === row.groupId)
						?? null)
				: null
		},

		/**
		 * Every widget the lines can name: the catalogue plus any id a rule
		 * holds that the catalogue does not (shown by its id), sorted by name.
		 *
		 * @return {Array<{id: string, name: string}>} The widgets.
		 * @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-001-feature-presence-visibility-by-role
		 */
		widgets() {
			const byId = new Map(this.catalogue.map((widget) => [widget.id, widget]))
			for (const id of [...this.draftAllowed, ...this.draftDenied]) {
				if (!byId.has(id)) {
					byId.set(id, { id, name: nameFromId(id) })
				}
			}
			return disambiguate([...byId.values()]).sort((x, y) =>
				x.name.localeCompare(y.name),
			)
		},

		/**
		 * An empty allow list means the full catalogue (REQ-RFP-009).
		 *
		 * @return {boolean} True when the rule allows every widget.
		 * @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-009-unconfigured-installations-retain-full-backwards-compatibility
		 */
		allowsAll() {
			return this.draftAllowed.length === 0
		},

		/**
		 * The names on the 'Allowed' line.
		 *
		 * @return {string[]} The names.
		 * @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-001-feature-presence-visibility-by-role
		 */
		allowedNames() {
			return this.widgets
				.filter((widget) => this.isAllowed(widget.id))
				.map((widget) => widget.name)
		},

		/**
		 * The names on the 'Not allowed' line: outside the allow list, or
		 * denied (a denial always wins, REQ-RFP-005).
		 *
		 * @return {string[]} The names.
		 * @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-005-role-precedence-for-multi-group-users
		 */
		notAllowedNames() {
			return this.widgets
				.filter((widget) => !this.isAllowed(widget.id))
				.map((widget) => widget.name)
		},

		/**
		 * The 'Allowed' line of board LpAdminRoles.
		 *
		 * @return {string} The translated line.
		 * @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-001-feature-presence-visibility-by-role
		 */
		allowedLine() {
			if (this.allowsAll && this.draftDenied.length === 0) {
				return t('launchpad', 'Allowed: every widget.')
			}
			if (this.allowedNames.length === 0) {
				return t('launchpad', 'Allowed: no widget.')
			}
			return t('launchpad', 'Allowed: {widgets}.', {
				widgets: this.allowedNames.join(', '),
			})
		},

		/**
		 * The 'Not allowed for <group>' line of board LpAdminRoles.
		 *
		 * @return {string} The translated line.
		 * @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-001-feature-presence-visibility-by-role
		 */
		notAllowedLine() {
			return t('launchpad', 'Not allowed for {group}: {widgets}.', {
				group: this.selectedRow
					? this.selectedRow.name || this.selectedRow.groupId
					: '',
				widgets: this.notAllowedNames.join(', '),
			})
		},

		/**
		 * The widgets the search finds, by name or id.
		 *
		 * @return {Array<{id: string, name: string}>} The matches.
		 * @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-007-admin-crud-for-role-feature-permissions
		 */
		matches() {
			const needle = this.search.trim().toLowerCase()
			return this.widgets.filter(
				(widget) =>
					widget.name.toLowerCase().includes(needle)
					|| widget.id.toLowerCase().includes(needle),
			)
		},

		/**
		 * Whether the draft differs from the stored rule.
		 *
		 * @return {boolean} True when Save has something to store.
		 * @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-007-admin-crud-for-role-feature-permissions
		 */
		dirty() {
			const row = this.selectedRow
			if (!row) {
				return false
			}
			const same = (x, y) =>
				x.length === y.length && x.every((id) => y.includes(id))
			return (
				!same(this.draftAllowed, row.allowedWidgets ?? [])
				|| !same(this.draftDenied, row.deniedWidgets ?? [])
			)
		},

		/**
		 * The question in the delete confirmation.
		 *
		 * @return {string} The translated question.
		 * @spec openspec/specs/admin-roles/spec.md
		 */
		deleteMessage() {
			return t('launchpad', 'Delete role permission for group "{group}"?', {
				group: this.deleteTarget ? this.deleteTarget.groupId : '',
			})
		},
	},

	watch: {
		/**
		 * Hand the tab its new number after a create or delete (#3463).
		 *
		 * @param {number|null} count The number, or null before the list loaded.
		 * @spec openspec/specs/admin-settings/spec.md#requirement-the-administration-shows-the-thirteen-drawn-tabs-req-adm-032
		 */
		tabCountReport(count) {
			if (count !== null && typeof this.launchpadTabCount === 'function') {
				this.launchpadTabCount('roles-permissions', count)
			}
		},

		/** @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-007-admin-crud-for-role-feature-permissions */
		selectedRow() {
			this.resetDraft()
		},
	},

	/** @spec openspec/specs/admin-roles/spec.md */
	async mounted() {
		this.loadCatalogue()
		try {
			await this.store.loadPermissions()
			this.permissionsLoaded = true
		} catch (e) {
			logger.error('Failed to load role permissions', e)
		}
		this.resetDraft()
	},

	methods: {
		/**
		 * Read the widget names for the lines and the search.
		 *
		 * @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-001-feature-presence-visibility-by-role
		 */
		async loadCatalogue() {
			try {
				this.catalogue = await loadWidgetCatalogueNames()
			} catch (e) {
				logger.error('Failed to load the widget names', e)
			}
		},

		/**
		 * Choose the group whose rule the form shows.
		 *
		 * @param {string|null} groupId The group.
		 * @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-007-admin-crud-for-role-feature-permissions
		 */
		selectGroup(groupId) {
			this.selectedGroupId = groupId
			this.search = ''
		},

		/**
		 * Copy the chosen rule's lists into the draft.
		 *
		 * @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-007-admin-crud-for-role-feature-permissions
		 */
		resetDraft() {
			const row = this.selectedRow
			this.draftAllowed = [...(row?.allowedWidgets ?? [])]
			this.draftDenied = [...(row?.deniedWidgets ?? [])]
		},

		/**
		 * Whether the draft lets the group add a widget: not denied, and on
		 * the allow list (or the allow list is empty, the full catalogue).
		 *
		 * @param {string} id The widget id.
		 * @return {boolean} True when allowed.
		 * @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-005-role-precedence-for-multi-group-users
		 */
		isAllowed(id) {
			if (this.draftDenied.includes(id)) {
				return false
			}
			return this.allowsAll || this.draftAllowed.includes(id)
		},

		/**
		 * Allow or disallow one widget in the draft. Allowing lifts a
		 * denial; disallowing from a full-catalogue rule first writes the
		 * catalogue out as the allow list.
		 *
		 * @param {string} id The widget id.
		 * @param {boolean} allowed True to allow.
		 * @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-007-admin-crud-for-role-feature-permissions
		 */
		setAllowed(id, allowed) {
			if (allowed) {
				this.draftDenied = this.draftDenied.filter((x) => x !== id)
				if (!this.allowsAll && !this.draftAllowed.includes(id)) {
					this.draftAllowed = [...this.draftAllowed, id]
				}
				return
			}
			if (this.allowsAll) {
				this.draftAllowed = this.widgets
					.map((widget) => widget.id)
					.filter((x) => x !== id && !this.draftDenied.includes(x))
				return
			}
			this.draftAllowed = this.draftAllowed.filter((x) => x !== id)
		},

		/**
		 * Store the draft lists on the chosen rule (board LpAdminRoles 'Save').
		 *
		 * @spec openspec/specs/role-feature-permissions/spec.md#requirement-req-rfp-007-admin-crud-for-role-feature-permissions
		 */
		async saveAllowed() {
			const row = this.selectedRow
			if (!row) {
				return
			}
			try {
				await this.store.savePermission({
					name: row.name,
					groupId: row.groupId,
					description: row.description || null,
					allowedWidgets: [...this.draftAllowed],
					deniedWidgets: [...this.draftDenied],
					priorityWeights: row.priorityWeights ?? {},
				})
				this.resetDraft()
			} catch (e) {
				logger.error('Failed to save role permission', e)
			}
		},

		/** @spec openspec/specs/admin-roles/spec.md */
		emptyRow() {
			return {
				id: null,
				name: '',
				groupId: '',
				description: '',
				allowedWidgets: [],
				deniedWidgets: [],
				priorityWeights: {},
			}
		},

		/** @spec openspec/specs/admin-roles/spec.md */
		openCreate() {
			this.editorRow = this.emptyRow()
			this.allowedWidgetsCsv = ''
			this.deniedWidgetsCsv = ''
			this.showEditor = true
		},

		/**
		 * Open the editor pre-filled from an existing role-permission row.
		 *
		 * @param {object} row The row to edit.
		 * @spec openspec/specs/admin-roles/spec.md
		 */
		openEdit(row) {
			this.editorRow = {
				...row,
				allowedWidgets: row.allowedWidgets ?? [],
				deniedWidgets: row.deniedWidgets ?? [],
				priorityWeights: row.priorityWeights ?? {},
			}
			this.allowedWidgetsCsv = (row.allowedWidgets ?? []).join(', ')
			this.deniedWidgetsCsv = (row.deniedWidgets ?? []).join(', ')
			this.showEditor = true
		},

		/** @spec openspec/specs/admin-roles/spec.md */
		closeEditor() {
			this.showEditor = false
		},

		/**
		 * Split a comma-separated input into trimmed, non-empty entries.
		 *
		 * @param {string} s Raw CSV text from the form.
		 * @return {string[]} The parsed entries.
		 * @spec openspec/specs/admin-roles/spec.md
		 */
		parseCsv(s) {
			return (s ?? '')
				.split(',')
				.map((x) => x.trim())
				.filter((x) => x.length > 0)
		},

		/** @spec openspec/specs/admin-roles/spec.md */
		async save() {
			try {
				const payload = {
					name: this.editorRow.name,
					groupId: this.editorRow.groupId,
					description: this.editorRow.description || null,
					allowedWidgets: this.parseCsv(this.allowedWidgetsCsv),
					deniedWidgets: this.parseCsv(this.deniedWidgetsCsv),
					priorityWeights: this.editorRow.priorityWeights ?? {},
				}
				await this.store.savePermission(payload)
				this.selectedGroupId = payload.groupId
				this.closeEditor()
			} catch (e) {
				logger.error('Failed to save role permission', e)
			}
		},

		/**
		 * Stage a row for deletion and open the confirmation dialog.
		 *
		 * @param {object} row The row to delete.
		 * @spec openspec/changes/role-based-content/tasks.md#task-5
		 */
		confirmDelete(row) {
			this.deleteTarget = row
			this.showDeleteDialog = true
		},

		/** @spec openspec/changes/role-based-content/tasks.md#task-5 */
		async doDelete() {
			if (this.deleteTarget === null) {
				return
			}
			try {
				await this.store.deletePermission(this.deleteTarget.id)
				this.showDeleteDialog = false
				this.deleteTarget = null
			} catch (e) {
				logger.error('Failed to delete role permission', e)
				this.$refs.deleteDialog?.setResult({ error: this.store.error })
			}
		},
	},
}
</script>

<style scoped src="./roleSection.css"></style>

<style scoped>
.launchpad-admin__chip--denied {
	background: var(--color-element-error, var(--color-error));
	color: var(--color-primary-element-text);
}

.launchpad-admin__editor-actions {
	display: flex;
	justify-content: flex-end;
	gap: var(--default-grid-baseline);
	margin-top: var(--default-grid-baseline);
}

/* Board LpAdminRoles 'Allowed widgets per group'. */
.launchpad-admin__role-widgets-form {
	display: flex;
	flex-direction: column;
	gap: 16px;
	margin-top: 10px;
}

.launchpad-admin__role-widgets-fields {
	display: flex;
	flex-wrap: wrap;
	gap: 12px;
}

.launchpad-admin__role-widgets-field {
	flex: 1 1 180px;
	min-width: 0;
}

.launchpad-admin__role-widgets-field :deep(.v-select),
.launchpad-admin__role-widgets-field :deep(.select) {
	width: 100%;
	min-width: 0;
}

.launchpad-admin__role-widgets-matches {
	list-style: none;
	margin: 0;
	padding: 4px 12px;
	border: 1px solid var(--color-border);
	border-radius: 8px;
	max-height: 320px;
	overflow-y: auto;
}

.launchpad-admin__role-widgets-allowed {
	margin: 0;
	font-size: 15px;
	line-height: 1.5;
}

.launchpad-admin__role-widgets-denied {
	margin: 0;
	font-size: 14px;
	line-height: 1.5;
	color: var(--color-text-maxcontrast);
}

.launchpad-admin__role-widgets-actions {
	display: flex;
	flex-wrap: wrap;
	justify-content: flex-end;
	gap: 10px;
	margin-top: 16px;
}
</style>
