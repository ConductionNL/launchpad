/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * lpvandaag-start-page: a member on a dashboard shared with them opens More
 * and finds "Set as default" under This dashboard, but neither Delete nor
 * Versions.
 *
 * Written for the nightly; it needs a live instance.
 */

import type { APIRequestContext } from '@playwright/test'
import type { Principal } from './support/principals.ts'

import { expect, test } from '@playwright/test'
import { loginAs } from './fixtures/secondary-user.ts'
import {
	adminContext,
	API,
	createPrincipal,
	publishForRecipients,
	removePrincipal,
	seedDashboardWithWidget,
	shareWith,
} from './support/principals.ts'

const APP = '/index.php/apps/launchpad'
const NAME = `Gedeeld dashboard ${Date.now().toString(36)}`

let admin: APIRequestContext
let member: Principal | null = null
let dashboard: { id: number; slug: string } | null = null

test.setTimeout(120_000)

test.beforeAll(async () => {
	admin = await adminContext()
	const seeded = await seedDashboardWithWidget(admin, NAME)
	await publishForRecipients(admin, seeded.id)
	member = await createPrincipal(admin, 'e2e-vandaag-member')
	await shareWith(admin, seeded.id, member.username, 'full')
	const read = await admin.get(`${API}/dashboard/${seeded.id}`)
	expect(read.status(), await read.text()).toBe(200)
	const body = await read.json()
	dashboard = {
		id: seeded.id,
		slug: String((body.dashboard ?? body).slug ?? seeded.uuid),
	}
})

test.afterAll(async () => {
	if (dashboard !== null) {
		await admin.delete(`${API}/dashboard/${dashboard.id}`)
	}
	await removePrincipal(admin, member)
	await admin?.dispose()
})

// @e2e lpvandaag-start-page::a-member-opens-meer-on-a-shared-dashboard
test('a member with full rights opens More on a shared dashboard: Set as default is offered, Delete and Versions are not', async ({
	browser,
}) => {
	const { context, page } = await loginAs(
		browser,
		member!.username,
		member!.password,
	)
	try {
		await page.goto(`${APP}/${dashboard!.slug}`)
		await expect(page.locator('h1:not(.hidden-visually)')).toHaveText(NAME, {
			timeout: 30_000,
		})
		await page
			.locator(
				'[data-testid="launchpad-more-menu"] [data-testid="launchpad-more-menu-trigger"]',
			)
			.click()
		const group = page.locator(
			'[data-testid="launchpad-more-menu-group-this-dashboard"]',
		)
		await expect(group).toBeVisible()
		await expect(
			group.getByRole('menuitem', { name: 'Set as default' }),
		).toBeVisible()
		await expect(
			group.getByRole('menuitem', { name: /^Delete/ }),
		).toHaveCount(0)
		await expect(
			group.getByRole('menuitem', { name: /Versions/ }),
		).toHaveCount(0)
		await expect(
			page.locator('[data-testid="launchpad-more-menu-item-delete"]'),
		).toHaveCount(0)
		await expect(
			page.locator('[data-testid="launchpad-more-menu-item-versions"]'),
		).toHaveCount(0)
	} finally {
		await context.close()
	}
})
