/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The KCC sample (REQ-DEMO-012) is a showcase like the others, as an
 * administrator meets it on the Demo data tab:
 *
 *   - its row shows its name and description in the reader's language, for
 *     an English and a Dutch administrator;
 *   - Install on that row creates the Klantcontactcentrum dashboard with the
 *     queue and waiting-time live tiles and the knowledge base links, and View
 *     opens it with those widgets on screen;
 *   - Remove, after the confirmation, takes it away again.
 *
 * The administrators are throwaway accounts in the admin group, so setting a
 * language changes nobody else. The showcase is uninstalled before and after.
 *
 * @e2e demo-data-showcases::the-kcc-sample-is-a-showcase-like-the-others
 * @e2e demo-data-showcases::the-kcc-sample-installs
 */

import type { APIRequestContext, Page } from '@playwright/test'
import type { Principal } from './support/principals.ts'

import { expect, test } from '@playwright/test'
import { loginAs } from './fixtures/secondary-user.ts'
import { adminTab } from './support/adminTab.ts'
import { addToGroup, adminContext, API, createPrincipal, removePrincipal } from './support/principals.ts'

const ID = 'zuiddrecht-kcc'
const SHOWCASES = `${API}/admin/demo-showcases`
const ADMIN_PAGE = '/index.php/settings/admin/launchpad'

// The texts of the showcase's manifest (data/demo-showcases/zuiddrecht-kcc).
const TEXTS = {
	en: { name: 'KCC', description: 'Queue, live waiting time and knowledge base links.' },
	nl: { name: 'KCC', description: 'Wachtrij, live wachttijd en kennisbank-links.' },
} as const

interface Placement {
	widgetId: string
	customTitle?: string | null
	content: Record<string, unknown> | null
}

test.describe.configure({ mode: 'serial' })

/**
 * A throwaway administrator reading in one language.
 *
 * @param admin The real administrator's context.
 * @param lang The language to read in.
 * @return The principal.
 */
async function administrator(admin: APIRequestContext, lang: 'en' | 'nl'): Promise<Principal> {
	const who = await createPrincipal(admin, `kccadmin${lang}`)
	await addToGroup(admin, who.username, 'admin')
	const res = await admin.put(`/ocs/v1.php/cloud/users/${who.username}`, {
		form: { key: 'language', value: lang },
		headers: { 'OCS-APIRequest': 'true' },
	})
	expect(res.status(), await res.text()).toBe(200)
	return who
}

/**
 * Open the Demo data tab and answer the KCC row.
 *
 * @param page The administrator's page.
 * @return The row.
 */
async function kccRow(page: Page) {
	await page.goto(`${ADMIN_PAGE}#demo-data`)
	await expect(adminTab(page, 'demo-data')).toHaveAttribute('aria-selected', 'true', { timeout: 60_000 })
	const row = page.locator(`[data-test="showcase-card-${ID}"]`)
	await expect(row).toBeVisible({ timeout: 60_000 })
	return row
}

