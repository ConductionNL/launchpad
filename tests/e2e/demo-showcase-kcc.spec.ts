/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The KCC wizard sample as an administrator meets it in Beheer ▸ Demo data
 * (demo-data-showcases REQ-DEMO-012).
 *
 * `zuiddrecht-kcc` is bundled like every other showcase: the Demo data table
 * lists it with its own name and description in the reader's language, Install
 * creates its dashboard, View opens it, and Remove (after the confirm dialog)
 * takes it away again. What the installed dashboard must hold is the card's
 * promise: the queue, the live waiting time and the knowledge base links.
 *
 * The admin's language is switched to Dutch for one step and restored in a
 * `finally`, so the file runs serially and leaves the account as it found it.
 *
 * @e2e demo-data-showcases::the-kcc-sample-is-a-showcase-like-the-others
 * @e2e demo-data-showcases::the-kcc-sample-installs
 * @spec openspec/specs/demo-data-showcases/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { runOcc } from './support/occ.ts'
import { adminContext, API } from './support/principals.ts'

const ADMIN_PAGE = '/index.php/settings/admin/launchpad'
const ID = 'zuiddrecht-kcc'
const SHOWCASES = `${API}/admin/demo-showcases`

test.describe.configure({ mode: 'serial' })

/**
 * Open the Demo data tab and return the KCC row.
 *
 * @param page The admin's page.
 * @return The row of the KCC showcase.
 */
async function kccRow(page: Page) {
	// A fresh load each time: a goto that only differs in the hash would not
	// re-read the list in the language the admin now has.
	await page.goto('about:blank')
	await page.goto(`${ADMIN_PAGE}#demo-data`)
	const card = page.getByTestId('admin-demo-showcases')
	await expect(card).toBeVisible({ timeout: 60_000 })
	const row = card.locator(`[data-test="showcase-card-${ID}"]`)
	await expect(row).toBeVisible({ timeout: 30_000 })
	return row
}

/**
 * The admin's own language setting, so it can be put back.
 *
 * @return The stored value, or '' when none is set.
 */
async function adminLang(): Promise<string> {
	const run = await runOcc('user:setting', 'admin', 'core', 'lang')
	return run.code === 0 ? run.stdout.trim() : ''
}

test.describe('REQ-DEMO-012 the KCC sample in the Demo data tab', () => {
	test.beforeAll(async () => {
		const admin = await adminContext()
		await admin.delete(`${SHOWCASES}/${ID}`)
		await admin.dispose()
	})

	test.afterAll(async () => {
		const admin = await adminContext()
		await admin.delete(`${SHOWCASES}/${ID}`)
		await admin.dispose()
	})

	// @e2e demo-data-showcases::the-kcc-sample-is-a-showcase-like-the-others
	test('the KCC row carries its name and description in en and nl, and installs and removes like the others', async ({
		page,
	}) => {
		const before = await adminLang()
		try {
			expect(
				(await runOcc('user:setting', 'admin', 'core', 'lang', 'en')).code,
			).toBe(0)
			let row = await kccRow(page)
			await expect(row.locator('.launchpad-demo-showcases__title')).toHaveText(
				'KCC',
			)
			await expect(
				row.locator('.launchpad-demo-showcases__desc'),
			).toContainText('Queue, live waiting time and knowledge base links.')
			await expect(row.locator('.launchpad-demo-showcases__pill')).toHaveText(
				'Not installed',
			)

			expect(
				(await runOcc('user:setting', 'admin', 'core', 'lang', 'nl')).code,
			).toBe(0)
			row = await kccRow(page)
			await expect(row.locator('.launchpad-demo-showcases__title')).toHaveText(
				'KCC',
			)
			await expect(
				row.locator('.launchpad-demo-showcases__desc'),
			).toContainText('Wachtrij, live wachttijd en kennisbank-links.')
		} finally {
			if (before === '') {
				await runOcc('user:setting', 'admin', 'core', 'lang', '--delete')
			} else {
				await runOcc('user:setting', 'admin', 'core', 'lang', before)
			}
		}

		const row = await kccRow(page)
		await row.locator(`[data-test="showcase-install-${ID}"]`).click()
		await expect(row.locator('.launchpad-demo-showcases__pill')).toHaveText(
			'Installed',
			{ timeout: 60_000 },
		)
		await expect(row.locator(`[data-test="showcase-view-${ID}"]`)).toBeVisible()

		await row.locator(`[data-test="showcase-uninstall-${ID}"]`).click()
		const dialog = page.getByRole('dialog', {
			name: 'Remove showcase dashboard',
		})
		await expect(dialog).toBeVisible()
		await dialog.getByRole('button', { name: 'Remove', exact: true }).click()
		await expect(row.locator('.launchpad-demo-showcases__pill')).toHaveText(
			'Not installed',
			{ timeout: 60_000 },
		)
		await expect(
			row.locator(`[data-test="showcase-install-${ID}"]`),
		).toBeVisible()
	})

	// @e2e demo-data-showcases::the-kcc-sample-installs
	test('installing KCC makes a dashboard with the queue, the waiting time and the knowledge base links', async ({
		page,
	}) => {
		const row = await kccRow(page)
		await expect(row.locator('.launchpad-demo-showcases__pill')).toHaveText(
			'Not installed',
		)
		await row.locator(`[data-test="showcase-install-${ID}"]`).click()
		await expect(row.locator('.launchpad-demo-showcases__pill')).toHaveText(
			'Installed',
			{ timeout: 60_000 },
		)

		await row.locator(`[data-test="showcase-view-${ID}"]`).click()
		await page.waitForURL(/\/apps\/launchpad\//, { timeout: 30_000 })
		// Each placement is a group named after its widget title. The two live
		// tiles read a queue source this instance has not got, so only their
		// presence is the showcase's to prove; the knowledge base carries its links.
		for (const title of ['In de wachtrij', 'Wachttijd', 'Kennisbank']) {
			await expect(
				page.getByRole('group', { name: `Widget: ${title}`, exact: true }),
				`the KCC dashboard has "${title}"`,
			).toHaveCount(1, { timeout: 60_000 })
		}
		const kennisbank = page.getByRole('group', {
			name: 'Widget: Kennisbank',
			exact: true,
		})
		await expect(
			kennisbank.getByText('Paspoort en identiteitskaart'),
		).toBeVisible()
		await expect(kennisbank.getByText('Terugbelverzoek')).toBeVisible()
	})
})
