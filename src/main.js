/*!
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Workspace entry point. Implements the ADR-036 Decision 8 runtime-manifest
 * pattern for launchpad: a 5-line stub manifest is bundled with the app; at boot
 * the frontend fetches GET /apps/launchpad/api/manifest and replaces the stub
 * with the per-user manifest assembled from the user's visible dashboards.
 *
 * launchpad is the proving ground for this pattern because it has no "default
 * home page" — every page is user-specific, making a bundled static manifest
 * meaningless. The pattern is what OpenBuild-built apps will also use.
 *
 * Boot sequence:
 *  1. Vue + Pinia initialised.
 *  2. Initial-state snapshot loaded from the NC server's HTML.
 *  3. Stub manifest imported — used as the initial value while the runtime
 *     fetch is in flight (prevents a flash of empty state in most cases).
 *  4. Vue instance mounted with stub manifest.
 *  5. Runtime fetch fires (fire-and-forget) — when it resolves the reactive
 *     `runtimeManifest` ref is updated; App.vue watches it and passes the
 *     live value down to CnAppRoot.
 */

// Populate the shared dashboard widget catalog. Each widget type self-registers
// via an import-time side effect aggregated in nc-vue; `sideEffects`
// tree-shaking (ADR-061) drops those bare side-effect imports unless a binding
// is used, which collapses the Add-Widget picker to only the types launchpad
// references directly (link + nc-widget). Calling this exported no-op forces
// the aggregator — and therefore every widget registration — into the bundle.
import {
	CnNcDashboardWidgetForm,
	CnNcWidgetWidget,
	CnPageRenderer,
	createLeanWebHistory,
	defaultPageTypes,
	registerBuiltinDashboardWidgets,
	registerDashboardWidget,
	registerIcons,
	registerTranslations,
	useAppManifest,
} from '@conduction/nextcloud-vue'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { createPinia } from 'pinia'
import { createApp, h, reactive } from 'vue'
import { createRouter, createWebHistory } from 'vue-router'
import App from './App.vue'
import { getWidgetTypeEntry } from './constants/widgetRegistry.js'
import { LAUNCHPAD_ICONS } from './icons.js'
import bundledStub from './manifest.json'
import registry from './registry.js'
import { probeFirstLoadSources } from './services/sourceAvailability.js'
import { widgetBridge } from './services/widgetBridge.js'
// Captures the boot address before the router's catch-all redirects it.
import { appBase } from './utils/bootPath.js'
import { installCarriedReads } from './utils/carriedApiReads.js'
import { applyCustomCss, GLOBAL_STYLE_ID } from './utils/customCss.js'
import { linkDeferredStyles } from './utils/deferredStyles.js'
import {
	handOverOffTheWorkspace,
	holdMountWhileShellShows,
	workspacePageIds,
} from './utils/firstPaintHandover.js'
import { preloadFirstLoadRenderers } from './utils/firstViewport.js'
import { loadInitialState } from './utils/loadInitialState.js'
import { logger } from './utils/logger.js'
import { permissionGuard, routesFromManifest } from './utils/manifestRoutes.js'
import { mergeManifestFragments } from './utils/mergeManifestFragments.js'
import { configureNcWidgetSource } from './utils/ncWidgetSource.js'
import { currentPermissions } from './utils/permissions.js'
import { runtimeManifestRequest } from './utils/runtimeManifestRequest.js'
import { whenLibraryTranslated } from './utils/whenLibraryTranslated.js'

import './publicPath.js'
// Captures the browser's install prompt early, for the phone install banner
// (platform-baseline REQ-PLB-009).
import './utils/installPrompt.js'
import 'gridstack/dist/gridstack.min.css'
// The library's own stylesheet (board look, widgets, dialogs) is not imported
// here: the build copies it to css/nextcloud-vue.css and the page preloads it
// (PageController::deferredStylesFor; linked by linkDeferredStyles), so the browser keeps it parsed between loads
// instead of this bundle inserting ~1 MB of CSS text on every page load.
import './styles/workspace.css'
import './styles/motion.css'
import './styles/kiosk.css'
import './styles/print.css'
registerBuiltinDashboardWidgets()

// Widget lists and items come from Launchpad's own routes, so the Nextcloud
// widget cards fill with the Dashboard app disabled.
configureNcWidgetSource()

// The library's own strings ("Good afternoon, {name}" in the greeting header,
// its dialogs and empty states) live in the `nextcloud-vue` translation
// domain, which only exists once the app registers it. Without this call a
// Dutch start page greeted in English.
// @spec openspec/changes/archive/2026-11-24-start-page-board-sync/specs/lpvandaag-start-page/spec.md#requirement-the-start-page-greets-the-reader
// With the app id, a library that reads its strings from launchpad's own
// l10n/<lang>.js (or fetches only the reader's catalogue) can do so; the
// mount waits for a returned promise, because t() is not reactive.
const libraryTranslationsReady = registerTranslations({ appId: 'launchpad' })

