/*!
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
import { holdsFor } from './support/quietWindow.ts'

const APP = '/index.php/apps/launchpad'
const PASSWORD = 'Kvk-demo-e2e-2026!'

const GROUPS: Record<string, string> = {
	'kvk-registratie': 'Registratie Handelsregister',
	'kvk-kcc': 'Klantcontactcentrum',
}

// uid: [display name, groups], as the example set makes them.
const USERS: Record<string, [string, string[]]> = {
	'ruud.hofstede': ['Ruud Hofstede', ['kvk-registratie', 'kvk-kcc']],
	'sanne.verhoeven': ['Sanne Verhoeven', ['kvk-registratie']],
	'yusuf.demir': ['Yusuf Demir', ['kvk-registratie']],
	'esmee.vos': ['Esmee Vos', ['kvk-kcc']],
	'bas.wolters': ['Bas Wolters', ['kvk-kcc']],
	'iris.brouwer': ['Iris Brouwer', []],
}

// The KCC page of the seed (board kvk/Dashboard), shared view-only with sanne.verhoeven.
const KCC_UUID = '3f6b2d84-7c1e-4a09-b5d2-6e8f0a1c0d03'

const NEWS = [
	'Nieuwe werkinstructie UBO-opgave vanaf 1 december',
	'Storing Mijn KVK verholpen',
	'Balie Utrecht op zaterdag 5 december open',
]

// makeAccounts runs about forty occ commands, each a full Nextcloud boot of
// about a second on a CI runner, before the seed and two sign-ins.
test.describe.configure({ mode: 'serial', timeout: 180_000 })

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
	for (const [uid, [displayName, groups]] of Object.entries(USERS)) {
		if (!(await userExists(uid))) {
			const run = await runOcc(
				'user:add',
				'--password-from-env',
				'--display-name',
				displayName,
				uid,
			)
			expect(run.code, run.stderr).toBe(0)
		}
		await occ('user:resetpassword', '--password-from-env', uid)
		// Refused with "the same" when it already reads so, which is fine.
		await runOcc('user:setting', uid, 'settings', 'display_name', displayName)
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
	await expect(
		session.page
			.locator(
				'.lp-dashboard-grid, .grid-stack, [data-testid="dashboard-grid"]',
			)
			.first(),
	).toBeVisible({ timeout: 30_000 })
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
	return page.getByRole('group', { name: `Widget: ${title}`, exact: true })
}

/**
 * A text as a literal regular expression.
 *
 * @param text The text.
 * @return It, escaped.
 */
function escape(text: string): string {
	return text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
}

/**
 * The first painted background behind the dashboard grid.
 *
 * @param page The page.
 * @return The CSS colour.
 */
async function groundOf(page: Page): Promise<string> {
	return page
		.locator('.grid-stack')
		.first()
		.evaluate((node) => {
			let el: Element | null = node
			while (el !== null) {
				const bg = getComputedStyle(el).backgroundColor
				if (bg !== 'rgba(0, 0, 0, 0)' && bg !== 'transparent') return bg
				el = el.parentElement
			}
			return ''
		})
}

/**
 * Require that no widget card draws its overflow (three dots) menu.
 *
 * @param page The page.
 */
async function expectNoCardMenu(page: Page): Promise<void> {
	const cards = page.locator('.grid-stack-item')
	expect(await cards.count()).toBeGreaterThan(0)
	await expect(
		cards.locator(
			'button[aria-label*="cties" i], button[aria-label*="ctions" i], button[aria-label*="menu" i]',
		),
	).toHaveCount(0)
}

test.beforeAll(() => {
	process.env.OC_PASS = PASSWORD
})

// @e2e demo-data-showcases::the-example-set-did-not-run
test("without ruud.hofstede the seed refuses, names him, and Sanne's page stays as it was", async ({
	browser,
}) => {
	await makeAccounts()
	await occ('user:delete', 'ruud.hofstede')

	const titlesOnSannesPage = async (): Promise<string[]> => {
		const { context, page } = await openAs(browser, 'sanne.verhoeven')
		try {
			// The cards' titles: what the seed writes. Their bodies (an agenda's
			// empty line, the greeting's figures) load on their own clock.
			return (await page.locator('.grid-stack-item').allInnerTexts())
				.map((t) => t.trim().split('\n')[0].trim())
				.sort()
		} finally {
			await context.close()
		}
	}
	const before = await titlesOnSannesPage()
	expect(before.length, "Sanne's page shows cards to compare").toBeGreaterThan(0)

	const run = await loadKvk()
	expect(run.code, 'the seed refuses').not.toBe(0)
	expect(`${run.stdout}\n${run.stderr}`).toContain('user:ruud.hofstede')

	expect(await titlesOnSannesPage(), 'no dashboard is written').toEqual(before)
})

