/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The kvk team lead start page (board kvk/LpTeamLead) with the figures the
 * kvk example set's dossiq cases give it (demo-data-showcases: the
 * Doorlooptijd notes).
 *
 * Not claimed here: figure-notes, whose fifth figure (afspraken balie
 * vandaag, note "3 inschrijvingen") counts pipelinq appointment bookings and
 * draws an empty tile without pipelinq; and ruuds-greeting-band, whose four
 * captions ("over tijd" among them) predate the seed's five figures (open
 * zaken, werkdagen doorlooptijd, termijnen deze week, wacht op ondernemer,
 * afspraken balie vandaag).
 *
 * The band's figures and the Doorlooptijd chart read dossiq cases, so this
 * file needs dossiq and the kvk example set. When dossiq is enabled it
 * installs the case type packages and the set itself (adopting the cast
 * accounts demo-seed-kvk-boards.spec.ts and demo-seed-kvk-team-strip.spec.ts
 * may have made) and loads the kvk-boards seed in Dutch; without dossiq it
 * skips and says so.
 *
 * @e2e demo-data-showcases::doorlooptijd-notes
 * @spec openspec/specs/demo-data-showcases/spec.md
 */

import { expect, test } from '@playwright/test'
import { loginAs } from './fixtures/secondary-user.ts'
import { runOcc } from './support/occ.ts'

const APP = '/index.php/apps/launchpad'
const PASSWORD = 'Kvk-demo-e2e-2026!'
const LEAD = 'ruud.hofstede'
// Every account of the kvk cast. The set refuses an existing account it is
// not told to adopt, and then writes no account, group or object at all.
const CAST = [
	'ruud.hofstede',
	'sanne.verhoeven',
	'yusuf.demir',
	'esmee.vos',
	'bas.wolters',
	'iris.brouwer',
	'marco.hendriks',
	'petra.kwakman',
	'thomas.akkerman',
	'noor.elidrissi',
	'lotte.degraaf',
]
const PACKAGES = [
	'bezwaar-beroep',
	'handelsregister-inschrijving',
	'handelsregister-mutaties',
	'handelsregister-kwaliteit',
]

test.describe.configure({ mode: 'serial' })

let unavailable = ''

test.beforeAll(async () => {
	test.setTimeout(600_000)
	const apps = await runOcc('app:list', '--enabled', '--output=json')
	if (apps.code !== 0 || !/"dossiq"/.test(apps.stdout)) {
		unavailable =
			'dossiq is not enabled: the band figures and the Doorlooptijd chart read its cases'
		return
	}
	const sets = await runOcc('openregister:example-set:list')
	if (!/^kvk \(installed/m.test(sets.stdout)) {
		const packages = await runOcc('dossiq:package:install', ...PACKAGES)
		expect(packages.code, packages.stdout + packages.stderr).toBe(0)
		const adopt = []
		for (const uid of CAST) {
			if ((await runOcc('user:info', uid)).code === 0) {
				adopt.push(`--adopt=${uid}`)
			}
		}
		const install = await runOcc(
			'openregister:example-set:install',
			'kvk',
			...adopt,
		)
		// Exit 1 is a refused set. The listing still reads "installed" then,
		// because the set's registers were imported before the refusal.
		expect(install.code, install.stdout + install.stderr).not.toBe(1)
		const after = await runOcc('openregister:example-set:list')
		if (!/^kvk \(installed/m.test(after.stdout)) {
			unavailable = `the kvk example set did not install: ${after.stdout}`
			return
		}
	}
	const seed = await runOcc(
		'launchpad:demo:load',
		'--seed',
		'kvk-boards',
		'--lang',
		'nl',
	)
	expect(seed.code, seed.stdout + seed.stderr).toBe(0)
	process.env.OC_PASS = PASSWORD
	const reset = await runOcc('user:resetpassword', '--password-from-env', LEAD)
	expect(reset.code, reset.stderr).toBe(0)
	await runOcc('user:setting', LEAD, 'core', 'lang', 'nl')
})

/**
 * Open the team lead's start page.
 *
 * @param browser The browser.
 * @return The session; the caller closes its context.
 */
async function openLead(
	browser: Parameters<typeof loginAs>[0],
): Promise<Awaited<ReturnType<typeof loginAs>>> {
	const session = await loginAs(browser, LEAD, PASSWORD)
	await session.page.setViewportSize({ width: 1440, height: 1000 })
	await session.page.goto(APP)
	await expect(session.page.locator('.grid-stack-item').first()).toBeVisible({
		timeout: 30_000,
	})
	return session
}

// @e2e demo-data-showcases::doorlooptijd-notes
test("Doorlooptijd per zaaktype shows its note beside the title and the board's footnote below", async ({
	browser,
}) => {
	test.skip(unavailable !== '', unavailable)
	const { context, page } = await openLead(browser)
	try {
		const chart = page
			.locator('.grid-stack-item')
			.filter({ hasText: 'Doorlooptijd per zaaktype' })
		await expect(chart).toBeVisible({ timeout: 30_000 })
		const title = chart.getByText('Doorlooptijd per zaaktype', { exact: true })
		const note = chart.getByText('werkdagen, afgesloten in november', {
			exact: true,
		})
		await expect(note).toBeVisible()
		const titleBox = (await title.boundingBox())!
		const noteBox = (await note.boundingBox())!
		// Beside the title: on the same line, to its right.
		expect(
			Math.abs(
				noteBox.y + noteBox.height / 2 - (titleBox.y + titleBox.height / 2),
			),
		).toBeLessThan(titleBox.height)
		expect(noteBox.x).toBeGreaterThan(titleBox.x + titleBox.width)

		const footnote = chart.getByText(
			/^Gemeten van ontvangst tot bevestiging; de klok staat stil als de ondernemer aan zet is\./,
		)
		await expect(footnote).toBeVisible({ timeout: 30_000 })
		// Below the chart: under the last bar's label.
		const lastBar = chart.getByText('Inschrijving bv via notaris', {
			exact: true,
		})
		await expect(lastBar).toBeVisible()
		expect((await footnote.boundingBox())!.y).toBeGreaterThan(
			(await lastBar.boundingBox())!.y,
		)
	} finally {
		await context.close()
	}
})
