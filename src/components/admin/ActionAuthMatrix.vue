<!--
  - SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="launchpad-admin__section" data-testid="admin-action-auth-section">
		<h2>{{ t('launchpad', 'Who may do what') }}</h2>
		<p class="launchpad-admin__hint">
			{{
				t(
					'launchpad',
					'One grid for all actions on dashboards. Nextcloud administrators may always do everything.',
				)
			}}
		</p>

		<div v-if="error" class="launchpad-admin__action-error" role="alert">
			{{ error }}
		</div>

		<p v-if="loading" class="launchpad-admin__hint">
			{{ t('launchpad', 'Loading action matrix…') }}
		</p>

		<template v-else>
			<div class="launchpad-admin__matrix-wrapper">
				<table class="launchpad-admin__matrix">
					<thead>
						<tr>
							<th scope="col">
								{{ t('launchpad', 'Action') }}
							</th>
							<th
								v-for="group in displayGroups"
								:key="group"
								scope="col"
								class="launchpad-admin__matrix-group">
								{{ groupLabel(group) }}
							</th>
						</tr>
					</thead>
					<tbody data-testid="admin-action-matrix-labels">
						<tr
							v-for="row in labelRows"
							:key="row.key"
							:data-testid="`admin-action-label-${row.key}`">
							<th scope="row" class="launchpad-admin__matrix-label">
								{{ row.text }}
							</th>
							<td
								v-if="row.ids.length === 0"
								:colspan="displayGroups.length"
								class="launchpad-admin__matrix-elsewhere">
								{{ row.elsewhere }}
							</td>
							<template v-else>
								<td
									v-for="group in displayGroups"
									:key="`${row.key}-${group}`"
									class="launchpad-admin__matrix-cell">
									<NcCheckboxRadioSwitch
										:modelValue="labelChecked(row, group)"
										:indeterminate="labelPartial(row, group)"
										:disabled="group === 'admin'"
										:aria-label="
											t(
												'launchpad',
												'Allow group {group} to perform {action}',
												{
													group: groupLabel(group),
													action: row.text,
												},
											)
										"
										@update:modelValue="
											toggleLabel(row, group, $event)
										" />
								</td>
							</template>
						</tr>
					</tbody>
					<tbody v-if="showEvery" data-testid="admin-action-matrix-every">
						<tr v-for="action in actions" :key="action">
							<th scope="row" class="launchpad-admin__matrix-action">
								<span class="launchpad-admin__matrix-action-name">{{
									actionName(action)
								}}</span>
								<code class="launchpad-admin__matrix-action-id">{{
									action
								}}</code>
							</th>
							<td
								v-for="group in displayGroups"
								:key="`${action}-${group}`"
								class="launchpad-admin__matrix-cell">
								<NcCheckboxRadioSwitch
									:modelValue="isChecked(action, group)"
									:disabled="group === 'admin'"
									:aria-label="
										t(
											'launchpad',
											'Allow group {group} to perform {action}',
											{
												group: groupLabel(group),
												action: actionName(action),
											},
										)
									"
									@update:modelValue="
										toggle(action, group, $event)
									" />
							</td>
						</tr>
					</tbody>
				</table>
			</div>

			<!-- #3473: a column only for a group with a rule; any other group
			     gets one here, so the grid stays usable with many groups. -->
			<div v-if="addableGroups.length > 0" class="launchpad-admin__matrix-add">
				<NcSelect
					:modelValue="null"
					:options="addableGroups"
					label="label"
					trackBy="id"
					:inputLabel="t('launchpad', 'Add group')"
					:placeholder="
						t('launchpad', 'Choose a group to give it a column')
					"
					data-testid="admin-action-matrix-add-group"
					@update:modelValue="addGroup" />
				<p class="launchpad-admin__hint">
					{{
						t(
							'launchpad',
							'Only groups with a right have a column. Add a group to give it rights.',
						)
					}}
				</p>
			</div>

			<NcButton
				variant="tertiary"
				data-testid="admin-action-matrix-fold"
				:aria-expanded="showEvery ? 'true' : 'false'"
				@click="showEvery = !showEvery">
				{{
					showEvery
						? t('launchpad', 'Hide every action')
						: t('launchpad', 'Show every action')
				}}
			</NcButton>
		</template>

		<div class="launchpad-admin__matrix-actions">
			<NcButton
				variant="primary"
				data-testid="admin-action-matrix-save"
				:disabled="loading || saving"
				@click="save">
				{{ saving ? t('launchpad', 'Saving…') : t('launchpad', 'Save') }}
			</NcButton>
		</div>
	</div>
