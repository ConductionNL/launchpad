<!-- SPDX-License-Identifier: EUPL-1.2 -->

<!--
  - @visual exclude Not a new screen. WorkspaceApp is this app's oldest and,
  - until `launchpad-manifest-tier-3`, its ONLY surface: `App.vue` rendered it
  - directly, with no router. This change moves it under the `/` and
  - `/dashboards/:id` routes, which is why gate-26 sees it as a newly declared
  - page component — its appearance is unchanged, and a baseline captured now
  - would be a baseline of the screen that already shipped. The behaviour that
  - IS new (the route param selecting a dashboard) is covered by
  - `tests/e2e/app-chrome.spec.ts`.
  -->

<template>
	<div class="workspace-shell">
		<!-- Region 3 (edit toolbar) removed: editing actions (Edit/Save
		     dashboard, Add widget) live in the per-dashboard cog
		     menu (DashboardRowActions) so the page chrome stays clean. -->

		<!-- Region 3.5 (quick-search bar) removed: quick search is now the
		     `search` widget type, placed on the grid like any other widget
		     (tile-quick-search REQ-QSEARCH-001). The shell no longer renders
		     one, so a dashboard has search only where an author put it. -->

		<!-- Region 4: grid surface (or empty state).
		     The empty state branches on `allowUserDashboards`
		     (REQ-SHELL-005). When an active dashboard is resolved we
		     defer to the existing Views component which owns the
		     grid + per-widget modals — runtime-shell does not duplicate
		     widget machinery. `tabindex="-1"` makes the grid a valid
		     programmatic focus target for the quick-search Esc contract
		     (REQ-QSEARCH-003 "Escape clears and returns focus"). -->
		<!-- engagement-announcements REQ-ANN-005: notices that reach the reader,
		     above the grid whichever dashboard is open. -->
		<NoticeBannerRegion />

		<!-- Launcher-tile-open-behaviour D3: a side-panel tile opens beside the grid. -->
		<div class="workspace-shell__body">
		<div id="launchpad-main-content" class="workspace-shell__grid" tabindex="-1">
			<Views v-if="hasActiveDashboard" />
			<div v-else class="workspace-shell__empty">
				<!-- runtime-shell REQ-SHELL-009: without an active dashboard the
				     grid's top-right controls are not mounted, so the start-page
				     menu that stands in for the navigation panel is here. -->
				<header class="workspace-shell__empty-header" data-testid="workspace-empty-header">
					<div class="workspace-shell__empty-header-row">
						<h1 class="workspace-shell__empty-heading">
							{{ t('launchpad', 'My workspace') }}
						</h1>
						<StartPageMenu />
					</div>
					<p class="workspace-shell__empty-welcome">
						{{ welcomeLine }}
					</p>
				</header>
				<!-- REQ-SHELL-005, board LpFirstTime: on the page ground, the
				     starter widgets the first dashboard gets, then the choice to
				     start with them or empty. -->
				<section class="workspace-shell__empty-body" aria-labelledby="workspace-shell-empty-title">
					<span class="workspace-shell__empty-icon" aria-hidden="true">
						<ViewDashboardOutline :size="36" />
					</span>
					<h2 id="workspace-shell-empty-title" class="workspace-shell__empty-title">
						{{ t('launchpad', 'You have no dashboard yet') }}
					</h2>
					<template v-if="injectedAllowUserDashboards">
						<p class="workspace-shell__empty-hint">
							{{ t('launchpad', 'A dashboard puts your apps, messages and appointments in one place. Start with a few starter widgets and then adjust it as you like.') }}
						</p>
						<ul class="workspace-shell__starters" data-testid="workspace-starter-widgets">
							<li
								v-for="starter in starterWidgets"
								:key="starter.id"
								class="workspace-shell__starter">
								<component :is="starter.icon" :size="18" />
								{{ starter.label }}
							</li>
						</ul>
						<p class="workspace-shell__empty-note">
							{{ t('launchpad', 'These {count} starter widgets go on it. Apps places one tile per app. You can move or remove everything later.', { count: starterWidgets.length }) }}
						</p>
						<div class="workspace-shell__empty-actions">
							<NcButton
								variant="primary"
								class="workspace-shell__empty-cta"
								data-testid="workspace-create-with-starters"
								@click="onCreateFirstDashboard('starters')">
								{{ t('launchpad', 'Create my first dashboard (with starter widgets)') }}
							</NcButton>
							<NcButton
								variant="secondary"
								class="workspace-shell__empty-blank"
								data-testid="workspace-create-empty"
								@click="onCreateFirstDashboard('none')">
								{{ t('launchpad', 'Start empty') }}
							</NcButton>
						</div>
					</template>
					<p v-else class="workspace-shell__empty-hint">
						{{ t('launchpad', 'Contact your administrator') }}
					</p>
				</section>
			</div>
		</div>
		<TileSidePanel />
		</div>

		<!-- Region 5 (footer-customization): branded footer below the
		     dashboard grid. Renders nothing when `effectiveFooter` is
		     null (REQ-FTR-001 disabled scenario, REQ-FTR-006 hidden
		     mode). -->
		<DashboardFooter :footer="effectiveFooter" :locale="injectedLocale" />
	</div>
