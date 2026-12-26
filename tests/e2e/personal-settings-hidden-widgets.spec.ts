/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * personal-settings REQ-PSET-001 and REQ-PSET-003 (board LpPersonal), driven
 * in the browser: Pieter opens Persoonlijke instellingen from Meer and finds
 * its sections in board order; with analytics off for everyone the
 * Gebruikscijfers section is gone; in Verborgen widgets he shows one of two
 * hidden widgets again (Verjaardagen, Kantinemenu stays listed), and with
 * widgets hidden on two dashboards "Show all again" brings both back.
 *
 * Olga owns two dashboards and shares them with Pieter at view level; what
 * Pieter hid is seeded through his own personal layer. Every outcome is read
 * on screen (the dialog, then the dashboard itself) and checked against the
 * stored layer.
 *
 * Gate-19 @e2e traceability:
 *   @e2e personal-settings::pieter-opens-his-settings
 *   @e2e personal-settings::analytics-off-for-everyone
 *   @e2e personal-settings::pieter-shows-verjaardagen-again
 *   @e2e personal-settings::show-all-again
 *
 * @spec openspec/specs/personal-settings/spec.md
 */

import type { APIRequestContext, Browser, Page } from '@playwright/test'
import type { Principal } from './support/principals.ts'

import { expect, test } from '@playwright/test'
import { loginAs } from './fixtures/secondary-user.ts'
import {
	allowManyPersonalDashboards,
	publication,
	removeTree,
} from './support/dashboardHierarchy.ts'
import {
	adminContext,
	API,
	createPrincipal,
	removePrincipal,
	shareWith,
} from './support/principals.ts'

const T = Date.now()
const DEFINITIONS = `${API}/profile-fields/definitions`
const PROFILE_FIELD = {
	key: 'e2e_psh_kamer',
	label: 'Kamernummer',
	type: 'text',
	source: 'self',
	searchable: false,
	shownInWidget: false,
	visibility: 'everyone',
}
const ENABLED_KEY =
	'/ocs/v2.php/apps/provisioning_api/api/v1/config/apps/launchpad/analytics_enabled'

type Board = {
	id: number
	uuid: string
	name: string
	placements: Record<string, number>
}

let admin: APIRequestContext
let restoreSettings: (() => Promise<void>) | null = null
let originalEnabled: string | null = null
let olga: Principal | null = null
let pieter: Principal | null = null
let intranet: Board | null = null
let vergunningen: Board | null = null

/**
 * A dashboard owned by Olga with titled text widgets, published and shared
 * with Pieter at view level.
 *
 * @param name the dashboard name.
 * @param titles the widget titles, one text widget each.
 * @return the dashboard and its placement ids by title.
 */
async function sharedBoard(name: string, titles: string[]): Promise<Board> {
	const created = await olga!.api.post(`${API}/dashboard`, { data: { name } })
	expect(created.status(), await created.text()).toBeLessThan(300)
	const dashboard = (await created.json()).dashboard
	const placements: Record<string, number> = {}
	for (const [i, title] of titles.entries()) {
		const res = await olga!.api.post(
			`${API}/dashboard/${dashboard.id}/widgets`,
			{
				data: {
					widgetId: 'text',
					gridX: 0,
					gridY: 4 + i * 3,
					gridWidth: 4,
					gridHeight: 2,
					content: { text: `${title} body`, contentMode: 'markdown' },
				},
			},
		)
		expect(res.status(), await res.text()).toBeLessThan(300)
		const id = Number((await res.json()).id)
		// POST ignores customTitle; the title is set on the placement.
		const titled = await olga!.api.put(`${API}/widgets/${id}`, {
			data: { customTitle: title },
		})
		expect(titled.status(), await titled.text()).toBeLessThan(300)
		placements[title] = id
	}
	await publication(olga!.api, String(dashboard.uuid), 'publish')
	await shareWith(olga!.api, Number(dashboard.id), pieter!.username, 'view_only')
	return {
		id: Number(dashboard.id),
		uuid: String(dashboard.uuid),
		name,
		placements,
	}
}

/**
 * Replace Pieter's hidden set on one dashboard (seeding only).
 *
 * @param board the dashboard.
 * @param hidden the placement ids he hid.
 * @return nothing.
 */
