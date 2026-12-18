<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="kiosk-tab" data-testid="kiosk-tab">
		<!-- Board LpAdminKiosk (REQ-KIOSK-008, REQ-ADM-037): three cards, the
		     switch with its Save, the playlists and the screen links. -->
		<CnSettingsSection
			:name="t('launchpad', 'Screen display')"
			:description="
				t(
					'launchpad',
					'A kiosk link shows a dashboard on a screen without logging in. People who may share a dashboard make a screen link on the Sharing tab of that dashboard.',
				)
			"
			data-testid="kiosk-screen-display-card">
			<!-- REQ-KIOSK-007: held until the card's Save (REQ-ASET-008). -->
			<NcCheckboxRadioSwitch
				type="switch"
				:modelValue="screenLinksAllowed"
				:disabled="savingSwitch"
				data-testid="kiosk-screen-links-allowed"
				@update:modelValue="screenLinksAllowed = $event === true">
				{{ t('launchpad', 'Allow showing dashboards on a screen') }}
			</NcCheckboxRadioSwitch>
			<p class="kiosk-tab__hint">
				{{
					t(
						'launchpad',
						'Off: every kiosk link and screen link stops at once. The lists below stay.',
					)
				}}
			</p>
			<AdminCardSave
				testid="kiosk-screen-display-save"
				:disabled="savingSwitch"
				@save="saveScreenLinksAllowed" />
		</CnSettingsSection>

		<p v-if="error" class="kiosk-tab__error" role="alert">
			{{ error }}
		</p>

		<CnSettingsSection
			:name="t('launchpad', 'Playlists')"
			:description="
				t(
					'launchpad',
					'A playlist shows dashboards one after another on one screen. Set the order, the time per dashboard, the transition and the refresh per playlist.',
				)
			"
			data-testid="kiosk-playlists-card">
			<p
				v-if="!store.loading && playlists.length === 0"
				class="kiosk-tab__empty">
				{{ t('launchpad', 'No playlists yet.') }}
			</p>
			<table
				v-else
				class="kiosk-tab__table"
				data-testid="kiosk-playlists-table">
				<thead>
					<tr>
						<th scope="col">
							{{ t('launchpad', 'Name') }}
						</th>
						<th scope="col">
							{{ t('launchpad', 'Dashboards') }}
						</th>
						<th scope="col">
							{{ t('launchpad', 'Transition') }}
						</th>
						<th scope="col">
							{{ t('launchpad', 'Refresh') }}
						</th>
						<th scope="col">
							{{ t('launchpad', 'Link') }}
						</th>
						<th scope="col">
							<span class="hidden-visually">{{
								t('launchpad', 'Actions')
							}}</span>
						</th>
					</tr>
				</thead>
				<tbody>
					<tr
						v-for="playlist in playlists"
						:key="playlist.id"
						data-testid="kiosk-row">
						<td class="kiosk-tab__name">
							{{ playlist.name }}
						</td>
						<td data-testid="kiosk-row-dashboards">
							{{ entryTitles(playlist) }}
						</td>
						<td data-testid="kiosk-row-transition">
							{{
								transitionLabel(
									playlist.transition || DEFAULT_TRANSITION,
								)
							}}
						</td>
						<td data-testid="kiosk-row-refresh">
							{{
								refreshLabel(
									playlist.refreshSeconds || DEFAULT_REFRESH,
								)
							}}
						</td>
						<td>
							<div class="kiosk-tab__link-cell">
								<code
									class="kiosk-tab__link"
									:title="linkFor(playlist)"
									>{{ shortLinkFor(playlist) }}</code
								>
								<NcButton
									variant="tertiary"
									:aria-label="
										t('launchpad', 'Copy the link to {name}', {
											name: playlist.name,
										})
									"
									data-testid="kiosk-copy"
									@click="copyLink(playlist)">
									{{ t('launchpad', 'Copy') }}
								</NcButton>
							</div>
						</td>
						<td>
							<div class="kiosk-tab__actions">
								<NcButton
									variant="secondary"
									data-testid="kiosk-edit"
									@click="openForm(playlist)">
									{{ t('launchpad', 'Edit') }}
								</NcButton>
								<NcButton
									variant="secondary"
									class="kiosk-tab__revoke"
									data-testid="kiosk-revoke"
									@click="revokeTarget = playlist">
									{{ t('launchpad', 'Revoke') }}
								</NcButton>
							</div>
						</td>
					</tr>
				</tbody>
			</table>
			<div class="kiosk-tab__foot">
				<NcButton
					variant="primary"
					data-testid="kiosk-new"
					@click="openForm(null)">
					{{ t('launchpad', 'New playlist') }}
				</NcButton>
			</div>
		</CnSettingsSection>

		<CnSettingsSection
			:name="t('launchpad', 'Screen links')"
			:description="
				t(
					'launchpad',
					'One dashboard on a screen, made from the dashboard itself. An administrator can revoke any screen link; editing happens on the dashboard.',
				)
			"
			data-testid="kiosk-screen-links-card">
			<p
				v-if="!store.loading && screenLinks.length === 0"
				class="kiosk-tab__empty"
				data-testid="kiosk-screen-links-empty">
				{{ t('launchpad', 'No screen links yet.') }}
			</p>
			<table
				v-else
				class="kiosk-tab__table"
				data-testid="kiosk-screen-links-table">
				<thead>
					<tr>
						<th scope="col">
							{{ t('launchpad', 'Dashboard') }}
						</th>
						<th scope="col">
							{{ t('launchpad', 'Made by') }}
						</th>
						<th scope="col">
							{{ t('launchpad', 'Since') }}
						</th>
						<th scope="col">
							{{ t('launchpad', 'Link') }}
						</th>
						<th scope="col">
							<span class="hidden-visually">{{
								t('launchpad', 'Actions')
							}}</span>
						</th>
					</tr>
				</thead>
				<tbody>
					<tr
						v-for="playlist in screenLinks"
						:key="playlist.id"
						data-testid="kiosk-screen-link-row">
						<td class="kiosk-tab__name">
							{{ dashboardTitle(playlist) }}
						</td>
						<td data-testid="kiosk-screen-link-maker">
							{{ playlist.createdByName || playlist.createdBy || '' }}
						</td>
						<td>{{ sinceLabel(playlist.createdAt) }}</td>
						<td>
							<div class="kiosk-tab__link-cell">
								<code
									class="kiosk-tab__link"
									:title="linkFor(playlist)"
									>{{ shortLinkFor(playlist) }}</code
								>
								<NcButton
									variant="tertiary"
									:aria-label="
										t('launchpad', 'Copy the link to {name}', {
											name: dashboardTitle(playlist),
										})
									"
									data-testid="kiosk-copy"
									@click="copyLink(playlist)">
									{{ t('launchpad', 'Copy') }}
								</NcButton>
							</div>
						</td>
						<td>
							<div class="kiosk-tab__actions">
								<NcButton
									variant="secondary"
									class="kiosk-tab__revoke"
									data-testid="kiosk-revoke"
									@click="revokeTarget = playlist">
									{{ t('launchpad', 'Revoke') }}
								</NcButton>
							</div>
						</td>
					</tr>
				</tbody>
			</table>
			<p class="kiosk-tab__hint">
				{{
					t(
						'launchpad',
						'Revoke asks first. After that the link shows an empty page and the owner can make a new one.',
					)
				}}
			</p>
		</CnSettingsSection>

		<KioskPlaylistDialog
			:open="formOpen"
			:playlist="editing"
			:dashboards="dashboards"
			@update:open="formOpen = $event"
			@save="savePlaylist" />

		<CnConfirmDialog
			v-if="revokeTarget !== null"
			:dialogTitle="t('launchpad', 'Revoke this playlist?')"
			:message="
				t(
					'launchpad',
					'Screens showing {name} stop at their next check, and the link stops working for good.',
					{ name: revokeTarget.name ?? '' },
				)
			"
			:confirmLabel="t('launchpad', 'Revoke')"
			variant="error"
			@confirm="revoke"
			@close="revokeTarget = null" />
	</div>
