/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Allowed websites mode on the Security tab (REQ-ASET-021/022/023), driven
 * as the administrator in the browser: switching to Allow all and back keeps
 * the list; Allow none, chosen and saved in the form, refuses a live tile at
 * save time and the embedded page form says why before it saves.
 *
 * The hosts are unique per run and never resolve (`.e2e.invalid`). The mode
 * and list the instance had are put back afterwards.
 *
 * Gate-19 @e2e traceability:
 *   @e2e admin-settings::the-list-survives-a-switch-of-mode
 *   @e2e admin-settings::allow-none-closes-everything
 *   @e2e admin-settings::the-form-says-it-before-saving
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, test } from '@playwright/test'
import { gotoLaunchPad } from './fixtures/widget-flow.ts'
import { adminTab } from './support/adminTab.ts'
import { BASE_URL } from './support/baseUrl.ts'
import {
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import { addWidgetFromMore, switchToDashboard } from './support/dashboardSwitcher.ts'
import { adminContext, API } from './support/principals.ts'
import { chooseAndAdd } from './support/widgetPicker.ts'

const SETTINGS_PAGE = `${BASE_URL}/index.php/settings/admin/launchpad`
const SITES = `${API}/admin/allowed-sites`
const STAMP = Date.now().toString(36)
const KCC_HOST = `kcc-api-mode-${STAMP}.e2e.invalid`
const POWERBI_HOST = `app-powerbi-mode-${STAMP}.e2e.invalid`

type Site = { host: string; embed: boolean; fetch: boolean }

/** Four hosts, one of each purpose and one more, as the scenario's list. */
const FOUR: Site[] = [
	{ host: KCC_HOST, embed: false, fetch: true },
	{ host: POWERBI_HOST, embed: true, fetch: false },
	{ host: `status-mode-${STAMP}.e2e.invalid`, embed: true, fetch: true },
	{ host: `intranet-mode-${STAMP}.e2e.invalid`, embed: false, fetch: true },
]
const MODE_LABEL: Record<string, string> = {
	all: 'Allow all',
	none: 'Allow none',
	list: 'Only this list',
}
const PURPOSE: Record<string, string> = {
	'false|true': 'Fetch',
	'true|false': 'Embed',
	'true|true': 'Embed and fetch',
}

let admin: APIRequestContext
let previousSites: Site[] = []
let previousMode = 'all'
let dashboard: SeededDashboard | null = null

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)

test.beforeAll(async () => {
	admin = await adminContext()
	const res = await admin.get(SITES)
	expect(res.status(), await res.text()).toBe(200)
	const body = await res.json()
	previousSites = (body.sites ?? []) as Site[]
	previousMode = body.mode ?? 'all'
	dashboard = await seedActiveDashboard(admin, `E2E websites mode ${STAMP}`)
})

test.afterAll(async () => {
	if (admin) {
		await admin
			.put(SITES, { data: { sites: previousSites, mode: previousMode } })
			.catch(() => undefined)
		await removeSeededDashboard(admin, dashboard).catch(() => undefined)
		await admin.dispose()
	}
})

/**
 * The Allowed websites block on the Security tab, freshly loaded.
 *
 * @param page The page.
 * @return The block.
 */
async function openBlock(page: Page): Promise<Locator> {
	await page.goto(SETTINGS_PAGE)
	await adminTab(page, 'security').click()
	const block = page.getByTestId('admin-allowed-sites')
	await expect(block).toBeVisible({ timeout: 30_000 })
	await expect(block.getByTestId('admin-allowed-sites-save')).toBeEnabled({
		timeout: 15_000,
	})
	return block
}

/**
 * The radio of one mode.
 *
 * @param block The block.
 * @param mode all, none or list.
 * @return The radio.
 */
function radio(block: Locator, mode: string): Locator {
	return block
		.getByTestId('admin-allowed-sites-mode')
		.getByRole('radio', { name: MODE_LABEL[mode], exact: true })
}

/**
 * Choose a mode in the block and save it with the block's Save.
 *
 * @param page The page.
 * @param block The block.
 * @param mode all, none or list.
 * @return What the save sent.
 */
async function chooseAndSave(
	page: Page,
	block: Locator,
	mode: string,
): Promise<Record<string, unknown>> {
	await radio(block, mode).check({ force: true })
	const saved = page.waitForResponse(
		(res) =>
			res.url().includes('/api/admin/allowed-sites')
			&& res.request().method() === 'PUT',
	)
	await block.getByTestId('admin-allowed-sites-save').click()
	const response = await saved
	expect(response.status(), await response.text()).toBe(200)
	await expect(block.getByTestId('admin-allowed-sites-error')).toHaveCount(0)
	return response.request().postDataJSON() as Record<string, unknown>
}

/**
 * Open the "Set up widget" window for one type on the seeded dashboard.
 *
 * @param page The page.
 * @param type The picker type.
 * @param formClass The form's class.
 * @return The dialog and the form.
 */
async function openWidgetForm(
	page: Page,
	type: string,
	formClass: string,
): Promise<{ dialog: Locator; form: Locator }> {
	await gotoLaunchPad(page)
	await switchToDashboard(page, dashboard!.name)
	await addWidgetFromMore(page)
	await chooseAndAdd(page.locator(`[data-testid="widget-picker-type-${type}"]`))
	const dialog = page.getByRole('dialog', { name: /set up widget/i })
	await expect(dialog).toBeVisible({ timeout: 10_000 })
	const form = dialog.locator(formClass)
	await expect(form).toBeVisible({ timeout: 10_000 })
	return { dialog, form }
}

