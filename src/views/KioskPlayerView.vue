<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->

<template>
	<!-- The dashboard page's board look and container, so the page's card
	     and tile rules (workspace.css) draw the screen alike. -->
	<div class="kiosk-player cn-look-board">
		<div
			v-if="unavailable"
			class="kiosk-player__message"
			role="status"
			data-testid="kiosk-unavailable">
			<p>{{ t('launchpad', 'This playlist is no longer available.') }}</p>
		</div>
		<div
			v-else-if="current"
			class="kiosk-player__dashboard launchpad-container"
			data-testid="kiosk-dashboard">
			<!-- REQ-KIOSK-001: the dashboard page itself, without the Nextcloud
			     top bar and without a bar of the screen's own (board LpKiosk). -->
			<DashboardPageHeader
				v-if="!hasGroundHeader"
				:dashboard="current.dashboard || {}"
				:source="headerSource" />
			<PublicDashboardGrid
				class="kiosk-player__grid"
				:placements="current.placements || []"
				:readWidget="readWidget"
				screen />
			<!-- REQ-KIOSKUI-003: one quiet dot per dashboard, no text, not a
			     control; screen readers hear the change below. -->
			<span
				v-if="entries.length > 1"
				class="kiosk-player__dots"
				aria-hidden="true"
				data-testid="kiosk-dots">
				<span
					v-for="(entry, i) in entries"
					:key="i"
					class="kiosk-player__dot"
					:class="{ 'kiosk-player__dot--current': i === index }"
					data-testid="kiosk-dot" />
			</span>
			<p
				class="kiosk-player__announce"
				aria-live="polite"
				data-testid="kiosk-announcement">
				{{ announcement }}
			</p>
			<p
				v-if="offline"
				class="kiosk-player__reconnect"
				:class="{ 'kiosk-player__reconnect--above': entries.length > 1 }"
				role="status"
				data-testid="kiosk-reconnecting">
				{{ t('launchpad', 'Reconnecting…') }}
			</p>
		</div>
		<p v-else-if="loaded" class="kiosk-player__message" role="status">
			{{ t('launchpad', 'This playlist has no dashboards to show.') }}
		</p>
	</div>
</template>

<script>
import { enableBoardLookStyle } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import PublicDashboardGrid from '../components/PublicDashboardGrid.vue'
import DashboardPageHeader from '../components/Workspace/DashboardPageHeader.vue'
import { REQUIRED_TEXT_PROP } from '../constants/propDefinitions.js'
import { kioskWidgetReader } from '../services/publicWidgetClient.js'
import { hideCursorWhenIdle } from '../utils/kioskMode.js'

/** A network failure is retried this soon, whatever the refresh interval. */
const RETRY_MS = 30 * 1000

/** The next entry is fetched this long before its turn (REQ-KIOSK-004). */
export const PREFETCH_LEAD_MS = 5 * 1000

/** An entry that has not loaded this long after its turn is skipped (REQ-KIOSK-005). */
export const ENTRY_TIMEOUT_MS = 10 * 1000

/**
 * KioskPlayerView: the full-screen player behind a kiosk link. It shows
 * each dashboard of the playlist for its dwell time, starts over at the
 * end, re-reads the playlist every `refreshSeconds`, shows a message once
 * the link is revoked (404), and keeps the last good playlist when the
 * network fails, retrying every 30 seconds with a small reconnect indicator
 * on screen until a read succeeds. No login and no controls.
 *
 * Each next entry is fetched on its own about 5 seconds before its turn, so
 * the screen shows fresh data without a loading state (REQ-KIOSK-004). An
 * entry that fails, or has not loaded 10 seconds after its turn, is skipped
 * without a message and tried again on the next loop (REQ-KIOSK-005). The
 * cursor hides after 10 seconds without pointer movement (REQ-KIOSK-001).
 *
 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
 */
