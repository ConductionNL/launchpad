/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * runtime-shell REQ-SHELL-008: the first-open "Support LaunchPad" note opens
 * for an administrator, once, and never for a member.
 *
 * Gate-19 @e2e traceability:
 *   @e2e runtime-shell::a-member-s-first-visit-shows-no-support-note
 *   @e2e runtime-shell::an-administrator-s-first-visit-keeps-the-note
 *
 * @spec openspec/specs/runtime-shell/spec.md#req-shell-008
 */

import type { APIRequestContext, BrowserContext } from '@playwright/test'
import type { Principal } from './support/principals.ts'

import { expect, test } from '@playwright/test'
import { loginAs } from './fixtures/secondary-user.ts'
import {
	adminContext,
	createPrincipal,
	removePrincipal,
} from './support/principals.ts'

const APP = '/index.php/apps/launchpad/'

/**
 * Mark both tours seen, but leave the support note alone: loginAs lands a
 * non-tour login on LaunchPad, which would use up the first visit.
 *
 * @param context the browser context.
 * @return nothing.
 */
async function markToursSeen(context: BrowserContext): Promise<void> {
	await context.addInitScript(() => {
		try {
			window.localStorage.setItem('cn-walkthrough-seen:launchpad', '999.0.0')
			window.localStorage.setItem(
				'cn-walkthrough-seen:launchpad:admin-tour',
				'999.0.0',
			)
		} catch {
			// No storage: the spec meets the tour.
		}
	})
}

let admin: APIRequestContext
let member: Principal | null = null
let operator: Principal | null = null

test.setTimeout(120_000)

test.beforeAll(async () => {
	admin = await adminContext()
	member = await createPrincipal(admin, 'e2e-note-member')
	operator = await createPrincipal(admin, 'e2e-note-admin')
	const res = await admin.post(
		`/ocs/v1.php/cloud/users/${encodeURIComponent(operator.username)}/groups`,
		{ form: { groupid: 'admin' } },
	)
	expect(res.ok(), await res.text()).toBe(true)
})

test.afterAll(async () => {
	await removePrincipal(admin, member)
	await removePrincipal(admin, operator)
	await admin?.dispose()
})

// @e2e runtime-shell::a-member-s-first-visit-shows-no-support-note
test('a member who never opened LaunchPad gets no Support LaunchPad dialog', async ({
	browser,
}) => {
	const { context, page } = await loginAs(
		browser,
		member!.username,
		member!.password,
		{ tour: true },
	)
	await markToursSeen(context)
	try {
		await page.goto(APP)
		// The page has drawn (its menu is there) and the dialog has had its chance.
		await expect(
			page.locator('[data-testid="launchpad-more-menu-trigger"]'),
		).toBeVisible({ timeout: 60_000 })
		await page.waitForTimeout(3000)
		await expect(page.getByRole('dialog')).toHaveCount(0)
		await expect(page.getByText(/Support Launch\s?Pad/i)).toHaveCount(0)
	} finally {
		await context.close()
	}
})

// @e2e runtime-shell::an-administrator-s-first-visit-keeps-the-note
test('an administrator who never opened LaunchPad sees the Support LaunchPad dialog once', async ({
	browser,
}) => {
	const { context, page } = await loginAs(
		browser,
		operator!.username,
		operator!.password,
		{ tour: true },
	)
	await markToursSeen(context)
	try {
		await page.goto(APP)
		const dialog = page.getByRole('dialog', { name: /Support Launch\s?Pad/i })
		await expect(dialog).toBeVisible({ timeout: 60_000 })
		await page.keyboard.press('Escape')
		await expect(dialog).toBeHidden()

		await page.reload()
		await expect(
			page.locator('[data-testid="launchpad-more-menu-trigger"]'),
		).toBeVisible({ timeout: 60_000 })
		await page.waitForTimeout(3000)
		await expect(
			page.getByRole('dialog', { name: /Support Launch\s?Pad/i }),
		).toHaveCount(0)
	} finally {
		await context.close()
	}
})
