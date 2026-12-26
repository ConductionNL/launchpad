/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * demo-seed: a view-all link an earlier conduction seed stored with
 * `placement: header` moves to the card footer on upgrade; a header link a
 * user set on purpose stays.
 *
 * HOW AN UPGRADE IS STAGED. The move is the post-migration repair step
 * `MoveSeededViewAllLinksToFooter` (appinfo/info.xml). `occ maintenance:repair`
 * runs every enabled app's post-migration steps, as app-link-tile-upgrade.spec.ts
 * stages its upgrade. The placements an older seed stored are written through
 * the widget API, and the test checks they are stored with `placement: header`
 * before the repair runs.
 *
 * Gate-19 @e2e traceability:
 *   @e2e demo-seed::a-board-seeded-before-the-widget-chrome-is-upgraded
 *
 * @spec openspec/changes/conduction-dashboard-seed/specs/demo-seed/spec.md#requirement-a-seeded-cards-view-all-link-sits-in-its-footer
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	deprovisionUser,
	provisionThrowawayUser,
} from './fixtures/secondary-user.ts'
import { describeRun, runOcc } from './support/occ.ts'
import { contextFor } from './support/principals.ts'

const ADMIN = {
	user: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	pass: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}

const API = '/index.php/apps/launchpad/api'

/** The Mijn taken view-all link as seeds before the widget chrome stored it. */
const SEEDED = {
	label: { nl: 'Alle taken', en: 'All tasks' },
	href: '/index.php/apps/tasks/',
	placement: 'header',
}

/** A header link a user set on purpose. */
const OWN = {
	label: 'Mijn lijst',
	href: '/index.php/apps/tasks/',
	placement: 'header',
}

type Account = { username: string; password: string }

let account: Account | null = null
let dashboardId = 0
let seededId = 0
let ownId = 0

test.describe.configure({ mode: 'serial' })
test.setTimeout(180_000)

/**
 * An API context as the throwaway owner.
 *
 * @return the context; the caller disposes it.
 */
async function ownerApi(): Promise<APIRequestContext> {
	return contextFor(account!.username, account!.password)
}

/**
 * The content of a placement as an object, whether the API sends it as JSON text or parsed.
 *
 * @param placement the placement.
 * @return the content.
 */
function contentOf(placement: Record<string, any>): Record<string, any> {
	const content = placement.content ?? placement.contentArray ?? {}
	return typeof content === 'string' ? JSON.parse(content || '{}') : content
}

/**
 * The stored header link of a placement, read as the owner.
 *
 * @param id the placement id.
 * @return the header link.
 */
async function headerLinkOf(id: number): Promise<Record<string, any>> {
	const api = await ownerApi()
	try {
		const res = await api.get(`${API}/dashboard/${dashboardId}`)
		expect(res.status(), await res.text()).toBe(200)
		const body = await res.json()
		const placements = (body.placements ?? body.data?.placements ?? []) as Array<
			Record<string, any>
		>
		const placement = placements.find((p) => Number(p.id) === id)
		expect(placement, `placement ${id} is gone`).toBeTruthy()
		return contentOf(placement!).headerLink ?? {}
	} finally {
		await api.dispose()
	}
}

/**
 * Place an object-list with a header link on the owner's dashboard.
 *
 * @param api the owner's API context.
 * @param gridY the row it stands on.
 * @param headerLink the stored header link.
 * @return the placement id.
 */
async function place(
	api: APIRequestContext,
	gridY: number,
	headerLink: Record<string, any>,
): Promise<number> {
	const widget = await api.post(`${API}/dashboard/${dashboardId}/widgets`, {
		data: {
			widgetId: 'object-list',
			gridX: 0,
			gridY,
			gridWidth: 4,
			gridHeight: 4,
			content: { register: 'tasks', schema: 'nc-task', headerLink },
		},
	})
	expect(widget.status(), await widget.text()).toBeLessThan(300)
	const placed = await widget.json()
	const id = Number((placed.placement ?? placed.data ?? placed).id)
	expect(id).toBeGreaterThan(0)
	return id
}

test.beforeAll(async () => {
	const admin = await contextFor(ADMIN.user, ADMIN.pass)
	try {
		const enable = await admin.put(`${API}/admin/settings`, {
			data: { allowUserDash: true },
		})
		expect(enable.status(), await enable.text()).toBeLessThan(300)
	} finally {
		await admin.dispose()
	}

	account = await provisionThrowawayUser('e2e-view-all-footer')
	const api = await ownerApi()
	try {
		const created = await api.post(`${API}/dashboard`, {
			data: { name: 'E2E seeded view-all links', widgets: 'none' },
		})
		expect(created.status(), await created.text()).toBeLessThan(300)
		const body = await created.json()
		dashboardId = Number((body.dashboard ?? body.data?.dashboard ?? body).id)

		// GIVEN a Mijn taken card that stores "Alle taken" with placement header, and a user's own header link.
		seededId = await place(api, 0, SEEDED)
		ownId = await place(api, 4, OWN)
	} finally {
		await api.dispose()
	}
})

test.afterAll(async () => {
	if (account) {
		await deprovisionUser(account.username)
	}
})

// @e2e demo-seed::a-board-seeded-before-the-widget-chrome-is-upgraded
test('a seeded "Alle taken" header link moves to the footer on upgrade, a user header link stays, a second run changes nothing', async () => {
	expect(
		(await headerLinkOf(seededId)).placement,
		'the fixture is not stored as an old seed',
	).toBe('header')

	// WHEN Launchpad is upgraded (its post-migration repair steps run).
	const repair = await runOcc('maintenance:repair')
	expect(repair.code, describeRun(repair)).toBe(0)
	expect(repair.stdout).toContain(
		'Move the seeded view-all links into the card footer',
	)

	// THEN the seeded link carries no placement, so it draws in the footer, label and link kept.
	const moved = await headerLinkOf(seededId)
	expect(moved).toEqual({ label: SEEDED.label, href: SEEDED.href })

	// AND a header link with another label keeps placement header.
	expect(await headerLinkOf(ownId)).toEqual(OWN)

	// AND running the upgrade again changes nothing.
	const again = await runOcc('maintenance:repair')
	expect(again.code, describeRun(again)).toBe(0)
	expect(await headerLinkOf(seededId)).toEqual(moved)
	expect(await headerLinkOf(ownId)).toEqual(OWN)
})
