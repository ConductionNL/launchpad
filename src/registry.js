/**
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

import { generateUrl } from '@nextcloud/router'
// The dashboard view is the page nearly every visit lands on, so it ships in
// launchpad-main and renders in the same task as the app mount. As a lazy chunk
// it evaluated only after Nextcloud's own load handlers, ~100 ms later on
// screen (first useful content, ADR-124).
// @spec openspec/specs/runtime-shell/spec.md
import WorkspaceApp from './views/WorkspaceApp.vue'
import { createConnectionHandlers } from './services/connectionRegistry.js'

/**
 * Header-action handlers as `kind: 'handler'` entries, which CnIndexPage
 * resolves by name. A function, because Add integration leaves the app for
 * integriq's Connections overview and a `navigate` action only pushes a route
 * inside this app.
 *
 * @spec openspec/changes/adopt-connection-registry/specs/app-connections/spec.md#requirement-req-lp-conn-004-an-admin-reads-the-connections-on-an-integrations-page
 */
const handlers = Object.fromEntries(
	Object.entries(createConnectionHandlers({
		generateUrl,
		assign: (url) => window.location.assign(url),
	})).map(([name, handler]) => [name, { kind: 'handler', handler }]),
)

export default {
	WorkspaceApp: { kind: 'page', component: WorkspaceApp },
	...handlers,
}
