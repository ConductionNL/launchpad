/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Two things the zuiddrecht demo seed writes beyond its boards, read where a
 * colleague meets them:
 *
 *   - a seed user's profile fields (REQ: a seed user can carry profile fields):
 *     Yasmina's role and team, in the run's language, as the New colleagues
 *     card on Pieter's Today lists her;
 *   - a seed dashboard's own CSS (REQ: a seed dashboard can carry its own CSS):
 *     the Start board's `customCss` is stored scoped to that board's region and
 *     takes effect there, while Today, which has no `customCss`, gets none.
 *
 * The seed is loaded with `occ launchpad:demo:load` (support/occ.ts), first in
 * English (no --lang on an English instance, then --lang en to pin it), then
 * in Dutch; the tests run in that order.
 *
 * @e2e demo-data-showcases::a-new-colleague-shows-role-and-team
 * @e2e demo-data-showcases::a-dutch-run-takes-the-dutch-text
 * @e2e demo-data-showcases::the-css-is-scoped-to-the-dashboard
 * @e2e demo-data-showcases::a-dashboard-without-the-key-keeps-none
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { readFileSync } from 'fs'
import { resolve } from 'path'
import { loginAs } from './fixtures/secondary-user.ts'
import { BASE_URL } from './support/baseUrl.ts'
import { runOcc } from './support/occ.ts'

// DemoSeedService::DEFAULT_PASSWORD, the password the seed gives the users it creates.
const PASSWORD = 'Zuiddrecht-demo-2026!'
const API = `${BASE_URL}/index.php/apps/launchpad/api`
const APP = '/index.php/apps/launchpad'
const TODAY = '8a3e5c10-1f2b-4c3d-9e4f-000000000001'
const START = '8a3e5c10-1f2b-4c3d-9e4f-00000000000a'
const SEED = JSON.parse(
	readFileSync(
		resolve(__dirname, '../../data/demo-seed/zuiddrecht-boards.json'),
		'utf8',
	),
)

test.describe.configure({ mode: 'serial' })

/**
 * Run the seed and require it to succeed.
 *
 * @param args Extra options.
 * @return Nothing.
 */
async function loadSeed(...args: string[]): Promise<void> {
	const run = await runOcc('launchpad:demo:load', ...args)
	expect(run.code, `${run.stdout}\n${run.stderr}`).toBe(0)
}

/**
 * An API context signed in as a seeded user.
 *
 * @param username The user.
 * @return The context; the caller disposes it.
 */
async function apiAs(username: string): Promise<APIRequestContext> {
	return request.newContext({
		baseURL: BASE_URL,
		storageState: undefined,
		httpCredentials: { username, password: PASSWORD, send: 'always' },
		extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
	})
}

/**
 * The numeric id of one of Pieter's visible dashboards.
 *
 * @param uuid The seed's dashboard uuid.
 * @return The id the app route takes.
 */
async function idOf(uuid: string): Promise<number> {
	const api = await apiAs('pieter')
	try {
		const res = await api.get(`${API}/dashboards/visible`)
		expect(res.status(), await res.text()).toBe(200)
		const body = await res.json()
		const item = (
			(body.items ?? body) as Array<{ id: number; uuid: string }>
		).find((d) => d.uuid === uuid)
		expect(item, `Pieter sees dashboard ${uuid}`).toBeTruthy()
		return item!.id
	} finally {
		await api.dispose()
	}
}

/**
 * Open one dashboard as Pieter and wait for its region.
 *
 * @param page Pieter's page.
 * @param uuid The dashboard.
 * @return Nothing.
 */
async function openBoard(page: Page, uuid: string): Promise<void> {
	await page.goto(`${APP}/dashboards/${await idOf(uuid)}`)
	await expect(
		page.locator(`.launchpad-dashboard[data-dashboard-uuid="${uuid}"]`),
	).toBeVisible({ timeout: 60_000 })
}

/**
 * The New colleagues card's row for one person, on Pieter's Today.
 *
 * @param page Pieter's page, on Today.
 * @param name The colleague's display name.
 * @return The row.
 */
