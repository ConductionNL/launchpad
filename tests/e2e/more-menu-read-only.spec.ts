/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * More says why a dashboard cannot be changed (REQ-SHELL-021, board
 * LpMoreReadOnly): a member who is not an administrator opens More on a
 * dashboard they cannot change and reads, directly under This dashboard, one
 * note that names the reason, followed by exactly Copy link, Duplicate and
 * Download. The owner of a dashboard sees no note and the full list.
 *
 * Gate-19 @e2e traceability:
 *   @e2e runtime-shell::read-only-group-notice
 *   @e2e runtime-shell::read-only-shared-notice
 *   @e2e runtime-shell::read-only-pinned-notice
 *   @e2e runtime-shell::read-only-owner-no-notice
 *   @e2e runtime-shell::read-only-arrow-keys-skip-notice
 *   @e2e runtime-shell::a-group-dashboard-says-why
 *   @e2e runtime-shell::the-arrow-keys-skip-the-notice
 *   @e2e runtime-shell::a-dashboard-shared-to-view
 *   @e2e runtime-shell::the-dashboard-the-administrator-provides
 *   @e2e runtime-shell::the-owner-sees-no-notice
 *
 * @spec openspec/changes/archive/2026-11-29-more-menu-says-why-read-only/tasks.md#task-4
 */

import type { APIRequestContext, Page } from '@playwright/test'
import type { Principal } from './support/principals.ts'

import { expect, test } from '@playwright/test'
import { loginAs } from './fixtures/secondary-user.ts'
import {
	createGroupDashboard,
	ensureDefaultGroupDefault,
	removeGroupDashboards,
	setStartDashboard,
} from './support/dashboardsSpec.ts'
import { MORE_MENU } from './support/dashboardSwitcher.ts'
import {
	addToGroup,
	adminContext,
	allowPersonalDashboards,
	createGroup,
	createPrincipal,
	publishForRecipients,
	removeGroup,
	removePrincipal,
	seedDashboardWithWidget,
	shareWith,
} from './support/principals.ts'

const APP_URL = '/index.php/apps/launchpad'
const STAMP = `E2E ReadOnly ${Date.now()}`
const NOTICE = '[data-testid="launchpad-more-menu-read-only-notice"]'
const THIS_DASHBOARD = '[data-testid="launchpad-more-menu-group-this-dashboard"]'

// REVIEW-LAUNCHPAD 47: every notice leads with the permission sentence, then
// says why; the copy hint follows only when Duplicate is offered.
const LEAD = 'You don\'t have permission to change this dashboard.'
const TEXT = {
	group: new RegExp(`^${LEAD} Only the group's managers can change it\\.( Make a copy to create your own version\\.)?$`),
	shared: new RegExp(`^${LEAD} It was shared with you to view\\.( Make a copy to create your own version\\.)?$`),
	pinned: new RegExp(`^${LEAD} Your administrator provides it for everyone\\.( Make a copy to create your own version\\.)?$`),
}

/**
 * Open the start page as the signed-in person and open More.
 *
 * @param page The page.
 * @return Resolves once the menu panel is visible.
 */
async function openMore(page: Page): Promise<void> {
	await page.goto(APP_URL)
	const more = page.locator(MORE_MENU)
	await expect(more).toBeVisible({ timeout: 30_000 })
	await more.locator('[data-testid="launchpad-more-menu-trigger"]').click()
	await expect(page.locator('[data-testid="launchpad-more-menu-panel"]')).toBeVisible()
}

/**
 * The ids of the This dashboard actions, in order.
 *
 * @param page The page with More open.
 * @return The ids without their test-id prefix.
 */
async function actionIds(page: Page): Promise<string[]> {
	const ids = await page
		.locator(`${THIS_DASHBOARD} [data-testid^="launchpad-more-menu-item-"]`)
		.evaluateAll((els) => els.map((el) => el.getAttribute('data-testid') ?? ''))
	return ids.map((id) => id.replace('launchpad-more-menu-item-', ''))
}