test.describe('demo showcases: the KCC sample on the Demo data tab', () => {
	test.setTimeout(240_000)
	let admin: APIRequestContext
	const people: Principal[] = []

	test.beforeAll(async () => {
		admin = await adminContext()
		await admin.delete(`${SHOWCASES}/${ID}`)
	})

	test.afterAll(async () => {
		if (admin === undefined) {
			return
		}
		await admin.delete(`${SHOWCASES}/${ID}`)
		for (const who of people) {
			await removePrincipal(admin, who)
		}
		await admin.dispose()
	})

	for (const lang of ['en', 'nl'] as const) {
		test(`the KCC row shows its name and description in ${lang}`, async ({ browser }) => {
			const who = await administrator(admin, lang)
			people.push(who)
			const { context, page } = await loginAs(browser, who.username, who.password)
			try {
				const row = await kccRow(page)
				await expect(row.locator('.launchpad-demo-showcases__title')).toHaveText(TEXTS[lang].name)
				await expect(row.locator('.launchpad-demo-showcases__desc')).toContainText(TEXTS[lang].description)
				const other = lang === 'en' ? 'nl' : 'en'
				await expect(row.locator('.launchpad-demo-showcases__desc')).not.toContainText(TEXTS[other].description)
				await expect(row.locator(`[data-test="showcase-install-${ID}"]`)).toBeVisible()
			} finally {
				await context.close()
			}
		})
	}

	test('Install makes the KCC dashboard with its queue, waiting time and knowledge base; Remove takes it away', async ({ browser }) => {
		const who = await administrator(admin, 'en')
		people.push(who)
		const { context, page } = await loginAs(browser, who.username, who.password)
		try {
			const row = await kccRow(page)
			await expect(row.locator('.launchpad-demo-showcases__pill')).toHaveText('Not installed')

			const installed = page.waitForResponse(
				(r) => r.request().method() === 'POST' && new URL(r.url()).pathname.endsWith(`/demo-showcases/${ID}/install`),
				{ timeout: 120_000 },
			)
			await row.locator(`[data-test="showcase-install-${ID}"]`).click()
			const answer = await installed
			expect(answer.status(), await answer.text()).toBeLessThan(300)
			const uuid = String((await answer.json()).installedDashboardUuid ?? '')
			expect(uuid).toMatch(/^[0-9a-f-]{36}$/)
			await expect(row.locator('.launchpad-demo-showcases__pill')).toHaveText('Installed', { timeout: 30_000 })

			// What the card describes is what was made: two live tiles and the knowledge base links.
			const visible = await admin.get(`${API}/dashboards/visible`)
			expect(visible.status()).toBe(200)
			const list = await visible.json()
			const found = ((list.items ?? list) as Array<{ id: number, uuid: string }>).find((d) => d.uuid === uuid)
			expect(found, 'the installed dashboard is visible').toBeTruthy()
			const read = await admin.get(`${API}/dashboard/${found!.id}`)
			expect(read.status()).toBe(200)
			const body = await read.json()
			expect(body.dashboard.name).toBe('Klantcontactcentrum')
			const placements = body.placements as Placement[]
			const live = placements.filter((p) => p.widgetId === 'livetile').map((p) => String(p.content?.label)).sort()
			expect(live).toEqual(['In de wachtrij', 'Wachttijd'])
			const links = placements.filter((p) => p.widgetId === 'links')
			expect(links.length).toBe(1)
			const sections = (links[0].content?.sections ?? []) as Array<{ links: unknown[] }>
			expect(sections.flatMap((s) => s.links).length).toBeGreaterThan(0)

			// View opens it, with the widgets on screen.
			await row.locator(`[data-test="showcase-view-${ID}"]`).click()
			await expect(page).toHaveURL(/\/apps\/launchpad\//, { timeout: 30_000 })
			await expect(page.getByText('Klantcontactcentrum', { exact: true }).first()).toBeVisible({ timeout: 60_000 })
			// The two live tiles are on screen; their numbers come from the KCC's own
			// service, which a test instance cannot reach, so their value is not read.
			await expect(page.locator('[data-widget-id="livetile"]')).toHaveCount(2)
			for (const tile of await page.locator('[data-widget-id="livetile"]').all()) {
				await expect(tile).toBeVisible()
			}
			const kennisbank = page.locator('[data-widget-id="links"]')
			await expect(kennisbank).toHaveCount(1)
			await expect(kennisbank).toContainText('Kennisbank')
			await expect(kennisbank.getByRole('link', { name: /Paspoort en identiteitskaart/ })).toBeVisible()

			// Remove asks first, then takes it away.
			const again = await kccRow(page)
			await again.locator(`[data-test="showcase-uninstall-${ID}"]`).click()
			const dialog = page.getByRole('dialog').filter({ hasText: 'Remove the KCC showcase dashboard' })
			await expect(dialog).toBeVisible()
			await dialog.getByRole('button', { name: 'Remove', exact: true }).click()
			await expect(again.locator('.launchpad-demo-showcases__pill')).toHaveText('Not installed', { timeout: 30_000 })
			const after = await (await admin.get(`${API}/dashboards/visible`)).json()
			expect(((after.items ?? after) as Array<{ uuid: string }>).some((d) => d.uuid === uuid)).toBe(false)
		} finally {
			await context.close()
		}
	})
})
