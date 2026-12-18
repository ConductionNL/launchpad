<!--
  - SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="group-priority">
		<div v-if="!hideHeading" class="group-priority__header">
			<h3>{{ t('launchpad', 'Order of groups') }}</h3>
			<p class="group-priority__hint">
				{{
					t(
						'launchpad',
						'If someone is in several groups, they get the group dashboard of the top group. Drag to order.',
					)
				}}
			</p>
		</div>

		<!-- Board LpAdminSharing: one ordered list with Up per row; inactive
		     groups follow under a thin divider labelled Inactive (decision
		     29 Nov). Drag between the two parts, or use the buttons. -->
		<ol
			class="group-priority__list group-priority__list--active"
			data-test="group-priority-active"
			@dragover.prevent="onDragOver($event, 'active')"
			@drop.prevent="onDrop($event, 'active')">
			<li
				v-for="(id, index) in active"
				:key="`active-${id}`"
				:draggable="!loading"
				class="group-priority__item"
				:class="{ 'group-priority__item--stale': isStale(id) }"
				:data-test-id="id"
				@dragstart="onDragStart($event, id, 'active', index)"
				@dragover.prevent="onItemDragOver($event, index, 'active')"
				@drop.prevent.stop="onItemDrop($event, index, 'active')">
				<span class="group-priority__text">
					<span class="group-priority__line"
						><span class="group-priority__position"
							>{{ index + 1 }} ·&nbsp;</span
						><span class="group-priority__label"
							>{{ displayName(id)
							}}<span
								v-if="isStale(id)"
								class="group-priority__stale-affix">
								{{ t('launchpad', '(removed)') }}</span
							></span
						></span
					>
					<span
						v-if="dashboards[id]"
						class="group-priority__dashboard"
						data-test="group-priority-dashboard"
						>{{ dashboards[id] }}</span
					>
				</span>
				<NcButton
					variant="secondary"
					:disabled="index === 0 || loading"
					:aria-label="
						t('launchpad', 'Move {group} up', { group: displayName(id) })
					"
					class="group-priority__up"
					@click="moveUp(index)">
					{{ t('launchpad', 'Up') }}
				</NcButton>
				<NcButton
					variant="tertiary"
					:aria-label="
						t('launchpad', 'Move {group} to inactive', {
							group: displayName(id),
						})
					"
					class="group-priority__move"
					@click="moveToInactive(id)">
					<template #icon>
						<ArrowDown :size="20" />
					</template>
				</NcButton>
			</li>
			<li v-if="!loading && active.length === 0" class="group-priority__empty">
				{{ t('launchpad', 'No active groups yet.') }}
			</li>
		</ol>

		<div class="group-priority__divider" role="separator">
			<span>{{ t('launchpad', 'Inactive') }}</span>
		</div>

		<!-- #3458: a long inactive list gets a filter field. -->
		<NcTextField
			v-if="inactive.length > filterThreshold"
			v-model="filter"
			class="group-priority__filter"
			:label="t('launchpad', 'Filter groups')"
			data-test="group-priority-filter" />

		<ul
			class="group-priority__list group-priority__list--inactive"
			data-test="group-priority-inactive"
			@dragover.prevent="onDragOver($event, 'inactive')"
			@drop.prevent="onDrop($event, 'inactive')">
			<li
				v-for="id in shownInactive"
				:key="`inactive-${id}`"
				:draggable="!loading"
				class="group-priority__item group-priority__item--inactive"
				:data-test-id="id"
				@dragstart="onDragStart($event, id, 'inactive', null)">
				<span class="group-priority__label">{{ displayName(id) }}</span>
				<NcButton
					variant="tertiary"
					:aria-label="
						t('launchpad', 'Move {group} to active', {
							group: displayName(id),
						})
					"
					class="group-priority__move"
					@click="moveToActive(id)">
					<template #icon>
						<ArrowUp :size="20" />
					</template>
				</NcButton>
			</li>
			<li
				v-if="!loading && inactive.length === 0"
				class="group-priority__empty">
				{{ t('launchpad', 'No inactive groups.') }}
			</li>
			<li
				v-else-if="!loading && shownInactive.length === 0"
				class="group-priority__empty">
				{{ t('launchpad', 'No group matches this filter.') }}
			</li>
		</ul>

		<AdminCardSave
			v-if="saveButton"
			class="group-priority__save"
			testid="group-priority-save"
			:disabled="loading || saving || !dirty"
			@save="persist" />

		<p v-if="loading" class="group-priority__status">
			{{ t('launchpad', 'Loading group list…') }}
		</p>
		<p v-else-if="saving" class="group-priority__status">
			{{ t('launchpad', 'Saving…') }}
		</p>
	</div>
