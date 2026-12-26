/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * What the attention widget ("First today") tells the employee in each state of
 * the apps' declarations (attention-feed REQ-ATT-004, REQ-ATT-005): the lines in
 * their order, a source that does not need attention left out, a failed count
 * named but never turned into "nothing to do", and the two quiet sentences.
 *
 * The sources are the widget's own (`content.sources`, the apps' declarations
 * are left out) and each count is answered in the browser here, so the state
 * under test is exactly the one the scenario names. The widget, its ranking and its text
 * are the real ones. The widget sits on an admin dashboard this file creates
 * and removes.
 *
 * Gate-19 @e2e traceability:
 *   @e2e attention-feed::items-from-three-apps-in-one-list
 *   @e2e attention-feed::a-source-that-does-not-need-attention-is-left-out
 *   @e2e attention-feed::one-app-fails-and-the-others-are-clear
 *   @e2e attention-feed::one-app-fails-and-another-needs-attention
 *   @e2e attention-feed::everything-checked-nothing-to-do
 *   @e2e attention-feed::no-app-declares-anything
 *
 * @spec openspec/specs/attention-feed/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, test } from '@playwright/test'
import {
	clearSeededWidgets,
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import { adminContext, API } from './support/principals.ts'
import {
	readAllowUserDashboards,
	restoreAllowUserDashboards,
	seedPlacement,
} from './support/widgets.ts'

const APP = '/index.php/apps/launchpad'
const STAMP = Date.now().toString(36)
const WIDGET = '[data-testid="attention-widget"]'

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)

let admin: APIRequestContext
let allowBefore: boolean | null = null
let dashboard: SeededDashboard | null = null
let placementId = 0

/** An app's declaration, as the sources endpoint hands it out. */
interface Declared {
	appId: string
	appName: string
	id: string
	title: string
	reason: string
	severity: 'error' | 'warning' | 'info'
	op?: string
	value?: number
}

/**
 * One declared source for an app; its count is answered per app by `counts`.
 *
 * @param appId the app.
 * @param appName its name.
 * @param severity how urgent.
 * @param extra fields to add or override.
 * @return the declaration.
 */
function declare(
	appId: string,
	appName: string,
	severity: Declared['severity'],
	extra: Partial<Declared> = {},
): Declared & Record<string, unknown> {
	return {
		appId,
		appName,
		id: 'open-cases',
		title: `${appName} cases`,
		reason: '{value} of your cases are past their deadline or end today.',
		severity,
		source: {
			register: `e2e-${appId}-${STAMP}`,
			schema: 'case',
			filter: { assignee: '@me' },
		},
		action: { label: `Open ${appName}`, path: '/cases' },
		...extra,
	}
}

/**
 * Store these sources on the widget and answer the browser's count batch with
 * the given number per app, or with HTTP 500 for an app named in `failing`. The
 * apps' own declarations are left out (`appSources: false`): the page reads
 * those on the server, so only the widget's own sources are counted by the
 * browser, which is where a count can be answered here.
 *
 * @param page the page.
 * @param sources the declarations.
 * @param counts the count per app id.
 * @param failing app ids whose count answers 500.
 * @return void
 */
async function declareSources(
	page: Page,
	sources: Array<Record<string, unknown>>,
	counts: Record<string, number>,
	failing: string[] = [],
): Promise<void> {
	const put = await admin.put(`${API}/widgets/${placementId}`, {
		data: {
			content: { title: 'First today', limit: 5, appSources: false, sources },
		},
	})
	expect(put.status(), await put.text()).toBeLessThan(300)
	// The browser asks OpenRegister for the counts in one batch (POST objects/reads).
	await page.route('**/apps/openregister/api/v1/objects/reads', async (route) => {
		const body = route.request().postDataJSON() as {
			reads: Array<{ register: string }>
		}
		const results = body.reads.map((read) => {
			const appId = Object.keys(counts)
				.concat(failing)
				.find((id) => read.register === `e2e-${id}-${STAMP}`)
			if (appId === undefined || failing.includes(appId)) {
				return { status: 500, data: { message: 'boom' }, headers: {} }
			}
			return {
				status: 200,
				data: { results: [], total: counts[appId] },
				headers: {},
			}
		})
		await route.fulfill({
			status: 200,
			contentType: 'application/json',
			body: JSON.stringify({ results }),
		})
	})
}

/**
 * Open the dashboard with the widget on it.
 *
 * @param page the admin page.
 * @return void
 */
async function open(page: Page): Promise<void> {
	await page.goto('about:blank')
	await page.goto(`${APP}/`)
	await expect(page.locator(WIDGET)).toBeVisible({ timeout: 60_000 })
	await expect(page.locator('[data-testid="attention-loading"]')).toHaveCount(0, {
		timeout: 30_000,
	})
}