</template>

<script>
import {
	CnConfirmDialog,
	CnSettingsSection,
	NcButton,
	NcCheckboxRadioSwitch,
} from '@conduction/nextcloud-vue'
import { showSuccess } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import KioskPlaylistDialog, {
	DEFAULT_REFRESH,
	DEFAULT_TRANSITION,
	refreshLabel,
	transitionLabel,
} from '../../../dialogs/KioskPlaylistDialog.vue'
import AdminCardSave from '../AdminCardSave.vue'
import { api } from '../../../services/api.js'
import { useKioskPlaylistStore } from '../../../stores/kioskPlaylists.js'

/**
 * KioskTab: Beheer ▸ Kiosk. Lists kiosk playlists with their public link,
 * and creates, edits and revokes them through the existing playlist
 * endpoints (KioskController, owner-or-admin per dashboard).
 *
 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
 */
export default {
	name: 'KioskTab',

	components: {
		AdminCardSave,
		CnSettingsSection,
		KioskPlaylistDialog,
		NcButton,
		NcCheckboxRadioSwitch,
		CnConfirmDialog,
	},

	/** @spec openspec/specs/dashboard-kiosk-mode/spec.md */
	inject: {
		launchpadTabCount: { default: null },
	},

	/** @spec openspec/specs/dashboard-kiosk-mode/spec.md */
	setup() {
		return {
			store: useKioskPlaylistStore(),
			DEFAULT_REFRESH,
			DEFAULT_TRANSITION,
		}
	},

	data() {
		return {
			dashboards: [],
			formOpen: false,
			editing: null,
			revokeTarget: null,
			error: '',
			screenLinksAllowed: true,
			savingSwitch: false,
			playlistsLoaded: false,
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
			return this.playlistsLoaded ? this.playlists.length : null
		},

		/**
		 * The playlists made on the Kiosk tab (REQ-KIOSK-008).
		 *
		 * @return {object[]}
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
		 */
		playlists() {
			return this.store.playlists.filter((p) => !this.isScreenLink(p))
		},

		/**
		 * The screen links, each made from one dashboard (REQ-KIOSK-008).
		 *
		 * @return {object[]}
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
		 */
		screenLinks() {
			return this.store.playlists.filter((p) => this.isScreenLink(p))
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
				this.launchpadTabCount('kiosk', count)
			}
		},
	},

	/** @spec openspec/specs/dashboard-kiosk-mode/spec.md */
	async mounted() {
		this.loadSwitch()
		try {
			await this.store.fetchPlaylists()
			this.playlistsLoaded = true
			const { data } = await api.getVisibleDashboards()
			this.dashboards = Array.isArray(data) ? data : (data?.items ?? [])
		} catch {
			this.error = t('launchpad', 'The playlists could not be loaded.')
		}
	},

	methods: {
		t,
		refreshLabel,
		transitionLabel,

		/**
		 * The titles of a playlist's dashboards in playing order, joined by
		 * " · "; a deleted dashboard is named as such, never by its uuid.
		 *
		 * @param {object} playlist Playlist row.
		 * @return {string}
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
		 */
		entryTitles(playlist) {
			return (playlist.entries || [])
				.map(
					(entry) =>
						entry.title
						|| this.dashboards.find(
							(d) => d.uuid === entry.dashboardUuid,
						)?.name
						|| t('launchpad', 'Deleted dashboard'),
				)
				.join(' · ')
		},

		/**
		 * The date a screen link was made, in the reader's locale.
		 *
		 * @param {string|null} createdAt The stored timestamp.
		 * @return {string} "12 October", with the year when it is not this year.
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
		 */
		sinceLabel(createdAt) {
			const date = createdAt
				? new Date(String(createdAt).replace(' ', 'T'))
				: null
			if (!date || Number.isNaN(date.getTime())) {
				return ''
			}
			const options = { day: 'numeric', month: 'long' }
			if (date.getFullYear() !== new Date().getFullYear()) {
				options.year = 'numeric'
			}
			return date.toLocaleDateString(undefined, options)
		},

		/**
		 * Whether a row is the screen link of one dashboard (REQ-KIOSK-008).
		 *
		 * @param {object} playlist Playlist row.
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-11-27-dashboard-show-on-a-screen/tasks.md#task-6
		 */
		isScreenLink(playlist) {
			return (
				typeof playlist?.screenDashboardUuid === 'string'
				&& playlist.screenDashboardUuid !== ''
			)
		},

		/**
		 * The title of a screen link's dashboard, or the link's own name.
		 *
		 * @param {object} playlist Screen link row.
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-27-dashboard-show-on-a-screen/tasks.md#task-6
		 */
		dashboardTitle(playlist) {
			const dashboard = this.dashboards.find(
				(d) => d.uuid === playlist.screenDashboardUuid,
			)
			return (
				playlist.entries?.[0]?.title
				|| dashboard?.name
				|| playlist.name
				|| ''
			)
		},

		/**
		 * Read the screen link switch (REQ-KIOSK-007); on when not set.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-27-dashboard-show-on-a-screen/tasks.md#task-6
		 */
		async loadSwitch() {
			try {
				const { data } = await api.getAdminSettings()
				const settings = data?.data ?? data ?? {}
				this.screenLinksAllowed = settings.screenLinksAllowed !== false
			} catch {
				this.screenLinksAllowed = true
			}
		},

		/**
		 * The Screen display card's Save: stores the switch (REQ-ASET-008).
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
		 */
		async saveScreenLinksAllowed() {
			this.savingSwitch = true
			this.error = ''
			try {
				await api.updateSharingPolicy({
					screenLinksAllowed: this.screenLinksAllowed,
				})
				showSuccess(t('launchpad', 'Saved'))
			} catch {
				this.error = t('launchpad', 'The setting could not be saved.')
			} finally {
				this.savingSwitch = false
			}
		},

		/**
		 * The public link of a playlist.
		 *
		 * @param {object} playlist Playlist row.
		 * @return {string} Absolute kiosk URL.
		 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
		 */
		linkFor(playlist) {
			return (
				window.location.origin
				+ generateUrl(
					`/apps/launchpad/kiosk/${encodeURIComponent(playlist.token)}`,
				)
			)
		},

		/**
		 * The link as the table shows it (board LpAdminKiosk): the app path and the
		 * first characters of the token, without the host. The full link stays in the
		 * tooltip and on the clipboard.
		 *
		 * @param {object} playlist Playlist row.
		 * @return {string} Short label such as "launchpad/kiosk/k7Qx…".
		 * @spec openspec/changes/kiosk-playlist-transitions/specs/dashboard-kiosk-mode/spec.md
		 */
		shortLinkFor(playlist) {
			const token = String(playlist.token || '')
			return `launchpad/kiosk/${token.length > 4 ? token.slice(0, 4) + '…' : token}`
		},

		/**
		 * Copy the link to the clipboard.
		 *
		 * @param {object} playlist Playlist row.
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
		 */
		async copyLink(playlist) {
			try {
				await navigator.clipboard.writeText(this.linkFor(playlist))
				showSuccess(t('launchpad', 'Link copied'))
			} catch {
				this.error = t(
					'launchpad',
					'The link could not be copied. Select it and copy it by hand.',
				)
			}
		},

		/**
		 * Open the form for a new or an existing playlist.
		 *
		 * @param {object|null} playlist Playlist to edit, or null.
		 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
		 */
		openForm(playlist) {
			this.editing = playlist
			this.formOpen = true
		},

		/**
		 * Create or update through the store.
		 *
		 * @param {object} body `{name, entries, refreshSeconds}`.
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
		 */
		async savePlaylist(body) {
			this.error = ''
			try {
				if (this.editing) {
					await this.store.updatePlaylist(this.editing.id, body)
				} else {
					await this.store.createPlaylist(body)
				}
				this.formOpen = false
			} catch (e) {
				this.error =
					e?.response?.status === 403
						? t(
								'launchpad',
								'You may only put dashboards you own or manage in a playlist.',
							)
						: t('launchpad', 'The playlist could not be saved.')
			}
		},

		/**
		 * Revoke the confirmed playlist.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
		 */
		async revoke() {
			const target = this.revokeTarget
			this.revokeTarget = null
			if (!target) {
				return
			}
			try {
				await this.store.revokePlaylist(target.id)
			} catch {
				this.error = t('launchpad', 'The playlist could not be revoked.')
			}
		},
	},
}
</script>

