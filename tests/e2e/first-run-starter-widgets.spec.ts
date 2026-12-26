/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The first-run empty state's two buttons (board LpFirstTime), proved against
 * the real create endpoint: "Create my first dashboard (with starter widgets)"
 * stores the six starter widgets, "Start empty" stores none, and a create
 * without a choice keeps the default bundle.
 *
 * The empty state itself does not render on the shared instance: every account
 * resolves to the seeded `default`-group dashboard first (see REQ-SHELL-005).
 * The buttons send `widgets: 'starters'` and `widgets: 'none'` (pinned by
 * src/views/__tests__/WorkspaceApp.behaviour.spec.js); this spec sends the
 * same bodies as a fresh account and reads back what was stored.
 *
 * Gate-19 @e2e traceability:
 *   @e2e runtime-shell::a-first-dashboard-with-starter-widgets
 *   @e2e runtime-shell::a-first-dashboard-started-empty
 *   @e2e app-tile-widget::a-first-dashboard-for-a-person-with-files-and-mail
 *
 * @spec openspec/specs/runtime-shell/spec.md#req-shell-005
 * @spec openspec/changes/app-tile-widget/specs/app-tile-widget/spec.md#requirement-a-first-dashboard-starts-with-a-tile-per-most-used-app-req-apptile-003
 */

import type { APIRequestContext } from '@playwright/test'
import type { Principal } from './support/principals.ts'

import { expect, test } from '@playwright/test'
import {
	readSettings,
	restoreSettings,
	writeSettings,
} from './support/adminSettings.ts'
import { readPlacements } from './support/ownDashboard.ts'
import {
	adminContext,
	API,
	assertActingAs,
	createPrincipal,
	removePrincipal,
} from './support/principals.ts'

const STARTERS_AFTER_APPS = [
	'calendar',
	'nc-widget',
	'files',
	'weather',
	'announcements',
]

/**
 * The placements a test put on a dashboard: every one but the title.
 *
 * @param ps The placements.
 * @return Them without the title.
 */
function withoutTitle<T extends { widgetId?: unknown }>(ps: T[]): T[] {
	return ps.filter((p) => p.widgetId !== 'title')
}

test.describe('REQ-SHELL-005: the first dashboard starts with the starter widgets, or empty', () => {
	let admin: APIRequestContext
	let baseline: Record<string, unknown> | null = null
	let owner: Principal | null = null

	test.beforeEach(async () => {
		admin = await adminContext()
		baseline = await readSettings(admin)
		await writeSettings(admin, { allowUserDash: true, allowMultiDash: true })
		owner = await createPrincipal(admin, 'e2e-starters')
		await assertActingAs(owner.api, owner.username)
	})

	test.afterEach(async () => {
		await removePrincipal(admin, owner)
		owner = null
		await restoreSettings(admin, baseline)
		await admin.dispose()
	})

	/**
	 * Create a dashboard as the owner and return its id.
	 *
	 * @param body The create body.
	 * @return The new dashboard's id.
	 */
	async function create(body: Record<string, unknown>): Promise<number> {
		const res = await owner!.api.post(`${API}/dashboard`, { data: body })
		expect(res.status(), await res.text()).toBe(201)
		const json = await res.json()
		const id = Number((json.dashboard ?? json.data?.dashboard)?.id)
		expect(id, JSON.stringify(json)).toBeGreaterThan(0)
		return id
	}

	// @e2e runtime-shell::a-first-dashboard-with-starter-widgets
	// @e2e app-tile-widget::a-first-dashboard-for-a-person-with-files-and-mail
	test('with starter widgets stores an app tile per most-used app and the other starters, and no choice keeps the default bundle', async () => {
		const starters = await create({ name: 'My workspace', widgets: 'starters' })
		// The title every dashboard gets (REQ-TTL-002) is left out.
		const stored = withoutTitle(await readPlacements(owner!.api, starters))
		// An app tile is the App or link tile in app mode since app-link-tile-widget
		// (REQ-APPTILE-001): `tile` with `content.mode: 'app'`, no longer `app-tile`.
		const isAppTile = (p: {
			widgetId?: unknown
			content?: { mode?: unknown }
		}) => p.widgetId === 'tile' && p.content?.mode === 'app'
		const tiles = stored.filter(isAppTile)
		expect(tiles.length).toBeGreaterThan(0)
		expect(tiles.length).toBeLessThanOrEqual(4)
		expect(stored.slice(0, tiles.length).every(isAppTile)).toBe(true)
		expect(stored.slice(tiles.length).map((p) => p.widgetId)).toEqual(
			STARTERS_AFTER_APPS,
		)
		// Files is in every account's app menu and is the most-used app.
		expect(tiles[0].content?.appId).toBe('files')

		// CONTROL: the same request without a choice is still the default bundle.
		const plain = await create({ name: 'Second' })
		const bundle = withoutTitle(await readPlacements(owner!.api, plain)).map(
			(p) => p.widgetId,
		)
		expect(bundle).toEqual(['tile', 'tile', 'tile', 'files'])
	})

	// @e2e runtime-shell::a-first-dashboard-started-empty
	test('start empty stores a dashboard without widgets', async () => {
		const empty = await create({ name: 'My workspace', widgets: 'none' })
		// Only the title, which every dashboard has (REQ-TTL-002).
		expect(
			(await readPlacements(owner!.api, empty)).map((p) => p.widgetId),
		).toEqual(['title'])
	})
})
