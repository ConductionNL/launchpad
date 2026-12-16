<!--
  - SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
  -
  - Root component — mounts the runtime-shell orchestrator (WorkspaceApp.vue)
  - which owns the four-region page chrome and delegates the grid surface to
  - the existing Views.vue.
  -
  - ADR-036 Decision 8: injects the reactive runtime-manifest ref provided
  - by main.js. The ref is updated once the async fetch in main.js resolves.
  - Provides the live manifest value down the tree via `provide` so future
  - manifest-aware descendants can inject it without prop-drilling.
-->

<template>
	<CnAppRoot
		ref="appRoot"
		:manifest="liveManifest"
		:registry="registry"
		:pageTypes="pageTypes"
		:permissions="permissions"
		:supportDialog="supportNoteForThisAccount"
		:userSettingsSections="userSettingsSections"
		:userSettingsTitle="userSettingsTitle"
		:translate="translateForApp"
		:requiresApps="[]"
		:hideMenu="hideMenu"
		:pageGround="true"
		appId="launchpad">
		<!--
		  runtime-shell REQ-SHELL-012: `pageGround` puts the board grid on the
		  page ground instead of the white content panel.
		  runtime-shell REQ-SHELL-009 / REQ-SHELL-020: only the dashboard
		  canvas (and a kiosk view) hides the navigation; it carries its
		  destinations in the workspace's own More menu. Every other page
		  renders the standard app navigation from the manifest menu, with
		  the normal content padding and no floating More.
		-->
		<!--
			The user settings dialog. Every per-person setting lives here;
			LaunchPad adds nothing to Nextcloud's personal settings (Ruben,
			11 Oct 2026). The app's own sections go in #user-settings-sections,
			in board LpPersonal's order (personal-settings REQ-PSET-001):
			Samenvatting per e-mail, Gebruikscijfers, Verborgen widgets, Mijn profiel; the library keeps
			drawing credentials, notifications, the walkthrough replay and
			integrations after them, in the order of the userSettingsSections prop.
		-->
		<template #user-settings-sections>
			<DigestSettings />
			<AnalyticsOptOutSettings />
			<HiddenWidgetsSettings />
			<ProfileFieldsSettings />
		</template>
	</CnAppRoot>
</template>

<script>
import { CnAppRoot } from '@conduction/nextcloud-vue'
import { translate as ncTranslate } from '@nextcloud/l10n'
import { computed, defineAsyncComponent } from 'vue'
import { REQUIRED_OBJECT_PROP } from './constants/propDefinitions.js'
import { LAZY_ICON_CATALOGUE } from './services/iconCatalogue.js'
import { buildPeopleSource } from './services/widgetDataAdapters.js'
import { isKioskMode } from './utils/kioskMode.js'
import { readCanManageAnnouncements } from './utils/loadInitialState.js'
import { permits } from './utils/permissions.js'
import { readerLanguage } from './utils/readerLanguage.js'
import { linkRuntimeMenu } from './utils/runtimeDashboardMenu.js'

// The app's sections of the user settings dialog render only once that dialog
// opens, so they load then instead of with the workspace (WSP2, launchpad-main split).
const AnalyticsOptOutSettings = defineAsyncComponent(
	() => import('./views/settings/AnalyticsOptOutSettings.vue'),
)
const DigestSettings = defineAsyncComponent(
	() => import('./views/settings/DigestSettings.vue'),
)
const HiddenWidgetsSettings = defineAsyncComponent(
	() => import('./views/settings/HiddenWidgetsSettings.vue'),
)
const ProfileFieldsSettings = defineAsyncComponent(
	() => import('./views/settings/ProfileFieldsSettings.vue'),
)

/**
 * The routes that are the dashboard canvas, whose workspace carries its own
 * More menu and which render no navigation panel (REQ-SHELL-009).
 *
 * @spec openspec/changes/archive/2026-12-04-standard-navigation-on-app-pages/specs/runtime-shell/spec.md
 */