async function hideFor(board: Board, hidden: number[]): Promise<void> {
	const res = await pieter!.api.put(
		`${API}/dashboards/${board.id}/personal-layer`,
		{
			data: { hidden, overrides: {} },
		},
	)
	expect(res.status(), await res.text()).toBe(200)
}

/**
 * The placement ids Pieter has hidden on one dashboard, from the API.
 *
 * @param board the dashboard.
 * @return the ids.
 */
async function hiddenOn(board: Board): Promise<number[]> {
	const res = await pieter!.api.get(`${API}/dashboards/${board.id}/personal-layer`)
	expect(res.status(), await res.text()).toBe(200)
	return ((await res.json()).hidden ?? []).map(Number)
}

/**
 * Write the global analytics switch, or remove it (null).
 *
 * @param value '0', '1' or null.
 * @return nothing.
 */
async function setAnalytics(value: string | null): Promise<void> {
	if (value === null) {
		const res = await admin.delete(`${ENABLED_KEY}?format=json`)
		expect(res.status()).toBeLessThan(500)
	} else {
		const res = await admin.post(`${ENABLED_KEY}?format=json`, {
			form: { value },
		})
		expect(
			res.ok(),
			`set analytics_enabled=${value} -> ${res.status()}`,
		).toBeTruthy()
	}
}

/**
 * Open the settings dialog the way a person does: Meer, Instellingen,
 * Persoonlijke instellingen.
 *
 * @param page the page, on LaunchPad.
 * @return nothing.
 */
async function openPersonalSettings(page: Page): Promise<void> {
	await page
		.locator(
			'[data-testid="launchpad-more-menu"] [data-testid="launchpad-more-menu-trigger"]',
		)
		.click()
	await page.locator('[data-testid="launchpad-more-menu-settings"]').click()
	await page
		.locator('[data-testid="launchpad-more-menu-item-personal-settings"]')
		.click()
	await expect(page.getByTestId('launchpad-hidden-widgets')).toBeVisible({
		timeout: 30_000,
	})
}

/**
 * Make a dashboard Pieter's start dashboard and open LaunchPad on it.
 *
 * @param page Pieter's page.
 * @param board the dashboard.
 * @return nothing.
 */
async function land(page: Page, board: Board): Promise<void> {
	const preference = await pieter!.api.post(`${API}/dashboards/default`, {
		data: { uuid: board.uuid },
	})
	expect(preference.status(), await preference.text()).toBeLessThan(300)
	await page.goto('/index.php/apps/launchpad')
	await expect(page.getByTestId('launchpad-dashboard-region')).toHaveAttribute(
		'data-dashboard-uuid',
		board.uuid,
		{ timeout: 30_000 },
	)
}

/**
 * Sign Pieter in and open LaunchPad on the given dashboard.
 *
 * @param browser the browser.
 * @param board the dashboard to land on.
 * @return the session.
 */
async function openAsPieter(browser: Browser, board: Board) {
	const session = await loginAs(browser, pieter!.username, pieter!.password)
	await land(session.page, board)
	return session
}

/**
 * The grid cell of one placement.
 *
 * @param page the page.
 * @param id the placement id.
 * @return the widget.
 */
function widget(page: Page, id: number) {
	return page.getByTestId(`widget-placement-${id}`)
}

