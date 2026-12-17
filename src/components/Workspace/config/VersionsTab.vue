<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="launchpad-versions" data-testid="version-history">
		<div v-if="loading" class="launchpad-versions__loading">
			<NcLoadingIcon :size="32" />
		</div>

		<p
			v-else-if="error"
			class="launchpad-versions__error"
			role="alert"
			data-testid="version-error">
			{{ error }}
		</p>

		<p v-else-if="!modeSupported" data-testid="version-unsupported">
			{{
				t(
					'launchpad',
					'This dashboard is stored in a way that does not keep versions.',
				)
			}}
		</p>

		<template v-else>
			<p class="launchpad-versions__intro">
				{{
					t(
						'launchpad',
						'Every saved version of this dashboard. One version is published; newer work is a draft until you publish it. Restoring an older version makes a draft of it.',
					)
				}}
			</p>

			<p v-if="sortedVersions.length === 0">
				{{ t('launchpad', 'No versions saved yet.') }}
			</p>
			<table v-else class="launchpad-versions__table">
				<thead>
					<tr>
						<th v-for="heading in headings" :key="heading" scope="col">
							{{ heading }}
						</th>
						<th v-if="canView" scope="col">
							<span class="hidden-visually">{{
								t('launchpad', 'View')
							}}</span>
						</th>
					</tr>
				</thead>
				<tbody>
					<tr
						v-for="version in sortedVersions"
						:key="version.versionNumber"
						class="launchpad-versions__row"
						:class="{
							'launchpad-versions__row--selected':
								selected
								&& selected.versionNumber === version.versionNumber,
						}"
						:aria-selected="
							selected
							&& selected.versionNumber === version.versionNumber
								? 'true'
								: 'false'
						"
						tabindex="0"
						data-testid="version-row"
						@click="select(version)"
						@keydown.enter="select(version)">
						<td>{{ whenText(version.createdAt) }}</td>
						<td>{{ version.createdByName || version.createdBy }}</td>
						<td>{{ noteLabel(version.note) }}</td>
						<td
							class="launchpad-versions__status"
							data-testid="version-status">
							<span
								v-if="stateOf(version) === 'published'"
								class="launchpad-versions__badge launchpad-versions__badge--published"
								data-testid="version-published">
								{{ t('launchpad', 'Published') }}
							</span>
							<span
								v-else-if="
									stateOf(version) === 'draft'
									|| stateOf(version) === 'scheduled'
								"
								class="launchpad-versions__badge launchpad-versions__badge--draft"
								data-testid="version-draft">
								{{ t('launchpad', 'Draft') }}
							</span>
							<span
								v-if="goesLive(version)"
								class="launchpad-versions__badge launchpad-versions__badge--scheduled"
								data-testid="version-goes-live">
								{{
									t('launchpad', 'Goes live {when}', {
										when: goesLive(version),
									})
								}}
							</span>
						</td>
						<td v-if="canView" class="launchpad-versions__view">
							<NcButton
								variant="secondary"
								data-testid="version-view"
								@click="$emit('view', version.versionNumber)">
								{{ t('launchpad', 'View') }}
							</NcButton>
						</td>
					</tr>
				</tbody>
			</table>

			<!-- The chosen older version and what restoring it does (LpVersions). -->
			<div
				v-if="selected && selected.versionNumber !== currentNumber"
				class="launchpad-versions__preview"
				data-testid="version-preview">
				<!-- A fixed sketch of a dashboard as LpVersions draws it; the tinted
				     block stands for what restoring changes. -->
				<span class="launchpad-versions__thumb" aria-hidden="true">
					<span
						class="launchpad-versions__block launchpad-versions__block--wide" />
					<span
						class="launchpad-versions__block launchpad-versions__block--two launchpad-versions__block--tall" />
					<span
						class="launchpad-versions__block launchpad-versions__block--tall" />
					<span class="launchpad-versions__block" />
					<span
						class="launchpad-versions__block launchpad-versions__block--two launchpad-versions__block--change" />
					<span
						class="launchpad-versions__block launchpad-versions__block--wide launchpad-versions__block--low" />
				</span>
				<span class="launchpad-versions__preview-text">
					<strong>{{
						t('launchpad', 'Version of {date}', {
							date: whenText(selected.createdAt),
						})
					}}</strong>
					<span>
						{{ selected.note ? noteLabel(selected.note) + '. ' : ''
						}}{{
							t(
								'launchpad',
								'Restoring makes a draft of it: colleagues see the published version until you publish. The current draft stays in this list.',
							)
						}}
					</span>
				</span>
			</div>

			<div class="launchpad-versions__save">
				<NcTextField
					v-model="note"
					:label="t('launchpad', 'Note for this version (optional)')" />
				<!-- #3495: the one action of an empty tab reads as a button. -->
				<NcButton
					variant="secondary"
					:disabled="saving"
					data-testid="version-save"
					@click="saveVersion">
					{{ t('launchpad', 'Save this version now') }}
				</NcButton>
			</div>

			<div v-if="!actionsInFooter" class="launchpad-versions__actions">
				<NcButton
					variant="secondary"
					data-testid="version-close"
					@click="$emit('close')">
					{{ t('launchpad', 'Close') }}
				</NcButton>
				<!-- #3495: View and Restore only once there is a version to choose. -->
				<NcButton
					v-if="canView && sortedVersions.length > 0"
					variant="secondary"
					:disabled="!selected"
					data-testid="version-view-selected"
					@click="$emit('view', selected.versionNumber)">
					{{ t('launchpad', 'View this version') }}
				</NcButton>
				<NcButton
					v-if="sortedVersions.length > 0"
					variant="primary"
					:disabled="!selected || selected.versionNumber === currentNumber"
					data-testid="version-restore"
					@click="askRestore(selected)">
					<template #icon>
						<Restore :size="20" />
					</template>
					{{ t('launchpad', 'Restore this version') }}
				</NcButton>
			</div>
		</template>

		<RestoreVersionDialog
			v-if="restoreTarget !== null"
			:open="true"
			:version="restoreTarget"
			:dashboardUuid="dashboardUuid"
			:unsavedChanges="unsavedChanges"
			@confirm="confirmRestore"
			@saveFirst="saveFirst"
			@update:open="restoreTarget = null" />
	</div>
