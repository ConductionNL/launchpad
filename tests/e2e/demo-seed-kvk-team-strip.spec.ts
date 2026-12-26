/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The kvk start pages' team cards and two pieces of page chrome, read where a
 * colleague meets them (demo-data-showcases, the kvk board requirements):
 *
 *   - Sanne's "Team registratie Utrecht" strip: nine 38px initials badges in
 *     the board's order, and the strip's spacing (body after the presence
 *     line, title not growing, a 14px head note);
 *   - Ruud's "Team vandaag": seven colleagues in the board's order, each row a
 *     32px initials badge with 9px above and below;
 *   - the "Snel naar" heading in the kvk petrol token, and the Werkinstructies
 *     descriptions at a normal line height.
 *
 * `kvk-boards` is a seed on existing accounts (see demo-seed-kvk-boards.spec.ts):
 * this spec makes the accounts the example set would, including the team
 * registratie members of group `kvk-medewerkers` that both people cards
 * filter on, plus one member outside the board's order, so the order and the
 * limit are what decides who is drawn. Everything read here is drawn by
 * launchpad's own widgets; no dossiq data is needed.
 *
 * @e2e demo-data-showcases::nine-badges-in-order-at-38px
 * @e2e demo-data-showcases::board-spacing
 * @e2e demo-data-showcases::seven-in-order
 * @e2e demo-data-showcases::seeded-placement
 * @e2e demo-data-showcases::petrol-heading
 * @e2e demo-data-showcases::compact-descriptions
 * @e2e demo-data-showcases::presence-look
 */