</template>

<script>
import { showError, showSuccess } from '@nextcloud/dialogs'
import { NcButton, NcTextField } from '@nextcloud/vue'
import ArrowDown from 'vue-material-design-icons/ArrowDown.vue'
import ArrowUp from 'vue-material-design-icons/ArrowUp.vue'
import AdminCardSave from './AdminCardSave.vue'
import { LIST_PROP } from '../../constants/propDefinitions.js'
import { api } from '../../services/api.js'
import { logger } from '../../utils/logger.js'

/**
 * The admin group priority order (REQ-ASET-012, REQ-ASET-013, REQ-ASET-014)
 * as board LpAdminSharing draws it: one ordered list with Up per row, the
 * inactive groups after a divider. With `saveButton` the card stores on its
 * Save; without it (the setup wizard) every change saves after 300 ms.
 * Native HTML5 drag-and-drop keeps the dependency footprint flat.
 */
export default {
	name: 'GroupPriorityOrder',

	components: {
		AdminCardSave,
		ArrowDown,
		ArrowUp,
		NcButton,
		NcTextField,
	},

	props: {
		// Optional initial seed for the active list (admin initial-state).
		// `loadGroups()` always overwrites with the API-truth at mount.
		initialActive: LIST_PROP,
		// Off where a settings card (CnSettingsSection) already draws the
		// title and the hint, as on the admin Sharing tab (board LpAdminSharing).
		hideHeading: {
			type: Boolean,
			default: false,
		},

		// The card's Save stores the order (REQ-ADM-037) instead of saving
		// after every change.
		saveButton: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['saved'],

	data() {
		return {
			// The inactive-list filter, shown past `filterThreshold` groups (#3458).
			filter: '',
			filterThreshold: 8,
			active: [...this.initialActive],
			inactive: [],
			allKnown: [],
			// Group id → the name of the dashboard that group gets.
			dashboards: {},
			savedActive: [],
			loading: true,
			saving: false,
			saveTimer: null,
			// Tracks the in-flight drag so item drops can know origin.
			dragState: null,
		}
	},

	computed: {
		// Map id → displayName for fast O(1) label lookups.
		/** @spec openspec/specs/admin-roles/spec.md */
		displayNameMap() {
			const map = {}
			for (const row of this.allKnown) {
				map[row.id] = row.displayName
			}
			return map
		},

		// Set of every known group id; anything in `active` not in here
		// renders as a stale "(removed)" entry per REQ-ASET-013.
		/** @spec openspec/specs/admin-roles/spec.md */
		knownIdSet() {
			return new Set(this.allKnown.map((row) => row.id))
		},

		/**
		 * The inactive groups that match the filter, by name or id.
		 *
		 * @return {string[]}
		 * @spec openspec/specs/admin-roles/spec.md
		 */
		shownInactive() {
			const needle = this.filter.trim().toLowerCase()
			if (needle === '') {
				return this.inactive
			}
			return this.inactive.filter(
				(id) =>
					this.displayName(id).toLowerCase().includes(needle)
					|| id.toLowerCase().includes(needle),
			)
		},

		/**
		 * Whether the order differs from the stored one.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-11-29-admin-sections-one-pattern/specs/admin-settings/spec.md
		 */
		dirty() {
			return this.active.join('\n') !== this.savedActive.join('\n')
		},
	},

	async created() {
		await this.loadGroups()
	},

	/** @spec openspec/specs/admin-roles/spec.md */
	beforeUnmount() {
		if (this.saveTimer) {
			clearTimeout(this.saveTimer)
		}
	},

	methods: {
		/** @spec openspec/specs/admin-roles/spec.md */
		async loadGroups() {
			this.loading = true
			try {
				const res = await api.getAdminGroups()
				const data = res?.data || {}
				this.active = Array.isArray(data.active) ? data.active : []
				this.savedActive = [...this.active]
				this.inactive = Array.isArray(data.inactive) ? data.inactive : []
				this.allKnown = Array.isArray(data.allKnown) ? data.allKnown : []
				this.dashboards =
					data.dashboards && typeof data.dashboards === 'object'
						? data.dashboards
						: {}
			} catch (error) {
				logger.error('Failed to load admin groups:', error)
				showError(this.t('launchpad', 'Failed to load group list.'))
			} finally {
				this.loading = false
			}
		},

		/**
		 * Human-readable name for a group id, falling back to the raw id
		 * when the group is no longer known to Nextcloud.
		 *
		 * @param {string} id Nextcloud group id.
		 * @return {string} Display name, or the id itself.
		 * @spec openspec/specs/admin-roles/spec.md
		 */
		displayName(id) {
			return this.displayNameMap[id] || id
		},

		/**
		 * Whether a configured group id no longer exists in Nextcloud — such
		 * rows render with a "(removed)" affix (REQ-ASET-013).
		 *
		 * @param {string} id Nextcloud group id.
		 * @return {boolean} True when the id is stale.
		 */
		isStale(id) {
			return this.knownIdSet.has(id) === false
		},

		// --- Drag-and-drop handlers (native HTML5) ---

		/**
		 * Begin a drag, recording which row left which column.
		 *
		 * @param {DragEvent} event The dragstart event.
		 * @param {string} id Group id being dragged.
		 * @param {string} column Column the drag started in.
		 * @param {number} index Row index within that column.
		 * @spec openspec/specs/admin-roles/spec.md
		 */
		onDragStart(event, id, column, index) {
			this.dragState = { id, fromColumn: column, fromIndex: index }
			if (event.dataTransfer) {
				event.dataTransfer.effectAllowed = 'move'
				event.dataTransfer.setData('text/plain', id)
			}
		},

		/**
		 * Mark a column as a valid drop target while dragging over it.
		 *
		 * @param {DragEvent} event The dragover event.
		 * @param {string} _column Column under the cursor; unused — every
		 *   column accepts a drop.
		 * @spec openspec/specs/admin-roles/spec.md
		 */
		onDragOver(event, _column) {
			if (event.dataTransfer) {
				event.dataTransfer.dropEffect = 'move'
			}
		},

		/**
		 * Mark an individual row as a valid drop target.
		 *
		 * @param {DragEvent} event The dragover event.
		 * @param {number} _index Row index under the cursor; unused — the
		 *   insertion point is computed on drop.
		 * @param {string} _column Column under the cursor; unused for the
		 *   same reason.
		 * @spec openspec/specs/admin-roles/spec.md
		 */
		onItemDragOver(event, _index, _column) {
			if (event.dataTransfer) {
				event.dataTransfer.dropEffect = 'move'
			}
		},

		/**
		 * Handle a drop on empty space inside a column — appends the dragged
		 * group at the end of that column.
		 *
		 * @param {DragEvent} event The drop event.
		 * @param {string} toColumn Column the group was dropped into.
		 * @spec openspec/specs/admin-roles/spec.md
		 */
		onDrop(event, toColumn) {
			if (!this.dragState) return
			const { id, fromColumn } = this.dragState
			this.dragState = null
			if (fromColumn === toColumn && toColumn === 'inactive') {
				// Inactive is server-sorted; intra-list reorder is a no-op.
				return
			}
			this.moveBetweenColumns(id, fromColumn, toColumn, null)
		},

		/**
		 * Handle a drop directly onto another row — inserts the dragged
		 * group before that row.
		 *
		 * @param {DragEvent} event The drop event.
		 * @param {number} targetIndex Index of the row dropped onto.
		 * @param {string} toColumn Column the group was dropped into.
		 * @spec openspec/specs/admin-roles/spec.md
		 */
		onItemDrop(event, targetIndex, toColumn) {
			if (!this.dragState) return
			const { id, fromColumn, fromIndex } = this.dragState
			this.dragState = null

			if (fromColumn === toColumn && toColumn === 'active') {
				// Reorder within active.
				if (fromIndex === targetIndex) return
				const next = [...this.active]
				next.splice(fromIndex, 1)
				const adjustedTarget =
					fromIndex < targetIndex ? targetIndex - 1 : targetIndex
				next.splice(adjustedTarget, 0, id)
				this.active = next
				this.queueSave()
				return
			}

			this.moveBetweenColumns(id, fromColumn, toColumn, targetIndex)
		},

		/**
		 * Move a group from one column to the other, then queue a save.
		 * A no-op when both columns are the same.
		 *
		 * @param {string} id Group id to move.
		 * @param {string} fromColumn Column the group is leaving.
		 * @param {string} toColumn Column the group is joining.
		 * @param {number|null} insertIndex Position within the target column;
		 *   null (or out of range) appends at the end.
		 * @spec openspec/specs/admin-roles/spec.md
		 */
		moveBetweenColumns(id, fromColumn, toColumn, insertIndex) {
			if (fromColumn === toColumn) return
			if (fromColumn === 'active') {
				this.active = this.active.filter((x) => x !== id)
			} else {
				this.inactive = this.inactive.filter((x) => x !== id)
			}

			if (toColumn === 'active') {
				const next = [...this.active]
				if (
					insertIndex === null
					|| insertIndex < 0
					|| insertIndex >= next.length
				) {
					next.push(id)
				} else {
					next.splice(insertIndex, 0, id)
				}
				this.active = next
			} else {
				// Inactive list keeps server-side sort order; resort by name.
				const next = [...this.inactive, id]
				next.sort((a, b) => {
					const an = (this.displayNameMap[a] || a).toLowerCase()
					const bn = (this.displayNameMap[b] || b).toLowerCase()
					return an.localeCompare(bn)
				})
				this.inactive = next
			}
			this.queueSave()
		},

		/**
		 * Move an active group one place up (the board's Up button).
		 *
		 * @param {number} index The group's place in the active list.
		 * @spec openspec/changes/archive/2026-11-29-admin-sections-one-pattern/specs/admin-settings/spec.md
		 */
		moveUp(index) {
			if (index <= 0 || index >= this.active.length) return
			const next = [...this.active]
			;[next[index - 1], next[index]] = [next[index], next[index - 1]]
			this.active = next
			this.queueSave()
		},

		/**
		 * Click-to-move shortcut promoting a group to the active column.
		 * Provided because drag-and-drop is not screen-reader operable.
		 *
		 * @param {string} id Group id to activate.
		 * @spec openspec/specs/admin-roles/spec.md
		 */
		moveToActive(id) {
			this.moveBetweenColumns(id, 'inactive', 'active', null)
		},

		/**
		 * Click-to-move shortcut demoting a group to the inactive column.
		 *
		 * @param {string} id Group id to deactivate.
		 * @spec openspec/specs/admin-roles/spec.md
		 */
		moveToInactive(id) {
			this.moveBetweenColumns(id, 'active', 'inactive', null)
		},

		// Debounced auto-save (300ms) — REQ-ASET-012 / tasks.md 3.3.
		/** @spec openspec/specs/admin-roles/spec.md */
		queueSave() {
			if (this.saveButton) {
				return
			}
			if (this.saveTimer) {
				clearTimeout(this.saveTimer)
			}
			this.saveTimer = setTimeout(() => {
				this.saveTimer = null
				this.persist()
			}, 300)
		},

		/** @spec openspec/specs/admin-roles/spec.md */
		async persist() {
			this.saving = true
			try {
				await api.updateAdminGroupOrder(this.active)
				this.savedActive = [...this.active]
				this.$emit('saved', [...this.active])
				showSuccess(this.t('launchpad', 'Group order saved.'))
			} catch (error) {
				logger.error('Failed to save group order:', error)
				showError(this.t('launchpad', 'Failed to save group order.'))
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.group-priority {
	margin-bottom: 32px;
}

.group-priority__header h3 {
	margin: 0 0 8px;
}

.group-priority__hint {
	color: var(--color-text-maxcontrast);
	margin-bottom: 16px;
}

.group-priority__list {
	list-style: none;
	margin: 0;
	padding: 0;
	display: flex;
	flex-direction: column;
	min-height: 44px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	overflow: hidden;
}

.group-priority__item {
	display: flex;
	align-items: center;
	gap: 8px;
	padding: 8px 12px;
	border-bottom: 1px solid var(--color-border);
	background: var(--color-main-background);
	cursor: grab;
	user-select: none;
}

.group-priority__item--inactive .group-priority__label {
	color: var(--color-text-maxcontrast);
}

.group-priority__position,
.group-priority__label {
	font-weight: 600;
}

.group-priority__divider {
	display: flex;
	align-items: center;
	gap: 8px;
	margin: 12px 0 4px;
	color: var(--color-text-maxcontrast);
	font-size: var(--font-size-small, 13px);
}

.group-priority__divider::after {
	content: '';
	flex: 1;
	border-top: 1px solid var(--color-border);
}

.group-priority__save {
	margin-top: 16px;
}

.group-priority__item:last-child {
	border-bottom: 0;
}

.group-priority__item:active {
	cursor: grabbing;
}

.group-priority__item--stale {
	opacity: 0.7;
	border-inline-start: 3px solid var(--color-warning, #c93);
}

.group-priority__label {
	flex: 1;
}

.group-priority__text {
	flex: 1 1 auto;
	min-width: 0;
	display: flex;
	flex-direction: column;
	gap: 2px;
}

.group-priority__dashboard {
	font-size: var(--font-size-small, 13px);
	color: var(--color-text-maxcontrast);
	line-height: 1.45;
}

.group-priority__stale-affix {
	color: var(--color-warning, #c93);
	font-style: italic;
	font-size: 12px;
	margin-inline-start: 4px;
}

.group-priority__move {
	min-width: 32px;
}

.group-priority__filter {
	margin: 4px 0 8px;
}

.group-priority__empty {
	color: var(--color-text-maxcontrast);
	font-style: italic;
	padding: 12px;
	text-align: center;
}

.group-priority__status {
	color: var(--color-text-maxcontrast);
	font-style: italic;
	margin-top: 8px;
}
</style>
