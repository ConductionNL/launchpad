/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The title widget in description mode on a group dashboard
 * (openspec/specs/dashboard-title-widget/spec.md, REQ-TTL-005): the subline
 * starts with the chip "Group dashboard of <group>" and the text after it joins
 * the dashboard's description, the reader's rights and the last change.
 *
 * The admin creates and publishes the group dashboard and puts the title
 * widget in description mode through the API; a member of the group, who may
 * only view it, opens it in her own browser session.
 *
 * Gate-19 @e2e traceability:
 *   @e2e dashboard-title-widget::description-mode-on-a-group-dashboard
 *
 * @spec openspec/specs/dashboard-title-widget/spec.md
 */

import type { APIRequestContext } from '@playwright/test'
import type { Principal } from './support/principals.ts'

import { expect, test } from '@playwright/test'
import { loginAs } from './fixtures/secondary-user.ts'
import {
	createGroupDashboard,
	publishWorkingCopy,
	removeGroupDashboards,
} from './support/dashboardsSpec.ts'
import {
	addToGroup,
	adminContext,
	API,
	createGroup,
	createPrincipal,
	removeGroup,
	removePrincipal,
} from './support/principals.ts'

const STAMP = Date.now().toString(36)
const GROUP = `e2e-bv-${STAMP}`
const DESCRIPTION = 'Cijfers van deze maand'

let admin: APIRequestContext
let pieter: Principal | null = null
let dashboard: { uuid: string; slug: string; id: number } | null = null

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)

test.beforeAll(async () => {
	admin = await adminContext()
	await createGroup(admin, GROUP)
	pieter = await createPrincipal(admin, 'e2e-ttl-grp')
	await addToGroup(admin, pieter.username, GROUP)

	const created = await createGroupDashboard(
		admin,
		GROUP,
		`Managementinformatie ${STAMP}`,
	)
	const updated = await admin.put(
		`${API}/dashboards/group/${GROUP}/${created.uuid}`,
		{
			data: { name: created.name, description: DESCRIPTION },
		},
	)
	expect(updated.status(), await updated.text()).toBeLessThan(300)
	const row = (await updated.json()).dashboard ?? created
	dashboard = {
		uuid: String(created.uuid),
		slug: String(row.slug ?? created.slug),
		id: Number(row.id ?? created.id),
	}

	// The group dashboard already carries its title; the member reads its placement.
	const read = await pieter.api.get(`${API}/dashboard/${dashboard.id}`)
	expect(read.status(), await read.text()).toBe(200)
	const body = await read.json()
	const placements = (body.placements ?? body.data?.placements ?? []) as Array<{
		id: number
		widgetId: string
	}>
	const title = placements.find((p) => p.widgetId === 'title')
	expect(title, 'a new group dashboard has its title widget').toBeDefined()
	const set = await admin.put(`${API}/widgets/${title!.id}`, {
		data: { content: { subline: 'description' } },
	})
	expect(set.status(), await set.text()).toBeLessThan(300)
	// Members read the published version, not the working copy.
	await publishWorkingCopy(admin, dashboard.uuid)
})

test.afterAll(async () => {
	if (admin) {
		await removeGroupDashboards(admin, [
			{ groupId: GROUP, uuid: dashboard?.uuid ?? '' },
		]).catch(() => undefined)
		await removeGroup(admin, GROUP).catch(() => undefined)
		if (pieter) {
			await removePrincipal(admin, pieter).catch(() => undefined)
		}
		await admin.dispose().catch(() => undefined)
	}
})

// @e2e dashboard-title-widget::description-mode-on-a-group-dashboard
test('a view-only member reads the group chip, the description, the rights and the last change', async ({
	browser,
}) => {
	const { context, page } = await loginAs(
		browser,
		pieter!.username,
		pieter!.password,
	)
	try {
		await page.goto(`/index.php/apps/launchpad/${dashboard!.slug}`)
		const subline = page.locator('[data-testid="title-widget-subline"]')
		await expect(subline).toBeVisible({ timeout: 60_000 })

		const chip = subline.locator('[data-testid="title-widget-kind"]')
		await expect(chip).toHaveText(`Group dashboard of ${GROUP}`)
		await expect(chip.locator('svg')).toHaveCount(1)
		await expect(subline.locator('.lp-title-widget__line')).toHaveText(
			new RegExp(
				`^${DESCRIPTION} · view only · Last changed today \\d\\d:\\d\\d( [AP]M)?$`,
			),
		)
	} finally {
		await context.close()
	}
})