</template>

<script>
import { NcButton, NcCheckboxRadioSwitch, NcSelect } from '@conduction/nextcloud-vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { api } from '../../services/api.js'
import {
	ACTION_LABELS,
	applyLabel,
	labelState,
	presentIds,
} from '../../utils/actionLabels.js'
import { actionName } from '../../utils/actionNames.js'
import { logger } from '../../utils/logger.js'

/**
 * Sentinel column meaning "every authenticated user". Mirrors
 * `ActionAuthService::GROUP_ALL_USERS` — keep the two in sync.
 */
const ALL_USERS = '@all'

/**
 * The groups that hold a right in the grid (#3473).
 *
 * @param {{[action: string]: string[]}} matrix The allowed groups per action.
 * @return {string[]}
 * @spec openspec/specs/admin-settings/spec.md#requirement-the-administration-shows-the-thirteen-drawn-tabs-req-adm-032
 */
export function groupsWithRights(matrix) {
	return [...new Set(Object.values(matrix ?? {}).flat())]
}

/**
 * Admin editor for the ADR-023 action-authorization matrix.
 *
 * Renders the drawn label rows of board LpAdminRoles (REQ-ACT-003), each
 * ticking its action ids together, with one row per declared action behind
 * "Show every action", and one column per Nextcloud group.
 * Each cell is a checkbox: ticking it adds the group to the action's allowed
 * list. The synthetic `admin` column is always-on and disabled because
 * Nextcloud admins always pass `ActionAuthService::requireAction()`.
 *
 * @spec openspec/architecture/adr-023-action-authorization.md
 */