export const DASHBOARD_ROUTES = ['Workspace', 'dashboard-detail']

/**
 * The sections `CnAppNav` renders. An entry in any other section (for
 * example `integrations`, which lives in the per-user settings dialog) is
 * not a panel destination and is not offered as one.
 */
const PANEL_SECTIONS = ['main', 'footer', 'settings']

/**
 * The manifest menu entries the navigation panel would render for an
 * account: the same permission test as `CnAppNav.passesPermission`
 * (an entry without `permission` is for everyone), the panel's sections,
 * sorted by `order`. `visibleIf.appInstalled` is honoured against
 * `OC.appswebroots`, as the panel does; the app's manifest declares no
 * other predicate.
 *
 * @param {object} manifest The bundled manifest (with fragments merged).
 * @param {string[]} permissions The permission strings this account holds.
 * @return {object[]} The entries, in panel order.
 * @spec openspec/changes/archive/2026-12-04-standard-navigation-on-app-pages/specs/runtime-shell/spec.md
 */
export function panelEntriesFor(manifest, permissions) {
	const roots = (typeof window !== 'undefined' && window.OC?.appswebroots) || null
	return (manifest?.menu ?? [])
		.filter((item) => item && PANEL_SECTIONS.includes(item.section ?? 'main'))
		.filter((item) => !item.permission || permits(item.permission, permissions))
		.filter((item) => {
			const app = item.visibleIf?.appInstalled
			return !app || !roots || Object.hasOwn(roots, app)
		})
		.slice()
		.sort((a, b) => (a.order ?? 0) - (b.order ?? 0))
}

/**
 * Root component — mounts `CnAppRoot`, which renders the shared chrome
 * (`CnAppNav` from `manifest.menu`, including ADR-114's four footer
 * destinations) around a `router-view`.
 *
 * 🔴 THIS APP USED TO ROOT ON `WorkspaceApp` DIRECTLY, with no router. It
 * declared nine pages in its manifest and served one: `/store`, `/reports` and
 * `/flows` all redirected to the dashboard. `WorkspaceApp` is the `/` and
 * `/dashboards/:id` route's view now (`launchpad-manifest-tier-3`).
 *
 * The bespoke skip link is gone with it. It existed BECAUSE this app did not
 * root on `NcContent` and so did not inherit Nextcloud's; `CnAppRoot` renders
 * `NcContent`, so the platform one is there and two bypass links would be
 * worse than one. `#launchpad-main-content` keeps `tabindex="-1"`, which the
 * quick-search Esc contract needs independently.
 *
 * Injects the runtime-manifest reactive ref from the root `provide` set up
 * in `main.js` (ADR-036 Decision 8). The manifest starts as the bundled
 * stub and is replaced with the per-user manifest once the async fetch
 * completes.
 */