// Populate the shared CnIcon registry with the MDI icons LaunchPad's
// manifests name (ADR-077 rule 3).
//
// CnIcon resolves a manifest icon name only through this registry and has no
// fallback: a name that was never registered renders NOTHING — no glyph, no
// placeholder, no console error — so the menu entry just looks broken. This
// call has to happen before the app mounts, which is why it sits here beside
// the widget registration rather than inside a component.
registerIcons(LAUNCHPAD_ICONS)

// nc-vue's own `CnNcWidgetWidget/index.js` self-registers `nc-widget` with
// `form: null` — a "renderer-only" entry its header comment justifies as
// "the matching CnNcWidgetWidgetForm is not yet present in this tree". That
// comment is stale: this nc-vue version DOES ship `CnNcDashboardWidgetForm`
// (wired to `CnNcWidgetGridPicker`), it was just never plugged into the
// registration. `listWidgetTypes()` — what `CnAddWidgetModal`'s type picker
// calls — filters out any entry with a null form, so "Nextcloud widget" was
// silently unreachable from Add Widget with no error anywhere.
// Complete the wiring here using nc-vue's own public, documented
// last-registration-wins registry API (the identical pattern
// registerDashboardWidgets.js itself uses to re-register `table`,
// `object-list`, and `map` after their bare self-registration) — no fork of
// the vendored component required.
registerDashboardWidget('nc-widget', {
	renderer: CnNcWidgetWidget,
	form: CnNcDashboardWidgetForm,
	defaultContent: {
		widgetId: '',
		displayMode: 'vertical',
	},
	displayName: 'Nextcloud widget',
	icon: 'ViewDashboard',
})

// Tier 3 manifest adoption (ADR-024, `launchpad-manifest-tier-3`): the
// manifest is registered with nc-vue AND drives the route table below, so a
// page this app declares is a page it serves. Before this, it declared nine
// and served one — `/store`, `/reports` and `/flows` each redirected to the
// dashboard, because there was no router at all.
// `useAppManifest` comes from the package barrel. It was previously required
// from a `@conduction/nextcloud-vue/composables` SUBPATH, which the package
// does not expose (it declares no `exports` map) — so the require always threw
// and the surrounding try/catch silently skipped manifest registration
// entirely. Importing it from the barrel makes the registration actually run.
// nc-vue's merge and the runtime loader below share one `/api/manifest` request.
useAppManifest('launchpad', bundledStub, { fetcher: runtimeManifestRequest })
// Note: GridStack v12 dropped the separate `gridstack-extra.min.css`
// helper file — the per-column-count CSS rules used by responsive
// breakpoints are now generated dynamically by the engine at init time.

// ADR-037: merge per-OpenSpec-change manifest fragments (src/manifest.d/*.json)
// onto the bundled stub so concurrent same-app builds touch disjoint files and
// never conflict on the shared manifest. No-op until a real fragment is added.
const mergedManifest = mergeManifestFragments(bundledStub)

// Vue 3 has no global Vue constructor — t/n are installed as an app-level
// mixin on the instance created at the bottom of this file.
const pinia = createPinia()

// Load the typed initial-state snapshot for the workspace page. Every key
// declared in REQ-INIT-002 is filled (defaults applied for missing keys
// by the reader); descendants `inject(key, default)` to read.
const initialState = loadInitialState('workspace')

// The widget catalogue goes on OCA.Dashboard before any card mounts, so a
// card asks only the items API its widget serves (none for a widget the
// server does not have, when no role allow-list narrows the catalogue).
widgetBridge.setWidgetMetadata(initialState.widgets, {
	complete: initialState.allowedWidgets === null,
})

// platform-dashboard-theme-and-css REQ-THM-003 / D4: the administrator CSS for
// all of LaunchPad, already cleaned and scoped by the server, inserted as text.
applyCustomCss(GLOBAL_STYLE_ID, initialState.customCss)

// The renderers of the widgets on the first screen start loading now, from
// the placements the page carries, instead of once the dashboard view mounts
// (~300-400 ms later, after the app's first render).
preloadFirstLoadRenderers(initialState.dashboardFirstLoad, getWidgetTypeEntry)
// Lists and numbers that hide when their source is not here wait for that
// answer (REQ-TMPL-022): ask it now, not after the dashboard view renders.
probeFirstLoadSources(initialState.dashboardFirstLoad)

