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
			:class="{ 'kiosk-player__dashboard--switching': switching !== null }"
			data-testid="kiosk-dashboard">
			<!-- REQ-KIOSK-004/010: one layer per dashboard. The current one is
			     in the flow; the next one is mounted ahead of its turn, hidden
			     and inert, and becomes the current layer at the switch (same
			     instance, so nothing loads again); the one that leaves stays on
			     top until its transition ends. -->
			<div
				v-for="layer in layers"
				:key="layer.key"
				:ref="(el) => setLayerRef(layer.key, el)"
				class="kiosk-player__layer"
				:class="layerClasses(layer)"
				:style="layerStyle(layer)"
				:aria-hidden="layer.role === 'current' ? undefined : 'true'"
				:inert="layer.role === 'current' ? undefined : true"
				:data-testid="`kiosk-layer-${layer.role}`">
				<!-- REQ-KIOSK-001: the dashboard page itself, without the Nextcloud
				     top bar and without a bar of the screen's own (board LpKiosk).
				     REQ-TTL-007: with the title widget in the grid there is no
				     header row: a screen has no More. -->
				<DashboardPageHeader
					v-if="
						!hasGroundHeaderOf(layer.entry)
						&& !hasTitlePlacement(layer.entry.placements)
					"
					:dashboard="layer.entry.dashboard || {}"
					:source="headerSourceOf(layer.entry)" />
				<PublicDashboardGrid
					class="kiosk-player__grid"
					:placements="layer.entry.placements || []"
					:dashboard="layer.entry.dashboard || null"
					:readWidget="readWidget"
					screen />
			</div>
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
import {
	prefersReducedMotion,
	transitionPlan,
	TRANSITIONS,
} from '../utils/kioskTransition.js'
import { pageLanguageParams } from '../utils/readerLanguage.js'
import { hasTitlePlacement } from '../utils/titleWidget.js'

/** A network failure is retried this soon, whatever the refresh interval. */
const RETRY_MS = 30 * 1000

/** The next entry is fetched this long before its turn (REQ-KIOSK-004). */
export const PREFETCH_LEAD_MS = 5 * 1000

/** An entry that has not loaded this long after its turn is skipped (REQ-KIOSK-005). */
export const ENTRY_TIMEOUT_MS = 10 * 1000

