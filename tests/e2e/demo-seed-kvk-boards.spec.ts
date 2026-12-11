/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The kvk start pages as the colleagues of the kvk example set meet them
 * (demo-data-showcases REQ-DEMO-015, REQ-DEMO-017, REQ-DEMO-022 and the kvk
 * board requirements around them).
 *
 * `kvk-boards` is a seed on existing accounts: it creates no user or group and
 * refuses, writing nothing, while one it names is missing. The example set
 * `kvk` (openregister + dossiq) normally makes those accounts; this spec makes
 * the same six users and two groups itself, so it needs launchpad only. What
 * the pages show from dossiq (cases, counts) is not read here: only what the
 * seed and launchpad's own widgets draw (greeting, news, shortcuts,
 * instructions, page ground, card chrome).
 *
 * The seed writes fixed users and fixed dashboard uuids, so the file runs
 * serially.
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { loginAs } from './fixtures/secondary-user.ts'
import { runOcc } from './support/occ.ts'

const APP = '/index.php/apps/launchpad'
const PASSWORD = 'Kvk-demo-e2e-2026!'

const GROUPS: Record<string, string> = {
	'kvk-registratie': 'Registratie Handelsregister',
	'kvk-kcc': 'Klantcontactcentrum',
}

const USERS: Record<string, string[]> = {
	'ruud.hofstede': ['kvk-registratie', 'kvk-kcc'],
	'sanne.verhoeven': ['kvk-registratie'],
	'yusuf.demir': ['kvk-registratie'],
	'esmee.vos': ['kvk-kcc'],
	'bas.wolters': ['kvk-kcc'],
	'iris.brouwer': [],
}

const NEWS = [
	'Nieuwe werkinstructie UBO-opgave vanaf 1 december',
	'Storing Mijn KVK verholpen',
	'Balie Utrecht op zaterdag 5 december open',
]

test.describe.configure({ mode: 'serial' })

/**
 * Run occ and require it to succeed.
 *
 * @param args The command and its arguments.
 * @return Its stdout.
 */
async function occ(...args: string[]): Promise<string> {
	const run = await runOcc(...args)
	expect(run.code, `occ ${args.join(' ')}\n${run.stdout}\n${run.stderr}`).toBe(0)
	return run.stdout
}

/**
 * Whether a user exists on the instance.
 *
 * @param uid The user id.
 * @return True when it does.
 */
async function userExists(uid: string): Promise<boolean> {
	return (await runOcc('user:info', uid)).code === 0
}

/** Make the accounts of the kvk example set that the seed names. */
async function makeAccounts(): Promise<void> {
	for (const [gid, name] of Object.entries(GROUPS)) {
		await runOcc('group:add', '--display-name', name, gid)
	}
	for (const [uid, groups] of Object.entries(USERS)) {
		if (!(await userExists(uid))) {
			const run = await runOcc('user:add', '--password-from-env', uid)
			expect(run.code, run.stderr).toBe(0)
		}
		await occ('user:resetpassword', '--password-from-env', uid)
		for (const gid of groups) {
			await runOcc('group:adduser', gid, uid)
		}
		// The seed writes the pages in Dutch; the colleagues read Dutch.
		await occ('user:setting', uid, 'core', 'lang', 'nl')
	}
}

/**
 * Run the kvk seed.
 *
 * @return The run.
 */
async function loadKvk(): ReturnType<typeof runOcc> {
	return runOcc('launchpad:demo:load', '--seed', 'kvk-boards', '--lang', 'nl')
}

/**
 * Open LaunchPad as a seeded colleague and wait for the page to draw.
 *
 * @param browser The browser.
 * @param uid The colleague.
 * @param options Viewport width.
 * @return The context and page; the caller closes the context.
 */
async function openAs(
	browser: Parameters<typeof loginAs>[0],
	uid: string,
	options: { width?: number } = {},
): Promise<Awaited<ReturnType<typeof loginAs>>> {
	const session = await loginAs(browser, uid, PASSWORD)
	if (options.width !== undefined) {
		await session.page.setViewportSize({ width: options.width, height: 1000 })
	}
	await session.page.goto(APP)
	await expect(session.page.locator('.lp-dashboard-grid, .grid-stack, [data-testid="dashboard-grid"]').first()).toBeVisible({ timeout: 30_000 })
	return session
}

/**
 * The widget card whose title reads the given text.
 *
 * @param page The page.
 * @param title The card title.
 * @return Its locator.
 */
function card(page: Page, title: string): ReturnType<Page['locator']> {
	return page.locator('.grid-stack-item').filter({ has: page.getByText(title, { exact: true }) }).first()
}

test.beforeAll(() => {
	process.env.OC_PASS = PASSWORD
})

