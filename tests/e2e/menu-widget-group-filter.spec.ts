// SPDX-License-Identifier: EUPL-1.2
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * A Menu widget's items are filtered by the reader's groups on the server
 * (menu-widget REQ-MENU-012): a share recipient gets only the items of their
 * groups, a screen gets only the items for everyone, and the owner gets the
 * whole tree to edit. Each check also asserts an item that must be there, so
 * a payload that carries no menu at all cannot pass.
 *
 * Gate-19 @e2e traceability:
 *   @e2e menu-widget::sanne-sees-her-items
 *   @e2e menu-widget::a-screen-gets-only-public-items
 *   @e2e menu-widget::the-owner-edits-the-whole-tree
 *
 * @spec openspec/changes/archive/2026-11-30-menu-widget/tasks.md#task-2
 */

import type { APIRequestContext } from '@playwright/test'
import type { Principal } from './support/principals.ts'

import { expect, request, test } from '@playwright/test'
import { BASE_URL } from './support/baseUrl.ts'
import { removeDashboards, seedMenuDashboard } from './support/menuWidget.ts'
import {
	addToGroup,
	adminContext,
	API,
	createGroup,
	createPrincipal,
	publishForRecipients,
	removeGroup,
	removePrincipal,
	shareWith,
} from './support/principals.ts'

const APP = '/index.php/apps/launchpad'
const RUN = Date.now()
const KCC = `e2e-kcc-${RUN}`
const TEAM_INFO = `e2e-team-informatie-${RUN}`
const PUBLIC_ITEM = `Intranet ${RUN}`
const KCC_ITEM = `Klantcontact ${RUN}`
const TEAM_ITEM = `Woo-verzoeken ${RUN}`

const CONTENT = {
	title: 'Menu',
	style: 'tree',
	items: [
		{
			id: 'pub',
			label: PUBLIC_ITEM,
			url: '/apps/files',
			groupVisibility: null,
			children: [],
		},
		{
			id: 'werk',
			label: `Werkinstructies ${RUN}`,
			url: '',
			groupVisibility: [KCC, TEAM_INFO],
			children: [
				{
					id: 'kcc',
					label: KCC_ITEM,
					url: '/apps/files',
					groupVisibility: [KCC],
					children: [],
				},
				{
					id: 'woo',
					label: TEAM_ITEM,
					url: '/apps/files',
					groupVisibility: [TEAM_INFO],
					children: [],
				},
			],
		},
	],
}

let admin: APIRequestContext
let sanne: Principal | null = null
let dashboard: { id: number; uuid: string } | null = null
const dashboards: number[] = []

test.describe.configure({ mode: 'serial' })

test.beforeAll(async () => {
	admin = await adminContext()
	await createGroup(admin, KCC)
	await createGroup(admin, TEAM_INFO)
	sanne = await createPrincipal(admin, 'e2e-sanne')
	await addToGroup(admin, sanne.username, KCC)
	const seeded = await seedMenuDashboard(admin, `E2E Menu groups ${RUN}`, {
		content: CONTENT,
	})
	dashboard = { id: seeded.id, uuid: seeded.uuid }
	dashboards.push(seeded.id)
	await shareWith(admin, seeded.id, sanne.username, 'view_only')
	// A shared dashboard reaches its readers once published (REQ-DASH-036).
	await publishForRecipients(admin, seeded.id)
})

test.afterAll(async () => {
	if (dashboard !== null) {
		await admin.delete(`${API}/dashboards/${dashboard.uuid}/screen-link`)
	}
	await removeDashboards(admin, dashboards)
	await removePrincipal(admin, sanne)
	await removeGroup(admin, KCC)
	await removeGroup(admin, TEAM_INFO)
	await admin.dispose()
})

test('a reader in KCC gets Klantcontact, and Woo-verzoeken is not in the response at all', async () => {
	const res = await sanne!.api.get(`${API}/dashboard/${dashboard!.id}`)
	expect(res.status(), await res.text()).toBe(200)
	const body = await res.text()
	expect(body).toContain(PUBLIC_ITEM)
	expect(body).toContain(KCC_ITEM)
	expect(body).not.toContain(TEAM_ITEM)
})

test('a screen gets only the items for everyone', async () => {
	const created = await admin.post(
		`${API}/dashboards/${dashboard!.uuid}/screen-link`,
	)
	expect(created.status(), await created.text()).toBeLessThan(300)
	const link = JSON.stringify(await created.json())
	const token = link.split('/kiosk/')[1]?.split(/["?#\\]/)[0] ?? ''
	expect(token, link).not.toBe('')

	const anon = await request.newContext({
		baseURL: BASE_URL,
		storageState: { cookies: [], origins: [] },
	})
	try {
		const res = await anon.get(`${APP}/kiosk/${token}`, {
			headers: { Accept: 'application/json' },
		})
		expect(res.status()).toBe(200)
		const body = await res.text()
		expect(body).toContain(PUBLIC_ITEM)
		expect(body).not.toContain(KCC_ITEM)
		expect(body).not.toContain(TEAM_ITEM)
	} finally {
		await anon.dispose()
	}
})

test('the owner reads the whole tree with its groups', async () => {
	const res = await admin.get(`${API}/dashboard/${dashboard!.id}`)
	expect(res.status(), await res.text()).toBe(200)
	const body = await res.text()
	expect(body).toContain(KCC_ITEM)
	expect(body).toContain(TEAM_ITEM)
	expect(body).toContain(TEAM_INFO)
})