// @e2e admin-settings::the-list-survives-a-switch-of-mode
test('switching to Allow all and back to Only this list keeps the four hosts with their purposes', async ({
	page,
}) => {
	const seeded = await admin.put(SITES, { data: { sites: FOUR, mode: 'list' } })
	expect(seeded.status(), await seeded.text()).toBe(200)

	let block = await openBlock(page)
	await expect(block.getByTestId('admin-allowed-site')).toHaveCount(4)

	// Allow all: the table and the add form go, and Save stores the mode.
	await chooseAndSave(page, block, 'all')
	await expect(block.getByTestId('admin-allowed-sites-list')).toHaveCount(0)
	await expect(block.locator('form.allowed-sites__add')).toHaveCount(0)
	const afterAll = await (await admin.get(SITES)).json()
	expect(afterAll.mode).toBe('all')

	// A fresh load still opens on Allow all; then back to Only this list.
	block = await openBlock(page)
	await expect(radio(block, 'all')).toBeChecked()
	await chooseAndSave(page, block, 'list')

	// After a reload the table shows the same four hosts with their purposes.
	block = await openBlock(page)
	await expect(radio(block, 'list')).toBeChecked()
	const rows = block.getByTestId('admin-allowed-site')
	await expect(rows).toHaveCount(4)
	for (const site of FOUR) {
		const row = rows.filter({ hasText: site.host })
		await expect(row).toHaveCount(1)
		await expect(row.locator('.vs__selected')).toHaveText(
			PURPOSE[`${site.embed}|${site.fetch}`],
		)
	}
	const stored = await (await admin.get(SITES)).json()
	expect(stored.mode).toBe('list')
	expect(
		[...stored.sites].sort((a: Site, b: Site) => a.host.localeCompare(b.host)),
	).toEqual([...FOUR].sort((a, b) => a.host.localeCompare(b.host)))
})

// @e2e admin-settings::allow-none-closes-everything
test('with Allow none chosen and saved, a live tile on the KCC API is refused at save time', async ({
	page,
}) => {
	const seeded = await admin.put(SITES, { data: { sites: FOUR, mode: 'list' } })
	expect(seeded.status(), await seeded.text()).toBe(200)

	const block = await openBlock(page)
	const sent = await chooseAndSave(page, block, 'none')
	expect(sent.mode).toBe('none')
	await expect(block.getByTestId('admin-allowed-sites-list')).toHaveCount(0)

	const settings = await admin.get(`${API}/admin/settings`)
	expect(settings.status(), await settings.text()).toBe(200)
	const body = await settings.json()
	expect((body.data ?? body).allowedSitesMode).toBe('none')

	// The KCC host is still on the list with Fetch, and still refused.
	const tile = await openWidgetForm(page, 'livetile', '.live-tile-widget-form')
	await tile.form
		.getByLabel('Path in the response', { exact: true })
		.fill('$.wachttijd')
	const url = tile.form.getByLabel('URL', { exact: true })
	await url.fill(`https://${KCC_HOST}/wachttijd`)
	const checked = page.waitForResponse((r) =>
		r.url().includes('/api/livetile/validate-source'),
	)
	await url.press('Tab')
	const verdict = await (await checked).json()
	expect(verdict.valid, JSON.stringify(verdict)).toBe(false)

	// Saving it is refused: nothing reaches the dashboard.
	const save = tile.dialog.getByRole('button', { name: /^save$/i })
	if (await save.isEnabled()) {
		await save.click()
	}
	await expect(tile.dialog).toBeVisible()
	const read = await admin.get(`${API}/dashboard/${dashboard!.id}`)
	const placements = ((await read.json()).placements ?? []) as Array<
		Record<string, unknown>
	>
	expect(placements.filter((p) => p.widgetId === 'livetile')).toHaveLength(0)
	await tile.dialog.getByRole('button', { name: /^cancel$/i }).click()
})

// @e2e admin-settings::the-form-says-it-before-saving
test('with Allow none, the embedded page form says so and the save is refused with blocked-none', async ({
	page,
}) => {
	const none = await admin.put(SITES, { data: { sites: FOUR, mode: 'none' } })
	expect(none.status(), await none.text()).toBe(200)

	const frame = await openWidgetForm(page, 'iframe', '.iframe-widget-form')
	const url = frame.form.getByLabel('URL', { exact: true })
	await url.fill(`https://${POWERBI_HOST}/view`)
	const checked = page.waitForResponse((r) =>
		r.url().includes('/api/iframe/validate-url'),
	)
	await frame.form.getByLabel('Name', { exact: true }).fill('Rapport')
	const verdict = await (await checked).json()
	expect(verdict.valid, JSON.stringify(verdict)).toBe(false)
	expect(verdict.reason).toBe('blocked-none')

	await expect(frame.form.locator('.iframe-widget-form__warning')).toContainText(
		'Your organisation allows no websites in widgets',
		{ timeout: 10_000 },
	)
	await expect(
		frame.dialog.getByRole('button', { name: /^save$/i }),
	).toBeDisabled()
	await frame.dialog.getByRole('button', { name: /^cancel$/i }).click()
	await expect(frame.dialog).not.toBeVisible({ timeout: 10_000 })
})
