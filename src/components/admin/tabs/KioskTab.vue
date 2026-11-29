<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<div class="kiosk-tab" data-testid="kiosk-tab">
		<!-- Board LpBeheerKiosk (REQ-KIOSK-008, REQ-ADM-037): three cards. Screen
		     display with its switch and Save; Playlists, a table ending in New
		     playlist; Screen links, every active screen link, without Edit. -->
		<p v-if="error" class="kiosk-tab__error" role="alert">
			{{ error }}
		</p>

		<CnSettingsSection
			:name="t('launchpad', 'Screen display')"
			:description="t('launchpad', 'A playlist shows dashboards one after another on a screen in a lobby or canteen. Anyone with the link can watch it, without logging in.')"
			data-testid="kiosk-card-screen">
			<!-- REQ-KIOSK-007: screen links from a dashboard's Sharing tab. -->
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
						'People who may share a dashboard can make a screen link for it on its Sharing tab. Separate from public links. Existing screen links keep playing until they are revoked.',
					)
				}}
			</p>
			<div class="kiosk-tab__foot">
				<NcButton
					variant="primary"
					:disabled="savingSwitch || screenLinksAllowed === savedScreenLinksAllowed"
					data-testid="kiosk-screen-links-save"
					@click="saveScreenLinksAllowed">
					{{ t('launchpad', 'Save') }}
				</NcButton>
			</div>
		</CnSettingsSection>

		<CnSettingsSection
			:name="t('launchpad', 'Playlists')"
			data-testid="kiosk-card-playlists">
			<KioskLinksTable
				v-if="playlists.length > 0"
				:columns="[t('launchpad', 'Name'), t('launchpad', 'Dashboards'), t('launchpad', 'Transition'), t('launchpad', 'Refresh')]"
				:rows="playlistRows"
				:actions="[{ id: 'edit', label: t('launchpad', 'Edit') }, { id: 'revoke', label: t('launchpad', 'Revoke'), danger: true }]"
				rowTestid="kiosk-row"
				data-testid="kiosk-playlists-table"
				@copy="copyLink(byId($event))"
				@action="onAction" />
			<p v-else-if="!store.loading" class="kiosk-tab__empty" data-testid="kiosk-playlists-empty">
				{{ t('launchpad', 'No playlists yet.') }}
			</p>
			<div class="kiosk-tab__foot">
				<NcButton variant="primary" data-testid="kiosk-new" @click="openForm(null)">
					{{ t('launchpad', 'New playlist') }}
				</NcButton>
			</div>
		</CnSettingsSection>

		<CnSettingsSection
			:name="t('launchpad', 'Screen links')"
			:description="t('launchpad', 'Made from a dashboard\'s Sharing tab. Each shows that one dashboard.')"
			data-testid="kiosk-card-screen-links">
			<KioskLinksTable
				v-if="screenLinks.length > 0"
				:columns="[t('launchpad', 'Dashboard'), t('launchpad', 'Made by'), t('launchpad', 'Since')]"
				:rows="screenLinkRows"
				:actions="[{ id: 'revoke', label: t('launchpad', 'Revoke'), danger: true }]"
				rowTestid="kiosk-screen-link-row"
				data-testid="kiosk-screen-links-table"
				@copy="copyLink(byId($event))"
				@action="onAction" />
			<p v-else-if="!store.loading" class="kiosk-tab__empty" data-testid="kiosk-screen-links-empty">
				{{ t('launchpad', 'No screen links.') }}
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
import { CnConfirmDialog, CnSettingsSection, NcButton, NcCheckboxRadioSwitch } from '@conduction/nextcloud-vue'
import { showSuccess } from '@nextcloud/dialogs'
import { getCanonicalLocale, t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import KioskPlaylistDialog from '../../../dialogs/KioskPlaylistDialog.vue'
import KioskLinksTable from '../KioskLinksTable.vue'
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
		KioskLinksTable,
		KioskPlaylistDialog,
		NcButton,
		NcCheckboxRadioSwitch,
		CnConfirmDialog,
		CnSettingsSection,
	},

	/** @spec openspec/specs/dashboard-kiosk-mode/spec.md */
	setup() {
		return { store: useKioskPlaylistStore() }
	},

	/** @spec openspec/specs/dashboard-kiosk-mode/spec.md */
	data() {
		return {
			dashboards: [],
			formOpen: false,
			editing: null,
			revokeTarget: null,
			error: '',
			screenLinksAllowed: true,
			savedScreenLinksAllowed: true,
			savingSwitch: false,
		}
	},

	computed: {
		/**
		 * The playlists made on this tab: every active one that is not a
		 * screen link (REQ-KIOSK-008).
		 *
		 * @return {Array<object>}
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
		 */
		playlists() {
			return this.store.playlists.filter((p) => !this.isScreenLink(p))
		},

		/**
		 * Every active screen link, made from a dashboard's Sharing tab.
		 *
		 * @return {Array<object>}
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
		 */
		screenLinks() {
			return this.store.playlists.filter((p) => this.isScreenLink(p))
		},

		/**
		 * The playlists table's rows: name, dashboards by title, transition,
		 * refresh and the link.
		 *
		 * @return {Array<object>}
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
		 */
		playlistRows() {
			return this.playlists.map((playlist) => ({
				id: playlist.id,
				name: playlist.name,
				link: this.linkFor(playlist),
				cells: [
					{ text: playlist.name },
					{ text: this.entryTitles(playlist), testid: 'kiosk-row-dashboards' },
					{ text: this.transitionLabel(playlist.transition), testid: 'kiosk-row-transition' },
					{ text: this.refreshShort(playlist.refreshSeconds), testid: 'kiosk-row-refresh' },
				],
			}))
		},

		/**
		 * The screen links table's rows: dashboard, maker, date and the link.
		 *
		 * @return {Array<object>}
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
		 */
		screenLinkRows() {
			return this.screenLinks.map((playlist) => ({
				id: playlist.id,
				name: this.dashboardTitle(playlist),
				link: this.linkFor(playlist),
				cells: [
					{ text: this.dashboardTitle(playlist), testid: 'kiosk-screen-link-dashboard' },
					{ text: playlist.createdBy ?? '' },
					{ text: this.since(playlist.createdAt), testid: 'kiosk-screen-link-since' },
				],
			}))
		},

	},

	/** @spec openspec/specs/dashboard-kiosk-mode/spec.md */
	async mounted() {
		this.loadSwitch()
		try {
			await this.store.fetchPlaylists()
			const { data } = await api.getVisibleDashboards()
			this.dashboards = Array.isArray(data) ? data : (data?.items ?? [])
		} catch {
			this.error = t('launchpad', 'The playlists could not be loaded.')
		}
	},

	methods: {
		t,

		/**
		 * A playlist or screen link by its id.
		 *
		 * @param {number} id The row's id.
		 * @return {object|undefined}
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
		 */
		byId(id) {
			return this.store.playlists.find((p) => p.id === id)
		},

		/**
		 * A row's Edit or Revoke.
		 *
		 * @param {string} action `edit` or `revoke`.
		 * @param {number} id The row's id.
		 * @return {void}
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
		 */
		onAction(action, id) {
			const playlist = this.byId(id)
			if (!playlist) {
				return
			}
			if (action === 'edit') {
				this.openForm(playlist)
			} else if (action === 'revoke') {
				this.revokeTarget = playlist
			}
		},

		/**
		 * Whether a row is the screen link of one dashboard (REQ-KIOSK-008).
		 *
		 * @param {object} playlist Playlist row.
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-11-27-dashboard-show-on-a-screen/tasks.md#task-6
		 */
		isScreenLink(playlist) {
			return typeof playlist?.screenDashboardUuid === 'string' && playlist.screenDashboardUuid !== ''
		},

		/**
		 * The title of a screen link's dashboard: the API's, the list's, or
		 * the link's own name; never its uuid.
		 *
		 * @param {object} playlist Screen link row.
		 * @return {string}
		 * @spec openspec/changes/archive/2026-11-27-dashboard-show-on-a-screen/tasks.md#task-6
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
		 */
		dashboardTitle(playlist) {
			const entry = (playlist.entries || []).find((e) => e.dashboardUuid === playlist.screenDashboardUuid)
			const dashboard = this.dashboards.find((d) => d.uuid === playlist.screenDashboardUuid)
			return entry?.title ?? dashboard?.name ?? playlist.name ?? ''
		},

		/**
		 * A playlist's dashboards by title, in order, joined by " · ".
		 *
		 * @param {object} playlist Playlist row.
		 * @return {string} "Nieuws · Kantine".
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
		 */
		entryTitles(playlist) {
			return (playlist.entries || [])
				.map((e) => e.title ?? this.dashboards.find((d) => d.uuid === e.dashboardUuid)?.name ?? t('launchpad', 'Deleted dashboard'))
				.join(' · ')
		},

		/**
		 * The name of a transition, as the playlist dialog shows it.
		 *
		 * @param {string|undefined} transition The playlist's transition.
		 * @return {string}
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
		 */
		transitionLabel(transition) {
			const labels = {
				instant: t('launchpad', 'Instant'),
				fade: t('launchpad', 'Fade'),
				scroll: t('launchpad', 'Scroll'),
				build: t('launchpad', 'Build'),
			}
			return labels[transition] ?? labels.fade
		},

		/**
		 * The refresh interval, short: "Every 5 min", "Every hour".
		 *
		 * @param {number|undefined} seconds The interval.
		 * @return {string}
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
		 */
		refreshShort(seconds) {
			const value = Number(seconds) || 300
			if (value === 3600) {
				return t('launchpad', 'Every hour')
			}
			if (value === 60) {
				return t('launchpad', 'Every minute')
			}
			if (value % 60 === 0) {
				return t('launchpad', 'Every {minutes} min', { minutes: value / 60 })
			}
			return t('launchpad', 'Every {seconds} s', { seconds: value })
		},

		/**
		 * When a screen link was made, as a date in the reader's locale.
		 *
		 * @param {string|null|undefined} createdAt The stored "Y-m-d H:i:s" (UTC).
		 * @return {string} The date, or '' when unknown.
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
		 */
		since(createdAt) {
			if (!createdAt) {
				return ''
			}
			const date = new Date(`${String(createdAt).replace(' ', 'T')}Z`)
			if (Number.isNaN(date.getTime())) {
				return ''
			}
			return date.toLocaleDateString(getCanonicalLocale(), { day: 'numeric', month: 'short', year: 'numeric' })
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
			this.savedScreenLinksAllowed = this.screenLinksAllowed
		},

		/**
		 * Store the screen link switch with the card's Save, and nothing else
		 * (REQ-ASET-008, REQ-ADM-037). A failure keeps the change on screen
		 * to try again.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-27-dashboard-show-on-a-screen/tasks.md#task-6
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-3
		 */
		async saveScreenLinksAllowed() {
			this.savingSwitch = true
			this.error = ''
			try {
				await api.updateSharingPolicy({ screenLinksAllowed: this.screenLinksAllowed })
				this.savedScreenLinksAllowed = this.screenLinksAllowed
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
.kiosk-tab {
	display: flex;
	flex-direction: column;
	gap: 20px;
	max-width: 1240px;
}

.kiosk-tab__foot {
	display: flex;
	justify-content: flex-end;
	margin-top: 16px;
}

.kiosk-tab__hint,
.kiosk-tab__empty {
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.kiosk-tab__error {
	color: var(--color-error-text);
}
</style>
