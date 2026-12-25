/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Launchpad's dialogs on the shared dialog shell (nextcloud-vue change
 * dialog-shell, task 3.4, launchpad e2e half): the kicker, the title and the
 * close button in one header line; Cancel before the primary; a danger
 * confirm opens with focus on Cancel; Escape closes; Dashboard settings has
 * one scroll area. Measured on the delete confirm (board LpDashboardVerwijderen)
 * opened from Dashboard settings.
 *
 *   @e2e dashboards::the-settings-window-scrolls-in-one-area-under-a-fixed-head
 *   @e2e dashboards::the-delete-confirm-draws-the-shell
 *   @e2e dashboards::the-versions-tab-ends-in-the-dialog-footer
 *   @e2e dashboards::cancel-after-a-change-asks-discard-changes-with-discard-in-the-danger-colour
 *   @e2e dashboards::restore-this-version-lists-what-changes-and-offers-undo
 *   @e2e dashboards::with-unsaved-changes-the-restore-question-offers-save-first
 */

import type { APIRequestContext, Page } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, test } from '@playwright/test'
import {
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import {
	enterEditMode,
	MORE_MENU,
	openDashboardSettings,
} from './support/dashboardSwitcher.ts'
import { adminContext } from './support/principals.ts'

let admin: APIRequestContext
let dashboard: SeededDashboard | null = null

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)

test.beforeAll(async () => {
	admin = await adminContext()
	dashboard = await seedActiveDashboard(
		admin,
		`Dialog shell ${Date.now().toString(36)}`,
	)
})

test.afterAll(async () => {
	await removeSeededDashboard(admin, dashboard)
	await admin?.dispose()
})

/**
 * Open the seeded dashboard's settings.
 *
 * @param page the page.
 * @return nothing.
 */
async function openSettings(page: Page): Promise<void> {
	await page.setViewportSize({ width: 1440, height: 900 })
	await page.goto('/index.php/apps/launchpad', { waitUntil: 'domcontentloaded' })
	await expect(
		page.locator(
			`[data-testid="launchpad-dashboard-region"][data-dashboard-uuid="${dashboard!.uuid}"]`,
		),
	).toBeVisible({ timeout: 30_000 })
	await expect(page.locator(MORE_MENU)).toBeVisible({ timeout: 30_000 })
	await openDashboardSettings(page)
}

// @e2e dashboards::the-settings-window-scrolls-in-one-area-under-a-fixed-head
test('Dashboard settings scrolls in one area', async ({ page }) => {
	await openSettings(page)
	const settings = page
		.getByRole('dialog')
		.filter({ has: page.locator('.dashboard-config') })
	const scrollers = await settings.evaluate((dialog) => {
		const all = [dialog, ...dialog.querySelectorAll('*')]
		return all
			.filter((el) => {
				const style = getComputedStyle(el)
				return (
					/(auto|scroll)/.test(style.overflowY)
					&& el.scrollHeight > el.clientHeight + 1
				)
			})
			.map((el) => el.className)
	})
	expect(scrollers, 'elements that scroll their content').toHaveLength(1)
})

// @e2e dashboards::the-delete-confirm-draws-the-shell
test('the delete confirm draws the shell: header line, Cancel first, focus on Cancel, Escape closes', async ({
	page,
}) => {
	await openSettings(page)
	await page.locator('[data-testid="dashboard-delete-button"]').click()
	const confirm = page.getByRole('dialog', { name: 'Delete dashboard?' })
	await expect(confirm).toBeVisible({ timeout: 10_000 })

	// Kicker above the title, the close button on the title's line.
	const kicker = (await confirm
		.locator('[data-testid="cn-dialog-eyebrow"]')
		.boundingBox())!
	const title = (await confirm
		.locator('[data-testid="cn-dialog-title"]')
		.boundingBox())!
	const close = (await confirm
		.locator('[data-testid="cn-dialog-close"]')
		.first()
		.boundingBox())!
	await expect(confirm.locator('[data-testid="cn-dialog-eyebrow"]')).toHaveText(
		'Dashboard settings',
	)
	await expect(confirm.locator('[data-testid="cn-dialog-title"]')).toHaveText(
		'Delete dashboard?',
	)
	expect(kicker.y + kicker.height, 'kicker above the title').toBeLessThanOrEqual(
		title.y + 1,
	)
	const headerTop = kicker.y
	const headerBottom = title.y + title.height
	expect(
		close.y + close.height / 2,
		'close inside the header',
	).toBeGreaterThanOrEqual(headerTop)
	expect(
		close.y + close.height / 2,
		'close inside the header',
	).toBeLessThanOrEqual(headerBottom)

	// Cancel stands before the primary (Delete) in the footer.
	const cancel = confirm.getByRole('button', { name: 'Cancel' })
	const remove = confirm.locator('[data-testid="delete-dashboard-confirm"]')
	const cancelBox = (await cancel.boundingBox())!
	const removeBox = (await remove.boundingBox())!
	expect(cancelBox.x, 'Cancel left of Delete').toBeLessThan(removeBox.x)
	// Board LpDeleteDashboard: Delete carries the trash icon.
	await expect(remove.locator('svg')).toHaveCount(1)

	// A danger confirm opens on its safe answer.
	await expect(cancel).toBeFocused()

	// Escape closes it and leaves the dashboard in place.
	await page.keyboard.press('Escape')
	await expect(confirm).toBeHidden()
	await expect(
		page.locator(
			`[data-testid="launchpad-dashboard-region"][data-dashboard-uuid="${dashboard!.uuid}"]`,
		),
	).toBeVisible()
})