test.describe('personal settings: sections and hidden widgets (REQ-PSET-001, REQ-PSET-003)', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(150_000)

	test.beforeAll(async () => {
		admin = await adminContext()
		restoreSettings = await allowManyPersonalDashboards(admin)
		const stored = await admin.get(`${ENABLED_KEY}?format=json`)
		const data = stored.ok() ? (await stored.json())?.ocs?.data : null
		originalEnabled =
			typeof data?.data === 'string' && data.data !== '' ? data.data : null

		olga = await createPrincipal(admin, 'e2e-psh-olga')
		pieter = await createPrincipal(admin, 'e2e-psh-pieter')
		intranet = await sharedBoard(`Intranet Zuiddrecht ${T}`, [
			'Verjaardagen',
			'Kantinemenu',
			'Nieuws',
		])
		vergunningen = await sharedBoard(`Team Vergunningen ${T}`, [
			'Teamagenda',
			'Werkvoorraad',
		])
	})

	test.afterAll(async () => {
		await setAnalytics(originalEnabled).catch(() => undefined)
		await removeTree(olga?.api as APIRequestContext, intranet?.id)
		await removeTree(olga?.api as APIRequestContext, vergunningen?.id)
		await removePrincipal(admin, olga)
		await removePrincipal(admin, pieter)
		await restoreSettings?.()
		await admin?.dispose()
	})

	test.beforeEach(async () => {
		for (const board of [intranet!, vergunningen!]) {
			const res = await pieter!.api.delete(
				`${API}/dashboards/${board.id}/personal-layer`,
			)
			expect(res.status(), await res.text()).toBeLessThan(300)
		}
	})

	// @e2e personal-settings::pieter-opens-his-settings
	test('Meer > Instellingen > Persoonlijke instellingen opens the dialog over the dashboard, sections in board order', async ({
		browser,
	}) => {
		await setAnalytics('1')
		// Mijn profiel is only drawn while the organisation defines a profile field.
		const current = await admin.get(DEFINITIONS)
		expect(current.status(), await current.text()).toBe(200)
		const definitionsBefore = ((await current.json()).fields ?? []) as unknown[]
		const defined = await admin.put(DEFINITIONS, {
			data: { fields: [PROFILE_FIELD] },
		})
		expect(defined.status(), await defined.text()).toBe(200)
		try {
			const { context, page } = await openAsPieter(browser, intranet!)
			try {
				await openPersonalSettings(page)
				const dialog = page
					.getByRole('dialog')
					.filter({ has: page.getByTestId('launchpad-hidden-widgets') })
				await expect(dialog).toBeVisible()
				// Over the dashboard: the dashboard stays underneath, still the one he was on.
				await expect(
					page.getByTestId('launchpad-dashboard-region'),
				).toHaveAttribute('data-dashboard-uuid', intranet!.uuid)

				// Samenvatting per e-mail, Gebruikscijfers, Verborgen widgets, Mijn profiel, Inloggegevens,
				// each with the component that draws it (launchpad's own in src/views/settings/, mounted by App.vue).
				const order: Array<[string, string, string]> = [
					['launchpad-summary-mail', 'Summary by email', 'DigestSettings'],
					[
						'launchpad-analytics-opt-out',
						'Usage figures',
						'AnalyticsOptOutSettings',
					],
					[
						'launchpad-hidden-widgets',
						'Hidden widgets',
						'HiddenWidgetsSettings',
					],
					[
						'launchpad-profile-fields',
						'My profile',
						'ProfileFieldsSettings',
					],
					['credentials', 'Credentials', 'CnAppRoot (nextcloud-vue)'],
				]
				for (const [id, name, drawnBy] of order) {
					const section = dialog.locator(`section#settings-section_${id}`)
					await expect(
						section,
						`${name} (${drawnBy}) is in the dialog`,
					).toHaveCount(1)
					await expect(section.locator('h3').first()).toHaveText(name)
				}
				const inOrder = await dialog.evaluate(
					(root, ids) => {
						const nodes = ids.map((id) =>
							root.querySelector(`section#settings-section_${id}`),
						)
						return nodes.every(
							(node, i) =>
								i === 0
								|| (nodes[i - 1]!.compareDocumentPosition(node!)
									& Node.DOCUMENT_POSITION_FOLLOWING)
									!== 0,
						)
					},
					order.map(([id]) => id),
				)
				expect(
					inOrder,
					`sections in the order ${order.map(([, n]) => n).join(', ')}`,
				).toBe(true)
			} finally {
				await context.close()
			}
		} finally {
			await admin.put(DEFINITIONS, { data: { fields: definitionsBefore } })
		}
	})

	// @e2e personal-settings::analytics-off-for-everyone
	test('with analytics turned off for everyone the dialog has no Gebruikscijfers section', async ({
		browser,
	}) => {
		await setAnalytics('0')
		try {
			const { context, page } = await openAsPieter(browser, intranet)
			try {
				await openPersonalSettings(page)
				await expect(
					page.getByTestId('launchpad-summary-mail'),
				).toBeVisible()
				await expect(
					page.locator('#settings-section_launchpad-analytics-opt-out'),
				).toHaveCount(0)
				await expect(
					page.getByTestId('launchpad-count-my-visits'),
				).toHaveCount(0)
			} finally {
				await context.close()
			}

			// The control: back on, the section is there again.
			await setAnalytics('1')
			const again = await openAsPieter(browser, intranet)
			try {
				await openPersonalSettings(again.page)
				await expect(
					again.page.locator(
						'#settings-section_launchpad-analytics-opt-out',
					),
				).toHaveCount(1)
			} finally {
				await again.context.close()
			}
		} finally {
			await setAnalytics(originalEnabled)
		}
	})

	// @e2e personal-settings::pieter-shows-verjaardagen-again
	test('Show again next to Verjaardagen brings it back on Intranet Zuiddrecht; only Kantinemenu stays listed', async ({
		browser,
	}) => {
		const verjaardagen = intranet!.placements.Verjaardagen
		const kantinemenu = intranet!.placements.Kantinemenu
		await hideFor(intranet!, [verjaardagen, kantinemenu])

		const { context, page } = await openAsPieter(browser, intranet)
		try {
			await expect(widget(page, intranet!.placements.Nieuws)).toBeVisible()
			await expect(widget(page, verjaardagen)).toHaveCount(0)
			await expect(widget(page, kantinemenu)).toHaveCount(0)

			await openPersonalSettings(page)
			const rows = page.getByTestId('launchpad-hidden-widget')
			await expect(rows).toHaveCount(2)
			await expect(
				page.getByTestId('launchpad-hidden-widgets-count'),
			).toHaveText('You have hidden 2 widgets on shared dashboards')
			const row = rows.filter({ hasText: 'Verjaardagen' })
			await expect(row).toHaveCount(1)
			await expect(row).toContainText(intranet!.name)

			const shown = page.waitForResponse(
				(res) =>
					res.request().method() === 'DELETE'
					&& res
						.url()
						.endsWith(`/api/personal-layer/hidden/${verjaardagen}`),
			)
			await row.getByTestId('launchpad-hidden-widget-show').click()
			expect((await shown).status()).toBe(200)

			await expect(rows).toHaveCount(1)
			await expect(rows.first()).toContainText('Kantinemenu')
			await expect(
				page.getByTestId('launchpad-hidden-widgets-count'),
			).toHaveText('You have hidden 1 widget on shared dashboards')
			expect(await hiddenOn(intranet!)).toEqual([kantinemenu])

			// Back on his view of the dashboard: Verjaardagen is there, Kantinemenu is not.
			await page.keyboard.press('Escape')
			await land(page, intranet!)
			await expect(widget(page, verjaardagen)).toBeVisible()
			await expect(widget(page, verjaardagen)).toContainText('Verjaardagen')
			await expect(widget(page, kantinemenu)).toHaveCount(0)
		} finally {
			await context.close()
		}
	})

	// @e2e personal-settings::show-all-again
	test('Show all again brings back widgets hidden on two dashboards and the section says nothing is hidden', async ({
		browser,
	}) => {
		const kantinemenu = intranet!.placements.Kantinemenu
		const teamagenda = vergunningen!.placements.Teamagenda
		await hideFor(intranet!, [kantinemenu])
		await hideFor(vergunningen!, [teamagenda])

		const { context, page } = await openAsPieter(browser, intranet)
		try {
			await expect(widget(page, kantinemenu)).toHaveCount(0)
			await openPersonalSettings(page)
			const rows = page.getByTestId('launchpad-hidden-widget')
			await expect(rows).toHaveCount(2)
			await expect(rows.filter({ hasText: intranet!.name })).toHaveCount(1)
			await expect(rows.filter({ hasText: vergunningen!.name })).toHaveCount(1)

			const cleared = page.waitForResponse(
				(res) =>
					res.request().method() === 'DELETE'
					&& res.url().endsWith('/api/personal-layer/hidden'),
			)
			await page.getByTestId('launchpad-hidden-widgets-show-all').click()
			expect((await cleared).status()).toBe(200)

			await expect(
				page.getByTestId('launchpad-hidden-widgets-none'),
			).toHaveText('You have not hidden any widgets on shared dashboards.')
			await expect(rows).toHaveCount(0)
			expect(await hiddenOn(intranet!)).toEqual([])
			expect(await hiddenOn(vergunningen!)).toEqual([])

			// Both widgets are back on his views.
			await page.keyboard.press('Escape')
			for (const [board, id] of [
				[intranet!, kantinemenu],
				[vergunningen!, teamagenda],
			] as const) {
				await land(page, board)
				await expect(widget(page, id)).toBeVisible()
			}
		} finally {
			await context.close()
		}
	})
})
