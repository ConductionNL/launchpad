/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A handler rearranges the team dashboard for themselves
 * (openspec/specs/dashboards-and-who-may-see-them/spec.md, REQ-DWMS-001).
 *
 * Olga owns a dashboard with six text widgets and shares it with a group at
 * view level. Pieter and Sanne are in the group. Pieter's personal layer
 * moves two widgets and hides a third; each of them then opens the page in
 * their own browser session.
 *
 * Gate-19 @e2e traceability:
 *   @e2e dashboards-and-who-may-see-them::a-handler-rearranges-the-team-dashboard-for-themselves
 *
 * @spec openspec/specs/dashboards-and-who-may-see-them/spec.md
 */

import type { APIRequestContext, Browser, Page } from '@playwright/test'
import type { Principal } from './support/principals.ts'

import { expect, test } from '@playwright/test'
import { loginAs } from './fixtures/secondary-user.ts'
import {
	allowManyPersonalDashboards,
	publication,
	removeTree,
} from './support/dashboardHierarchy.ts'
import {
	addToGroup,
	adminContext,
	API,
	createGroup,
	createPrincipal,
	removeGroup,
	removePrincipal,
	seedDashboardWithWidget,
} from './support/principals.ts'
import { postShare } from './support/shareApi.ts'

const T = Date.now()

let admin: APIRequestContext
let restoreSettings: (() => Promise<void>) | null = null
let olga: Principal | null = null
let pieter: Principal | null = null
let sanne: Principal | null = null
let group: string | null = null
let team: { id: number; uuid: string } | null = null
const widgets: number[] = []

/**
 * Open the team dashboard as a principal and return the grid items' positions.
 *
 * @param browser the browser.
 * @param who the principal.
 * @param body what to do with the open page.
 * @return whatever `body` returns.
 */
async function asMember<T2>(
	browser: Browser,
	who: Principal,
	body: (page: Page) => Promise<T2>,
): Promise<T2> {
	const pref = await who.api.post(`${API}/dashboards/default`, {
		data: { uuid: team!.uuid },
	})
	expect(pref.status(), await pref.text()).toBeLessThan(300)
	const { context, page } = await loginAs(browser, who.username, who.password)
	try {
		await page.goto('/index.php/apps/launchpad')
		await expect(page.getByTestId('launchpad-dashboard-region')).toHaveAttribute(
			'data-dashboard-uuid',
			team!.uuid,
			{ timeout: 30_000 },
		)
		await expect(page.getByTestId(`widget-placement-${widgets[3]}`)).toBeVisible(
			{ timeout: 30_000 },
		)
		return await body(page)
	} finally {
		await context.close()
	}
}

/**
 * The grid position of a placement on the open page.
 *
 * @param page the page.
 * @param id the placement id.
 * @return the grid x and y.
 */
async function position(page: Page, id: number): Promise<{ x: number; y: number }> {
	const item = page.locator(`.grid-stack-item[gs-id="${id}"]`)
	await expect(item).toHaveCount(1)
	return {
		x: Number((await item.getAttribute('gs-x')) ?? 0),
		y: Number((await item.getAttribute('gs-y')) ?? 0),
	}
}

test.describe("team dashboard: a member's own arrangement (REQ-DWMS-001)", () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(150_000)

	test.beforeAll(async () => {
		admin = await adminContext()
		restoreSettings = await allowManyPersonalDashboards(admin)
		olga = await createPrincipal(admin, 'e2e-arr-olga')
		pieter = await createPrincipal(admin, 'e2e-arr-pieter')
		sanne = await createPrincipal(admin, 'e2e-arr-sanne')
		group = await createGroup(admin, `e2e-arr-team-${T}`)
		await addToGroup(admin, pieter.username, group)
		await addToGroup(admin, sanne.username, group)

		const seeded = await seedDashboardWithWidget(olga.api, `Team ${T}`)
		team = { id: seeded.id, uuid: seeded.uuid }
		widgets.push(seeded.placementId)
		for (let i = 1; i < 6; i++) {
			const res = await olga.api.post(`${API}/dashboard/${team.id}/widgets`, {
				data: {
					widgetId: 'text',
					gridX: (i % 2) * 6,
					gridY: 3 * i,
					gridWidth: 4,
					gridHeight: 2,
					content: { text: `widget ${i}`, contentMode: 'markdown' },
				},
			})
			expect(res.status(), await res.text()).toBeLessThan(300)
			widgets.push(Number((await res.json()).id))
		}
		await publication(olga.api, team.uuid, 'publish')
		const shared = await postShare(
			olga.api,
			team.id,
			'group',
			group,
			'view_only',
		)
		expect(shared.status(), await shared.text()).toBeLessThan(300)
	})

	test.afterAll(async () => {
		await removeTree(olga?.api as APIRequestContext, team?.id)
		await removePrincipal(admin, olga)
		await removePrincipal(admin, pieter)
		await removePrincipal(admin, sanne)
		await removeGroup(admin, group)
		await restoreSettings?.()
		await admin?.dispose()
	})

	// @e2e dashboards-and-who-may-see-them::a-handler-rearranges-the-team-dashboard-for-themselves
	test('Pieter sees his own arrangement; Sanne still sees the one Olga composed', async ({
		browser,
	}) => {
		const [a, b, c, d] = widgets
		const original = await asMember(browser, sanne!, async (page) => ({
			a: await position(page, a),
			b: await position(page, b),
		}))

		const put = await pieter!.api.put(
			`${API}/dashboards/${team!.id}/personal-layer`,
			{
				data: {
					hidden: [c],
					overrides: {
						[a]: { gridX: 8, gridY: 20 },
						[b]: { gridX: 2, gridY: 30 },
					},
				},
			},
		)
		expect(put.status(), await put.text()).toBe(200)

		await asMember(browser, pieter!, async (page) => {
			expect(await position(page, a)).toEqual({ x: 8, y: 20 })
			expect(await position(page, b)).toEqual({ x: 2, y: 30 })
			await expect(page.getByTestId(`widget-placement-${c}`)).toHaveCount(0)
			await expect(page.getByTestId(`widget-placement-${d}`)).toBeVisible()
		})

		await asMember(browser, sanne!, async (page) => {
			expect(await position(page, a)).toEqual(original.a)
			expect(await position(page, b)).toEqual(original.b)
			await expect(page.getByTestId(`widget-placement-${c}`)).toBeVisible()
		})
	})
})
