/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The upgrade that ties publication to versions (REQ-PUB-006,
 * `MapPublicationOntoVersions`), seen in the browser.
 *
 * Every test makes a fresh owner with a personal dashboard of two text
 * widgets and a fresh reader it is shared with, then puts the dashboard's
 * rows back the way an install from before the step left them: the old
 * `publication_status` column set, no published or scheduled version
 * pointer. The step itself then runs on the instance (its app-config marker
 * cleared first, as on an upgrade), and the outcome is judged on screen:
 * the draft bar, the version history, and what the reader gets.
 *
 * Gate-19 @e2e traceability:
 *   @e2e dashboards::a-dashboard-that-never-had-a-version
 *   @e2e dashboards::a-published-dashboard-after-the-upgrade
 *
 * @spec openspec/specs/dashboards/spec.md
 */

import type { APIRequestContext, Browser, Page } from '@playwright/test'
import type { OwnDashboard } from './support/ownDashboard.ts'
import type { Principal } from './support/principals.ts'

import { expect, test } from '@playwright/test'
import { loginAs } from './fixtures/secondary-user.ts'
import { openDashboardSettings } from './support/dashboardSwitcher.ts'
import { instancePhp } from './support/instanceDb.ts'
import {
	openOwnDashboard,
	renderedRects,
	seedTextWidget,
	setUpOwnDashboard,
	tearDownOwnDashboard,
} from './support/ownDashboard.ts'
import {
	adminContext,
	API,
	createPrincipal,
	removePrincipal,
	shareWith,
} from './support/principals.ts'

const DRAFT_BAR = '[data-testid="draft-bar"]'
const VERSIONS_TAB = '[data-test="config-tab-versions"]'
const HISTORY = '[data-testid="version-history"]'
const ROW = '[data-testid="version-row"]'
const NOTE = 'Saved at upgrade'

interface VersionRow {
	versionNumber: number
	note: string | null
	state: string
}

let own: OwnDashboard | undefined
let reader: Principal | undefined
let first = 0
let second = 0

test.describe.configure({ mode: 'serial' })
test.setTimeout(150_000)

test.beforeEach(async () => {
	own = await setUpOwnDashboard('e2e-pub-upgrade', `Intranet ${Date.now()}`)
	first = await seedTextWidget(
		own.owner.api,
		own.id,
		{ x: 0, y: 0, w: 4, h: 2 },
		'Nieuws',
	)
	second = await seedTextWidget(
		own.owner.api,
		own.id,
		{ x: 4, y: 0, w: 4, h: 2 },
		'Agenda',
	)
	const admin = await adminContext()
	try {
		reader = await createPrincipal(admin, 'e2e-pub-upgrade-jan')
	} finally {
		await admin.dispose()
	}
	await shareWith(own.owner.api, own.id, reader.username, 'view_only')
})

test.afterEach(async () => {
	if (reader) {
		const admin = await adminContext()
		try {
			await removePrincipal(admin, reader.username).catch(() => undefined)
		} finally {
			await admin.dispose()
		}
		await reader.api.dispose()
		reader = undefined
	}
	await tearDownOwnDashboard(own)
	own = undefined
})

/**
 * The dashboard's version rows, newest first.
 *
 * @param api Who asks.
 * @return The rows.
 */
async function versions(api: APIRequestContext): Promise<VersionRow[]> {
	const res = await api.get(`${API}/dashboards/${own!.uuid}/versions`)
	expect(res.status(), await res.text()).toBe(200)
	const body = await res.json()
	const rows = ((body.data ?? body).versions ?? []) as VersionRow[]
	return [...rows].sort((a, b) => b.versionNumber - a.versionNumber)
}

/**
 * Put the dashboard back as an install from before REQ-PUB-006 left it:
 * the old status column, no version pointers, and (optionally) no versions.
 *
 * @param status The old `publication_status`.
 * @param dropVersions Whether to delete its version rows.
 * @return What the dashboard row holds afterwards.
 */
async function asBeforeTheUpgrade(
	status: 'draft' | 'published',
	dropVersions: boolean,
): Promise<{ versions: number }> {
	return instancePhp<{ versions: number }>(
		`
$uuid = $in['uuid'];
if ($in['drop']) {
	$q = $db->getQueryBuilder();
	$q->delete('launchpad_dash_versions')->where($q->expr()->eq('dashboard_uuid', $q->createNamedParameter($uuid)))->executeStatement();
}
$q = $db->getQueryBuilder();
$q->update('launchpad_dashboards')
	->set('publication_status', $q->createNamedParameter($in['status']))
	->set('published_version_id', $q->createNamedParameter(null))
	->set('scheduled_version_id', $q->createNamedParameter(null))
	->set('published_at', $q->createNamedParameter($in['status'] === 'published' ? '2026-01-05 09:00:00' : null))
	->where($q->expr()->eq('uuid', $q->createNamedParameter($uuid)))
	->executeStatement();
$q = $db->getQueryBuilder();
$q->select($q->func()->count('*', 'n'))->from('launchpad_dash_versions')->where($q->expr()->eq('dashboard_uuid', $q->createNamedParameter($uuid)));
$out = ['versions' => (int)$q->executeQuery()->fetchOne()];
`,
		{ uuid: own!.uuid, status, drop: dropVersions },
	)
}

/**
 * Run the upgrade step the way an upgrade does: its run-once marker cleared,
 * then the repair step from the container.
 *
 * @return The marker afterwards.
 */
