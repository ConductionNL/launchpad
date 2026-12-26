/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A demo seed marks the current tour seen for its whole cast (REQ: a demo seed
 * marks the current tour seen for its whole cast), as the cast meets it:
 *
 *   - a member of a group the seed declares, whom the seed does not list,
 *     opens LaunchPad after the seed loads and meets no tour;
 *   - a listed user (Pieter) has the same version stored;
 *   - the seed's first-run user ("nieuw") has seen no tour and gets the first visit.
 *
 * The version is the newer of the seed's `walkthroughSeenVersion` and
 * `src/manifest.json`'s `walkthrough.version`, both read from the files, so the
 * test keeps working when either is bumped.
 *
 * @e2e demo-data-showcases::a-seed-written-for-an-older-tour
 */

import type { APIRequestContext } from '@playwright/test'
import type { Principal } from './support/principals.ts'

import { expect, request, test } from '@playwright/test'
import { readFileSync } from 'fs'
import { resolve } from 'path'
import { loginAs } from './fixtures/secondary-user.ts'
import { BASE_URL } from './support/baseUrl.ts'
import { readPreference, WORKSPACE_TOUR_KEY } from './support/firstVisit.ts'
import { runOcc } from './support/occ.ts'
import {
	addToGroup,
	adminContext,
	createPrincipal,
	removePrincipal,
} from './support/principals.ts'

// DemoSeedService::DEFAULT_PASSWORD, the password the seed gives the users it creates.
const PASSWORD = 'Zuiddrecht-demo-2026!'
const APP = '/index.php/apps/launchpad'
const SEED = JSON.parse(
	readFileSync(
		resolve(__dirname, '../../data/demo-seed/zuiddrecht-boards.json'),
		'utf8',
	),
)
const MANIFEST = JSON.parse(
	readFileSync(resolve(__dirname, '../../src/manifest.json'), 'utf8'),
)
const TOUR_CARD = '.cn-walkthrough__card'

/** The newer of the seed's and the manifest's tour version, as a number. */
const EXPECTED = Math.max(
	Number(SEED.walkthroughSeenVersion ?? 0),
	Number(MANIFEST.walkthrough.version),
)

test.describe.configure({ mode: 'serial' })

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

test.describe('a demo seed marks the current tour seen for its whole cast', () => {
	test.setTimeout(240_000)

	let admin: APIRequestContext
	let unlisted: Principal | null = null

	test.beforeAll(async () => {
		admin = await adminContext()
		// The seed's group must exist before the member is put in it; a second
		// group:add on an existing group fails harmlessly.
		await runOcc('group:add', 'medewerkers')
		unlisted = await createPrincipal(admin, 'e2e-tour-unlisted')
		await addToGroup(admin, unlisted.username, 'medewerkers')
		expect(
			SEED.users.map((u: { id: string }) => u.id),
			'GIVEN the seed does not list this member',
		).not.toContain(unlisted.username)
		expect(
			await readPreference(unlisted.api, WORKSPACE_TOUR_KEY),
			'GIVEN the member has seen no tour',
		).toBeNull()

		const run = await runOcc('launchpad:demo:load', '--lang', 'en')
		expect(run.code, `${run.stdout}\n${run.stderr}`).toBe(0)
		// The first-run scenario reads the English first visit; demo-seed-boards.spec.ts
		// leaves the first-run user on Dutch.
		const firstRun = SEED.users.find(
			(u: { firstRun?: boolean }) => u.firstRun === true,
		)
		expect(firstRun, 'GIVEN the seed has a first-run user').toBeTruthy()
		await runOcc('user:setting', firstRun.id, 'core', 'lang', 'en')
	})

	test.afterAll(async () => {
		await removePrincipal(admin, unlisted)
		await admin.dispose()
	})

	// @e2e demo-data-showcases::a-seed-written-for-an-older-tour
	test("an unlisted member of the seed's group has seen the current tour and opens LaunchPad without it", async ({
		browser,
	}) => {
		const stored = await readPreference(unlisted!.api, WORKSPACE_TOUR_KEY)
		expect(
			Number.parseInt(String(stored), 10),
			'THEN the member has seen the newer of the two versions',
		).toBe(EXPECTED)

		const { context, page } = await loginAs(
			browser,
			unlisted!.username,
			unlisted!.password,
			{ tour: true },
		)
		try {
			await page.goto(APP)
			await expect(page.locator('.workspace-shell')).toBeAttached({
				timeout: 60_000,
			})
			await expect(page.locator('.launchpad-dashboard')).toBeVisible({
				timeout: 60_000,
			})
			// The tour opens as soon as the shell mounts; give it the same time a first visit takes.
			await page.waitForTimeout(3_000)
			await expect(
				page.locator(TOUR_CARD),
				'and LaunchPad opens without the tour',
			).toHaveCount(0)
		} finally {
			await context.close()
		}
	})

	// @e2e demo-data-showcases::a-seed-written-for-an-older-tour
	test('a listed user has seen the same version', async () => {
		const pieter = await apiAs('pieter')
		try {
			expect(
				Number.parseInt(
					String(await readPreference(pieter, WORKSPACE_TOUR_KEY)),
					10,
				),
			).toBe(EXPECTED)
		} finally {
			await pieter.dispose()
		}
	})

	// @e2e demo-data-showcases::a-seed-written-for-an-older-tour
	test('the first-run user has seen none and gets the first visit', async ({
		browser,
	}) => {
		const firstRun = SEED.users.find(
			(u: { firstRun?: boolean }) => u.firstRun === true,
		)
		expect(firstRun, 'GIVEN the seed has a first-run user').toBeTruthy()
		const api = await apiAs(firstRun.id)
		try {
			expect(
				await readPreference(api, WORKSPACE_TOUR_KEY),
				'the first-run user has seen no tour',
			).toBeNull()
		} finally {
			await api.dispose()
		}

		const { context, page } = await loginAs(browser, firstRun.id, PASSWORD, {
			tour: true,
		})
		try {
			await page.goto(APP)
			// The first-run user's dashboards are set aside, so LaunchPad opens on the first visit's empty state.
			await expect(
				page.getByRole('heading', { name: 'You have no dashboard yet' }),
				'the first-run user gets the first visit',
			).toBeVisible({ timeout: 60_000 })
			await expect(
				page.getByRole('button', { name: /Create my first dashboard/ }),
			).toBeVisible()
		} finally {
			await context.close()
		}
	})
})