export default {
	name: 'App',
	components: {
		CnAppRoot,
		AnalyticsOptOutSettings,
		DigestSettings,
		HiddenWidgetsSettings,
		ProfileFieldsSettings,
	},

	inject: {
		/**
		 * Reactive Vue.observable wrapping the current manifest value.
		 * Initial value is the bundled stub; replaced by the runtime fetch.
		 *
		 * @type {{ value: object }}
		 */
		runtimeManifest: {
			from: 'runtimeManifest',
			default: null,
		},

		/**
		 * Reactive Vue.observable tracking whether the manifest fetch is
		 * in flight. False once the fetch resolves or fails.
		 *
		 * @type {{ value: boolean }}
		 */
		manifestLoading: {
			from: 'manifestLoading',
			default: () => ({ value: false }),
		},
	},

	/**
	 * @spec openspec/specs/runtime-shell/spec.md
	 * @spec openspec/changes/archive/2026-11-25-people-new-colleagues/specs/people-widget/spec.md#requirement-the-people-widget-can-list-new-colleagues-req-ppl-014
	 */
	provide() {
		// Re-provide the reactive manifest refs so deeply nested
		// descendants don't need to prop-drill through WorkspaceApp/Views.
		// `cnIconCatalogue` feeds CnIconBrowser instances inside widget config
		// forms (which can't easily receive an `icons` prop) the full MDI set.
		return {
			runtimeManifest: this.runtimeManifest,
			manifestLoading: this.manifestLoading,
			cnIconCatalogue: LAZY_ICON_CATALOGUE,
			// runtime-shell REQ-SHELL-009: what the canvas More menus read. A
			// computed ref, because provide() runs once and the route changes.
			launchpadChrome: computed(() => this.chromeState),
			// people-new-colleagues REQ-PPL-014: the people widget form asks
			// whether a start date field exists; placements re-provide their own.
			cnPeopleSource: buildPeopleSource(),
			// widget-texts-per-language REQ-WTL-003: nextcloud-vue renderers resolve
			// widget texts to the reader's language with the dashboard's primary as fallback.
			cnWidgetReaderLanguage: readerLanguage,
		}
	},

	props: {
		/**
		 * Bundled (stub) manifest from the bootstrap. `liveManifest` prefers
		 * the runtime one once it arrives.
		 */
		manifest: REQUIRED_OBJECT_PROP,

		/**
		 * V2 kind-tagged registry (ADR-036). `CnPageRenderer` resolves every
		 * `type: "custom"` page's `component` string against it.
		 */
		registry: REQUIRED_OBJECT_PROP,

		/**
		 * Declarative page-type components, from the library's defaults.
		 */
		pageTypes: REQUIRED_OBJECT_PROP,

		/**
		 * The permission strings this account holds, built by
		 * `utils/permissions.js` from the server's `isAdmin` answer and
		 * forwarded to `CnAppNav`'s filter.
		 *
		 * 🔴 THIS PROP USED TO BE ABSENT, and its absence was the bug.
		 * `manifest.menu` declares `permission: "admin"` on `admin-templates`
		 * and `admin-settings`, and `CnAppNav.passesPermission` reads a missing
		 * or empty list as "the app did not say" and renders the entry anyway:
		 *
		 *     if (!this.permissions || this.permissions.length === 0) return true
		 *
		 * So both admin entries rendered for every authenticated account and
		 * the declaration did nothing. `currentPermissions()` never answers an
		 * empty array, which is what keeps that escape from firing.
		 *
		 * `required: false` with a DENYING default rather than `required: true`:
		 * a mount that forgets this prop should hide the gated entries, not
		 * throw a dev-only warning in production and show them.
		 */
		permissions: {
			type: Array,
			default: () => ['user'],
		},
	},

	data() {
		return {
			/** The first navigation threw or was aborted, so the start location stays. */
			firstRouteFailed: false,
		}
	},

	computed: {
		/**
		 * The sections of the user settings dialog, in board LpPersonal's
		 * order: the app's own (My profile), then the credentials, and the
		 * library's notifications, walkthrough replay and integrations.
		 *
		 * @return {string[]} Section keys for CnAppRoot.
		 * @spec openspec/specs/people-widget/spec.md
		 */
		userSettingsSections() {
			return [
				'app',
				'credentials',
				'notifications',
				'walkthrough',
				'integrations',
			]
		},

		/**
		 * Whether `CnAppRoot` hides the navigation panel: on the dashboard
		 * canvas (`Workspace`, `dashboard-detail`), whose workspace carries
		 * the destinations in its own More menu as core's Dashboard has no
		 * navigation either, and in a kiosk view (`?kiosk=1`,
		 * REQ-KIOSK-001), which has no chrome. Also hidden until the first
		 * route has resolved (vue-router's start location matches nothing),
		 * so a dashboard never mounts it for a moment (#3435), unless that
		 * first navigation failed: then the navigation is the way out. Every
		 * other page of the app renders the standard app navigation
		 * (REQ-SHELL-020).
		 *
		 * @return {boolean} True to hide the navigation on this route.
		 * @spec openspec/changes/archive/2026-12-04-standard-navigation-on-app-pages/specs/runtime-shell/spec.md
		 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
		 */
		hideMenu() {
			if (isKioskMode()) {
				return true
			}
			const route = this.$route
			if (
				!this.firstRouteFailed
				&& route
				&& !route.name
				&& Array.isArray(route.matched)
				&& route.matched.length === 0
			) {
				return true
			}
			return DASHBOARD_ROUTES.includes(route?.name)
		},

		/**
		 * The entries the panel would have rendered for this account, from
		 * the app's own manifest: `CnAppNav`'s permission filter, its three
		 * sections, its order. The runtime manifest's one-entry-per-dashboard
		 * list is left to the dashboard switcher, which stands beside the
		 * menu that renders these.
		 *
		 * @return {object[]} The visible menu entries, sorted by `order`.
		 * @spec openspec/changes/archive/2026-12-04-standard-navigation-on-app-pages/specs/runtime-shell/spec.md
		 */
		chromeMenuEntries() {
			return panelEntriesFor(this.manifest, this.permissions)
		},

		/**
		 * The decision the canvas More menus (`DashboardMoreMenu`,
		 * `StartPageMenu`) render from (REQ-SHELL-009). Where the panel is
		 * hidden, the menus carry its entries.
		 *
		 * @return {{ railSuppressed: boolean, entries: object[], isAdmin: boolean, canManageAnnouncements: boolean, includePersonalSettings: boolean }}
		 * @spec openspec/changes/archive/2026-12-04-standard-navigation-on-app-pages/specs/runtime-shell/spec.md
		 * @spec openspec/changes/archive/2026-11-28-more-menu-favourites/tasks.md#task-10
		 */
		chromeState() {
			return {
				railSuppressed: this.hideMenu,
				entries: this.chromeMenuEntries,
				isAdmin: permits('admin', this.permissions),
				canManageAnnouncements: readCanManageAnnouncements(),
				includePersonalSettings:
					this.manifest?.nav?.includePersonalSettings !== false,
			}
		},

		/**
		 * The user settings dialog carries the name of the menu item that opens it (board LpPersonal).
		 *
		 * @return {string} The translated title.
		 */
		userSettingsTitle() {
			return ncTranslate('launchpad', 'Personal settings')
		},

		/**
		 * Whether the shared first-open support note ("Support LaunchPad":
		 * donate, get support, suggest a feature, review) is mounted for this
		 * account: administrators only (REQ-SHELL-008).
		 *
		 * It used to open for everyone, over the start page an administrator
		 * had just rolled out to a group (#782). The note asks for things only
		 * an administrator can act on, so it is theirs. `CnAppRoot` takes
		 * `false` to opt out; any other value keeps its default, which is the
		 * library's per-user "once ever" behaviour for the administrator.
		 *
		 * @return {boolean} false for a non-admin account.
		 * @spec openspec/specs/runtime-shell/spec.md#req-shell-008
		 */
		supportNoteForThisAccount() {
			return permits('admin', this.permissions)
		},

		/**
		 * The manifest CnAppRoot should render.
		 *
		 * Prefers the runtime one once `main.js`'s fetch resolves, and falls
		 * back to the bundled stub — which is what the menu and the route
		 * table were built from at boot.
		 *
		 * @return {object} The manifest.
		 *
		 * @spec openspec/changes/launchpad-manifest-tier-3/specs/manifest-routing/spec.md#requirement-req-route-004-the-shared-chrome-renders-with-the-workspace-inside-it
		 */
		liveManifest() {
			const runtime = this.runtimeManifest?.value
			if (!runtime) {
				return this.manifest
			}

			/*
			 * MERGED, NOT REPLACED, and the difference is the whole app.
			 *
			 * `/api/manifest` is NOT this app's manifest. ManifestController
			 * says so in its own docblock: it assembles a document from the
			 * user's OpenRegister dashboard objects, one `type: "dashboard"`
			 * page and one menu entry per dashboard, and "when the user has no
			 * dashboards the manifest returns empty pages/menu".
			 *
			 * This used to be `runtime ?? this.manifest`. An empty object is
			 * truthy, so a user with no dashboards got a manifest with NO pages
			 * and NO menu — and since `launchpad-manifest-tier-3` builds the
			 * router and the nav FROM the manifest, the app rendered nothing at
			 * all. Measured on a clean install: `#workspace-vue` held 7 bytes,
			 * an empty comment, against 43,564 for the same instance before the
			 * tier-3 adoption.
			 *
			 * A user WITH dashboards was no better off, only less obviously:
			 * the runtime document still replaced the nine declared pages, the
			 * ADR-114 footer and the walkthrough, which is what the chrome and
			 * routing specs were failing on.
			 *
			 * So the two are composed, which is what each is for. The bundled
			 * manifest owns the app's declared surfaces; the runtime one
			 * contributes the dashboards that only the server can know about,
			 * and the live `runtime` block.
			 */
			const byId = (entries) => {
				const seen = new Map()
				for (const entry of entries) {
					if (entry && entry.id !== undefined) {
						seen.set(entry.id, entry)
					}
				}
				return [...seen.values()]
			}

			return {
				...this.manifest,
				...(runtime.runtime ? { runtime: runtime.runtime } : {}),
				pages: byId([
					...(this.manifest.pages ?? []),
					...(runtime.pages ?? []),
				]),

				// The router knows only the bundled pages: a runtime dashboard
				// entry links to `/dashboards/:id`, not to its own page id.
				menu: byId([
					...(this.manifest.menu ?? []),
					...linkRuntimeMenu(
						runtime.menu,
						runtime.pages,
						this.manifest.pages,
					),
				]),
			}
		},
	},

	/**
	 * Registered before the first navigation can settle: `isReady()` called
	 * after a failure would never settle.
	 *
	 * @spec openspec/changes/archive/2026-12-04-standard-navigation-on-app-pages/specs/runtime-shell/spec.md
	 */
	created() {
		this.$router?.isReady?.().catch(() => {
			this.firstRouteFailed = true
		})
	},

	/**
	 * @spec openspec/specs/people-widget/spec.md
	 */
	mounted() {
		window.addEventListener('hashchange', this.openUserSettingsFromHash)
		this.openUserSettingsFromHash()
	},

	/**
	 * @spec openspec/specs/people-widget/spec.md
	 */
	beforeUnmount() {
		window.removeEventListener('hashchange', this.openUserSettingsFromHash)
	},

	methods: {
		/**
		 * Translate a string the manifest carries (menu labels, page titles
		 * and descriptions, setup and walkthrough copy) in LaunchPad's own
		 * catalogue. `CnAppRoot` never imports an app's `t()`; without this
		 * its default is the identity, and every manifest string stayed
		 * English for a Dutch reader although `l10n/nl.js` has them all.
		 *
		 * @param {string} key The text as the manifest writes it.
		 * @param {object} [vars] Placeholder values.
		 * @return {string} The translation, or the key when there is none.
		 * @spec exclude wiring only: hands the library the app's translator. Which strings exist and what they say is specified where the manifest declares them.
		 */
		translateForApp(key, vars) {
			return ncTranslate('launchpad', key, vars)
		},

		/**
		 * The mounted CnAppRoot, or null before it mounts.
		 *
		 * @return {object|null} The CnAppRoot instance.
		 * @spec openspec/specs/people-widget/spec.md
		 */
		appRoot() {
			return this.$refs.appRoot || null
		},

		/**
		 * Open the user settings dialog when the location hash is
		 * `#user-settings`, the deep link that replaces the old forms in
		 * Nextcloud's personal settings.
		 *
		 * @return {void}
		 * @spec openspec/specs/people-widget/spec.md
		 */
		openUserSettingsFromHash() {
			const root = this.appRoot()
			if (root && window.location.hash === '#user-settings') {
				root.userSettingsOpen = true
			}
		},
	},
}
</script>