</template>

<script>
import { NcButton, NcLoadingIcon, NcTextField } from '@conduction/nextcloud-vue'
import { t } from '@nextcloud/l10n'
import Restore from 'vue-material-design-icons/Restore.vue'
import RestoreVersionDialog from '../../../dialogs/RestoreVersionDialog.vue'
import {
	NULLABLE_OBJECT_PROP,
	TEXT_PROP,
} from '../../../constants/propDefinitions.js'
import { api } from '../../../services/api.js'
import { versionMoment, versionState } from '../../../utils/publication.js'
import { readerDateLocale } from '../../../utils/readerDateLocale.js'
import { showRestored } from '../../../utils/restoredToast.js'
import { parseServerStamp } from '../../../utils/serverStamp.js'

/**
 * VersionsTab: the Versions tab of the dashboard settings (board LpVersions):
 * the saved versions of one dashboard, newest first, with "Save this version
 * now" and a confirmed restore. After a restore the list is read again, so
 * the `pre-restore` version that makes the restore reversible shows at the
 * top, and `restored` tells the page to reload.
 *
 * @spec openspec/specs/dashboard-versioning/spec.md
 */
export default {
	name: 'VersionsTab',

	components: {
		NcButton,
		NcLoadingIcon,
		NcTextField,
		Restore,
		RestoreVersionDialog,
	},

	props: {
		dashboardUuid: TEXT_PROP,
		/** The dashboard, for its published and scheduled version. */
		dashboard: NULLABLE_OBJECT_PROP,
		/** Whether the page can show a version (View per row, View this version). */
		canView: {
			type: Boolean,
			default: false,
		},

		/**
		 * The host dialog draws Close, View this version and Restore this
		 * version in its own footer (board LpVersions), from the `footer` event.
		 */
		actionsInFooter: {
			type: Boolean,
			default: false,
		},

		/**
		 * Unsaved changes in the dashboard's open draft. Above 0 the restore
		 * question offers Save first (board LpRestoreVersion, draft variant).
		 */
		unsavedChanges: {
			type: Number,
			default: 0,
		},
	},

	emits: ['restored', 'close', 'view', 'footer', 'saveFirst'],

	/** @spec openspec/specs/dashboard-versioning/spec.md */
	data() {
		return {
			versions: [],
			modeSupported: true,
			loading: false,
			saving: false,
			error: '',
			note: '',
			restoreTarget: null,
			selectedNumber: null,
		}
	},

	computed: {
		/**
		 * The table's column headings, before the actions column.
		 *
		 * @return {string[]}
		 * @spec openspec/specs/dashboard-versioning/spec.md
		 * @spec openspec/changes/archive/2026-11-24-version-change-notes/specs/dashboard-versioning/spec.md#requirement-the-owner-sees-the-version-history-req-versui-001
		 */
		headings() {
			return [
				t('launchpad', 'When'),
				t('launchpad', 'By'),
				t('launchpad', 'What changed'),
				t('launchpad', 'Status'),
			]
		},

		/**
		 * @return {number|null} The newest version's number: the current one.
		 * @spec openspec/specs/dashboard-versioning/spec.md
		 * @spec openspec/changes/archive/2026-11-24-version-change-notes/specs/dashboard-versioning/spec.md#requirement-the-owner-sees-the-version-history-req-versui-001
		 */
		currentNumber() {
			return this.sortedVersions.length > 0
				? this.sortedVersions[0].versionNumber
				: null
		},

		/**
		 * @return {object|null} The version picked in the list.
		 * @spec openspec/specs/dashboard-versioning/spec.md
		 */
		selected() {
			return (
				this.sortedVersions.find(
					(version) => version.versionNumber === this.selectedNumber,
				) ?? null
			)
		},

		/**
		 * @return {{count: number, canViewSelected: boolean, canRestore: boolean}} What a host footer shows.
		 * @spec openspec/specs/dashboard-versioning/spec.md
		 */
		footerState() {
			return {
				count: this.sortedVersions.length,
				canViewSelected: this.canView && this.selected !== null,
				canRestore:
					this.selected !== null
					&& this.selected.versionNumber !== this.currentNumber,
			}
		},

		/**
		 * @return {Array<object>} Versions, newest first.
		 * @spec openspec/specs/dashboard-versioning/spec.md
		 */
		sortedVersions() {
			return [...this.versions].sort(
				(a, b) => b.versionNumber - a.versionNumber,
			)
		},
	},

	watch: {
		/**
		 * A draft saved through Save first made a version: read the list again.
		 *
		 * @param {number} now The unsaved changes now.
		 * @param {number} before The unsaved changes before.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-restoring-asks-first-and-can-be-undone-req-versui-003
		 */
		unsavedChanges(now, before) {
			if (before > 0 && now === 0) {
				this.load()
			}
		},

		footerState: {
			immediate: true,
			/**
			 * Tell a host footer what to show (`actionsInFooter`).
			 *
			 * @param {object} state The footer state.
			 * @return {void}
			 * @spec openspec/specs/dashboard-versioning/spec.md
			 */
			handler(state) {
				this.$emit('footer', state)
			},
		},

		dashboardUuid: {
			immediate: true,
			/**
			 * Read the list when the tab opens and for another dashboard.
			 *
			 * @param {string} uuid The dashboard's uuid.
			 * @spec openspec/specs/dashboard-versioning/spec.md
			 * @spec openspec/specs/dashboard-versioning/spec.md
			 */
			handler(uuid) {
				if (uuid) {
					this.load()
				}
			},
		},
	},

	methods: {
		t,

		/**
		 * Read the version list.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboard-versioning/spec.md
		 */
		async load() {
			this.loading = true
			this.error = ''
			try {
				const { data } = await api.listVersions(this.dashboardUuid)
				this.versions = Array.isArray(data?.versions) ? data.versions : []
				this.modeSupported = data?.modeSupported !== false
			} catch {
				this.error = t(
					'launchpad',
					'The version history could not be loaded.',
				)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Save the dashboard as it is now, with the typed note.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboard-versioning/spec.md
		 */
		async saveVersion() {
			this.saving = true
			this.error = ''
			try {
				const note = this.note.trim() === '' ? null : this.note.trim()
				const { data } = await api.createVersion(this.dashboardUuid, note)
				if (data?.version) {
					this.versions = [data.version, ...this.versions]
				}
				this.note = ''
			} catch {
				this.error = t('launchpad', 'The version could not be saved.')
			} finally {
				this.saving = false
			}
		},

		/**
		 * Open the confirmation for one version.
		 *
		 * @param {object} version The version row.
		 * @spec openspec/specs/dashboard-versioning/spec.md
		 */
		/**
		 * Pick a version in the list.
		 *
		 * @param {object} version The version.
		 * @spec openspec/specs/dashboard-versioning/spec.md
		 */
		select(version) {
			this.selectedNumber = version.versionNumber
		},

		/**
		 * When a version was saved, as the board words it: "today 10:12",
		 * else "Friday 2 October, 16:40".
		 *
		 * @param {string} value The stamp.
		 * @return {string}
		 * @spec openspec/specs/dashboard-versioning/spec.md
		 */
		whenText(value) {
			const parsed = value ? parseServerStamp(value) : null
			if (parsed === null) {
				return value ? String(value) : ''
			}
			const locale = readerDateLocale()
			const time = parsed.toLocaleTimeString(locale, {
				hour: '2-digit',
				minute: '2-digit',
			})
			const now = new Date()
			if (parsed.toDateString() === now.toDateString()) {
				return t('launchpad', 'today {time}', { time })
			}
			const day = parsed.toLocaleDateString(locale, {
				weekday: 'long',
				day: 'numeric',
				month: 'long',
			})
			return `${day}, ${time}`
		},

		/**
		 * @param {object} version A version row.
		 * @return {'published'|'draft'|'scheduled'|'history'} Its state.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-the-owner-sees-the-version-history-req-versui-001
		 */
		stateOf(version) {
			return versionState(version, this.dashboard, this.currentNumber)
		},

		/**
		 * @param {object} version A version row.
		 * @return {string} When a scheduled draft goes live, or empty.
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-the-owner-sees-the-version-history-req-versui-001
		 */
		goesLive(version) {
			if (this.stateOf(version) !== 'scheduled') {
				return ''
			}
			const at =
				version.publishAt
				?? this.dashboard?.scheduledVersion?.publishAt
				?? this.dashboard?.publishAt
			return versionMoment(at)
		},

		/**
		 * Show the version picked in the list (a host footer's View this version).
		 *
		 * @return {void}
		 * @spec openspec/specs/dashboard-versioning/spec.md
		 */
		viewSelected() {
			if (this.selected) {
				this.$emit('view', this.selected.versionNumber)
			}
		},

		/**
		 * Ask to restore the version picked in the list (a host footer's Restore this version).
		 *
		 * @return {void}
		 * @spec openspec/specs/dashboard-versioning/spec.md
		 */
		restoreSelected() {
			if (this.selected) {
				this.askRestore(this.selected)
			}
		},

		askRestore(version) {
			this.restoreTarget = version
		},

		/**
		 * Restore the chosen version, read the list again and tell the page.
		 *
		 * @param {{keptAs?: (number|null)}} [answer] The dialog's answer: the version the current layout stays as.
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboard-versioning/spec.md
		 */
		async confirmRestore({ keptAs = null } = {}) {
			const target = this.restoreTarget
			this.restoreTarget = null
			if (!target) {
				return
			}
			if (!(await this.restore(target.versionNumber))) {
				return
			}
			showRestored(target.versionNumber, keptAs, (previous) =>
				this.undoRestore(previous),
			)
			this.$emit('restored', target)
			await this.load()
		},

		/**
		 * Restore one version; a refusal says so in the tab.
		 *
		 * @param {number} versionNumber The version.
		 * @return {Promise<boolean>} Whether it was restored.
		 * @spec openspec/specs/dashboard-versioning/spec.md
		 */
		async restore(versionNumber) {
			try {
				await api.restoreVersion(this.dashboardUuid, versionNumber)
				return true
			} catch {
				this.error = t('launchpad', 'The version could not be restored.')
				return false
			}
		},

		/**
		 * Undo in the message after a restore: restore the version that holds
		 * the layout from before it.
		 *
		 * @param {number} previous The version the earlier layout was kept as.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-restoring-asks-first-and-can-be-undone-req-versui-003
		 */
		async undoRestore(previous) {
			if (!(await this.restore(previous))) {
				return
			}
			this.$emit('restored', { versionNumber: previous })
			await this.load()
		},

		/**
		 * Save first: the page stores the draft; the question closes, and the
		 * version can be restored afterwards.
		 *
		 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-restoring-asks-first-and-can-be-undone-req-versui-003
		 */
		saveFirst() {
			this.restoreTarget = null
			this.$emit('saveFirst')
		},

		/**
		 * Show a stored `Y-m-d H:i:s` timestamp in the viewer's locale.
		 *
		 * @param {string} value Timestamp from the server.
		 * @return {string} Formatted date and time, or the raw value.
		 * @spec openspec/specs/dashboard-versioning/spec.md
		 */
		formatDate(value) {
			if (!value) {
				return ''
			}
			const parsed = parseServerStamp(value)
			if (parsed === null) {
				return String(value)
			}
			return parsed.toLocaleString(undefined, {
				dateStyle: 'medium',
				timeStyle: 'short',
			})
		},

		/**
		 * The note column; the automatic safety copy gets a readable label.
		 *
		 * @param {string|null} note Stored note.
		 * @return {string} Text for the note column.
		 * @spec openspec/specs/dashboard-versioning/spec.md
		 */
		noteLabel(note) {
			if (note === 'pre-restore') {
				return t('launchpad', 'Saved automatically before a restore')
			}
			return note ?? ''
		},
	},
}
</script>

<style scoped>
.launchpad-versions {
	display: flex;
	flex-direction: column;
	gap: 16px;
}

.launchpad-versions__save {
	display: flex;
	gap: 8px;
	align-items: flex-end;
}

/* The button keeps its whole label ("Deze versie nu opslaan" was cut to
   "Deze versie nu..."); the note field takes the room that is left. */
.launchpad-versions__save > :deep(.button-vue) {
	flex: none;
}

.launchpad-versions__table {
	width: 100%;
	border-collapse: collapse;
	/* LpVersions sets the table solid (1.2), so a row with the Current
	   version pill is 46px as drawn. */
	line-height: 1.2;
}

/* The table, the chosen row and the preview as LpVersions draws them. */
.launchpad-versions__intro {
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-size: 14px;
}

.launchpad-versions__table th {
	padding: 10px 12px;
	border-bottom: 1px solid var(--color-border);
	color: var(--color-text-maxcontrast);
	font-size: 13px;
	font-weight: 600;
	text-align: start;
	white-space: nowrap;
}

.launchpad-versions__table td {
	padding: 12px;
	border-bottom: 1px solid var(--color-border);
	font-size: 14px;
	text-align: start;
	vertical-align: middle;
}

.launchpad-versions__row {
	cursor: pointer;
}

.launchpad-versions__row:hover,
.launchpad-versions__row:focus-visible {
	background: var(--color-background-hover);
}

.launchpad-versions__row--selected,
.launchpad-versions__row--selected:hover {
	background: var(--color-primary-element-light);
}

.launchpad-versions__badge {
	display: flex;
	width: fit-content;
	align-items: center;
	margin: 2px 0;
	padding: 3px 10px;
	border-radius: 12px;
	font-size: 13px;
	font-weight: 600;
	white-space: nowrap;
}

.launchpad-versions__status {
	text-align: start;
}

.launchpad-versions__badge--published {
	background: var(
		--color-success-light,
		color-mix(in srgb, var(--color-success) 14%, transparent)
	);
	color: var(--color-success-text, var(--color-success));
}

.launchpad-versions__badge--draft {
	background: color-mix(in srgb, var(--color-warning) 18%, transparent);
	color: var(--color-warning-text, var(--color-main-text));
}

.launchpad-versions__badge--scheduled {
	background: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
}

.launchpad-versions__preview {
	display: flex;
	gap: 16px;
	align-items: flex-start;
	padding: 14px;
	border-radius: 10px;
	background: var(--sc-work-ground, var(--color-background-hover));
}

.launchpad-versions__thumb {
	display: grid;
	box-sizing: content-box;
	flex: 0 0 220px;
	grid-template-columns: repeat(3, 1fr);
	gap: 6px;
	padding: 10px;
	border: 1px solid var(--sc-work-line, var(--color-border));
	border-radius: 8px;
	background: var(--color-main-background);
}

.launchpad-versions__block {
	height: 34px;
	border-radius: 4px;
	background: var(--sc-primary-light, var(--color-primary-element-light));
}

.launchpad-versions__block--wide {
	grid-column: span 3;
	height: 30px;
}

.launchpad-versions__block--two {
	grid-column: span 2;
}

.launchpad-versions__block--tall {
	height: 40px;
}

.launchpad-versions__block--low {
	height: 24px;
}

.launchpad-versions__block--change {
	background: var(--color-error-light, #fcedec);
}

.launchpad-versions__preview-text {
	display: flex;
	flex-direction: column;
	gap: 6px;
	font-size: 14px;
	line-height: 1.5;
}

.launchpad-versions__view {
	text-align: end;
}

.launchpad-versions__actions {
	display: flex;
	gap: 8px;
	justify-content: flex-end;
}

.launchpad-versions__error {
	color: var(--color-error-text);
}
</style>