/** Layer keys: a layer keeps its key, and so its mounted widgets, from preload to screen. */
let nextLayerKey = 1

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
 * The fetched next entry is mounted off screen, hidden and inert, so at its
 * turn it is complete in one frame, and it passes in with the playlist's
 * transition: instant, fade, scroll or build, instant under reduced motion
 * (REQ-KIOSK-004, REQ-KIOSK-010).
 *
 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-4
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
			transition: 'fade',
			currentKey: nextLayerKey++,
			preloaded: null,
			outgoing: null,
			switching: null,
			switchTimer: null,
		}
	},

	computed: {
		/**
		 * The layers on screen: the current dashboard first, the one that
		 * leaves during a transition, and the preloaded next one.
		 *
		 * @return {Array<{key: number, role: string, entry: object}>} The layers.
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-4
		 */
		layers() {
			const layers = [
				{ key: this.currentKey, role: 'current', entry: this.current },
			]
			if (this.outgoing) {
				layers.push({
					key: this.outgoing.key,
					role: 'outgoing',
					entry: this.outgoing.entry,
				})
			}
			if (this.preloaded) {
				layers.push({
					key: this.preloaded.key,
					role: 'preload',
					entry: this.preloaded.entry,
				})
			}
			return layers
		},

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
			return this.hasGroundHeaderOf(this.current)
		},

		/**
		 * The header's kind label source, as the dashboard page shows it for
		 * its owner: a personal dashboard reads "Personal dashboard".
		 *
		 * @return {string} `user`, or '' for no label.
		 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
		 */
		headerSource() {
			return this.headerSourceOf(this.current)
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
		clearTimeout(this.switchTimer)
	},

	methods: {
		t,

		/**
		 * Whether an entry opens with a greeting row on the page ground,
		 * which takes the place of the page header.
		 *
		 * @param {object|null} entry The entry.
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-11-29-kiosk-looks-like-the-dashboard/specs/dashboard-kiosk-mode/spec.md#requirement-req-kiosk-001-chrome-less-kiosk-render-flag
		 */
		hasGroundHeaderOf(entry) {
			return (entry?.placements || []).some(
				(p) => p?.widgetId === 'header' && p?.content?.ground === true,
			)
		},

		hasTitlePlacement,

		/**
		 * An entry's header kind label source.
		 *
		 * @param {object|null} entry The entry.
		 * @return {string} `user`, or '' for no label.
		 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
		 */
		headerSourceOf(entry) {
			return entry?.dashboard?.type === 'user' ? 'user' : ''
		},

		/**
		 * Keep each layer's element by its key, outside the reactive state.
		 *
		 * @param {number} key The layer's key.
		 * @param {HTMLElement|null} el Its element, or null when it goes.
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-4
		 */
		setLayerRef(key, el) {
			this.layerRefs ??= {}
			if (el) {
				this.layerRefs[key] = el
			} else {
				delete this.layerRefs[key]
			}
		},

		/**
		 * A layer's classes: its role, and during a switch the transition
		 * it runs.
		 *
		 * @param {{role: string}} layer The layer.
		 * @return {string[]} The classes.
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-4
		 */
		layerClasses(layer) {
			const classes = [`kiosk-player__layer--${layer.role}`]
			if (this.switching && layer.role !== 'preload') {
				const way = layer.role === 'outgoing' ? 'out' : 'in'
				classes.push(`kiosk-player__layer--${this.switching.kind}-${way}`)
			}
			return classes
		},

		/**
		 * A layer's timing during a switch.
		 *
		 * @param {{role: string}} layer The layer.
		 * @return {object} The CSS custom properties.
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-4
		 */
		layerStyle(layer) {
			if (!this.switching || layer.role === 'preload') {
				return {}
			}
			return {
				'--kiosk-switch-ms': `${this.switching.durationMs}ms`,
				'--kiosk-widget-ms': `${this.switching.widgetMs}ms`,
			}
		},

		/**
		 * The parts of a layer that build in or out one by one, in order:
		 * the header row, then each widget cell in grid order.
		 *
		 * @param {number|undefined} key The layer's key.
		 * @return {HTMLElement[]} The parts.
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-4
		 */
		buildParts(key) {
			const el = this.layerRefs?.[key]
			if (!el?.querySelectorAll) {
				return []
			}
			const header = [...el.children].filter(
				(child) => !child.classList.contains('kiosk-player__grid'),
			)
			return [...header, ...el.querySelectorAll('[data-placement-id]')]
		},

		/**
		 * How many parts an entry builds with: its rendered parts, or its
		 * placements while it is not rendered.
		 *
		 * @param {number} key The layer's key.
		 * @param {object|null} entry The entry.
		 * @return {number}
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-4
		 */
		partCount(key, entry) {
			return this.buildParts(key).length || (entry?.placements || []).length
		},

		/**
		 * Run the playlist's transition from the dashboard that leaves to the
		 * one now current. Instant (and reduced motion) swaps in one frame.
		 *
		 * @param {{key: number, entry: object}} leaving The layer that leaves.
		 * @return {void}
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-4
		 */
		startSwitch(leaving) {
			clearTimeout(this.switchTimer)
			const plan = transitionPlan(
				this.transition,
				this.partCount(leaving.key, leaving.entry),
				this.partCount(this.currentKey, this.current),
				prefersReducedMotion(),
			)
			if (plan.durationMs === 0) {
				this.outgoing = null
				this.switching = null
				return
			}
			this.outgoing = leaving
			this.switching = plan
			if (plan.kind === 'build') {
				this.$nextTick(() => {
					this.stagger(this.outgoing?.key, plan.outDelays)
					this.stagger(this.currentKey, plan.inDelays)
				})
			}
			this.switchTimer = setTimeout(() => this.endSwitch(), plan.durationMs)
		},

		/**
		 * Give each part of a layer its start in a build.
		 *
		 * @param {number|undefined} key The layer's key.
		 * @param {number[]} delays Each part's start, in ms.
		 * @return {void}
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-4
		 */
		stagger(key, delays) {
			this.buildParts(key).forEach((part, i) => {
				part.style.animationDelay = `${delays[Math.min(i, delays.length - 1)] ?? 0}ms`
			})
		},

		/**
		 * End a switch: the layer that left goes, the current one is still.
		 *
		 * @return {void}
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-4
		 */
		endSwitch() {
			clearTimeout(this.switchTimer)
			this.switchTimer = null
			this.buildParts(this.currentKey).forEach((part) => {
				part.style.animationDelay = ''
			})
			this.outgoing = null
			this.switching = null
		},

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
					{
						headers: { Accept: 'application/json' },
						params: pageLanguageParams(),
					},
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
			// REQ-KIOSK-004: a changed transition applies at the next switch.
			this.transition = TRANSITIONS.includes(data?.playlist?.transition)
				? data.playlist.transition
				: 'fade'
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
			const dwellMs =
				Math.max(10, Number(this.current?.dwellSeconds) || 10) * 1000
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
			if (!entry) {
				return
			}
			const uuid = entry.dashboard?.uuid
			const prefetched = { index, uuid, result: this.fetchEntry(entry) }
			this.prefetched = prefetched
			// REQ-KIOSK-004: mount the next dashboard off screen once it is
			// read, so its widgets load before its turn. A playlist of one
			// refreshes in place instead.
			if (index === this.index) {
				return
			}
			prefetched.result.then((fresh) => {
				if (
					fresh !== null
					&& this.prefetched?.result === prefetched.result
					&& this.entries[index]?.dashboard?.uuid === uuid
				) {
					this.preloaded = { key: nextLayerKey++, index, entry: fresh }
				}
			})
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
					{
						headers: { Accept: 'application/json' },
						params: pageLanguageParams(),
					},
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
				const ready =
					this.prefetched?.index === index
					&& this.prefetched.uuid === entry?.dashboard?.uuid
				const fresh = await this.withinEntryTimeout(
					ready ? this.prefetched.result : this.fetchEntry(entry),
				)
				if (
					fresh !== null
					&& this.entries[index]?.dashboard?.uuid === fresh.dashboard?.uuid
				) {
					this.show(index, fresh, ready)
					break
				}
			}
			this.preloaded = null
			this.prefetched = null
			this.advancing = false
			this.scheduleNext()
		},

		/**
		 * Put a freshly read entry on screen. Moving to another entry passes
		 * with the playlist's transition, and the preloaded layer is the one
		 * that comes in (REQ-KIOSK-010); the same entry refreshes in place.
		 *
		 * @param {number} index The entry's position.
		 * @param {object} fresh The entry as just read.
		 * @param {boolean} ready Whether it is the prefetched read.
		 * @return {void}
		 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-4
		 */
		show(index, fresh, ready) {
			const moved = index !== this.index
			const leaving = { key: this.currentKey, entry: this.current }
			const preloaded =
				ready
				&& this.preloaded?.index === index
				&& this.preloaded.entry?.dashboard?.uuid === fresh.dashboard?.uuid
			const preloadedKey = preloaded ? this.preloaded.key : null
			this.entries.splice(index, 1, fresh)
			this.index = index
			if (!moved) {
				return
			}
			this.currentKey = preloadedKey ?? nextLayerKey++
			this.preloaded = null
			this.announce(fresh)
			this.startSwitch(leaving)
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
			this.announcement =
				name === '' ? '' : t('launchpad', 'Now showing {name}', { name })
		},

		/**
		 * Stop rotating.
		 *
		 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
		 */
		stop() {
			clearTimeout(this.dwellTimer)
			clearTimeout(this.prefetchTimer)
			clearTimeout(this.switchTimer)
			this.dwellTimer = null
			this.prefetched = null
			this.preloaded = null
			this.outgoing = null
			this.switching = null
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
	/* Nextcloud's content frame (8 px, 0 under 1024 px), drawn here because
	   the player is fixed to the viewport: the container, and so every card,
	   then sits at the same x and width as on the dashboard page. */
	box-sizing: border-box;
	padding-inline: var(--body-container-margin, 8px);
	z-index: 10000;
	overflow: hidden;
	min-height: 100vh;
	background: var(
		--nldesign-component-content-surface-background-color,
		var(--color-background-hover, var(--color-main-background))
	);
	color: var(--color-main-text);
}

