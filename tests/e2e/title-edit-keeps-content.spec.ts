/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * Editing the title through the Configure window keeps what the window does not show
 * (dashboard-title-widget REQ-TTL-011 figures, the `menuButton` option).
 *
 * Gate-19 @e2e traceability:
 *   @e2e dashboard-title-widget::editing-the-subline
 *   @e2e dashboard-title-widget::an-edit-keeps-the-option
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { installBundleOverride } from './support/bundleOverride.ts'
import { enterEditMode, saveEditDraft } from './support/dashboardSwitcher.ts'
import { adminContext, API } from './support/principals.ts'

const APP = '/index.php/apps/launchpad'
const STAMP = Date.now()
const TITLE = '[data-widget-id="title"]'
const FIGURES = [
	{
		caption: 'werkdagen doorlooptijd',
		staticValue: 12,
		format: { style: 'decimal', decimals: 0 },
	},
	{
		caption: 'open zaken',
		staticValue: 7,
		format: { style: 'decimal', decimals: 0 },
	},
]

let admin: APIRequestContext
let dashboard: { id: number; uuid: string; slug: string } | null = null

test.setTimeout(120_000)

test.beforeAll(async () => {
	admin = await adminContext()
	const name = `E2E Titel behoud ${STAMP}`
	const created = await admin.post(`${API}/dashboard`, {
		data: { name, slug: name.toLowerCase().replace(/[^a-z0-9]+/g, '-') },
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	const body = await created.json()
	const dash = body.dashboard ?? body.data?.dashboard ?? body
	dashboard = {
		id: Number(dash.id),
		uuid: String(dash.uuid),
		slug: String(dash.slug),
	}
})

test.afterAll(async () => {
	if (dashboard !== null) {
		await admin.delete(`${API}/dashboard/${dashboard.id}`)
	}
	await admin.dispose()
})

/**
 * The stored title placement.
 *
 * @return The title placement.
 */
async function storedTitle(): Promise<{
	id: number
	content: Record<string, unknown>
}> {
	const res = await admin.get(`${API}/dashboard/${dashboard!.id}`)
	expect(res.status(), await res.text()).toBe(200)
	const body = await res.json()
	const all = (body.placements ?? body.data?.placements ?? []) as Array<
		Record<string, unknown>
	>
	const title = all.find((p) => p.widgetId === 'title')
	expect(title, 'the dashboard has its title widget').toBeDefined()
	return title as unknown as { id: number; content: Record<string, unknown> }
}

// @e2e dashboard-title-widget::editing-the-subline
// @e2e dashboard-title-widget::an-edit-keeps-the-option
test('changing the subline in the Configure window keeps the figures and the menu button option', async ({
	browser,
}) => {
	const title = await storedTitle()
	const seeded = {
		heading: 'greeting',
		greeting: true,
		subline: 'greeting',
		menuButton: 'customize',
		figures: FIGURES,
	}
	const put = await admin.put(`${API}/widgets/${title.id}`, {
		data: { gridHeight: 3, content: seeded },
	})
	expect(put.status(), await put.text()).toBeLessThan(300)

	const context = await browser.newContext({
		viewport: { width: 1920, height: 1080 },
	})
	await installBundleOverride(context)
	try {
		const page = await context.newPage()
		await page.goto(`${APP}/${dashboard!.slug}`)
		const widget = page
			.locator('.launchpad-grid-item')
			.filter({ has: page.locator(TITLE) })
		await expect(widget.locator('.cn-header-widget__figure')).toHaveCount(2, {
			timeout: 30_000,
		})
		await enterEditMode(page)
		await widget
			.getByTestId('cn-widget-edit-cog')
			.getByRole('button')
			.first()
			.click()
		await page.getByRole('menuitem', { name: /Configure|Instellen/ }).click()
		const win = page.getByTestId('title-configure-window')
		await expect(win).toBeVisible()
		await win.getByRole('radio').nth(2).check({ force: true })
		await page.getByTestId('title-configure-apply').click()
		await expect(win).toHaveCount(0)
		expect(await saveEditDraft(page)).toBeLessThan(300)

		await expect
			.poll(async () => (await storedTitle()).content.subline)
			.not.toBe('greeting')
		const after = (await storedTitle()).content
		expect(after.figures, 'the figures are still stored').toEqual(FIGURES)
		expect(after.menuButton, 'the option is kept').toBe('customize')
	} finally {
		await context.close()
	}
})