</template>

<script>
import { getCurrentUser } from '@nextcloud/auth'
import { getCanonicalLocale, t } from '@nextcloud/l10n'
import { NcButton } from '@nextcloud/vue'
import { markRaw } from 'vue'
import BullhornOutline from 'vue-material-design-icons/BullhornOutline.vue'
import CalendarOutline from 'vue-material-design-icons/CalendarOutline.vue'
import EmailOutline from 'vue-material-design-icons/EmailOutline.vue'
import FolderOutline from 'vue-material-design-icons/FolderOutline.vue'
import ViewDashboardOutline from 'vue-material-design-icons/ViewDashboardOutline.vue'
import ViewGridOutline from 'vue-material-design-icons/ViewGridOutline.vue'
import WeatherPartlyCloudy from 'vue-material-design-icons/WeatherPartlyCloudy.vue'
import NoticeBannerRegion from '../components/Announcements/NoticeBannerRegion.vue'
import DashboardFooter from '../components/DashboardFooter.vue'
import StartPageMenu from '../components/Workspace/StartPageMenu.vue'
import TileSidePanel from '../components/Workspace/TileSidePanel.vue'
import Views from './Views.vue'
import { useDashboardStore } from '../stores/dashboard.js'
import { logger } from '../utils/logger.js'
import { publishPageName } from '../utils/pageName.js'

/**
 * The starter widgets a first dashboard gets, in the order the server seeds
 * them (`lib/Service/StarterWidgetSeeds.php`).
 */
const STARTER_WIDGETS = [
	{ id: 'app-tile', label: 'Apps', icon: ViewGridOutline },
	{ id: 'calendar', label: 'Calendar', icon: CalendarOutline },
	{ id: 'mail', label: 'Mail', icon: EmailOutline },
	{ id: 'files', label: 'Files', icon: FolderOutline },
	{ id: 'weather', label: 'Weather', icon: WeatherPartlyCloudy },
	{ id: 'announcements', label: 'News from the organisation', icon: BullhornOutline },
]

/**
 * WorkspaceApp — the runtime-shell page-level orchestrator (REQ-SHELL-001..007).
 *
 * Owns the page chrome: the org nav rail, the notice banners and the grid
 * container that either shows the dashboard (delegating to Views.vue, which
 * also owns the dashboard switcher sidebar) or the empty-state branch
 * (REQ-SHELL-005). It renders no sidebar toggle and no title strip
 * (REQ-SHELL-004).
 *
 * Permission rule (REQ-SHELL-002): `canEdit = isAdmin || dashboardSource === 'user'`.
 * Gates the edit toolbar (REQ-SHELL-003) and per-widget context menu entries.
 *
 * Initial-state contract (REQ-INIT-002): every key consumed here is
 * injected from the root `provide` set up in `main.js`. Defaults match
 * the JS reader so a missing key never produces `undefined`.
 *
 * Lifecycle (REQ-SHELL-007):
 *  - GridStack is owned by Views.vue; its destroy hook fires when Views
 *    unmounts (satisfying REQ-SHELL-007 grid-destroy scenario).
 *
 * @spec openspec/changes/runtime-shell/tasks.md#task-1
 */
