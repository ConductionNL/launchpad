/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * V2 kind-tagged component registry (ADR-036). `CnPageRenderer` resolves every
 * `type: "custom"` page's `component` string against the `kind: "page"` entries
 * here, so a page declaring a component name that is absent renders nothing.
 *
 * 🔴 `WorkspaceApp` IS A PAGE HERE, WHICH IT WAS NOT BEFORE. Until
 * `launchpad-manifest-tier-3` it was the app's ONLY child — `App.vue` rendered
 * it directly and there was no router. It is the dashboard route's view now,
 * and the manifest names it, so it has to be resolvable by name.
 */

// The dashboard view is the page nearly every visit lands on, so it ships in
// launchpad-main and renders in the same task as the app mount. As a lazy chunk
// it evaluated only after Nextcloud's own load handlers, ~100 ms later on
// screen (first useful content, ADR-124).
// @spec openspec/specs/runtime-shell/spec.md
import { generateUrl } from '@nextcloud/router'
import WorkspaceApp from './views/WorkspaceApp.vue'
import { createConnectionHandlers } from './services/connectionRegistry.js'

// Header-action handlers, as `kind: 'handler'` entries (ADR-036): CnIndexPage
// resolves a manifest `headerActions[].handler` name here first. They used to
// live in a legacy `customComponents` map, which made CnAppRoot warn on every
// page load (review item 30, console audit L1). The Integrations page's Add
// integration is a FUNCTION because it leaves the app for integriq's
// Connections overview, and a header action's `navigate` only pushes a route
// inside this app (adopt-connection-registry).
const connectionHandlers = createConnectionHandlers({
	generateUrl,
	assign: (url) => window.location.assign(url),
})

export default {
	WorkspaceApp: { kind: 'page', component: WorkspaceApp },
	...Object.fromEntries(
		Object.entries(connectionHandlers).map(([name, handler]) => [
			name,
			{ kind: 'handler', handler },
		]),
	),
}