export default {
	name: 'KioskPlayerView',

	components: {
		DashboardPageHeader,
		PublicDashboardGrid,
	},

	props: {
		token: REQUIRED_TEXT_PROP,
	},

	/**
	 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
	 * @spec openspec/changes/archive/2026-11-24-kiosk-position-indicator/specs/dashboard-kiosk-mode/spec.md#requirement-the-kiosk-screen-shows-where-the-playlist-is-req-kioskui-003
	 */
	data() {
		return {
			entries: [],
			index: 0,
			refreshSeconds: 300,
			unavailable: false,
			loaded: false,
			offline: false,
			dwellTimer: null,
			prefetchTimer: null,
			refreshTimer: null,
			prefetched: null,
			advancing: false,
			stopCursor: null,
			announcement: '',
		}
	},

	computed: {
		/**
		 * The live widgets' token-scoped read through this playlist (REQ-PSHR-011).
		 *
		 * @return {function((number|string)): Promise<object>} The read.
		 * @spec openspec/changes/archive/2026-11-24-public-live-widgets/specs/dashboard-public-share/spec.md#requirement-live-widgets-on-a-public-link-and-a-kiosk-screen-req-pshr-011
		 */
		readWidget() {
			return kioskWidgetReader(this.token)
		},

		/**
		 * @return {object|null} The entry on screen now.
		 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
		 */
		current() {
			return this.entries[this.index] ?? null
		},

		/**
		 * Whether the dashboard opens with a greeting row on the page ground,
		 * which takes the place of the page header, as on the dashboard page.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-11-29-kiosk-looks-like-the-dashboard/specs/dashboard-kiosk-mode/spec.md#requirement-req-kiosk-001-chrome-less-kiosk-render-flag
		 */
		hasGroundHeader() {
			return (this.current?.placements || []).some(
				(p) => p?.widgetId === 'header' && p?.content?.ground === true,
			)
		},

		/**
		 * The header's kind label source, as the dashboard page shows it for
		 * its owner: a personal dashboard reads "Personal dashboard".
		 *
		 * @return {string} `user`, or '' for no label.
		 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
		 */
		headerSource() {
			return this.current?.dashboard?.type === 'user' ? 'user' : ''
		},
	},

	/**
	 * The dashboard page runs in the board look (manifest `look: board`);
	 * the screen takes the same look so its cards and tiles match.
	 *
	 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
	 */
	created() {
		enableBoardLookStyle()
	},

	/**
	 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
	 * @spec openspec/changes/archive/2026-11-24-kiosk-position-indicator/specs/dashboard-kiosk-mode/spec.md#requirement-the-kiosk-screen-shows-where-the-playlist-is-req-kioskui-003
	 */
	async mounted() {
		this.stopCursor = hideCursorWhenIdle(document)
		await this.load()
	},

	/**
	 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
	 * @spec openspec/changes/archive/2026-11-24-kiosk-position-indicator/specs/dashboard-kiosk-mode/spec.md#requirement-the-kiosk-screen-shows-where-the-playlist-is-req-kioskui-003
	 */
	beforeUnmount() {
		this.stopCursor?.()
		clearTimeout(this.dwellTimer)
		clearTimeout(this.prefetchTimer)
		clearTimeout(this.refreshTimer)
	},

	methods: {
		t,

		/**
		 * Read the playlist and schedule the next read.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
		 */
		async load() {
			let next
			try {
				const { data } = await axios.get(
					generateUrl(
						`/apps/launchpad/kiosk/${encodeURIComponent(this.token)}`,
					),
					{ headers: { Accept: 'application/json' } },
				)
				this.apply(data)
				this.offline = false
				next = this.refreshSeconds * 1000
			} catch (error) {
				const status = error?.response?.status
				if (status === 404 || status === 410) {
					this.stop()
					this.unavailable = true
					this.loaded = true
					return
				}
				// Anything else is a blip: keep what is on screen.
				next = RETRY_MS
				this.loaded = true
				this.offline = true
			}
			clearTimeout(this.refreshTimer)
			this.refreshTimer = setTimeout(() => this.load(), next)
		},

		/**
		 * Take a fresh playlist. The rotation continues where it was when
		 * the same number of entries came back, and restarts otherwise.
		 *
		 * @param {object} data `{playlist, entries}` from the kiosk route.
		 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
		 */
		apply(data) {
			const entries = Array.isArray(data?.entries) ? data.entries : []
			const refresh = Number(data?.playlist?.refreshSeconds)
			this.refreshSeconds =
				Number.isFinite(refresh) && refresh >= 30 ? refresh : 300
			const firstLoad = !this.loaded
			if (entries.length !== this.entries.length) {
				this.index = 0
			}
			this.entries = entries
			this.unavailable = false
			this.loaded = true
			if (firstLoad || (this.dwellTimer === null && !this.advancing)) {
				this.scheduleNext()
			}
		},

		/**
		 * Show the current entry for its dwell time, fetch the next one
		 * shortly before the end, then move on.
		 *
		 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
		 * @spec openspec/changes/archive/2026-11-24-kiosk-position-indicator/specs/dashboard-kiosk-mode/spec.md#requirement-the-kiosk-screen-shows-where-the-playlist-is-req-kioskui-003
		 */
		scheduleNext() {
			clearTimeout(this.dwellTimer)
			clearTimeout(this.prefetchTimer)
			this.dwellTimer = null
			if (this.entries.length === 0) {
				return
			}
			const dwellMs = Math.max(10, Number(this.current?.dwellSeconds) || 10) * 1000
			const next = (this.index + 1) % this.entries.length
			this.prefetchTimer = setTimeout(
				() => this.prefetch(next),
				Math.max(0, dwellMs - PREFETCH_LEAD_MS),
			)
			this.dwellTimer = setTimeout(() => this.advance(), dwellMs)
		},

		/**
		 * Start fetching an entry before its turn.
		 *
		 * @param {number} index The entry's position in the playlist.
		 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
		 */
		prefetch(index) {
			const entry = this.entries[index]
			if (entry) {
				this.prefetched = { index, uuid: entry.dashboard?.uuid, result: this.fetchEntry(entry) }
			}
		},

		/**
		 * Fetch one entry's render payload, or null when it fails.
		 *
		 * @param {object} entry The entry as the playlist read gave it.
		 * @return {Promise<object|null>} The fresh entry, or null.
		 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
		 */
		fetchEntry(entry) {
			const uuid = entry?.dashboard?.uuid
			if (!uuid) {
				return Promise.resolve(null)
			}
			return axios
				.get(
					generateUrl(
						`/apps/launchpad/kiosk/${encodeURIComponent(this.token)}/dashboards/${encodeURIComponent(uuid)}`,
					),
					{ headers: { Accept: 'application/json' } },
				)
				.then(({ data }) => (data?.dashboard ? { ...entry, ...data } : null))
				.catch(() => null)
		},

		/**
		 * Wait for an entry's read from the moment its turn comes, or null
		 * once it has not answered within the entry timeout (REQ-KIOSK-005).
		 *
		 * @param {Promise<object|null>} read The entry's read.
		 * @return {Promise<object|null>} The fresh entry, or null.
		 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
		 */
		withinEntryTimeout(read) {
			let timer = null
			const timeout = new Promise((resolve) => {
				timer = setTimeout(() => resolve(null), ENTRY_TIMEOUT_MS)
			})
			return Promise.race([read, timeout]).finally(() => clearTimeout(timer))
		},

		/**
		 * Move to the next entry that loads: the prefetched one when it
		 * arrived, otherwise each following entry in turn. A failed entry
		 * is skipped this loop only. When none loads, the screen keeps what
		 * it shows.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
		 * @spec openspec/changes/archive/2026-11-24-kiosk-position-indicator/specs/dashboard-kiosk-mode/spec.md#requirement-the-kiosk-screen-shows-where-the-playlist-is-req-kioskui-003
		 */
		async advance() {
			this.dwellTimer = null
			this.advancing = true
			const count = this.entries.length
			for (let step = 1; step <= count; step++) {
				const index = (this.index + step) % count
				const entry = this.entries[index]
				const ready = this.prefetched?.index === index && this.prefetched.uuid === entry?.dashboard?.uuid
				const fresh = await this.withinEntryTimeout(ready ? this.prefetched.result : this.fetchEntry(entry))
				if (fresh !== null && this.entries[index]?.dashboard?.uuid === fresh.dashboard?.uuid) {
					const moved = index !== this.index
					this.entries.splice(index, 1, fresh)
					this.index = index
					if (moved) {
						this.announce(fresh)
					}
					break
				}
			}
			this.prefetched = null
			this.advancing = false
			this.scheduleNext()
		},

		/**
		 * Tell screen readers, politely, which dashboard now shows.
		 *
		 * @param {object} entry The entry now on screen.
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-24-kiosk-position-indicator/specs/dashboard-kiosk-mode/spec.md#requirement-the-kiosk-screen-shows-where-the-playlist-is-req-kioskui-003
		 */
		announce(entry) {
			const name = entry?.dashboard?.name || entry?.dashboard?.title || ''
			this.announcement = name === '' ? '' : t('launchpad', 'Now showing {name}', { name })
		},

		/**
		 * Stop rotating.
		 *
		 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
		 */
		stop() {
			clearTimeout(this.dwellTimer)
			clearTimeout(this.prefetchTimer)
			this.dwellTimer = null
			this.prefetched = null
			this.entries = []
		},
	},
}
</script>