import type { Locator, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { loginAs } from './fixtures/secondary-user.ts'
import { BASE_URL } from './support/baseUrl.ts'
import { runOcc } from './support/occ.ts'

const APP = '/index.php/apps/launchpad'
const PASSWORD = 'Kvk-demo-e2e-2026!'

const GROUPS: Record<string, string> = {
	'kvk-registratie': 'Registratie Handelsregister',
	'kvk-kcc': 'Klantcontactcentrum',
	'kvk-medewerkers': 'Medewerkers KVK',
}

// uid: [display name, groups], as the example set makes them.
const USERS: Record<string, [string, string[]]> = {
	'ruud.hofstede': [
		'Ruud Hofstede',
		['kvk-registratie', 'kvk-kcc', 'kvk-medewerkers'],
	],
	'sanne.verhoeven': ['Sanne Verhoeven', ['kvk-registratie', 'kvk-medewerkers']],
	'yusuf.demir': ['Yusuf Demir', ['kvk-registratie', 'kvk-medewerkers']],
	'esmee.vos': ['Esmée Vos', ['kvk-kcc', 'kvk-medewerkers']],
	'bas.wolters': ['Bas Wolters', ['kvk-kcc']],
	'iris.brouwer': ['Iris Brouwer', ['kvk-medewerkers']],
	'marco.hendriks': ['Marco Hendriks', ['kvk-medewerkers']],
	'petra.kwakman': ['Petra Kwakman', ['kvk-medewerkers']],
	'thomas.akkerman': ['Thomas Akkerman', ['kvk-medewerkers']],
	'noor.elidrissi': ['Noor El Idrissi', ['kvk-medewerkers']],
	'lotte.degraaf': ['Lotte de Graaf', ['kvk-medewerkers']],
}

// Board kvk/LpStart: the team strip's nine badges, in order.
const STRIP = [
	'Sanne Verhoeven',
	'Yusuf Demir',
	'Iris Brouwer',
	'Marco Hendriks',
	'Petra Kwakman',
	'Thomas Akkerman',
	'Noor El Idrissi',
	'Lotte de Graaf',
	'Ruud Hofstede',
]

// Board kvk/LpTeamLead: Team vandaag, in order.
const TEAM_TODAY = [
	'Sanne Verhoeven',
	'Yusuf Demir',
	'Iris Brouwer',
	'Petra Kwakman',
	'Lotte de Graaf',
	'Noor El Idrissi',
	'Thomas Akkerman',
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

/** Make the accounts and groups of the kvk example set that the two cards read. */
async function makeAccounts(): Promise<void> {
	for (const [gid, name] of Object.entries(GROUPS)) {
		await runOcc('group:add', '--display-name', name, gid)
	}
	for (const [uid, [displayName, groups]] of Object.entries(USERS)) {
		if ((await runOcc('user:info', uid)).code !== 0) {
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
		await runOcc('user:setting', uid, 'settings', 'display_name', displayName)
		for (const gid of groups) {
			await runOcc('group:adduser', gid, uid)
		}
		await occ('user:setting', uid, 'core', 'lang', 'nl')
	}
}

/**
 * Open LaunchPad as a seeded colleague at the board width.
 *
 * @param browser The browser.
 * @param uid The colleague.
 * @return The context and page; the caller closes the context.
 */
async function openAs(
	browser: Parameters<typeof loginAs>[0],
	uid: string,
): Promise<Awaited<ReturnType<typeof loginAs>>> {
	const session = await loginAs(browser, uid, PASSWORD)
	await session.page.setViewportSize({ width: 1440, height: 1000 })
	await session.page.goto(APP)
	await expect(session.page.locator('.grid-stack').first()).toBeVisible({
		timeout: 30_000,
	})
	return session
}

/**
 * The widget card whose title reads the given text.
 *
 * @param page The page.
 * @param title The card title.
 * @return Its locator.
 */
function card(page: Page, title: string): Locator {
	return page.getByRole('group', { name: `Widget: ${title}`, exact: true })
}

/**
 * One computed style property of the first element a locator finds.
 *
 * @param target The element.
 * @param property The CSS property, as getPropertyValue takes it.
 * @return Its computed value.
 */
async function styleOf(target: Locator, property: string): Promise<string> {
	return target
		.first()
		.evaluate(
			(node, prop) => getComputedStyle(node).getPropertyValue(prop).trim(),
			property,
		)
}

test.beforeAll(async () => {
	// makeAccounts runs about seventy occ commands, each a full Nextcloud boot
	// of about a second on a CI runner, before the seed.
	test.setTimeout(240_000)
	process.env.OC_PASS = PASSWORD
	await makeAccounts()
	const run = await runOcc(
		'launchpad:demo:load',
		'--seed',
		'kvk-boards',
		'--lang',
		'nl',
	)
	expect(run.code, `${run.stdout}\n${run.stderr}`).toBe(0)
})

test("Sanne's team strip draws nine 38px badges in the board's order, the tenth member left out", async ({
	browser,
}) => {
	const { context, page } = await openAs(browser, 'sanne.verhoeven')
	try {
		const strip = card(page, 'Team registratie Utrecht')
		const badges = strip.getByTestId('cn-people-avatars').getByRole('listitem')
		await expect(badges).toHaveCount(9, { timeout: 15_000 })
		expect(
			await badges.evaluateAll((nodes) =>
				nodes.map((n) => n.getAttribute('aria-label')),
			),
		).toEqual(STRIP)
		await expect(
			strip.getByRole('listitem', { name: 'Esmée Vos' }),
			'a member outside the order falls past the limit',
		).toHaveCount(0)
		for (const box of await badges.evaluateAll((nodes) =>
			nodes.map((n) => {
				const r = n.getBoundingClientRect()
				return [Math.round(r.width), Math.round(r.height)]
			}),
		)) {
			expect(box, 'each badge is 38px square').toEqual([38, 38])
		}
	} finally {
		await context.close()
	}
})

test('the team strip starts its badges 6px back after the presence line, the title not growing, the note at 14px', async ({
	browser,
}) => {
	const { context, page } = await openAs(browser, 'sanne.verhoeven')
	try {
		const strip = card(page, 'Team registratie Utrecht')
		await expect(strip.getByTestId('cn-people-avatars')).toBeVisible({
			timeout: 15_000,
		})
		const wrapper = strip.locator('.cn-widget-wrapper--single-row')
		expect(await styleOf(wrapper, 'padding'), 'the strip padding').toBe(
			'18px 22px',
		)
		expect(
			await styleOf(
				strip.locator(
					'.cn-widget-wrapper--single-row > .cn-widget-wrapper__content',
				),
				'margin-inline-start',
			),
			'the body offset',
		).toBe('-6px')
		expect(
			await styleOf(
				strip.locator('.cn-widget-wrapper__header-left'),
				'flex-grow',
			),
			'the title group takes no spare width',
		).toBe('0')
		// The title group keeps its own width, so the badges follow it rather than sitting by the actions.
		const title = await strip
			.locator('.cn-widget-wrapper__header-left')
			.first()
			.boundingBox()
		const titleText = await strip
			.locator('.cn-widget-wrapper__title')
			.first()
			.boundingBox()
		expect(
			title!.width,
			'the title group is no wider than its contents',
		).toBeLessThan(titleText!.width + 200)
		const note = strip.locator('.launchpad-widget__head-note')
		await expect(note).toHaveCount(1)
		expect(await styleOf(note, 'font-size'), 'the presence note').toBe('14px')
	} finally {
		await context.close()
	}
})

test("Ruud's Team vandaag lists the seven of team registratie in the board's order", async ({
	browser,
}) => {
	const { context, page } = await openAs(browser, 'ruud.hofstede')
	try {
		const team = card(page, 'Team vandaag')
		const names = team.locator('.cn-people-widget__item .cn-people-widget__name')
		await expect(names).toHaveCount(7, { timeout: 15_000 })
		expect((await names.allTextContents()).map((t) => t.trim())).toEqual(
			TEAM_TODAY,
		)
	} finally {
		await context.close()
	}
})

test('each Team vandaag row is a 32px initials badge with 9px above and below', async ({
	browser,
}) => {
	const { context, page } = await openAs(browser, 'ruud.hofstede')
	try {
		const team = card(page, 'Team vandaag')
		const rows = team.locator('.cn-people-widget__item')
		await expect(rows).toHaveCount(7, { timeout: 15_000 })
		const initials = team.getByTestId('cn-people-list-initials')
		await expect(initials).toHaveCount(7)
		await expect(
			team.locator('img.cn-people-widget__avatar'),
			'no picture avatars',
		).toHaveCount(0)
		expect((await initials.allTextContents()).map((t) => t.trim())[0]).toBe('SV')
		for (const size of await initials.evaluateAll((nodes) =>
			nodes.map((n) => {
				const r = n.getBoundingClientRect()
				return [Math.round(r.width), Math.round(r.height)]
			}),
		)) {
			expect(size, 'each badge is 32px square').toEqual([32, 32])
		}
		for (const [top, bottom] of await rows.evaluateAll((nodes) =>
			nodes.map((n) => [
				getComputedStyle(n).paddingTop,
				getComputedStyle(n).paddingBottom,
			]),
		)) {
			expect([top, bottom], 'each row has 9px above and below').toEqual([
				'9px',
				'9px',
			])
		}
	} finally {
		await context.close()
	}
})

test('the Snel naar heading takes the kvk petrol token first, the primary colour without it', async ({
	browser,
}) => {
	const { context, page } = await openAs(browser, 'sanne.verhoeven')
	try {
		const heading = page
			.locator('.lp-section-heading__title')
			.filter({ hasText: 'Snel naar' })
		await expect(heading).toBeVisible({ timeout: 15_000 })
		const primary = await page.evaluate(() => {
			const probe = document.createElement('span')
			probe.style.color = 'var(--color-primary-element)'
			document.body.appendChild(probe)
			const colour = getComputedStyle(probe).color
			probe.remove()
			return colour
		})
		expect(
			await styleOf(heading, 'color'),
			'no kvk token on this instance: the primary colour',
		).toBe(primary)

		await page.addStyleTag({
			content:
				':root { --kvk-basis-color-accent-1-color-default: rgb(1, 2, 3); }',
		})
		await expect
			.poll(() => styleOf(heading, 'color'), {
				message: 'with the kvk token: petrol',
			})
			.toBe('rgb(1, 2, 3)')
	} finally {
		await context.close()
	}
})

test('the Werkinstructies descriptions draw at a normal line height', async ({
	browser,
}) => {
	const { context, page } = await openAs(browser, 'sanne.verhoeven')
	try {
		const descriptions = card(page, 'Werkinstructies').locator(
			'.cn-links-widget__description',
		)
		await expect(descriptions).toHaveCount(4, { timeout: 15_000 })
		for (const value of await descriptions.evaluateAll((nodes) =>
			nodes.map((n) => getComputedStyle(n).lineHeight),
		)) {
			expect(value).toBe('normal')
		}
	} finally {
		await context.close()
	}
})

/**
 * Set a colleague's own user status and status message, as they would in the status menu.
 *
 * @param uid The colleague.
 * @param status online, away, dnd or invisible.
 * @param message The custom message.
 * @param icon The message's emoji.
 */
async function setStatus(
	uid: string,
	status: string,
	message: string,
	icon: string,
): Promise<void> {
	const api = await request.newContext({
		baseURL: BASE_URL,
		storageState: undefined,
		httpCredentials: { username: uid, password: PASSWORD, send: 'always' },
		extraHTTPHeaders: { 'OCS-APIRequest': 'true', Accept: 'application/json' },
	})
	try {
		const base = '/ocs/v2.php/apps/user_status/api/v1/user_status'
		const a = await api.put(`${base}/status`, { data: { statusType: status } })
		expect(a.status(), await a.text()).toBe(200)
		const b = await api.put(`${base}/message/custom`, {
			data: { message, statusIcon: icon },
		})
		expect(b.status(), await b.text()).toBe(200)
	} finally {
		await api.dispose()
	}
}

/**
 * A colour expression resolved the way the page resolves it.
 *
 * @param page The page.
 * @param expression A CSS colour, e.g. var(--color-success-text).
 * @return The computed rgb() string.
 */
async function colourOf(page: Page, expression: string): Promise<string> {
	return page.evaluate((value) => {
		const probe = document.createElement('span')
		probe.style.color = value
		document.body.appendChild(probe)
		const colour = getComputedStyle(probe).color
		probe.remove()
		return colour
	}, expression)
}

test('Team vandaag marks Aanwezig with a green dot, Thuis with a petrol dot and no emoji, Verlof with a grey dot', async ({
	browser,
}) => {
	await setStatus('sanne.verhoeven', 'online', 'Aanwezig', '🏢')
	await setStatus('petra.kwakman', 'online', 'Thuis', '🏠')
	await setStatus('thomas.akkerman', 'away', 'Verlof', '🌴')

	const { context, page } = await openAs(browser, 'ruud.hofstede')
	try {
		const team = card(page, 'Team vandaag')
		const statusOf = (name: string): Locator =>
			team
				.locator('.cn-people-widget__item')
				.filter({ hasText: name })
				.getByTestId('cn-people-status')
		await expect(statusOf('Sanne Verhoeven')).toHaveText('Aanwezig', {
			timeout: 15_000,
		})
		await expect(
			statusOf('Petra Kwakman'),
			'the message without its emoji',
		).toHaveText('Thuis')
		await expect(statusOf('Thomas Akkerman')).toHaveText('Verlof')

		const dotOf = async (name: string): Promise<string> =>
			statusOf(name).evaluate(
				(n) => getComputedStyle(n, '::before').backgroundColor,
			)
		for (const name of ['Sanne Verhoeven', 'Petra Kwakman', 'Thomas Akkerman']) {
			const size = await statusOf(name).evaluate((n) => [
				getComputedStyle(n, '::before').width,
				getComputedStyle(n, '::before').borderRadius,
			])
			expect(size, `${name}: a round dot`).toEqual(['8px', '50%'])
		}
		const green = await colourOf(page, 'var(--color-success-text)')
		const primary = await colourOf(page, 'var(--color-primary-element)')
		const grey = await colourOf(page, 'var(--color-text-maxcontrast)')
		expect(
			new Set([green, primary, grey]).size,
			'three distinct tones on this instance',
		).toBe(3)
		expect(await dotOf('Sanne Verhoeven'), 'Aanwezig: green').toBe(green)
		expect(
			await dotOf('Petra Kwakman'),
			'Thuis: petrol (the primary colour without the kvk token)',
		).toBe(primary)
		expect(await dotOf('Thomas Akkerman'), 'Verlof (away): grey').toBe(grey)

		await page.addStyleTag({
			content:
				':root { --kvk-basis-color-accent-1-color-default: rgb(1, 2, 3); }',
		})
		await expect
			.poll(() => dotOf('Petra Kwakman'), {
				message: 'Thuis takes the kvk petrol token',
			})
			.toBe('rgb(1, 2, 3)')
	} finally {
		await context.close()
	}
})