// Board LpVersions: Close, View this version and Restore this version are the
// dialog's footer (its rule, 40 px buttons), not buttons in the tab's body.
// @e2e dashboards::the-versions-tab-ends-in-the-dialog-footer
test('the Versions tab ends in the dialog footer: Close, View this version, Restore this version', async ({
	page,
}) => {
	for (const note of ['First', 'Second']) {
		const res = await admin.post(
			`/index.php/apps/launchpad/api/dashboards/${dashboard!.uuid}/versions`,
			{ data: { note } },
		)
		expect(res.status(), await res.text()).toBe(201)
	}
	await openSettings(page)
	await page
		.locator('[data-test="config-tab-versions"]')
		.click({ timeout: 15_000 })
	const settings = page
		.getByRole('dialog')
		.filter({ has: page.locator('.dashboard-config') })
	await settings.locator('[data-testid="version-row"]').nth(1).click()

	const footer = settings.locator('.dialog__actions')
	await expect(footer.getByRole('button')).toHaveText([
		'Close',
		'View this version',
		'Restore this version',
	])
	await expect(
		settings.locator(
			'[data-test="config-panel-versions"] [data-testid="version-close"]',
		),
	).toHaveCount(0)
	const look = await footer.evaluate((el) => ({
		rule: getComputedStyle(el).borderTopWidth,
		heights: [...el.querySelectorAll('button')].map((b) =>
			Math.round(b.getBoundingClientRect().height),
		),
	}))
	expect(look).toEqual({ rule: '1px', heights: [40, 40, 40] })
	await expect(footer.locator('[data-testid="version-restore"]')).toBeEnabled()
})

// Board LpWijzigingenWeggooien (REQ-DG-026): Cancel after a change asks
// Discard changes?; Discard is outlined in the danger colour, Keep editing is
// the primary. nextcloud-vue#3451: look-board's neutral secondary used to win
// and draw Discard grey.
// @e2e dashboards::cancel-after-a-change-asks-discard-changes-with-discard-in-the-danger-colour
test('Cancel after a change asks Discard changes? with Discard outlined in the danger colour', async ({
	page,
}) => {
	await page.setViewportSize({ width: 1440, height: 900 })
	await page.goto('/index.php/apps/launchpad', { waitUntil: 'domcontentloaded' })
	await expect(
		page.locator(
			`[data-testid="launchpad-dashboard-region"][data-dashboard-uuid="${dashboard!.uuid}"]`,
		),
	).toBeVisible({ timeout: 30_000 })
	await enterEditMode(page)
	await page.locator('[data-testid="cn-page-edit-bar-columns-8"]').click()
	await page.locator('[data-testid="cn-page-edit-bar-cancel"]').click()
	const dialog = page.getByTestId('cn-page-leave-dialog')
	await expect(dialog).toContainText('Discard changes?')

	const discard = page.getByTestId('cn-page-leave-discard')
	const look = await discard.evaluate((el) => {
		const probe = document.createElement('span')
		probe.style.color = 'var(--cn-dialog-danger)'
		el.parentElement!.appendChild(probe)
		const danger = getComputedStyle(probe).color
		probe.remove()
		const style = getComputedStyle(el)
		return {
			danger,
			border: style.borderTopColor,
			text: style.color,
			width: style.borderTopWidth,
		}
	})
	expect(look.width).not.toBe('0px')
	expect(look.border).toBe(look.danger)
	expect(look.text).toBe(look.danger)

	await discard.click()
	await expect(page.locator('[data-testid="cn-page-edit-bar"]')).toHaveCount(0)
})