<style scoped>
.kiosk-tab__table {
	width: 100%;
	border-collapse: collapse;
}

.kiosk-tab__table th {
	padding: 8px 12px;
	background: var(--color-background-dark);
	color: var(--color-text-maxcontrast);
	font-weight: 600;
	text-align: start;
	white-space: nowrap;
}

.kiosk-tab__table td {
	padding: 8px 12px;
	border-bottom: 1px solid var(--color-border);
	vertical-align: middle;
}

.kiosk-tab__name {
	font-weight: 600;
}

.kiosk-tab__link-cell {
	display: flex;
	align-items: center;
	gap: 4px;
}

.kiosk-tab__link {
	display: inline-block;
	max-width: 18ch;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.kiosk-tab__actions {
	display: flex;
	justify-content: flex-end;
	gap: 8px;
	white-space: nowrap;
}

.kiosk-tab__revoke :deep(.button-vue__text),
.kiosk-tab__revoke {
	color: var(--color-error-text);
}

.kiosk-tab__foot {
	display: flex;
	justify-content: flex-end;
	margin-top: 16px;
}

.kiosk-tab__hint,
.kiosk-tab__empty {
	margin: 8px 0 0;
	color: var(--color-text-maxcontrast);
}

.kiosk-tab__error {
	color: var(--color-error-text);
}
</style>
