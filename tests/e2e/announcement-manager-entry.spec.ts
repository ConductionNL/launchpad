/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * How a delegated announcements manager who is not an administrator reaches
 * the Announcements tab: from Settings in the More menu, and from Manage on an
 * item in the widget, which opens the tab on that announcement.
 *
 * @e2e openspec/specs/announcements/spec.md
 */

import type { APIRequestContext } from '@playwright/test'
import type { Principal } from './support/principals.ts'

import { expect, test } from '@playwright/test'
import {
	createPersonalDashboard,
	readUserDashboardsFlag,
	setUserDashboardsFlag,
} from './fixtures/acknowledgements.ts'
import { loginAs } from './fixtures/secondary-user.ts'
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
const DAY_MS = 24 * 3600 * 1000
const ANNOUNCEMENTS_CLASS = 'OCA\\LaunchPad\\Settings\\LaunchPadAnnouncementsAdmin'
const DELEGATION_URL =
	'/index.php/apps/settings/settings/authorizedgroups/saveSettings'
const TITLES = {
	active: `Nieuwe werkwijze Woo-verzoeken ${STAMP}`,
}

let admin: APIRequestContext
let group = ''
let flagWas = false
let femke: Principal | null = null
const written: string[] = []

test.describe.configure({ mode: 'serial' })
test.setTimeout(150_000)

/**
 * Write and publish an announcement as the manager.
 *
 * @param title its title.
 * @param expiresAt when it ends.
 * @return its uuid.
 */
async function publish(title: string, expiresAt: string): Promise<string> {
	const created = await femke!.api.post(`${API}/announcements`, {
		data: { kind: 'news', title, body: 'Tekst.', expiresAt },
	})
	expect(created.status(), await created.text()).toBe(201)
	const uuid = String((await created.json()).uuid)
	written.push(uuid)
	const published = await femke!.api.post(`${API}/announcements/${uuid}/publish`)
	expect(published.status(), await published.text()).toBeLessThan(300)
	return uuid
}

test.beforeAll(async () => {
	admin = await adminContext()
	flagWas = await readUserDashboardsFlag(admin)
	await setUserDashboardsFlag(admin, true)
	group = await createGroup(admin, `e2e-ann-entry-${STAMP}`)
	femke = await createPrincipal(admin, 'e2e-ann-femke2')
	await addToGroup(admin, femke.username, group)
	const delegated = await admin.post(DELEGATION_URL, {
		data: {
			newGroups: [{ gid: group, displayName: group }],
			class: ANNOUNCEMENTS_CLASS,
		},
	})
	expect(delegated.ok(), 'the announcements setting is delegated').toBeTruthy()

	await publish(TITLES.active, new Date(Date.now() + 7 * DAY_MS).toISOString())
	const dashboard = await createPersonalDashboard(femke, `E2E femke ${STAMP}`)
	const placed = await femke.api.post(`${API}/dashboard/${dashboard.id}/widgets`, {
		data: {
			widgetId: 'announcements',
			gridX: 0,
			gridY: 0,
			gridWidth: 12,
			gridHeight: 8,
			content: {},
		},
	})
	expect(placed.status(), await placed.text()).toBeLessThan(300)
	const start = await femke.api.post(`${API}/dashboards/default`, {
		data: { uuid: dashboard.uuid },
	})
	expect(start.status(), await start.text()).toBeLessThan(300)
})

test.afterAll(async () => {
	if (!admin) {
		return
	}
	for (const uuid of written) {
		await admin.delete(`${API}/announcements/${uuid}`).catch(() => undefined)
	}
	await admin
		.post(DELEGATION_URL, {
			data: { newGroups: [], class: ANNOUNCEMENTS_CLASS },
		})
		.catch(() => undefined)
	if (femke) {
		await removePrincipal(admin, femke).catch(() => undefined)
	}
	await removeGroup(admin, group).catch(() => undefined)
	await setUserDashboardsFlag(admin, flagWas).catch(() => undefined)
	await admin.dispose()
})

