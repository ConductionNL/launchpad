/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What a member sees of the title widget on a dashboard somebody else shares
 * with her (openspec/specs/dashboard-title-widget/spec.md, REQ-TTL-003):
 * no reader menu ("Actions for {title}") and no "Hide for me" on the title, and a personal
 * layer that names the title placement cannot hide it.
 *
 * Olga owns and publishes the dashboard and shares it with Pieter at view
 * level, all through the API; Pieter opens it in his own browser session.
 *
 * Gate-19 @e2e traceability:
 *   @e2e dashboard-title-widget::hide-for-me-skips-the-title
 *   @e2e dashboard-title-widget::a-seeded-title-on-a-shared-dashboard
 *
 * @spec openspec/specs/dashboard-title-widget/spec.md
 */

import type { APIRequestContext } from '@playwright/test'
import type { Principal } from './support/principals.ts'

import { expect, test } from '@playwright/test'
import { loginAs } from './fixtures/secondary-user.ts'
import {
	allowManyPersonalDashboards,
	publication,
	removeTree,
} from './support/dashboardHierarchy.ts'
import {
	adminContext,
	API,
	createPrincipal,
	removePrincipal,
	seedDashboardWithWidget,
	shareWith,
} from './support/principals.ts'

const T = Date.now()

let admin: APIRequestContext
let restoreSettings: (() => Promise<void>) | null = null
let olga: Principal | null = null
let pieter: Principal | null = null
let team: { id: number; uuid: string; placementId: number } | null = null
let titleId = 0

test.describe('title widget on a shared dashboard (REQ-TTL-003)', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(120_000)

	test.beforeAll(async () => {
		admin = await adminContext()
		restoreSettings = await allowManyPersonalDashboards(admin)
		olga = await createPrincipal(admin, 'e2e-ttl-olga')
		pieter = await createPrincipal(admin, 'e2e-ttl-pieter')
		team = await seedDashboardWithWidget(olga.api, `Titel ${T}`)
		const res = await olga.api.get(`${API}/dashboard/${team.id}`)
		expect(res.status(), await res.text()).toBe(200)
		const body = await res.json()
		const title = (
			body.placements as Array<{ id: number; widgetId: string }>
		).find((p) => p.widgetId === 'title')
		expect(title, 'the dashboard has its title widget').toBeDefined()
		titleId = Number(title!.id)
		await publication(olga.api, team.uuid, 'publish')
		await shareWith(olga.api, team.id, pieter.username, 'view_only')
		const pref = await pieter.api.post(`${API}/dashboards/default`, {
			data: { uuid: team.uuid },
		})
		expect(pref.status(), await pref.text()).toBeLessThan(300)
	})

	test.afterAll(async () => {
		await removeTree(olga?.api as APIRequestContext, team?.id)
		await removePrincipal(admin, olga)
		await removePrincipal(admin, pieter)
		await restoreSettings?.()
		await admin?.dispose()
	})

	// @e2e dashboard-title-widget::a-seeded-title-on-a-shared-dashboard
	test('a member sees the title without a Widget options cog', async ({
		browser,
	}) => {
		const { context, page } = await loginAs(
			browser,
			pieter!.username,
			pieter!.password,
		)
		try {
			await page.goto('/index.php/apps/launchpad')
			await expect(
				page.getByTestId('launchpad-dashboard-region'),
			).toHaveAttribute('data-dashboard-uuid', team!.uuid, { timeout: 30_000 })
			const title = page.getByTestId(`widget-placement-${titleId}`)
			await expect(title).toBeVisible()
			await expect(title.locator('h1')).toHaveText(`Titel ${T}`)
			// The reader menu ('Actions for {title}' since #4500, was 'Widget options').
			await expect(
				title.locator('.launchpad-widget__cog--reader'),
			).toHaveCount(0)
			// The seeded text widget on the same page does carry the cog, so the
			// absence above is the title's, not the page's.
			const other = page.getByTestId(`widget-placement-${team!.placementId}`)
			await expect(
				other
					.locator('.launchpad-widget__cog--reader')
					.getByRole('button', { name: /^Actions for / }),
			).toBeVisible()
		} finally {
			await context.close()
		}
	})

	// @e2e dashboard-title-widget::hide-for-me-skips-the-title
	test('a personal layer naming the title placement is refused and the title stays visible', async ({
		browser,
	}) => {
		const put = await pieter!.api.put(
			`${API}/dashboards/${team!.id}/personal-layer`,
			{
				data: { hidden: [titleId], overrides: {} },
			},
		)
		expect(put.status(), await put.text()).toBe(403)
		expect((await put.json()).error).toBe('placement_compulsory')
		const layer = await (
			await pieter!.api.get(`${API}/dashboards/${team!.id}/personal-layer`)
		).json()
		expect((layer.hidden ?? []).map(Number)).not.toContain(titleId)

		// Hiding the text widget alone is still allowed, so the refusal is the title's.
		const ok = await pieter!.api.put(
			`${API}/dashboards/${team!.id}/personal-layer`,
			{
				data: { hidden: [team!.placementId], overrides: {} },
			},
		)
		expect(ok.status(), await ok.text()).toBe(200)

		const { context, page } = await loginAs(
			browser,
			pieter!.username,
			pieter!.password,
		)
		try {
			await page.goto('/index.php/apps/launchpad')
			await expect(
				page.getByTestId('launchpad-dashboard-region'),
			).toHaveAttribute('data-dashboard-uuid', team!.uuid, { timeout: 30_000 })
			await expect(
				page.getByTestId(`widget-placement-${team!.placementId}`),
			).toHaveCount(0)
			await expect(
				page.getByTestId(`widget-placement-${titleId}`),
			).toBeVisible()
			await expect(page.getByTestId('hidden-widgets-toggle')).toHaveText(
				'Hidden (1)',
			)
		} finally {
			await context.close()
		}
	})
})