test.beforeAll(async () => {
	admin = await adminContext()
	allowBefore = await readAllowUserDashboards(admin)
	dashboard = await seedActiveDashboard(admin, `Attention states ${STAMP}`)
	await clearSeededWidgets(admin, dashboard.id)
	placementId = (
		await seedPlacement(admin, dashboard.id, {
			widgetId: 'attention',
			gridX: 0,
			gridY: 0,
			gridWidth: 12,
			gridHeight: 4,
			content: { title: 'First today', limit: 5, appSources: false },
		})
	).id
})

test.afterAll(async () => {
	if (admin) {
		if (dashboard !== null) {
			await removeSeededDashboard(admin, dashboard).catch(() => undefined)
		}
		await restoreAllowUserDashboards(admin, allowBefore).catch(() => undefined)
		await admin.dispose()
	}
})

// @e2e attention-feed::items-from-three-apps-in-one-list
// @e2e attention-feed::a-source-that-does-not-need-attention-is-left-out
test('three apps give one list, the most urgent and largest first, and a source at zero gives no line', async ({
	page,
}) => {
	await declareSources(
		page,
		[
			declare('dossiq', 'Dossiq', 'error'),
			declare('pipelinq', 'Pipelinq', 'error'),
			declare('decidiq', 'Decidiq', 'warning', {
				reason: '{value} decisions wait for you.',
			}),
			declare('learniq', 'Learniq', 'info', { op: 'gt', value: 0 }),
		],
		{ dossiq: 3, pipelinq: 5, decidiq: 2, learniq: 0 },
	)
	await open(page)
	const lines = page.locator(`${WIDGET} .attention-widget__item`)
	await expect(lines).toHaveCount(3)
	await expect(lines.locator('.attention-widget__app')).toHaveText([
		'Pipelinq',
		'Dossiq',
		'Decidiq',
	])
	const dossiq = page.locator('[data-testid="attention-item-dossiq-open-cases"]')
	await expect(dossiq).toContainText(
		'3 of your cases are past their deadline or end today.',
	)
	await expect(dossiq.getByRole('link', { name: 'Open Dossiq' })).toHaveAttribute(
		'href',
		/\/apps\/dossiq\/cases/,
	)
	await expect(
		page.locator('[data-testid="attention-item-learniq-open-cases"]'),
	).toHaveCount(0)
	await expect(page.locator('[data-testid="attention-clear"]')).toHaveCount(0)
})

// @e2e attention-feed::one-app-fails-and-the-others-are-clear
test('a failed count is named and the widget does not claim there is nothing to do', async ({
	page,
}) => {
	await declareSources(
		page,
		[
			declare('dossiq', 'Dossiq', 'error'),
			declare('pipelinq', 'Pipelinq', 'error'),
		],
		{ pipelinq: 0 },
		['dossiq'],
	)
	await open(page)
	await expect(page.locator('[data-testid="attention-failed"]')).toHaveText(
		'Could not check: Dossiq',
	)
	await expect(page.locator('[data-testid="attention-clear"]')).toHaveCount(0)
	await expect(
		page.getByText('Nothing needs your attention right now.'),
	).toHaveCount(0)
})

// @e2e attention-feed::one-app-fails-and-another-needs-attention
test('one app failing does not hide the line of the app that needs attention', async ({
	page,
}) => {
	await declareSources(
		page,
		[
			declare('dossiq', 'Dossiq', 'error'),
			declare('pipelinq', 'Pipelinq', 'error'),
		],
		{ pipelinq: 5 },
		['dossiq'],
	)
	await open(page)
	const line = page.locator('[data-testid="attention-item-pipelinq-open-cases"]')
	await expect(line).toBeVisible()
	await expect(line).toContainText('5 of your cases')
	const failed = page.locator('[data-testid="attention-failed"]')
	await expect(failed).toHaveText('Could not check: Dossiq')
	const lineBox = (await line.boundingBox())!
	const failedBox = (await failed.boundingBox())!
	expect(failedBox.y, 'the failure is named under the list').toBeGreaterThan(
		lineBox.y,
	)
})

// @e2e attention-feed::everything-checked-nothing-to-do
test('with every source checked and none needing attention, the widget says so', async ({
	page,
}) => {
	await declareSources(
		page,
		[
			declare('dossiq', 'Dossiq', 'error'),
			declare('pipelinq', 'Pipelinq', 'error'),
		],
		{ dossiq: 0, pipelinq: 0 },
	)
	await open(page)
	await expect(page.locator('[data-testid="attention-clear"]')).toHaveText(
		'Nothing needs your attention right now.',
	)
	await expect(page.locator('[data-testid="attention-failed"]')).toHaveCount(0)
	await expect(page.locator(`${WIDGET} .attention-widget__item`)).toHaveCount(0)
})

// @e2e attention-feed::no-app-declares-anything
test('when no app declares anything the widget says none of the apps reports items yet', async ({
	page,
}) => {
	await declareSources(page, [], {})
	await open(page)
	await expect(page.locator('[data-testid="attention-none"]')).toHaveText(
		'None of your apps reports attention items yet.',
	)
	await expect(page.locator('[data-testid="attention-clear"]')).toHaveCount(0)
})