// @e2e demo-data-showcases::the-example-set-did-not-run
test('without ruud.hofstede the seed refuses, names him, and Sanne\'s page stays as it was', async ({ browser }) => {
	await makeAccounts()
	await occ('user:delete', 'ruud.hofstede')

	const titlesOnSannesPage = async (): Promise<string[]> => {
		const { context, page } = await openAs(browser, 'sanne.verhoeven')
		try {
			return (await page.locator('.grid-stack-item').allInnerTexts()).map((t) => t.trim()).sort()
		} finally {
			await context.close()
		}
	}
	const before = await titlesOnSannesPage()

	const run = await loadKvk()
	expect(run.code, 'the seed refuses').not.toBe(0)
	expect(`${run.stdout}\n${run.stderr}`).toContain('user:ruud.hofstede')

	expect(await titlesOnSannesPage(), 'no dashboard is written').toEqual(before)
})

// @e2e demo-data-showcases::the-example-set-ran-first
test('with the accounts in place the seed creates none, and Ruud opens his team page', async ({ browser }) => {
	await makeAccounts()
	const users = JSON.parse(await occ('user:list', '--output=json'))
	const groups = JSON.parse(await occ('group:list', '--output=json'))

	const run = await loadKvk()
	expect(run.code, `${run.stdout}\n${run.stderr}`).toBe(0)

	expect(JSON.parse(await occ('user:list', '--output=json')), 'no user is created').toEqual(users)
	expect(JSON.parse(await occ('group:list', '--output=json')), 'no group is created or changed').toEqual(groups)

	const { context, page } = await openAs(browser, 'ruud.hofstede')
	try {
		await expect(page.getByText('Werkvoorraad per medewerker', { exact: true })).toBeVisible()
		await expect(page.getByText('Termijnen in gevaar', { exact: true })).toBeVisible()
	} finally {
		await context.close()
	}
})

// @e2e demo-data-showcases::a-registratiemedewerker-reads-the-news
test('Sanne reads the three kvk news items, newest first', async ({ browser }) => {
	const { context, page } = await openAs(browser, 'sanne.verhoeven')
	try {
		const news = card(page, 'Nieuws van KVK')
		await expect(news).toBeVisible()
		for (const title of NEWS) {
			await expect(news.getByText(title, { exact: true })).toBeVisible()
		}
		const order = await news.getByText(new RegExp(NEWS.map((t) => t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|'))).allTextContents()
		expect(order.map((t) => t.trim())).toEqual(NEWS)
	} finally {
		await context.close()
	}
})

// @e2e demo-data-showcases::a-registratie-colleague-reads-the-news
test('news heads three cards side by side and Werkinstructies four rows, each with its header link', async ({ browser }) => {
	const { context, page } = await openAs(browser, 'sanne.verhoeven', { width: 1440 })
	try {
		const news = card(page, 'Nieuws van KVK')
		await expect(news.getByRole('link', { name: 'Alle berichten' })).toBeVisible()
		const tops = await Promise.all(NEWS.map(async (t) => (await news.getByText(t, { exact: true }).boundingBox())?.y ?? -1))
		expect(new Set(tops.map((y) => Math.round(y))).size, 'the three cards stand in one row').toBe(1)

		const instructions = card(page, 'Werkinstructies')
		await expect(instructions.getByRole('link', { name: 'Alle instructies' })).toBeVisible()
		await expect(instructions.locator('a').filter({ hasNotText: 'Alle instructies' })).toHaveCount(4)
	} finally {
		await context.close()
	}
})

// @e2e demo-data-showcases::the-shortcut-row
test('Snel naar shows eight shortcuts in one row, from Werkvoorraad to Verlof en rooster, each with an icon', async ({ browser }) => {
	const { context, page } = await openAs(browser, 'sanne.verhoeven', { width: 1440 })
	try {
		const row = page.locator('.grid-stack-item').filter({ has: page.getByRole('link', { name: 'Werkvoorraad' }) }).filter({ has: page.getByRole('link', { name: 'Verlof en rooster' }) }).first()
		const links = row.getByRole('link')
		await expect(links).toHaveCount(8)
		await expect(links.first()).toHaveText(/Werkvoorraad/)
		await expect(links.last()).toHaveText(/Verlof en rooster/)
		const boxes = await links.evaluateAll((nodes) => nodes.map((n) => {
			const r = n.getBoundingClientRect()
			const icon = n.querySelector('svg')?.getBoundingClientRect()
			return { top: Math.round(r.top), iconAbove: icon !== undefined && icon.bottom <= (n.textContent ? r.bottom : 0) }
		}))
		expect(new Set(boxes.map((b) => b.top)).size, 'one row').toBe(1)
		for (const b of boxes) {
			expect(b.iconAbove, 'each shortcut draws an icon').toBe(true)
		}
	} finally {
		await context.close()
	}
})

// @e2e demo-data-showcases::the-kvk-registratie-page-shows-no-discussion
test('the registratie page draws no discussion section', async ({ browser }) => {
	const { context, page } = await openAs(browser, 'sanne.verhoeven')
	try {
		await expect(card(page, 'Nieuws van KVK')).toBeVisible()
		await expect(page.locator('[class*="conversation"], [class*="discussion"]')).toHaveCount(0)
	} finally {
		await context.close()
	}
})