// --- Runtime manifest loader (ADR-036 Decision 8) ---
//
// `useRuntimeManifest` from @conduction/nextcloud-vue is available in
// nc-vue ≥ 1.0.0-beta.57 but may not be present in the local source alias
// used during development builds. We implement the same contract inline so
// the runtime-manifest wiring works regardless of the local lib version.
//
// The runtime manifest ref is passed as a prop to App.vue; App.vue passes
// it to CnAppRoot (once launchpad migrates to CnAppRoot). For now, the ref is
// provided via the root Vue instance's `provide` so any descendant that
// needs it can `inject('runtimeManifest', null)`.
//
// NO deep-merge — the API response fully replaces the stub on success.
const runtimeManifest = reactive({ value: mergedManifest })
const manifestLoading = reactive({ value: true })

;(async () => {
	try {
		const response = await runtimeManifestRequest()

		if (
			response
			&& response.status === 200
			&& response.data
			&& typeof response.data === 'object'
			&& response.data.$schema
		) {
			// Replace stub with live per-user manifest (no deep-merge per ADR-036)
			runtimeManifest.value = response.data
		}
	} catch (err) {
		// 404, network error, or unauthenticated — fall back to stub silently.
		// The existing launchpad UI works entirely from its Pinia stores and does
		// not depend on the manifest for page routing, so this is non-fatal.
		logger.warn('[launchpad] Runtime manifest fetch failed; using stub', err)
	} finally {
		manifestLoading.value = false
	}
})()
// --- End runtime manifest loader ---

// A CLONE, not the barrel export. Library barrel exports are non-extensible
// (webpack ESM module records) and the router attaches internal bookkeeping to
// a route's `component`, which throws on a frozen object in some bundle shapes.
const RoutePageRenderer = { ...CnPageRenderer }

/**
 * The base path vue-router should strip from the URL.
 *
 * ⚠️ Read from the LOCATION, with `generateUrl` only as the fallback. Nextcloud
 * serves an app under both `/apps/launchpad/…` and `/index.php/apps/launchpad/…`
 * and a base that assumes one form makes every route on the other miss — which
 * presents as the shell rendering with an empty content area, not as an error.
 *
 * @return {string} The router base.
 */
function routerBase() {
	return appBase(window.location.pathname)
}

// The permissions this account holds, from the server's own answer rather than
// from `window`. `initialState.isAdmin` is pushed by `PageController` and
// defaults to `false`, so a server that has not deployed the key yet denies
// rather than permits. One list, read by BOTH surfaces: the nav filter in
// `App.vue` and the route guard below. They used to disagree because the nav
// had no list at all.
const permissions = currentPermissions(initialState.isAdmin)

// Lean history: leaving the page saves the scroll without a forced restyle (nc-vue#2453).
const router = createRouter({
	history: createLeanWebHistory(createWebHistory, routerBase()),
	routes: routesFromManifest(mergedManifest, RoutePageRenderer),
})

// The route half of `permission`. Without it, hiding the nav entry is the whole
// gate and a typed URL walks straight past it.
router.beforeEach((to) => permissionGuard(to, permissions))

// first-paint-skeleton D4: only the dashboard view's grid hands the shell
// over; on any other page (Marketplace, Reports, Flows) it goes at once.
const workspacePages = workspacePageIds(mergedManifest)
router.afterEach((to) => handOverOffTheWorkspace(to, workspacePages))

// Shallow copies: the library exports `defaultPageTypes` and the registry as
// FROZEN module objects in some bundle shapes, and the renderer may attach
// bookkeeping to what it is handed.
const pageTypesProp = { ...defaultPageTypes }
const registryProp = { ...registry }

// The GETs the workspace page answered while it rendered (workspaceApiReads)
// are served from the page once, before any component asks for them.
installCarriedReads()

const app = createApp({
	name: 'LaunchpadRoot',
	render: () =>
		h(App, {
			manifest: mergedManifest,
			registry: registryProp,
			pageTypes: pageTypesProp,
			permissions,
		}),
})

// Global t/n — an app-level mixin replaces Vue 2's global Vue.mixin.
app.mixin({ methods: { t, n } })
app.use(pinia)
app.use(router)

// ADR-036 Decision 8: expose runtime manifest refs so descendants can
// reactively access the live per-user manifest. `reactive()` (Vue 2's
// Vue.observable) makes mutations propagate across the tree.
//
// Vue 3 moves provide() off the component options onto the app instance, so
// each key is registered individually rather than as a `provide:` object.
for (const [key, value] of Object.entries(initialState)) {
	app.provide(key, value)
}
app.provide('runtimeManifest', runtimeManifest)
app.provide('manifestLoading', manifestLoading)

// first-paint-skeleton D4: while the server's shell shows, the mounted page
// is laid out but hidden; the grid's first layout hands over (Views.vue).
// The page's big stylesheets load after the shell's first paint (deferredStyles.js).
linkDeferredStyles().then(() => {
	holdMountWhileShellShows()
	whenLibraryTranslated(libraryTranslationsReady, () =>
		app.mount('#workspace-vue'),
	)
})

export default app