// @e2e announcements::femke-opens-the-tab
test('a delegated manager who is not an administrator opens the Announcements tab from the More menu and sees her announcements with counts', async ({
	browser,
}) => {
	const { context, page } = await loginAs(
		browser,
		femke!.username,
		femke!.password,
	)
	try {
		await page.goto('/index.php/apps/launchpad/')
		await page
			.locator('[data-testid="launchpad-more-menu-trigger"]')
			.first()
			.click({ timeout: 60_000 })
		await page.getByRole('menuitem', { name: 'Settings', exact: true }).click()
		const entry = page.getByRole('menuitem', { name: 'Announcements' })
		await expect(entry).toBeVisible()
		await entry.click()
		await expect(page).toHaveURL(/settings\/admin\/launchpad.*#announcements/)

		const rows = page.getByTestId('announcement-row')
		await expect(rows.filter({ hasText: TITLES.active })).toHaveCount(1, {
			timeout: 60_000,
		})
		// The active announcement shows its seen and confirmed counts.
		await expect(rows.filter({ hasText: TITLES.active })).toContainText(/seen/i)
		await expect(rows.filter({ hasText: TITLES.active })).toContainText(
			/confirmed/i,
		)
	} finally {
		await context.close()
	}
})

// @e2e runtime-shell::announcements-for-a-manager-only
test('a delegated manager sees Announcements and no Admin settings under Settings, a member who may not manage sees neither', async ({
	browser,
}) => {
	/**
	 * The Settings entries More offers a person.
	 *
	 * @param who the person.
	 * @return whether Announcements and Admin settings are offered.
	 */
	async function settingsEntries(who: Principal): Promise<{
		announcements: number
		adminSettings: number
	}> {
		const { context, page } = await loginAs(browser, who.username, who.password)
		try {
			await page.goto('/index.php/apps/launchpad/')
			await page
				.locator('[data-testid="launchpad-more-menu-trigger"]')
				.first()
				.click({ timeout: 60_000 })
			const settings = page.getByRole('menuitem', {
				name: 'Settings',
				exact: true,
			})
			await expect(settings).toBeVisible({ timeout: 30_000 })
			await settings.click()
			// Whoever has a Settings fold sees Personal settings in it: wait for it, so
			// the count below is of an unfolded, rendered fold.
			await expect(
				page.getByRole('menuitem', { name: 'Personal settings' }),
			).toBeVisible({ timeout: 30_000 })
			return {
				announcements: await page
					.getByRole('menuitem', { name: 'Announcements' })
					.count(),
				adminSettings: await page
					.getByRole('menuitem', { name: 'Admin settings' })
					.count(),
			}
		} finally {
			await context.close()
		}
	}

	const pieter = await createPrincipal(admin, 'e2e-ann-pieter')
	try {
		expect(await settingsEntries(femke!), 'Femke manages announcements').toEqual(
			{
				announcements: 1,
				adminSettings: 0,
			},
		)
		expect(await settingsEntries(pieter), 'Pieter does not').toEqual({
			announcements: 0,
			adminSettings: 0,
		})
	} finally {
		await removePrincipal(admin, pieter).catch(() => undefined)
	}
})

// @e2e announcements::femke-manages-from-the-widget
test('Manage on a widget item opens the Announcements tab on that announcement', async ({
	browser,
}) => {
	const { context, page } = await loginAs(
		browser,
		femke!.username,
		femke!.password,
	)
	try {
		await page.goto('/index.php/apps/launchpad/')
		const card = page
			.locator('[data-test="announcement-card"]')
			.filter({ hasText: TITLES.active })
		await expect(card).toHaveCount(1, { timeout: 60_000 })
		await card.locator('[data-test="announcement-manage"]').click()
		await expect(page).toHaveURL(/settings\/admin\/launchpad.*#announcements/)
		const editor = page.locator('[data-test="announcement-editor"]')
		await expect(editor).toBeVisible({ timeout: 60_000 })
		await expect(
			editor
				.locator(
					'input[data-test="editor-title"], [data-test="editor-title"] input',
				)
				.first(),
		).toHaveValue(TITLES.active)
	} finally {
		await context.close()
	}
})