export default {
	name: 'WorkspaceApp',

	components: {
		NoticeBannerRegion,
		NcButton,
		ViewDashboardOutline,
		Views,
		DashboardFooter,
		StartPageMenu,
		TileSidePanel,
	},

	inject: {
		injectedIsAdmin: {
			from: 'isAdmin',
			default: false,
		},

		injectedDashboardSource: {
			from: 'dashboardSource',
			default: 'group',
		},

		injectedActiveDashboardId: {
			from: 'activeDashboardId',
			default: '',
		},

		// The slug address the server resolved the active dashboard to.
		injectedDeepLinkPath: {
			from: 'deepLinkPath',
			default: '',
		},

		injectedAllowUserDashboards: {
			from: 'allowUserDashboards',
			default: false,
		},

		injectedWidgets: {
			from: 'widgets',
			default: () => [],
		},

		injectedUserDashboards: {
			from: 'userDashboards',
			default: () => [],
		},

		injectedGroupDashboards: {
			from: 'groupDashboards',
			default: () => [],
		},

		injectedPrimaryGroupName: {
			from: 'primaryGroupName',
			default: '',
		},

		injectedEffectiveFooter: {
			from: 'effectiveFooter',
			default: null,
		},

		// tile-quick-search REQ-QSEARCH-004: `quicksearchFallbackTarget` is no
		// longer injected here — the `search` widget reads it directly (see
		// SearchWidget.vue). The initial-state key and the admin setting are
		// unchanged; only the consumer moved.
		injectedLocale: {
			from: 'viewerLocale',
			default: 'en',
		},
	},

	computed: {
		/**
		 * The line under the first-visit title (board LpFirstTime): a welcome
		 * with the reader's first name and today's date.
		 *
		 * @return {string}
		 * @spec openspec/specs/runtime-shell/spec.md#req-shell-005
		 */
		welcomeLine() {
			const name = (getCurrentUser()?.displayName ?? '').trim().split(/\s+/)[0] ?? ''
			const date = new Date().toLocaleDateString(getCanonicalLocale(), {
				weekday: 'long',
				day: 'numeric',
				month: 'long',
				year: 'numeric',
			})
			return name === ''
				? t('launchpad', 'Welcome to Launchpad · {date}', { date })
				: t('launchpad', 'Welcome to Launchpad, {name} · {date}', { name, date })
		},

		/**
		 * The starter widgets the empty state lists, labelled.
		 *
		 * @return {Array<{id: string, label: string, icon: object}>}
		 * @spec openspec/specs/runtime-shell/spec.md#req-shell-005
		 */
		starterWidgets() {
			return STARTER_WIDGETS.map((starter) => ({
				id: starter.id,
				label: this.t('launchpad', starter.label),
				icon: markRaw(starter.icon),
			}))
		},

		/**
		 * REQ-SHELL-002 — admins can edit any dashboard; regular users
		 * can edit only their own personal dashboards.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/runtime-shell/tasks.md#task-3
		 */
		canEdit() {
			return (
				Boolean(this.injectedIsAdmin)
				|| this.injectedDashboardSource === 'user'
			)
		},

		/**
		 * The name of the page shown: the open dashboard's name when the
		 * route addresses it (`/dashboards/:id`, by id or uuid, or the slug
		 * address the server resolved to it), else ''.
		 *
		 * @return {string}
		 * @spec openspec/changes/dashboard-page-name/specs/manifest-routing/spec.md
		 * @spec openspec/changes/page-name-on-slug-address/specs/manifest-routing/spec.md
		 */
		pageName() {
			const id = this.$route?.params?.id
			if (id === undefined || id === null || id === '') {
				return this.slugAddressedName()
			}
			const active = useDashboardStore().activeDashboard
			const addressed = active && (String(active.id) === String(id) || active.uuid === String(id))
			if (!addressed || typeof active.name !== 'string') {
				return ''
			}
			return active.name
		},

		/**
		 * Whether the resolver returned an active dashboard. Drives the
		 * empty-state branch in Region 4 (REQ-SHELL-005).
		 *
		 * @return {boolean}
		 */
		hasActiveDashboard() {
			return Boolean(this.injectedActiveDashboardId)
		},

		/**
		 * Effective footer payload (REQ-FTR-001, REQ-FTR-004, REQ-FTR-006).
		 *
		 * @return {object | null}
		 */
		/**
		 * Resolve the footer for the active dashboard, falling back to the
		 * injected global footer when no dashboard is active.
		 *
		 * @spec openspec/specs/footer-customization/spec.md#requirement-req-ftr-006-per-dashboard-footer-override
		 * @return {object|null} The footer to render.
		 */
		effectiveFooter() {
			if (!this.injectedActiveDashboardId) {
				return this.injectedEffectiveFooter
			}
			const all = [
				...(this.injectedUserDashboards || []),
				...(this.injectedGroupDashboards || []),
			]
			const match = all.find(
				(d) => d && d.id === this.injectedActiveDashboardId,
			)
			if (match && Object.hasOwn(match, 'effectiveFooter')) {
				return match.effectiveFooter
			}
			return this.injectedEffectiveFooter
		},
	},

	watch: {
		/**
		 * The page's name for the chrome: the dashboard's name while a
		 * dashboard is open by its address, nothing on the start page.
		 *
		 * @param {string} name The name, or ''.
		 * @return {void}
		 * @spec openspec/changes/dashboard-page-name/specs/manifest-routing/spec.md
		 */
		pageName: {
			immediate: true,
			handler(name) {
				publishPageName(name)
			},
		},

		/**
		 * `/dashboards/:id` selects the dashboard (dashboard-deeplinking).
		 *
		 * 🔴 A DASHBOARD HAD NO ADDRESS UNTIL `launchpad-manifest-tier-3`.
		 * Switching was Pinia state that never touched the URL, so a dashboard
		 * could not be linked, bookmarked or reopened — and the manifest's
		 * `/dashboards/:id` page routed nowhere. The watcher is `immediate` so
		 * a cold deep link selects on arrival, not only on a later change.
		 *
		 * A missing or unknown id is left alone deliberately: the store's own
		 * resolver already picks a sensible active dashboard, and overriding it
		 * here would make a bad link empty the page instead of falling back.
		 *
		 * @param {string|undefined} id The route's dashboard id.
		 * @return {void}
		 *
		 * @spec openspec/changes/launchpad-manifest-tier-3/specs/manifest-routing/spec.md#requirement-req-route-003-a-dashboard-has-an-address
		 */
		'$route.params.id': {
			immediate: true,

			/**
			 * Select the dashboard the route names.
			 *
			 * @param {string|undefined} id The route's dashboard id.
			 * @return {void}
			 *
			 * @spec openspec/changes/launchpad-manifest-tier-3/specs/manifest-routing/spec.md#requirement-req-route-003-a-dashboard-has-an-address
			 */
			handler(id) {
				if (id === undefined || id === null || id === '') {
					return
				}

				const store = useDashboardStore()
				if (String(store.activeDashboardId) === String(id)) {
					return
				}

				store.openDashboard(id)
			},
		},
	},

	/**
	 * Leaving LaunchPad's workspace takes its page name away.
	 *
	 * @return {void}
	 * @spec openspec/changes/dashboard-page-name/specs/manifest-routing/spec.md
	 */
	beforeUnmount() {
		publishPageName('')
	},

	methods: {
		/**
		 * The active dashboard's name when the page's address is the slug
		 * address the server resolved to that dashboard (`/apps/launchpad/<slug>`,
		 * the catch-all route), else ''. Any other address, or another
		 * dashboard than the resolved one, names nothing.
		 *
		 * @return {string}
		 * @spec openspec/changes/page-name-on-slug-address/specs/manifest-routing/spec.md
		 */
		slugAddressedName() {
			const match = this.$route?.params?.pathMatch
			const segments = (Array.isArray(match) ? match : [match]).filter((part) => typeof part === 'string' && part !== '')
			const resolved = typeof this.injectedDeepLinkPath === 'string'
				? this.injectedDeepLinkPath.replace(/^\/+|\/+$/g, '')
				: ''
			if (segments.length === 0 || resolved === '' || segments.join('/') !== resolved) {
				return ''
			}
			const active = useDashboardStore().activeDashboard
			const resolvedId = String(this.injectedActiveDashboardId ?? '')
			if (!active || resolvedId === '' || String(active.uuid ?? active.id) !== resolvedId || typeof active.name !== 'string') {
				return ''
			}
			return active.name
		},

		t,

		/**
		 * Create the user's first personal dashboard from the empty-state
		 * CTA (REQ-SHELL-005 enabled scenario). Delegates to the dashboard
		 * store so the existing `POST /api/dashboard` flow is reused.
		 *
		 * @param {string} widgets `starters` for the starter widgets, `none` to start empty.
		 * @return {Promise<void>}
		 * @spec openspec/specs/runtime-shell/spec.md#req-shell-005
		 */
		async onCreateFirstDashboard(widgets = 'starters') {
			const store = useDashboardStore()
			try {
				await store.createDashboard({
					name: this.t('launchpad', 'My workspace'),
					widgets,
				})
			} catch (error) {
				logger.error(
					'[WorkspaceApp] Failed to create first dashboard:',
					error,
				)
			}
		},

		/*
		 * tile-quick-search host wiring (label resolution, dimming,
		 * activation, fallback, focus-grid) used to live here, when the
		 * search bar was page chrome this component owned. Search is now a
		 * placeable widget: the effects live in
		 * `src/composables/useTileSearchHost.js`, dimming is reactive state
		 * in `src/stores/tileSearch.js`, and `SearchWidget.vue` wires them
		 * together.
		 */
	},
}
</script>