// Board LpRestoreVersion: the question lists what the restore changes and
// names the version the current state stays as; the message after it names
// that version and offers Undo.
// @e2e dashboards::restore-this-version-lists-what-changes-and-offers-undo
test('Restore this version? lists what changes and names the version kept; the message offers Undo', async ({
	page,
}) => {
	const saved = await admin.post(
		`/index.php/apps/launchpad/api/dashboards/${dashboard!.uuid}/versions`,
		{ data: { note: 'Before the probe' } },
	)
	expect(saved.status(), await saved.text()).toBe(201)
	const before = Number((await saved.json()).version.versionNumber)
	const added = await admin.post(
		`/index.php/apps/launchpad/api/dashboard/${dashboard!.id}/widgets`,
		{
			data: {
				widgetId: 'label',
				gridX: 0,
				gridY: 60,
				gridWidth: 3,
				gridHeight: 1,
				content: { text: 'Probe' },
			},
		},
	)
	expect(added.status(), await added.text()).toBeLessThan(300)
	// The newest version holds the current state, so the restore keeps it as that one.
	const after = await admin.post(
		`/index.php/apps/launchpad/api/dashboards/${dashboard!.uuid}/versions`,
		{ data: { note: 'With the probe' } },
	)
	expect(after.status(), await after.text()).toBe(201)
	const newest = Number((await after.json()).version.versionNumber)

	await openSettings(page)
	await page
		.locator('[data-test="config-tab-versions"]')
		.click({ timeout: 15_000 })
	const settings = page
		.getByRole('dialog')
		.filter({ has: page.locator('.dashboard-config') })
	await settings
		.locator('[data-testid="version-row"]')
		.filter({ hasText: 'Before the probe' })
		.click()
	await settings
		.locator('.dialog__actions [data-testid="version-restore"]')
		.click()

	const question = page
		.getByRole('dialog')
		.filter({ hasText: 'Restore this version?' })
	await expect(
		question.locator('[data-testid="restore-version-change"]'),
	).toHaveText(['Widget Label disappears'])
	const note = await question
		.locator('[data-testid="restore-version-note"]')
		.innerText()
	const kept = Number(/stays as version (\d+)/.exec(note)?.[1])
	expect(kept).toBe(newest)
	expect(kept).toBeGreaterThan(before)

	await question.locator('[data-testid="restore-version-confirm"]').click()
	const toast = page
		.getByRole('alert')
		.filter({ hasText: `The previous layout is version ${kept}` })
	await expect(toast).toBeVisible()
	await expect(toast.getByRole('button', { name: /Undo/ })).toBeVisible()
})

// Board LpRestoreVersion, draft variant: with unsaved changes in the edit
// bar, Save first is the main action and saves the draft.
// @e2e dashboards::with-unsaved-changes-the-restore-question-offers-save-first
test('with unsaved changes the restore question offers Restore without saving and Save first', async ({
	page,
}) => {
	await page.setViewportSize({ width: 1440, height: 900 })
	await page.goto('/index.php/apps/launchpad', { waitUntil: 'domcontentloaded' })
	await expect(
		page.locator(
			`[data-testid="launchpad-dashboard-region"][data-dashboard-uuid="${dashboard!.uuid}"]`,
		),
	).toBeVisible({ timeout: 30_000 })
	await enterEditMode(page)
	await page.locator('[data-testid="cn-page-edit-bar-columns-8"]').click()
	await expect(page.locator('[data-testid="cn-page-edit-bar-draft"]')).toHaveText(
		'Draft · 1 change',
	)
	await openDashboardSettings(page)
	await page
		.locator('[data-test="config-tab-versions"]')
		.click({ timeout: 15_000 })
	const settings = page
		.getByRole('dialog')
		.filter({ has: page.locator('.dashboard-config') })
	await settings
		.locator('[data-testid="version-row"]')
		.filter({ hasText: 'Before the probe' })
		.click()
	await settings
		.locator('.dialog__actions [data-testid="version-restore"]')
		.click()

	const question = page
		.getByRole('dialog')
		.filter({ hasText: 'Restore this version?' })
	await expect(
		question.locator('[data-testid="restore-version-message"]'),
	).toContainText('The changes you have not saved yet will be lost.')
	await expect(
		question.locator('.dialog__actions').getByRole('button'),
	).toHaveText(['Restore without saving', 'Save first'])
	await expect(
		question.locator('[data-testid="restore-version-confirm"]'),
	).toHaveCount(0)

	await question.locator('[data-testid="restore-version-save-first"]').click()
	await expect(question).toHaveCount(0)
	await expect(page.locator('[data-testid="cn-page-edit-bar"]')).toHaveCount(0, {
		timeout: 15_000,
	})
	const stored = await (
		await admin.get(`/index.php/apps/launchpad/api/dashboard/${dashboard!.id}`)
	).json()
	const data = stored.data ?? stored
	expect(Number((data.dashboard ?? data).gridColumns)).toBe(8)
})