async function runTheUpgradeStep(): Promise<string> {
	return instancePhp<string>(`
$config = \\OCP\\Server::get(\\OCP\\IAppConfig::class);
$config->deleteKey('launchpad', 'publication_mapped_onto_versions');
\\OCP\\Server::get(\\OCA\\LaunchPad\\Repair\\MapPublicationOntoVersions::class)->run(new \\OC\\Migration\\NullOutput());
$out = $config->getValueString('launchpad', 'publication_mapped_onto_versions', '');
`)
}

/**
 * Open the version history from the dashboard settings.
 *
 * @param page The page.
 * @return The dialog.
 */
async function openVersionHistory(page: Page) {
	await openDashboardSettings(page)
	await page.locator(VERSIONS_TAB).click({ timeout: 15_000 })
	const dialog = page.locator(HISTORY)
	await expect(dialog).toBeVisible({ timeout: 15_000 })
	return dialog
}

/**
 * The widget texts and cells the reader gets when they open the dashboard
 * in the browser.
 *
 * @param browser The browser.
 * @return Text per placement id with its column, sorted.
 */
async function readerSees(browser: Browser): Promise<string[]> {
	const { context, page } = await loginAs(
		browser,
		reader!.username,
		reader!.password,
	)
	try {
		await page.setViewportSize({ width: 1600, height: 1000 })
		await page.goto(`/index.php/apps/launchpad/dashboards/${own!.uuid}`, {
			waitUntil: 'domcontentloaded',
		})
		for (const id of [first, second]) {
			await expect(
				page.locator(`.grid-stack-item[gs-id="${id}"]`),
			).toBeVisible({ timeout: 30_000 })
		}
		const rects = await renderedRects(page)
		const seen: string[] = []
		for (const id of [first, second]) {
			// The widget's own text, without the chrome's "Text" / "Actions" labels.
			const lines = (
				await page.locator(`.grid-stack-item[gs-id="${id}"]`).innerText()
			)
				.split('\n')
				.map((l) => l.trim())
				.filter(Boolean)
			const text = lines[lines.length - 1]
			seen.push(`${text}@${rects.get(id)?.x},${rects.get(id)?.y}`)
		}
		await expect(
			page.locator(DRAFT_BAR),
			'a reader never gets the draft bar',
		).toHaveCount(0)
		return seen
	} finally {
		await context.close()
	}
}

// @e2e dashboards::a-dashboard-that-never-had-a-version
test('a draft dashboard without versions gets one version "Saved at upgrade", nothing published, and its owner sees the draft bar', async ({
	browser,
}) => {
	const before = await asBeforeTheUpgrade('draft', true)
	expect(
		before.versions,
		'CONTROL: the dashboard has no version rows before the upgrade',
	).toBe(0)
	expect(await versions(own!.owner.api)).toEqual([])

	expect(await runTheUpgradeStep(), 'the step marks itself done').toBe('1')

	const rows = await versions(own!.owner.api)
	expect(rows).toHaveLength(1)
	expect(rows[0].note).toBe(NOTE)
	expect(
		rows.filter((v) => v.state === 'published'),
		'no published version',
	).toHaveLength(0)

	const { context, page } = await openOwnDashboard(browser, own!, 2)
	try {
		await expect(page.locator(DRAFT_BAR)).toBeVisible({ timeout: 30_000 })
		await expect(page.locator(DRAFT_BAR)).toHaveAttribute(
			'data-situation',
			'publisher',
		)
		await expect(page.getByTestId('draft-bar-publish')).toHaveText(/Publish now/)

		const dialog = await openVersionHistory(page)
		await expect(dialog.locator(ROW)).toHaveCount(1)
		await expect(dialog.locator(ROW).first()).toContainText(NOTE)
	} finally {
		await context.close()
	}
})

// @e2e dashboards::a-published-dashboard-after-the-upgrade
test('a published dashboard with three versions gets its newest version published and the reader sees what he saw before', async ({
	browser,
}) => {
	for (const note of ['Eerste', 'Tweede', 'Derde']) {
		const res = await own!.owner.api.post(
			`${API}/dashboards/${own!.uuid}/versions`,
			{ data: { note } },
		)
		expect(res.status(), await res.text()).toBeLessThan(300)
	}
	const made = await asBeforeTheUpgrade('published', false)
	expect(
		made.versions,
		'CONTROL: three or more versions before the upgrade',
	).toBeGreaterThanOrEqual(3)
	expect(
		(await versions(own!.owner.api)).filter((v) => v.state === 'published'),
		'CONTROL: no published pointer yet',
	).toHaveLength(0)

	const sawBefore = await readerSees(browser)
	expect(sawBefore).toEqual([`Nieuws@0,0`, `Agenda@4,0`])

	expect(await runTheUpgradeStep()).toBe('1')

	const rows = await versions(own!.owner.api)
	expect(rows.length).toBe(made.versions + 1)
	expect(rows[0].state, 'the newest version is the published version').toBe(
		'published',
	)
	expect(rows.filter((v) => v.state === 'published')).toHaveLength(1)

	expect(
		await readerSees(browser),
		'the reader sees exactly what he saw before',
	).toEqual(sawBefore)

	const { context, page } = await openOwnDashboard(browser, own!, 2)
	try {
		await expect(
			page.locator(`.grid-stack-item[gs-id="${second}"]`),
		).toBeVisible()
		await expect(
			page.locator(DRAFT_BAR),
			'the newest version is published: no bar',
		).toHaveCount(0)
	} finally {
		await context.close()
	}
})