<style scoped>
/* REQ-KIOSK-001, board LpKiosk: the dashboard page on the whole screen, on the
   page ground (REQ-SHELL-012), with no bar of its own. */
.kiosk-player {
	/* The whole screen, whatever frame the page puts around the app. */
	position: fixed;
	inset: 0;
	z-index: 10000;
	overflow: hidden;
	min-height: 100vh;
	background: var(--nldesign-component-content-surface-background-color, var(--color-background-hover, var(--color-main-background)));
	color: var(--color-main-text);
}

/* The dashboard page's content inset, so the header and grid sit where they
   sit on /apps/launchpad/{slug}: 20 px here plus the grid's own 8 px puts the
   cards 28 px from each side, 8 px on a phone (workspace.css). */
.kiosk-player__dashboard {
	box-sizing: border-box;
	min-height: 100vh;
	padding: 8px 20px 0;
}

/* The page's title row is as tall as its More button (40 px); the screen has
   no More, so the row keeps that height and the grid starts at the same line. */
.kiosk-player__dashboard :deep(.launchpad-page-header__row) {
	min-height: 40px;
}

@media (max-width: 640px) {
	.kiosk-player__dashboard {
		padding-inline: 8px;
	}
}

.kiosk-player__reconnect {
	position: fixed;
	inset-inline-end: 16px;
	inset-block-end: 16px;
	margin: 0;
	padding: 4px 12px;
	border-radius: var(--border-radius-pill);
	background: var(--color-background-dark);
	color: var(--color-text-maxcontrast);
	font-size: 0.875em;
}

.kiosk-player__announce {
	position: absolute;
	width: 1px;
	height: 1px;
	overflow: hidden;
	clip-path: inset(50%);
	white-space: nowrap;
}

.kiosk-player__reconnect--above {
	inset-block-end: 40px;
}

/* REQ-KIOSKUI-003: small dots in the bottom right corner, the current one
   darker, in a muted shade of the text colour; no strip behind them. */
.kiosk-player__dots {
	position: fixed;
	inset-inline-end: 28px;
	inset-block-end: 16px;
	display: flex;
	gap: 6px;
	pointer-events: none;
}

.kiosk-player__dot {
	width: 8px;
	height: 8px;
	border-radius: 4px;
	background: var(--color-main-text);
	opacity: 0.2;
}

.kiosk-player__dot--current {
	opacity: 0.55;
}

.kiosk-player__message {
	display: flex;
	align-items: center;
	justify-content: center;
	min-height: 80vh;
	font-size: 1.5em;
}
</style>