/* The dashboard page's content inset, so the header and grid sit where they
   sit on /apps/launchpad/{slug}: the frame, 20 px here and the grid's own 8 px
   put the cards 36 px from each side, 8 px on a phone (workspace.css). */
/* The dashboard page's container starts its grid 12 px down; the screen
   starts at the same line. */
.kiosk-player__dashboard {
	box-sizing: border-box;
	min-height: 100vh;
	padding: 12px 20px 0;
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

/* REQ-KIOSK-004/010: the current layer in the flow, the others on top of it. */
.kiosk-player__dashboard {
	position: relative;
}

.kiosk-player__dashboard--switching {
	pointer-events: none;
}

.kiosk-player__layer--outgoing,
.kiosk-player__layer--preload {
	position: absolute;
	inset: 0;
	box-sizing: border-box;
	padding: inherit;
}

.kiosk-player__layer--outgoing {
	z-index: 1;
}

/* Mounted and loading, never seen or reached. */
.kiosk-player__layer--preload {
	visibility: hidden;
	pointer-events: none;
}

.kiosk-player__layer--fade-out {
	animation: kiosk-fade-out var(--kiosk-switch-ms) ease forwards;
}

.kiosk-player__layer--fade-in {
	animation: kiosk-fade-in var(--kiosk-switch-ms) ease both;
}

.kiosk-player__layer--scroll-out {
	animation: kiosk-scroll-out var(--kiosk-switch-ms) ease forwards;
}

.kiosk-player__layer--scroll-in {
	animation: kiosk-scroll-in var(--kiosk-switch-ms) ease both;
}

.kiosk-player__layer--build-out > :not(.kiosk-player__grid),
.kiosk-player__layer--build-out :deep([data-placement-id]) {
	animation: kiosk-fade-out var(--kiosk-widget-ms) ease forwards;
}

.kiosk-player__layer--build-in > :not(.kiosk-player__grid),
.kiosk-player__layer--build-in :deep([data-placement-id]) {
	animation: kiosk-fade-in var(--kiosk-widget-ms) ease both;
}

@keyframes kiosk-fade-out {
	from {
		opacity: 1;
	}
	to {
		opacity: 0;
	}
}

@keyframes kiosk-fade-in {
	from {
		opacity: 0;
	}
	to {
		opacity: 1;
	}
}

@keyframes kiosk-scroll-out {
	from {
		transform: translateX(0);
	}
	to {
		transform: translateX(-100%);
	}
}

@keyframes kiosk-scroll-in {
	from {
		transform: translateX(100%);
	}
	to {
		transform: translateX(0);
	}
}

/* Whoever asks for reduced motion gets instant switches: the player plans no
   transition then, and this keeps any that slipped through still. */
@media (prefers-reduced-motion: reduce) {
	.kiosk-player__layer--fade-out,
	.kiosk-player__layer--fade-in,
	.kiosk-player__layer--scroll-out,
	.kiosk-player__layer--scroll-in,
	.kiosk-player__layer--build-out > :not(.kiosk-player__grid),
	.kiosk-player__layer--build-out :deep([data-placement-id]),
	.kiosk-player__layer--build-in > :not(.kiosk-player__grid),
	.kiosk-player__layer--build-in :deep([data-placement-id]) {
		animation: none;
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