export default {
	name: 'ActionAuthMatrix',

	components: {
		NcButton,
		NcCheckboxRadioSwitch,
		NcSelect,
	},

	inject: {
		knownGroups: { from: 'allGroups', default: () => [] },
	},

	data() {
		return {
			loading: true,
			saving: false,
			error: '',
			actions: [],
			groups: [],
			// matrix: { '<action>': ['group', ...], ... }
			matrix: {},
			// The full id-per-row grid sits behind "Show every action".
			showEvery: false,
			// #3473: the groups with a column: those with a right when the
			// grid was read, and those added since.
			shownGroups: [],
		}
	},

	computed: {
		/**
		 * The drawn rows of board LpAdminRoles: each label with the
		 * matrix ids it ticks together, or the tab where it is set.
		 *
		 * @return {Array<{key: string, text: string, ids: Array<string>, elsewhere: string}>} label rows.
		 * @spec openspec/specs/action-authorization/spec.md
		 */
		labelRows() {
			const texts = {
				'create-dashboard': this.t('launchpad', 'Create dashboard'),
				'share-dashboard': this.t('launchpad', 'Share dashboard'),
				'create-public-link': this.t('launchpad', 'Create public link'),
				'add-widgets': this.t('launchpad', 'Add widgets'),
				'edit-layout': this.t('launchpad', 'Edit layout'),
				'manage-templates': this.t('launchpad', 'Manage templates'),
				'manage-announcements': this.t('launchpad', 'Manage announcements'),
			}
			const tabs = {
				sharing: this.t('launchpad', 'Set on the Sharing tab'),
				templates: this.t('launchpad', 'Set on the Templates tab'),
			}
			return ACTION_LABELS.map((label) => ({
				key: label.key,
				text: texts[label.key],
				ids: presentIds(label, this.actions),
				elsewhere: label.elsewhere ? tabs[label.elsewhere] : '',
			}))
		},

		/**
		 * Column order: the always-on `admin` column, then the synthetic
		 * `@all` ("every logged-in user") column, then the real Nextcloud
		 * groups. `@all` is NOT a group the server can enumerate — it is a
		 * sentinel understood by ActionAuthService — so it must be injected
		 * here or the shipped non-admin baseline would be invisible to the
		 * admin editing the matrix.
		 *
		 * @return {Array<string>} the column keys, in display order.
		 * @spec openspec/architecture/adr-023-action-authorization.md
		 */
		/**
		 * The columns: administrators, all logged-in users, then each group
		 * with a right or added since, in the server's order (#3473).
		 *
		 * @return {string[]}
		 * @spec openspec/specs/admin-settings/spec.md#requirement-the-administration-shows-the-thirteen-drawn-tabs-req-adm-032
		 */
		displayGroups() {
			const rest = this.otherGroups.filter((g) => this.shownGroups.includes(g))
			return ['admin', ALL_USERS, ...rest]
		},

		/**
		 * @return {string[]} The groups besides administrators and all users.
		 * @spec openspec/specs/admin-settings/spec.md#requirement-the-administration-shows-the-thirteen-drawn-tabs-req-adm-032
		 */
		otherGroups() {
			return this.groups.filter((g) => g !== 'admin' && g !== ALL_USERS)
		},

		/**
		 * The groups Add group offers: those without a column yet (#3473).
		 *
		 * @return {Array<{id: string, label: string}>}
		 * @spec openspec/specs/admin-settings/spec.md#requirement-the-administration-shows-the-thirteen-drawn-tabs-req-adm-032
		 */
		addableGroups() {
			return this.otherGroups
				.filter((g) => !this.shownGroups.includes(g))
				.map((id) => ({ id, label: this.groupLabel(id) }))
		},
	},

	/** @spec openspec/architecture/adr-023-action-authorization.md */
	async mounted() {
		await this.load()
	},

	methods: {
		actionName,

		/** @spec openspec/architecture/adr-023-action-authorization.md */
		async load() {
			this.loading = true
			this.error = ''
			try {
				const { data } = await api.getActionMatrix()
				this.actions = Array.isArray(data.actions) ? data.actions : []
				this.groups = Array.isArray(data.groups) ? data.groups : []
				// Clone the matrix into a plain editable map keyed by action.
				const next = {}
				const source =
					data.matrix && typeof data.matrix === 'object' ? data.matrix : {}
				for (const action of this.actions) {
					const allowed = Array.isArray(source[action])
						? source[action]
						: []
					next[action] = [...allowed]
				}
				this.matrix = next
				this.shownGroups = groupsWithRights(next)
			} catch (e) {
				logger.error('Failed to load action matrix', e)
				this.error = this.t('launchpad', 'Failed to load the action matrix.')
			} finally {
				this.loading = false
			}
		},

		/**
		 * Whether a matrix cell is ticked. The admin column always reads as
		 * allowed regardless of the stored list.
		 *
		 * @param {string} action Action the row represents.
		 * @param {string} group Group the column represents.
		 * @return {boolean} True when the group may perform the action.
		 * @spec openspec/architecture/adr-023-action-authorization.md
		 */
		isChecked(action, group) {
			// Admins always pass regardless of the stored list.
			if (group === 'admin') {
				return true
			}
			const allowed = this.matrix[action] || []
			return allowed.includes(group)
		},

		/**
		 * A label cell is ticked when the group holds every id of the row.
		 *
		 * @param {{ids: Array<string>}} row Label row.
		 * @param {string} group Column key.
		 * @return {boolean} True when ticked.
		 * @spec openspec/specs/action-authorization/spec.md
		 */
		labelChecked(row, group) {
			if (group === 'admin') {
				return true
			}
			return labelState(this.matrix, row.ids, group) === 'all'
		},

		/**
		 * A label cell is half-ticked when the group holds only some ids.
		 *
		 * @param {{ids: Array<string>}} row Label row.
		 * @param {string} group Column key.
		 * @return {boolean} True when partial.
		 * @spec openspec/specs/action-authorization/spec.md
		 */
		labelPartial(row, group) {
			if (group === 'admin') {
				return false
			}
			return labelState(this.matrix, row.ids, group) === 'some'
		},

		/**
		 * Ticking a label cell grants (or revokes) all of its ids together.
		 *
		 * @param {{ids: Array<string>}} row Label row.
		 * @param {string} group Column key.
		 * @param {boolean} checked True to grant, false to revoke.
		 * @spec openspec/specs/action-authorization/spec.md
		 */
		toggleLabel(row, group, checked) {
			if (group === 'admin') {
				return
			}
			this.matrix = applyLabel(this.matrix, row.ids, group, checked)
		},

		/**
		 * Human-readable column heading: a group's display name (REQ-ADM-037,
		 * names instead of ids), its id when the page does not know it, and
		 * a label an admin can reason about for the `@all` sentinel.
		 *
		 * @param {string} group Column key.
		 * @return {string} The heading text.
		 * @spec openspec/architecture/adr-023-action-authorization.md
		 */
		/**
		 * Give a group a column in the grid (#3473).
		 *
		 * @param {{id: string}|null} option The chosen group.
		 * @return {void}
		 * @spec openspec/specs/admin-settings/spec.md#requirement-the-administration-shows-the-thirteen-drawn-tabs-req-adm-032
		 */
		addGroup(option) {
			if (option?.id && !this.shownGroups.includes(option.id)) {
				this.shownGroups = [...this.shownGroups, option.id]
			}
		},

		groupLabel(group) {
			if (group === ALL_USERS) {
				return this.t('launchpad', 'All logged-in users')
			}
			const known = (
				Array.isArray(this.knownGroups) ? this.knownGroups : []
			).find((entry) => entry?.id === group)
			return typeof known?.displayName === 'string' && known.displayName !== ''
				? known.displayName
				: group
		},

		/**
		 * Grant or revoke one action for one group. The admin column is
		 * fixed and never persisted as a toggle.
		 *
		 * @param {string} action Action the row represents.
		 * @param {string} group Group the column represents.
		 * @param {boolean} checked True to grant, false to revoke.
		 * @spec openspec/architecture/adr-023-action-authorization.md
		 */
		toggle(action, group, checked) {
			// The admin column is fixed and never persisted as a toggle.
			if (group === 'admin') {
				return
			}
			const allowed = Array.isArray(this.matrix[action])
				? [...this.matrix[action]]
				: []
			const index = allowed.indexOf(group)
			if (checked === true && index === -1) {
				allowed.push(group)
			} else if (checked === false && index !== -1) {
				allowed.splice(index, 1)
			}
			this.matrix = { ...this.matrix, [action]: allowed }
		},

		/** @spec openspec/architecture/adr-023-action-authorization.md */
		async save() {
			this.saving = true
			try {
				// Persist `admin` plus any explicitly ticked groups so the
				// stored posture stays admin-inclusive and human-readable.
				const payload = {}
				for (const action of this.actions) {
					const extra = (this.matrix[action] || []).filter(
						(g) => g !== 'admin',
					)
					payload[action] = ['admin', ...extra]
				}
				const { data } = await api.updateActionMatrix(payload)
				const saved =
					data && data.matrix && typeof data.matrix === 'object'
						? data.matrix
						: {}
				const next = {}
				for (const action of this.actions) {
					const allowed = Array.isArray(saved[action]) ? saved[action] : []
					next[action] = [...allowed]
				}
				this.matrix = next
				showSuccess(this.t('launchpad', 'Action matrix saved.'))
			} catch (e) {
				logger.error('Failed to save action matrix', e)
				showError(this.t('launchpad', 'Failed to save the action matrix.'))
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.launchpad-admin__hint {
	color: var(--color-text-maxcontrast);
	margin-bottom: 16px;
}

.launchpad-admin__action-error {
	background: var(--color-element-error, var(--color-error));
	color: var(--color-primary-element-text);
	padding: 8px 12px;
	border-radius: var(--border-radius);
	margin-bottom: 16px;
}

.launchpad-admin__matrix-add {
	max-width: 360px;
	margin-block: 12px;
}

.launchpad-admin__matrix-wrapper {
	overflow-x: auto;
	margin-bottom: 16px;
}

.launchpad-admin__matrix {
	border-collapse: collapse;
	width: 100%;
}

.launchpad-admin__matrix th,
.launchpad-admin__matrix td {
	border: 1px solid var(--color-border);
	padding: 6px 10px;
	text-align: start;
}

.launchpad-admin__matrix-group {
	text-align: center;
	white-space: nowrap;
}

.launchpad-admin__matrix-action {
	font-weight: normal;
}

.launchpad-admin__matrix-action-name {
	display: block;
}

/* #3467: the id stays as a quiet second line for whoever reads the logs. */
.launchpad-admin__matrix-action-id {
	display: block;
	font-family: var(--font-face-monospace, monospace);
	font-size: 0.8em;
	color: var(--color-text-maxcontrast);
	white-space: nowrap;
}

.launchpad-admin__matrix-cell {
	text-align: center;
}

.launchpad-admin__matrix-label {
	white-space: nowrap;
}

.launchpad-admin__matrix-elsewhere {
	color: var(--color-text-maxcontrast);
}

.launchpad-admin__matrix-actions {
	display: flex;
	justify-content: flex-end;
}
</style>