test.describe('REQ-SHELL-021: More says why a dashboard cannot be changed', () => {
	let admin: APIRequestContext
	let member: Principal | null = null
	let groupId: string | null = null
	const groupDashboards: { groupId: string; uuid: string }[] = []
	let restoreDefault: (() => Promise<void>) | null = null

	test.beforeAll(async () => {
		admin = await adminContext()
		await allowPersonalDashboards(admin, true)
		member = await createPrincipal(admin, 'e2e-ro')
		groupId = await createGroup(admin, `e2e-ro-${Date.now()}`)
		await addToGroup(admin, member.username, groupId)
	})

	test.afterAll(async () => {
		await removeGroupDashboards(admin, groupDashboards)
		if (restoreDefault) {
			await restoreDefault()
		}
		await removePrincipal(admin, member)
		await removeGroup(admin, groupId)
		await admin.dispose()
	})

	// @e2e runtime-shell::read-only-group-notice
	// @e2e runtime-shell::a-group-dashboard-says-why
	test('a member on a group dashboard reads the group notice and exactly three actions', async ({ browser }) => {
		const dashboard = await createGroupDashboard(admin, groupId!, `${STAMP} group`)
		groupDashboards.push({ groupId: groupId!, uuid: String(dashboard.uuid) })
		await setStartDashboard(member!.api, String(dashboard.uuid))

		const { context, page } = await loginAs(browser, member!.username, member!.password)
		try {
			await openMore(page)
			const notice = page.locator(`${THIS_DASHBOARD} ${NOTICE}`)
			await expect(notice).toHaveText(TEXT.group)
			await expect(notice).toHaveAttribute('role', 'note')
			expect(await actionIds(page)).toEqual(['copy-link', 'duplicate', 'download'])
		} finally {
			await context.close()
		}
	})

	// @e2e runtime-shell::read-only-arrow-keys-skip-notice
	// @e2e runtime-shell::the-arrow-keys-skip-the-notice
	test('the arrow keys move from the Dashboards column past the notice to Copy link', async ({ browser }) => {
		const { context, page } = await loginAs(browser, member!.username, member!.password)
		try {
			await openMore(page)
			await expect(page.locator(NOTICE)).toBeVisible()
			// Down from the last item of the Dashboards column (More / Less).
			await page.locator('[data-testid="launchpad-more-menu-item-all-dashboards"]').focus()
			await page.keyboard.press('ArrowDown')
			await expect(page.locator('[data-testid="launchpad-more-menu-item-copy-link"]')).toBeFocused()
		} finally {
			await context.close()
		}
	})

	// @e2e runtime-shell::read-only-shared-notice
	// @e2e runtime-shell::a-dashboard-shared-to-view
	test('a dashboard shared to view says so', async ({ browser }) => {
		const shared = await seedDashboardWithWidget(admin, `${STAMP} shared`)
		// A new dashboard is a draft, hidden from members (REQ-DASH-031/036).
		await publishForRecipients(admin, shared.id)
		await shareWith(admin, shared.id, member!.username, 'view_only')
		await setStartDashboard(member!.api, shared.uuid)

		const { context, page } = await loginAs(browser, member!.username, member!.password)
		try {
			await openMore(page)
			await expect(page.locator(NOTICE)).toHaveText(TEXT.shared)
			expect(await actionIds(page)).not.toContain('edit')
			expect(await actionIds(page)).not.toContain('set-default')
		} finally {
			await context.close()
			await admin.delete(`/index.php/apps/launchpad/api/dashboard/${shared.id}`)
		}
	})

	// @e2e runtime-shell::read-only-pinned-notice
	// @e2e runtime-shell::the-dashboard-the-administrator-provides
	test('the dashboard the administrator provides for everyone says it is pinned', async ({ browser }) => {
		const ensured = await ensureDefaultGroupDefault(admin, `${STAMP} pinned`)
		restoreDefault = ensured.restore
		await setStartDashboard(member!.api, ensured.uuid)

		const { context, page } = await loginAs(browser, member!.username, member!.password)
		try {
			await openMore(page)
			await expect(page.locator(NOTICE)).toHaveText(TEXT.pinned)
		} finally {
			await context.close()
		}
	})

	// @e2e runtime-shell::read-only-owner-no-notice
	// @e2e runtime-shell::the-owner-sees-no-notice
	test('the owner of a dashboard sees no notice and the full list', async ({ browser }) => {
		const own = await seedDashboardWithWidget(member!.api, `${STAMP} own`)
		await setStartDashboard(member!.api, own.uuid)

		const { context, page } = await loginAs(browser, member!.username, member!.password)
		try {
			await openMore(page)
			await expect(page.locator(NOTICE)).toHaveCount(0)
			const ids = await actionIds(page)
			expect(ids).toContain('edit')
			expect(ids).toContain('add-widget')
			expect(ids).toContain('delete')
		} finally {
			await context.close()
		}
	})
})