function newColleague(page: Page, name: RegExp) {
	// The card's title follows the seed's language: New colleagues / Nieuwe collega's.
	const card = page.getByRole('region', {
		name: /^(New colleagues|Nieuwe collega's)$/,
	})
	return card.getByRole('listitem').filter({ hasText: name }).first()
}

test.describe('the zuiddrecht seed writes profiles and dashboard CSS', () => {
	test.setTimeout(240_000)

	// @e2e demo-data-showcases::a-new-colleague-shows-role-and-team
	test('a run without --lang on an English instance gives Yasmina her English role and team, listed under New colleagues', async ({
		browser,
	}) => {
		expect(
			SEED.users.find((u: { id?: string }) => u.id === 'yasmina')?.profile
				?.role?.en,
			'GIVEN the seed gives Yasmina this role',
		).toBe('Permits adviser')
		// Without --lang the seed takes its first user's language before the
		// server's. demo-seed-boards.spec.ts gives Pieter Dutch, so he reads
		// English here; on a fresh instance he does not exist yet.
		await runOcc('user:setting', 'pieter', 'core', 'lang', 'en')
		await loadSeed()
		const { context, page } = await loginAs(browser, 'pieter', PASSWORD)
		try {
			await openBoard(page, TODAY)
			const row = newColleague(page, /Yasmina/)
			await expect(row, 'the New colleagues card lists Yasmina').toBeVisible({
				timeout: 60_000,
			})
			await expect(row, 'with her role').toContainText('Permits adviser')
			await expect(row, 'and her team').toContainText('Permits team')
		} finally {
			await context.close()
		}
	})

	// @e2e demo-data-showcases::a-dutch-run-takes-the-dutch-text
	test('a run with --lang nl writes the Dutch role, and the card shows it', async ({
		browser,
	}) => {
		await loadSeed('--lang', 'nl')
		const { context, page } = await loginAs(browser, 'pieter', PASSWORD)
		try {
			await openBoard(page, TODAY)
			const row = newColleague(page, /Yasmina/)
			await expect(
				row,
				'THEN the profile role is the Dutch text',
			).toContainText('Adviseur vergunningen', { timeout: 60_000 })
			await expect(row, 'and not the English one').not.toContainText(
				'Permits adviser',
			)
		} finally {
			await context.close()
			// Leave the English text for the next spec that reads it.
			await loadSeed('--lang', 'en')
		}
	})

	// @e2e demo-data-showcases::the-css-is-scoped-to-the-dashboard
	test("the Start board's CSS is stored under its own region and centres its grid there", async ({
		browser,
	}) => {
		const width = /max-width:\s*(\d+)px/.exec(
			SEED.dashboards.find((d: { uuid: string }) => d.uuid === START)
				.customCss,
		)![1]
		const { context, page } = await loginAs(browser, 'pieter', PASSWORD)
		try {
			await openBoard(page, START)
			const css = await page
				.locator('style#launchpad-dashboard-custom-css')
				.evaluateAll((els) => els.map((e) => e.textContent ?? '').join('\n'))
			const scope = `.launchpad-dashboard[data-dashboard-uuid="${START}"]`
			expect(
				css,
				"the rule is stored under the Start board's region",
			).toContain(`${scope} .grid-stack`)
			const selectors = css
				.split('}')
				.map((rule) => rule.split('{')[0])
				.flatMap((list) => list.split(','))
				.map((s) => s.trim())
				.filter(Boolean)
			expect(selectors.length, 'the board carries rules').toBeGreaterThan(0)
			expect(
				selectors.filter((s) => !s.startsWith(scope)),
				'and no selector reaches outside the region',
			).toEqual([])
			const grid = page.locator(`${scope} .grid-stack`).first()
			await expect(grid).toBeVisible({ timeout: 60_000 })
			expect(
				await grid.evaluate((el) => getComputedStyle(el).maxWidth),
				'the rule takes effect on the Start board',
			).toBe(`${width}px`)
		} finally {
			await context.close()
		}
	})

	// @e2e demo-data-showcases::a-dashboard-without-the-key-keeps-none
	test('Today, which carries no customCss, gets no CSS of its own', async ({
		browser,
	}) => {
		expect(
			SEED.dashboards.find((d: { uuid: string }) => d.uuid === TODAY)
				.customCss,
			'GIVEN Today has no customCss',
		).toBeUndefined()
		const { context, page } = await loginAs(browser, 'pieter', PASSWORD)
		try {
			await openBoard(page, TODAY)
			const css = await page
				.locator('style#launchpad-dashboard-custom-css')
				.evaluateAll((els) => els.map((e) => e.textContent ?? '').join('\n'))
			expect(css, "no rule names Today's region").not.toContain(
				`data-dashboard-uuid="${TODAY}"`,
			)
			const grid = page
				.locator(
					`.launchpad-dashboard[data-dashboard-uuid="${TODAY}"] .grid-stack`,
				)
				.first()
			await expect(grid).toBeVisible({ timeout: 60_000 })
			expect(
				await grid.evaluate((el) => getComputedStyle(el).maxWidth),
				'CONTROL: the Start rule does not reach Today',
			).toBe('none')
		} finally {
			await context.close()
		}
	})
})
