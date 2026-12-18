<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<!--
		Board LpKioskPlaylist (REQ-KIOSKUI-001): the playlist in the dialog
		shell, kicker "Kiosk", footer Cancel and Create (Save when editing).
		Four parts: the name, the order of the dashboards, the transition and
		the page refresh.
	-->
	<CnDialog
		:name="
			playlist
				? t('launchpad', 'Edit playlist')
				: t('launchpad', 'New playlist')
		"
		:kicker="t('launchpad', 'Kiosk')"
		:open="open"
		size="normal"
		data-testid="kiosk-playlist-dialog"
		@update:open="$emit('update:open', $event)">
		<div class="kiosk-playlist-form">
			<NcTextField
				v-model="name"
				:label="t('launchpad', 'Name')"
				:helperText="t('launchpad', 'The name on the Kiosk tab.')"
				data-testid="kiosk-name"
				@blur="touched = true" />

			<section
				class="kiosk-playlist-form__part"
				aria-labelledby="kiosk-playlist-order">
				<h3 id="kiosk-playlist-order" class="kiosk-playlist-form__heading">
					{{ t('launchpad', 'Order') }}
				</h3>
				<p class="kiosk-playlist-form__hint" data-testid="kiosk-order-hint">
					{{
						t(
							'launchpad',
							'Drag a row by the handle, or focus a row and use Alt with the up or down arrow. The Up and Down buttons do the same.',
						)
					}}
				</p>
				<ol class="kiosk-playlist-form__entries" data-testid="kiosk-entries">
					<li
						v-for="(entry, index) in entries"
						:key="entry.key"
						:ref="(el) => setRowRef(entry.key, el)"
						class="kiosk-playlist-form__entry"
						:class="{
							'kiosk-playlist-form__entry--dragging':
								dragIndex === index,
							'kiosk-playlist-form__entry--drop':
								dropIndex === index && dragIndex !== index,
						}"
						tabindex="0"
						:aria-label="rowLabel(entry, index)"
						data-testid="kiosk-entry"
						@keydown="onRowKeydown($event, index)"
						@dragover.prevent="onDragOver(index)"
						@drop.prevent="onDrop(index)">
						<span
							class="kiosk-playlist-form__handle"
							draggable="true"
							:title="t('launchpad', 'Drag to reorder')"
							aria-hidden="true"
							data-testid="kiosk-entry-handle"
							@dragstart="onDragStart($event, index)"
							@dragend="onDragEnd"
							>⠿</span
						>
						<span
							class="kiosk-playlist-form__position"
							data-testid="kiosk-entry-position"
							>{{ index + 1 }}</span
						>
						<NcSelect
							v-model="entry.dashboard"
							class="kiosk-playlist-form__dashboard"
							:inputLabel="
								t('launchpad', 'Dashboard {n}', { n: index + 1 })
							"
							:options="dashboardOptions"
							label="name"
							trackBy="uuid"
							:clearable="false" />
						<span class="kiosk-playlist-form__number">
							<input
								v-model.number="entry.dwellSeconds"
								type="number"
								:min="DWELL_MIN"
								:max="DWELL_MAX"
								:aria-label="dwellLabel(entry)"
								data-testid="kiosk-dwell" />
							<span
								class="kiosk-playlist-form__unit"
								aria-hidden="true"
								>{{ t('launchpad', 'seconds') }}</span
							>
						</span>
						<span class="kiosk-playlist-form__row-actions">
							<NcButton
								variant="tertiary"
								:disabled="index === 0"
								:aria-label="t('launchpad', 'Move up')"
								data-testid="kiosk-entry-up"
								@click="move(index, index - 1)">
								<template #icon>
									<ChevronUp :size="20" />
								</template>
							</NcButton>
							<NcButton
								variant="tertiary"
								:disabled="index === entries.length - 1"
								:aria-label="t('launchpad', 'Move down')"
								data-testid="kiosk-entry-down"
								@click="move(index, index + 1)">
								<template #icon>
									<ChevronDown :size="20" />
								</template>
							</NcButton>
							<NcButton
								variant="tertiary"
								:aria-label="t('launchpad', 'Remove')"
								data-testid="kiosk-entry-remove"
								@click="removeEntry(index)">
								<template #icon>
									<Delete :size="20" />
								</template>
							</NcButton>
						</span>
					</li>
				</ol>
				<p
					class="hidden-visually"
					aria-live="polite"
					data-testid="kiosk-announcement">
					{{ announcement }}
				</p>
				<div class="kiosk-playlist-form__under-list">
					<NcButton
						variant="secondary"
						data-testid="kiosk-add-entry"
						@click="addEntry">
						<template #icon>
							<Plus :size="20" />
						</template>
						{{ t('launchpad', 'Add a dashboard') }}
					</NcButton>
					<span
						class="kiosk-playlist-form__round"
						data-testid="kiosk-round"
						>{{ roundLength }}</span
					>
				</div>
			</section>

			<section class="kiosk-playlist-form__part">
				<ChoiceCards
					v-model="transition"
					:label="t('launchpad', 'Transition')"
					name="kiosk-playlist-transition"
					:options="transitionOptions"
					:columns="2"
					data-testid="kiosk-transition" />
				<p class="kiosk-playlist-form__hint">
					{{
						t(
							'launchpad',
							'Whoever set reduced motion always gets Instant.',
						)
					}}
				</p>
			</section>

			<section class="kiosk-playlist-form__part">
				<div class="kiosk-playlist-form__refresh">
					<div class="kiosk-playlist-form__refresh-column">
						<NcSelect
							v-model="refreshOption"
							:inputLabel="t('launchpad', 'Page refresh')"
							:options="refreshOptions"
							label="label"
							trackBy="value"
							:clearable="false"
							data-testid="kiosk-refresh" />
						<p class="kiosk-playlist-form__hint">
							{{
								t(
									'launchpad',
									"The screen re-reads the visible dashboard's data and applies changes to the playlist.",
								)
							}}
						</p>
					</div>
					<div class="kiosk-playlist-form__refresh-column">
						<span
							class="kiosk-playlist-form__preload"
							data-testid="kiosk-preload">
							{{ t('launchpad', 'Next dashboard: preloaded') }}
						</span>
						<p class="kiosk-playlist-form__hint">
							{{
								t(
									'launchpad',
									'The screen loads the next dashboard with its widgets while the current one is still showing, so the switch has no loading moment.',
								)
							}}
						</p>
					</div>
				</div>
			</section>

			<p
				v-if="shownProblem"
				class="kiosk-playlist-form__problem"
				role="alert"
				data-testid="kiosk-problem">
				{{ shownProblem }}
			</p>
		</div>
		<template #actions>
			<NcButton
				variant="secondary"
				data-cn-dialog-cancel
				@click="$emit('update:open', false)">
				{{ t('launchpad', 'Cancel') }}
			</NcButton>
			<NcButton
				variant="primary"
				:disabled="problem !== ''"
				data-testid="kiosk-save"
				@click="save">
				{{ playlist ? t('launchpad', 'Save') : t('launchpad', 'Create') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog, NcButton, NcSelect, NcTextField } from '@conduction/nextcloud-vue'
import { n, t } from '@nextcloud/l10n'
import ChevronDown from 'vue-material-design-icons/ChevronDown.vue'
import ChevronUp from 'vue-material-design-icons/ChevronUp.vue'
import Delete from 'vue-material-design-icons/Delete.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import ChoiceCards from '../components/ChoiceCards.vue'
import {
	LIST_PROP,
	NULLABLE_OBJECT_PROP,
	REQUIRED_FLAG_PROP,
} from '../constants/propDefinitions.js'

/** Limits enforced by KioskService (DWELL_MIN/MAX, REFRESH_MIN/MAX). */
export const DWELL_MIN = 10
export const DWELL_MAX = 86400
export const REFRESH_MIN = 30
export const REFRESH_MAX = 86400

/** The transitions of REQ-KIOSK-010, in the board's order; a new playlist fades. */
export const TRANSITIONS = ['instant', 'fade', 'scroll', 'build']
export const DEFAULT_TRANSITION = 'fade'

/** The page refresh choices, in seconds (REQ-KIOSKUI-001). */
export const REFRESH_CHOICES = [60, 300, 600, 1800, 3600]
export const DEFAULT_REFRESH = 300

let nextKey = 0

/**
 * The label of a page refresh interval.
 *
 * @param {number} seconds The interval.
 * @return {string} "Every minute", "Every 5 minutes", "Every hour", or the seconds for an odd value.
 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-2
 */
export function refreshLabel(seconds) {
	if (seconds === 3600) {
		return t('launchpad', 'Every hour')
	}
	if (seconds % 60 === 0) {
		return n('launchpad', 'Every minute', 'Every %n minutes', seconds / 60)
	}
	return n('launchpad', 'Every %n second', 'Every %n seconds', seconds)
}

/**
 * The name of a transition, as the dialog's cards and the Kiosk tab show it.
 *
 * @param {string} value One of TRANSITIONS.
 * @return {string} "Instant", "Fade", "Scroll" or "Build"; an unknown value as given.
 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
 */
export function transitionLabel(value) {
	const labels = {
		instant: t('launchpad', 'Instant'),
		fade: t('launchpad', 'Fade'),
		scroll: t('launchpad', 'Scroll'),
		build: t('launchpad', 'Build'),
	}
	return labels[value] ?? String(value ?? '')
}

/**
 * The length of one round of the playlist.
 *
 * @param {number} total Seconds of all entries together.
 * @return {string} "One round takes 2 minutes and 10 seconds".
 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-2
 */
export function roundLengthText(total) {
	const minutes = Math.floor(total / 60)
	const seconds = total % 60
	const minutesText = n('launchpad', '%n minute', '%n minutes', minutes)
	const secondsText = n('launchpad', '%n second', '%n seconds', seconds)
	if (minutes > 0 && seconds > 0) {
		return t('launchpad', 'One round takes {minutes} and {seconds}', {
			minutes: minutesText,
			seconds: secondsText,
		})
	}
	return t('launchpad', 'One round takes {time}', {
		time: minutes > 0 ? minutesText : secondsText,
	})
}

/**
 * KioskPlaylistDialog: create or edit a kiosk playlist as board
 * LpKioskPlaylist draws it. Checks the service limits before saving so
 * the form never sends what the server would clamp. Emits `save` with
 * `{name, entries: [{dashboardUuid, dwellSeconds}], refreshSeconds,
 * transition}`, the body the playlist endpoints take.
 *
 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-2
 */
export default {
	name: 'KioskPlaylistDialog',

	components: {
		ChevronDown,
		ChevronUp,
		ChoiceCards,
		CnDialog,
		Delete,
		NcButton,
		NcSelect,
		NcTextField,
		Plus,
	},

	props: {
		open: REQUIRED_FLAG_PROP,

		/** Playlist to edit, or null for a new one. */
		playlist: NULLABLE_OBJECT_PROP,

		/** Dashboards to choose from (`uuid`, `name`). */
		dashboards: LIST_PROP,
	},

	emits: ['update:open', 'save'],

	/** @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-2 */
	data() {
		return {
			DWELL_MIN,
			DWELL_MAX,
			name: '',
			entries: [],
			refreshSeconds: DEFAULT_REFRESH,
			transition: DEFAULT_TRANSITION,
			announcement: '',
			dragIndex: null,
			dropIndex: null,
			touched: false,
		}
	},

	computed: {
		/**
		 * @return {Array<object>} Dashboards offered in the picker.
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-2
		 */
		dashboardOptions() {
			return this.dashboards.filter((d) => d?.uuid)
		},

		/**
		 * @return {Array<object>} The four transition cards.
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-2
		 */
		transitionOptions() {
			return [
				{
					value: 'instant',
					label: transitionLabel('instant'),
					hint: t(
						'launchpad',
						'The next dashboard replaces this one at once.',
					),
				},
				{
					value: 'fade',
					label: transitionLabel('fade'),
					hint: t(
						'launchpad',
						'The page cross-fades to the next dashboard.',
					),
				},
				{
					value: 'scroll',
					label: transitionLabel('scroll'),
					hint: t(
						'launchpad',
						'The next dashboard slides in from the right.',
					),
				},
				{
					value: 'build',
					label: transitionLabel('build'),
					hint: t(
						'launchpad',
						'The widgets fade out and in one after another.',
					),
				},
			]
		},

		/**
		 * The refresh choices, plus the edited playlist's own interval when
		 * it is not one of them, so opening and saving never changes it.
		 *
		 * @return {Array<{value: number, label: string}>} The options.
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-2
		 */
		refreshOptions() {
			const values = REFRESH_CHOICES.includes(this.refreshSeconds)
				? REFRESH_CHOICES
				: [...REFRESH_CHOICES, this.refreshSeconds].sort((a, b) => a - b)
			return values.map((value) => ({ value, label: refreshLabel(value) }))
		},

		refreshOption: {
			/**
			 * @return {object} The chosen refresh option.
			 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-2
			 */
			get() {
				return this.refreshOptions.find(
					(o) => o.value === this.refreshSeconds,
				)
			},

			/**
			 * @param {object} option The chosen option.
			 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-2
			 */
			set(option) {
				this.refreshSeconds = Number(option?.value ?? DEFAULT_REFRESH)
			},
		},

		/**
		 * @return {string} How long one round of the playlist takes.
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-2
		 */
		roundLength() {
			const total = this.entries.reduce(
				(sum, e) => sum + Math.max(DWELL_MIN, Number(e.dwellSeconds) || 0),
				0,
			)
			return roundLengthText(total)
		},

		/**
		 * The problem as the form shows it: nothing on a form nobody filled in
		 * yet; once a name is typed or the name field was left, the problem
		 * itself. Create stays disabled on `problem` either way (#3466).
		 *
		 * @return {string}
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-2
		 */
		shownProblem() {
			return this.touched || this.name.trim() !== '' ? this.problem : ''
		},

		/**
		 * @return {string} Why the form cannot be saved, or empty.
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-2
		 */
		problem() {
			if (this.name.trim() === '') {
				return t('launchpad', 'Give the playlist a name.')
			}
			if (
				this.entries.length === 0
				|| this.entries.some((e) => !e.dashboard?.uuid)
			) {
				return t('launchpad', 'Choose a dashboard for every row.')
			}
			if (
				this.entries.some(
					(e) =>
						!(
							Number(e.dwellSeconds) >= DWELL_MIN
							&& Number(e.dwellSeconds) <= DWELL_MAX
						),
				)
			) {
				return t(
					'launchpad',
					'Each dashboard stays on screen for at least {min} seconds.',
					{ min: DWELL_MIN },
				)
			}
			if (!(
				this.refreshSeconds >= REFRESH_MIN
				&& this.refreshSeconds <= REFRESH_MAX
			)) {
				return t(
					'launchpad',
					'Check for changes no more often than every {min} seconds.',
					{ min: REFRESH_MIN },
				)
			}
			return ''
		},
	},

	watch: {
		open: {
			immediate: true,
			/**
			 * Reset the form each time it opens.
			 *
			 * @param {boolean} isOpen New open state.
			 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-2
			 */
			handler(isOpen) {
				if (isOpen) {
					this.reset()
				}
			},
		},
	},

	/**
	 * The rows' elements by key, outside the reactive state.
	 *
	 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-2
	 */
	created() {
		this.rowRefs = {}
	},

	methods: {
		t,

		/**
		 * Fill the form from the playlist being edited, or empty it. A row
		 * whose dashboard is not offered shows its title from the API, never
		 * its uuid.
		 *
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-2
		 */
		reset() {
			this.touched = false
			this.name = this.playlist?.name ?? ''
			this.refreshSeconds = Number(
				this.playlist?.refreshSeconds ?? DEFAULT_REFRESH,
			)
			this.transition = TRANSITIONS.includes(this.playlist?.transition)
				? this.playlist.transition
				: DEFAULT_TRANSITION
			this.announcement = ''
			const source = Array.isArray(this.playlist?.entries)
				? this.playlist.entries
				: []
			this.entries = source.map((e) => ({
				key: nextKey++,
				dashboard: this.dashboardOptions.find(
					(d) => d.uuid === e.dashboardUuid,
				) ?? {
					uuid: e.dashboardUuid,
					name: e.title ?? t('launchpad', 'Deleted dashboard'),
				},
				dwellSeconds: e.dwellSeconds,
			}))
			if (this.entries.length === 0) {
				this.addEntry()
			}
		},

		/**
		 * The accessible name of a row: its position and dashboard.
		 *
		 * @param {object} entry The row.
		 * @param {number} index Its index.
		 * @return {string} "2 of 4: Kantine".
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-2
		 */
		rowLabel(entry, index) {
			return t('launchpad', '{position} of {count}: {title}', {
				position: index + 1,
				count: this.entries.length,
				title: entry.dashboard?.name ?? '',
			})
		},

		/**
		 * The accessible name of a row's seconds field, naming its dashboard.
		 *
		 * @param {object} entry The row.
		 * @return {string} "Seconds on screen for Kantine".
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-2
		 */
		dwellLabel(entry) {
			if (!entry.dashboard?.name) {
				return t('launchpad', 'Seconds on screen')
			}
			return t('launchpad', 'Seconds on screen for {title}', {
				title: entry.dashboard.name,
			})
		},

		/**
		 * Keep each row's element by its key, so a moved row can take the
		 * focus back at its new place.
		 *
		 * @param {number} key The row's key.
		 * @param {HTMLElement|null} el Its element, or null when it goes.
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-2
		 */
		setRowRef(key, el) {
			if (el) {
				this.rowRefs[key] = el
			} else {
				delete this.rowRefs[key]
			}
		},

		/**
		 * Add an empty row.
		 *
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-2
		 */
		addEntry() {
			this.entries.push({ key: nextKey++, dashboard: null, dwellSeconds: 30 })
		},

		/**
		 * Remove one row.
		 *
		 * @param {number} index Row index.
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-2
		 */
		removeEntry(index) {
			this.entries.splice(index, 1)
		},

		/**
		 * Move a row to another position, announce it and keep it focused
		 * when it had the focus.
		 *
		 * @param {number} from The row's index.
		 * @param {number} to   The index it moves to.
		 * @return {boolean} Whether it moved.
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-2
		 */
		move(from, to) {
			if (to < 0 || to >= this.entries.length || from === to) {
				return false
			}
			const [entry] = this.entries.splice(from, 1)
			this.entries.splice(to, 0, entry)
			this.announcement = t(
				'launchpad',
				'Moved to position {position} of {count}',
				{
					position: to + 1,
					count: this.entries.length,
				},
			)
			return true
		},

		/**
		 * Alt with the arrow up or down moves the focused row; it keeps the
		 * focus at its new place.
		 *
		 * @param {KeyboardEvent} event The key.
		 * @param {number} index The row's index.
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-2
		 */
		onRowKeydown(event, index) {
			if (!event.altKey || event.target !== event.currentTarget) {
				return
			}
			const to = { ArrowUp: index - 1, ArrowDown: index + 1 }[event.key]
			if (to === undefined) {
				return
			}
			event.preventDefault()
			const key = this.entries[index].key
			if (this.move(index, to)) {
				this.$nextTick(() => this.rowRefs[key]?.focus?.())
			}
		},

		/**
		 * Start dragging a row by its handle.
		 *
		 * @param {DragEvent} event The drag start.
		 * @param {number} index The row's index.
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-2
		 */
		onDragStart(event, index) {
			this.dragIndex = index
			if (event?.dataTransfer) {
				event.dataTransfer.effectAllowed = 'move'
				event.dataTransfer.setData('text/plain', String(index))
			}
		},

		/**
		 * Mark the row the dragged one would land on.
		 *
		 * @param {number} index The row under the pointer.
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-2
		 */
		onDragOver(index) {
			if (this.dragIndex !== null) {
				this.dropIndex = index
			}
		},

		/**
		 * Drop the dragged row at this row's position.
		 *
		 * @param {number} index The row it is dropped on.
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-2
		 */
		onDrop(index) {
			if (this.dragIndex !== null) {
				this.move(this.dragIndex, index)
			}
			this.onDragEnd()
		},

		/**
		 * End a drag.
		 *
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-2
		 */
		onDragEnd() {
			this.dragIndex = null
			this.dropIndex = null
		},

		/**
		 * Emit the playlist body when the form is valid.
		 *
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-2
		 */
		save() {
			if (this.problem !== '') {
				this.touched = true
				return
			}
			this.$emit('save', {
				name: this.name.trim(),
				entries: this.entries.map((e) => ({
					dashboardUuid: e.dashboard.uuid,
					dwellSeconds: Number(e.dwellSeconds),
				})),
				refreshSeconds: this.refreshSeconds,
				transition: this.transition,
			})
		},
	},
}
</script>

<style scoped>
.kiosk-playlist-form {
	display: flex;
	flex-direction: column;
	gap: 16px;
}

.kiosk-playlist-form__part {
	display: flex;
	flex-direction: column;
	gap: 8px;
}

.kiosk-playlist-form__heading {
	margin: 0;
	font-size: 16px;
	font-weight: 700;
}

/* One bordered list with divided rows, as board LpKioskPlaylist draws the order. */
.kiosk-playlist-form__entries {
	display: flex;
	flex-direction: column;
	margin: 0;
	padding: 0;
	list-style: none;
	border: 1px solid var(--color-border);
	border-radius: 8px;
	background: var(--color-main-background);
}

.kiosk-playlist-form__entry {
	display: flex;
	gap: 10px;
	align-items: center;
	padding: 8px 10px 8px 12px;
	border-bottom: 1px solid var(--color-border);
}

.kiosk-playlist-form__entry:last-child {
	border-bottom: 0;
}

.kiosk-playlist-form__entry:focus-visible {
	outline: 2px solid var(--color-primary-element);
	outline-offset: -2px;
}

.kiosk-playlist-form__entry--dragging {
	opacity: 0.5;
}

.kiosk-playlist-form__entry--drop {
	box-shadow: inset 0 2px 0 0 var(--color-primary-element);
}

.kiosk-playlist-form__handle {
	align-self: center;
	cursor: grab;
	color: var(--color-text-maxcontrast);
	user-select: none;
}

.kiosk-playlist-form__position {
	flex: none;
	display: inline-flex;
	align-items: center;
	justify-content: center;
	width: 22px;
	height: 22px;
	border-radius: 11px;
	background: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
	font-size: 13px;
	font-weight: 700;
}

.kiosk-playlist-form__dashboard {
	flex: 1 1 auto;
	min-width: 0;
	/* NcSelect keeps room above itself for its label, which this row hides. */
	margin-block-start: 0 !important;
}

.kiosk-playlist-form__dashboard :deep(.input-field__label) {
	/* The row's number names it on screen (board LpKioskPlaylist); "Dashboard n" stays for screen readers. */
	position: absolute;
	width: 1px;
	height: 1px;
	overflow: hidden;
	clip-path: inset(50%);
	white-space: nowrap;
}

.kiosk-playlist-form__number {
	display: flex;
	flex: 0 0 auto;
	gap: 8px;
	align-items: center;
}

.kiosk-playlist-form__number input {
	width: 5em;
	margin: 0;
}

.kiosk-playlist-form__unit {
	color: var(--color-text-maxcontrast);
}

.kiosk-playlist-form__row-actions {
	display: flex;
	flex: 0 0 auto;
	gap: 2px;
}

.kiosk-playlist-form__refresh {
	display: grid;
	grid-template-columns: repeat(2, minmax(0, 1fr));
	gap: 12px;
	align-items: start;
}

@media (max-width: 600px) {
	.kiosk-playlist-form__refresh {
		grid-template-columns: minmax(0, 1fr);
	}
}

.kiosk-playlist-form__refresh-column {
	display: flex;
	flex-direction: column;
	gap: 8px;
}

.kiosk-playlist-form__preload {
	font-weight: 600;
}

.kiosk-playlist-form__under-list {
	display: flex;
	flex-wrap: wrap;
	gap: 12px;
	align-items: center;
}

.kiosk-playlist-form__round,
.kiosk-playlist-form__hint {
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.kiosk-playlist-form__problem {
	color: var(--color-error-text);
}
</style>