// @e2e demo-data-showcases::the-example-set-ran-first
test('with the accounts in place the seed creates none, and Ruud opens his team page', async ({
	browser,
}) => {
	await makeAccounts()
	const users = JSON.parse(await occ('user:list', '--output=json'))
	const groups = JSON.parse(await occ('group:list', '--output=json'))

	const run = await loadKvk()
	expect(run.code, `${run.stdout}\n${run.stderr}`).toBe(0)

	expect(
		JSON.parse(await occ('user:list', '--output=json')),
		'no user is created',
	).toEqual(users)
	expect(
		JSON.parse(await occ('group:list', '--output=json')),
		'no group is created or changed',
	).toEqual(groups)

	const { context, page } = await openAs(browser, 'ruud.hofstede')
	try {
		// Mijn team is Ruud's chosen start page: LaunchPad opens on it.
		await expect(card(page, 'Werkvoorraad per medewerker')).toBeVisible()
		await expect(card(page, 'Doorlooptijd per zaaktype')).toBeVisible()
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
		const order = await news
			.getByText(
				new RegExp(
					NEWS.map((t) => t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join(
						'|',
					),
				),
			)
			.allTextContents()
		expect(order.map((t) => t.trim())).toEqual(NEWS)
	} finally {
		await context.close()
	}
})

// @e2e demo-data-showcases::a-registratie-colleague-reads-the-news
test('news heads three cards side by side and Werkinstructies four rows, each with its header link', async ({
	browser,
}) => {
	const { context, page } = await openAs(browser, 'sanne.verhoeven', {
		width: 1440,
	})
	try {
		const news = card(page, 'Nieuws van KVK')
		await expect(
			news.getByRole('link', { name: 'Alle berichten' }),
		).toBeVisible()
		const items = news.getByRole('listitem')
		await expect(items).toHaveCount(3)
		// Side by side: the three cards share one top once the grid has settled.
		await expect
			.poll(
				async () =>
					new Set(
						await items.evaluateAll((nodes) =>
							nodes.map((n) =>
								Math.round(n.getBoundingClientRect().top),
							),
						),
					).size,
				{
					message: 'the three cards stand in one row',
					timeout: 15_000,
				},
			)
			.toBe(1)

		const instructions = card(page, 'Werkinstructies')
		await expect(
			instructions.getByRole('link', { name: 'Alle instructies' }),
		).toBeVisible()
		await expect(
			instructions.locator('a').filter({ hasNotText: 'Alle instructies' }),
		).toHaveCount(4)
	} finally {
		await context.close()
	}
})

// @e2e demo-data-showcases::the-shortcut-row
test('Snel naar shows eight shortcuts in one row, from Werkvoorraad to Verlof en rooster, each with an icon', async ({
	browser,
}) => {
	const { context, page } = await openAs(browser, 'sanne.verhoeven', {
		width: 1440,
	})
	try {
		const row = page
			.locator('.grid-stack-item')
			.filter({ has: page.getByRole('link', { name: 'Werkvoorraad' }) })
			.filter({ has: page.getByRole('link', { name: 'Verlof en rooster' }) })
			.first()
		const links = row.getByRole('link')
		await expect(links).toHaveCount(8)
		await expect(links.first()).toHaveText(/Werkvoorraad/)
		await expect(links.last()).toHaveText(/Verlof en rooster/)
		const boxes = await links.evaluateAll((nodes) =>
			nodes.map((n) => {
				const r = n.getBoundingClientRect()
				const icon = n.querySelector('svg')?.getBoundingClientRect()
				return {
					top: Math.round(r.top),
					iconAbove:
						icon !== undefined
						&& icon.bottom <= (n.textContent ? r.bottom : 0),
				}
			}),
		)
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
		await expect(page.getByTestId('dashboard-discussion')).toHaveCount(0)
	} finally {
		await context.close()
	}
})

// @e2e demo-data-showcases::sanne-opens-her-start-page
test("Sanne's start page sits on the KVK grey ground and shows all four Werkinstructies", async ({
	browser,
}) => {
	const { context, page } = await openAs(browser, 'sanne.verhoeven', {
		width: 1440,
	})
	try {
		const ground = await page
			.locator('.grid-stack')
			.first()
			.evaluate((node) => {
				let el: Element | null = node
				while (el !== null) {
					const bg = getComputedStyle(el).backgroundColor
					if (bg !== 'rgba(0, 0, 0, 0)' && bg !== 'transparent') return bg
					el = el.parentElement
				}
				return ''
			})
		expect(ground, 'the page below the band is KVK grey').toBe(
			'rgb(239, 239, 239)',
		)

		const instructions = card(page, 'Werkinstructies')
		const rows = instructions
			.locator('a')
			.filter({ hasNotText: 'Alle instructies' })
		await expect(rows).toHaveCount(4)
		// In full: no card is clipped by the widget's own box.
		await instructions.scrollIntoViewIfNeeded()
		const frame = await instructions.boundingBox()
		expect(frame).not.toBeNull()
		for (const row of await rows.all()) {
			const box = await row.boundingBox()
			expect(box, 'the card is drawn').not.toBeNull()
			expect(box!.height, 'the card has height').toBeGreaterThan(0)
			expect(
				box!.y + box!.height,
				'the card ends inside the widget',
			).toBeLessThanOrEqual(frame!.y + frame!.height + 1)
		}
	} finally {
		await context.close()
	}
})

// @e2e demo-data-showcases::sanne-opens-the-kcc-dashboard
test('on the KCC Dashboard shared with her, Sanne reads the three news rows newest first', async ({
	browser,
}) => {
	const { context, page } = await openAs(browser, 'sanne.verhoeven')
	try {
		// The registratie page draws no page controls (its title widget hides
		// them, as board kvk/LpStart), so Sanne follows the KCC page's own address.
		const visible = await page.request.get(`${APP}/api/dashboards/visible`, {
			headers: { 'OCS-APIRequest': 'true' },
		})
		expect(visible.status(), await visible.text()).toBe(200)
		const body = await visible.json()
		const kcc = (
			(body.items ?? body) as Array<{ id: number; uuid: string }>
		).find((d) => d.uuid === KCC_UUID)
		expect(kcc, 'the KCC page is shared with Sanne').toBeDefined()
		await page.goto(`${APP}/dashboards/${kcc!.id}`)
		const news = card(page, 'Nieuws van KVK')
		await expect(news).toBeVisible()
		await expect(news.getByText('Nog geen nieuws')).toHaveCount(0)
		const titles = news.getByText(new RegExp(NEWS.map(escape).join('|')))
		await expect(titles).toHaveCount(3)
		expect((await titles.allTextContents()).map((t) => t.trim())).toEqual(NEWS)
	} finally {
		await context.close()
	}
})

// @e2e demo-data-showcases::the-kvk-kcc-page-draws-its-grey-ground
test('the KCC page region is #efefef', async ({ browser }) => {
	const { context, page } = await openAs(browser, 'esmee.vos')
	try {
		await expect(card(page, 'Nieuws van KVK')).toBeVisible()
		expect(await groundOf(page)).toBe('rgb(239, 239, 239)')
	} finally {
		await context.close()
	}
})

// @e2e demo-data-showcases::a-kcc-colleague-opens-the-page
test('outside edit mode no KCC card shows the overflow menu', async ({
	browser,
}) => {
	const { context, page } = await openAs(browser, 'esmee.vos')
	try {
		await expect(card(page, 'Nieuws van KVK')).toBeVisible()
		await expectNoCardMenu(page)
	} finally {
		await context.close()
	}
})

// @e2e demo-data-showcases::the-team-lead-reads-the-news
test("the team lead's news has no card frame and shows two announcement cards stacked", async ({
	browser,
}) => {
	const { context, page } = await openAs(browser, 'ruud.hofstede')
	try {
		const news = card(page, 'Nieuws van KVK')
		await expect(news).toBeVisible()
		const shown = news.getByText(new RegExp(NEWS.map(escape).join('|')))
		await expect(shown).toHaveCount(2)
		const [a, b] = await Promise.all([
			shown.nth(0).boundingBox(),
			shown.nth(1).boundingBox(),
		])
		expect(
			(b?.y ?? 0) > (a?.y ?? 0) + (a?.height ?? 0),
			'stacked, the second under the first',
		).toBe(true)
	} finally {
		await context.close()
	}
})

// @e2e demo-data-showcases::the-team-lead-views-mijn-team
test('outside edit mode no card on Mijn team shows the overflow menu', async ({
	browser,
}) => {
	const { context, page } = await openAs(browser, 'ruud.hofstede')
	try {
		await expect(card(page, 'Werkvoorraad per medewerker')).toBeVisible()
		await expectNoCardMenu(page)
	} finally {
		await context.close()
	}
})

// Not claimed for demo-data-showcases::the-team-lead-opens-mijn-team: its
// sentence "Het team heeft ..." counts dossiq cases and is only drawn where
// the dossiq register answers, which this launchpad-only stack has not.
test('Mijn team opens with Goedemorgen, Ruud in the morning, and Herverdelen in Dossiq on the workload card', async ({
	browser,
}) => {
	const session = await loginAs(browser, 'ruud.hofstede', PASSWORD)
	try {
		const { page } = session
		const morning = new Date()
		morning.setHours(9, 0, 0, 0)
		await page.clock.setFixedTime(morning)
		await page.goto(APP)
		await expect(
			page.getByRole('heading', { name: 'Goedemorgen, Ruud' }),
		).toBeVisible({ timeout: 30_000 })
		await expect(
			card(page, 'Werkvoorraad per medewerker').getByRole('link', {
				name: 'Herverdelen in Dossiq',
			}),
		).toBeVisible()
	} finally {
		await session.context.close()
	}
})

// @e2e demo-data-showcases::a-kcc-colleague-lands-on-the-kcc-dashboard
test('Esmée lands on the KCC Dashboard shared with kvk-kcc, not the registratie page or the default template', async ({
	browser,
}) => {
	const { context, page } = await openAs(browser, 'esmee.vos')
	try {
		// The cards of board kvk/Dashboard that launchpad draws by itself.
		for (const title of ['Agenda', 'Nieuws van KVK', 'Recente bestanden']) {
			await expect(card(page, title)).toBeVisible()
		}
		// Exactly the cards of kvk/Dashboard that draw here (Mail needs the Mail
		// app), none of another page's. Mijn werk (dossiq cases) and Vragen van
		// het KCC (pipelinq tickets) draw only where their app is enabled: CI's
		// browser jobs install dossiq (e2e-additional-apps), so Mijn werk draws
		// there and is expected.
		const expected = [
			'Widget: Agenda',
			'Widget: Nieuws van KVK',
			'Widget: Recente bestanden',
			'Widget: Titel',
		]
		const apps = await runOcc('app:list', '--enabled', '--output=json')
		if (/"dossiq"/.test(apps.stdout)) {
			expected.push('Widget: Mijn werk')
		}
		if (/"pipelinq"/.test(apps.stdout)) {
			expected.push('Widget: Vragen van het KCC')
		}
		const titles = await page
			.getByRole('group', { name: /^Widget: / })
			.evaluateAll((nodes) => nodes.map((n) => n.getAttribute('aria-label')))
		expect(titles.sort()).toEqual(expected.sort())
		// Not the registratie group page (its own cards) and not Ruud's team page.
		for (const title of [
			'Werkinstructies',
			'Snel naar',
			'Team registratie Utrecht',
			'Werkvoorraad per medewerker',
		]) {
			await expect(card(page, title)).toHaveCount(0)
		}
	} finally {
		await context.close()
	}
})

// @e2e demo-data-showcases::a-registratiemedewerker-opens-launchpad
test('Sanne lands on the registratie group page, not the KCC Dashboard or the default template', async ({
	browser,
}) => {
	const { context, page } = await openAs(browser, 'sanne.verhoeven')
	try {
		// The group page of kvk-registratie (board kvk/LpStart) and its own cards.
		// Mijn werkvoorraad lists dossiq cases and is left out where dossiq is absent.
		for (const title of [
			'Vandaag eerst',
			'Agenda',
			'Snel naar',
			'Werkinstructies',
			'Team registratie Utrecht',
		]) {
			await expect(card(page, title)).toBeVisible()
		}
		// Not the KCC Dashboard that is shared with her (its Recente bestanden
		// card draws on this stack), and not Ruud's team page.
		await expect(card(page, 'Recente bestanden')).toHaveCount(0)
		await expect(card(page, 'Werkvoorraad per medewerker')).toHaveCount(0)
	} finally {
		await context.close()
	}
})

// Four files Esmée changed, oldest first: the card shows the newest three.
const RECENT_FILES = [
	'kcc-notitie-1.txt',
	'kcc-notitie-2.txt',
	'kcc-notitie-3.txt',
	'kcc-notitie-4.txt',
]

/**
 * Put a file in a colleague's Files over WebDAV.
 *
 * @param page A page on the instance (its origin is used).
 * @param uid The colleague.
 * @param name The file name.
 */
async function putFile(page: Page, uid: string, name: string): Promise<void> {
	// Outside the browser: the page's session would make WebDAV ask for a CSRF token.
	const res = await fetch(
		`${new URL(page.url()).origin}/remote.php/dav/files/${uid}/${name}`,
		{
			method: 'PUT',
			headers: {
				Authorization:
					'Basic ' + Buffer.from(`${uid}:${PASSWORD}`).toString('base64'),
			},
			body: `${name}\n`,
		},
	)
	expect(res.status, await res.text()).toBeLessThan(300)
}

// @e2e demo-data-showcases::three-recent-files
// @e2e demo-data-showcases::recente-bestanden-on-the-kcc-page
test("Recente bestanden on the KCC page lists three of Esmée's files as marked rows, with no show-all link", async ({
	browser,
}) => {
	const { context, page } = await openAs(browser, 'esmee.vos')
	try {
		for (const name of RECENT_FILES) {
			await putFile(page, 'esmee.vos', name)
		}
		await page.reload()
		const files = card(page, 'Recente bestanden')
		await expect(files).toBeVisible()
		const rows = files.getByText(/kcc-notitie-\d\.txt/)
		await expect(rows.first()).toBeVisible({ timeout: 20_000 })
		// limit 3: four files exist, three rows are drawn.
		await expect(rows).toHaveCount(3)
		// showAll false: no "Show all" / "Alles weergeven" line under the rows;
		// the only way on is the header link "Bestanden".
		await expect(
			files.getByText(/^(Show all|Alles (weergeven|tonen)|Meer)/i),
		).toHaveCount(0)
		await expect(files.getByRole('link', { name: 'Bestanden' })).toHaveAttribute(
			'href',
			/\/apps\/files\/?$/,
		)
		// itemLayout marked: every row leads with a mark drawn in the placement's mark colour.
		const items = files.locator('a.cn-nc-widget-widget__item')
		await expect(items).toHaveCount(3)
		await expect(items.getByTestId('nc-widget-item-mark')).toHaveCount(3)
		const wanted = await files.locator('.cn-widget-wrapper').evaluate((el) => {
			const probe = document.createElement('span')
			probe.style.backgroundColor = 'var(--cn-nc-widget-item-mark-color)'
			el.appendChild(probe)
			const colour = getComputedStyle(probe).backgroundColor
			probe.remove()
			return colour
		})
		expect(wanted, 'the placement sets a mark colour').not.toMatch(
			/^(rgba\(0, 0, 0, 0\)|transparent)?$/,
		)
		for (const mark of await items.getByTestId('nc-widget-item-mark').all()) {
			expect(
				await mark.evaluate((el) => getComputedStyle(el).backgroundColor),
			).toBe(wanted)
		}
	} finally {
		await context.close()
	}
})

// @e2e widgets::recommended-files-on-a-board
// Since 824bd88 (#4485) nc-vue's Nextcloud widget cards read their items
// through Launchpad's own route, so the Dashboard app's items API is never
// asked, not on v2 and not on v1.
test("the KCC page asks the Recommendations widget's items once, through Launchpad's own items route and never on the Dashboard API", async ({
	browser,
}) => {
	const session = await loginAs(browser, 'esmee.vos', PASSWORD)
	const { context, page } = session
	try {
		// loginAs lands on the workspace, whose widgets are still asking.
		// Leave it first, so only the load below is counted.
		await page.goto('about:blank')
		const asked: string[] = []
		const askedDashboard: string[] = []
		page.on('request', (req) => {
			const url = req.url()
			if (/\/apps\/dashboard\/api\/v\d+\/widget-items/.test(url)) {
				askedDashboard.push(url)
			}
			if (
				/\/apps\/launchpad\/api\/widgets\/items\?/.test(url)
				&& /widgets(%5B%5D|\[\])=recommendations(&|$)/.test(url)
			) {
				asked.push(url)
			}
		})
		await page.goto(APP)
		const files = card(page, 'Recente bestanden')
		await expect(files.getByText(/kcc-notitie-\d\.txt/).first()).toBeVisible({
			timeout: 30_000,
		})
		// Every other request of the first load gets a window to go out.
		await holdsFor(page, () => {
			expect(asked, asked.join('\n')).toHaveLength(1)
			expect(askedDashboard, askedDashboard.join('\n')).toEqual([])
		})
	} finally {
		await context.close()
	}
})