<style scoped>
.workspace-shell {
	/* Bound to the content area (height:100%) and allow flex children to
	   shrink (min-height:0) so .workspace-shell__grid scrolls internally
	   rather than the shell overflowing #content unbounded. */
	height: 100%;
	min-height: 0;
	width: 100%;
	display: flex;
	flex-direction: column;
}

/* REQ-SHELL-003: edit toolbar — only rendered when canEdit=true via v-if. */
.workspace-shell__toolbar {
	display: flex;
	align-items: center;
	gap: 8px;
	padding: 8px 16px;
	background: var(--color-main-background, #fff);
	border-bottom: 1px solid var(--color-border, #ddd);
}

.workspace-shell__add-widget-wrapper {
	position: relative;
}

/* Add Widget dropdown — appears below the Add Widget button. */
.workspace-shell__widget-dropdown {
	position: absolute;
	top: calc(100% + 4px);
	left: 0;
	z-index: 1000;
	background: var(--color-main-background, #fff);
	border: 1px solid var(--color-border, #ddd);
	border-radius: var(--border-radius, 4px);
	min-width: 180px;
	box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
}

.workspace-shell__widget-type-item {
	display: block;
	width: 100%;
	padding: 8px 12px;
	background: none;
	border: none;
	text-align: left;
	cursor: pointer;
	font: inherit;
	color: var(--color-main-text, #222);
}

.workspace-shell__widget-type-item:hover {
	background: var(--color-background-hover, #f5f5f5);
}

.workspace-shell__body {
	flex: 1;
	min-height: 0;
	display: flex;
}

.workspace-shell__grid {
	flex: 1;
	min-width: 0;
	/* min-height:0 is required for the flex item to shrink below its content
	   height; without it overflow:auto never engages and the grid grows
	   unbounded, clipping silently out of the viewport. */
	min-height: 0;
	overflow: auto;
}

/* `tabindex="-1"` makes the grid a programmatic-only focus target (REQ-
   QSEARCH-003 Esc-returns-focus scenario) — it never joins the tab order,
   so it needs no visible focus ring for keyboard *tabbing* users, but a
   ring on programmatic focus still helps orient someone who just pressed
   Esc from the search bar. */
.workspace-shell__grid:focus-visible {
	outline: 2px solid var(--color-primary-element, #0082c9);
	outline-offset: -2px;
}

.workspace-shell__empty {
	display: flex;
	flex-direction: column;
	align-items: center;
	justify-content: flex-start;
	height: 100%;
	min-height: 60vh;
	text-align: center;
	gap: 12px;
}

/* The page title row of board LpFirstTime: 28px title, the More menu at
   its right, the welcome line 6px under it, on the 28px page inset. */
.workspace-shell__empty-header {
	align-self: stretch;
	display: flex;
	flex-direction: column;
	gap: 6px;
	padding: 28px 28px 8px;
	text-align: start;
}

.workspace-shell__empty-header-row {
	display: flex;
	flex-wrap: wrap;
	justify-content: space-between;
	align-items: flex-start;
	gap: 12px 24px;
}

.workspace-shell__empty-heading {
	flex: 1 1 320px;
	min-width: 0;
	margin: 0;
	font-size: 28px !important;
	font-weight: 700 !important;
	line-height: 1.2;
	color: var(--color-main-text);
}

.workspace-shell__empty-welcome {
	margin: 0;
	font-size: 15px;
	color: var(--color-text-maxcontrast);
}

.workspace-shell__empty-body {
	display: flex;
	flex-direction: column;
	align-items: center;
	gap: 14px;
	padding: 56px 32px 48px;
	max-width: 640px;
	text-align: center;
}

.workspace-shell__empty-icon {
	display: flex;
	align-items: center;
	justify-content: center;
	width: 72px;
	height: 72px;
	border-radius: 50%;
	background: var(--color-primary-element-light, #eaf0f7);
	color: var(--color-primary-element-light-text, #234a78);
}

.workspace-shell__empty-title {
	font-size: 1.4em;
	font-weight: 700;
	margin: 0;
}

.workspace-shell__empty-hint {
	color: var(--color-text-maxcontrast, #555);
	margin: 0;
	max-width: 440px;
	line-height: 1.55;
}

.workspace-shell__starters {
	display: flex;
	flex-wrap: wrap;
	justify-content: center;
	gap: 8px;
	margin: 6px 0 0;
	padding: 0;
	list-style: none;
}

.workspace-shell__starter {
	display: inline-flex;
	align-items: center;
	gap: 6px;
	padding: 6px 12px;
	border: 1px solid var(--color-border, #e4e6ea);
	border-radius: var(--border-radius-pill, 16px);
	background: var(--color-main-background, #fff);
	color: var(--color-main-text, #222);
}

.workspace-shell__empty-note {
	color: var(--color-text-maxcontrast, #555);
	font-size: 0.9em;
	margin: 0;
}

.workspace-shell__empty-actions {
	display: flex;
	flex-wrap: wrap;
	justify-content: center;
	gap: 10px;
	margin-top: 8px;
}
</style>

<!--
  Global (unscoped) layout rules for the chrome wrapper. Nextcloud's
  `#app-workspace` is a `display: flex` row container. LaunchPad opts out of
  the navigation rail (PageController sets `id-app-navigation: null`), so
  the workspace wrapper must claim the full available width — without this,
  `.launchpad-workspace` collapses to 0px and the dashboard grid renders empty.
-->
<style>
.launchpad-workspace,
#app-workspace.launchpad-workspace,
#app-workspace.launchpad-workspace #workspace-vue {
	flex: 1 1 auto;
	min-width: 0;
	width: 100%;
	/* See src/styles/workspace.css — fill the content area, don't grow past it. */
	height: 100%;
	min-height: 0;
}
</style>
