/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The dashboard title is a compulsory widget in the grid (board
 * launchpad/LpTitleWidget): the page's one h1, at its own grid position, with
 * More inside it and nothing above the grid; never added twice or removed; first on a
 * narrow screen; the same box on the kiosk screen as on the page.
 *
 * The admin owns the dashboard this file creates; it and its screen link are
 * removed in afterAll. Run it against a branch build with LAUNCHPAD_BUNDLE_DIR
 * (support/bundleOverride.ts).
 *
 * Gate-19 @e2e traceability:
 *   @e2e dashboard-title-widget::the-title-renders-in-the-grid
 *   @e2e dashboard-title-widget::renaming-the-dashboard-renames-the-widget
 *   @e2e dashboard-title-widget::a-new-dashboard-gets-its-title
 *   @e2e dashboard-title-widget::a-second-title-is-refused
 *   @e2e dashboard-title-widget::the-owner-cannot-remove-the-title
 *   @e2e dashboard-title-widget::delete-through-the-api-is-refused
 *   @e2e dashboard-title-widget::counters-beside-the-title
 *   @e2e dashboard-title-widget::one-row-shows-the-title-only
 *   @e2e dashboard-title-widget::the-title-stood-right-of-the-counters
 *   @e2e dashboard-title-widget::kiosk-and-page-agree-on-the-title
 *   @e2e dashboard-title-widget::the-title-widget-holds-more
 *   @e2e dashboard-title-widget::the-kind-of-dashboard-is-a-chip
 *   @e2e runtime-shell::only-meer-above-the-grid
 *   @e2e first-paint-shell::vandaag-paints-its-greeting-before-the-script-runs
 *   @e2e first-paint-shell::a-dashboard-without-a-greeting-paints-its-name
 *   @e2e dashboards::pieters-own-default-dashboard
 *
 * @e2e openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md
 * @e2e openspec/changes/archive/2026-11-29-title-widget-holds-more/specs/dashboard-title-widget/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { installBundleOverride } from './support/bundleOverride.ts'
import { enterEditMode, MORE_MENU } from './support/dashboardSwitcher.ts'
import { adminContext, API } from './support/principals.ts'

const APP = '/index.php/apps/launchpad'
const STAMP = Date.now()
const LOGGED_OUT = { cookies: [], origins: [] }
const SCREEN = { width: 1920, height: 1080 }
const TITLE = '[data-widget-id="title"]'
const KIOSK_TITLE = '[data-testid="title-widget"]'

let admin: APIRequestContext
let dashboard: { id: number; uuid: string; slug: string; name: string } | null = null

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)

/**
 * The dashboard's stored placements.
 *
 * @return The placements.
 */
async function placements(): Promise<Array<Record<string, unknown>>> {
	const res = await admin.get(`${API}/dashboard/${dashboard!.id}`)
	expect(res.status(), await res.text()).toBe(200)
	const body = await res.json()
	return (body.placements ?? body.data?.placements ?? []) as Array<
		Record<string, unknown>
	>
}

/**
 * The stored title placement.
 *
 * @return The title placement.
 */
async function storedTitle(): Promise<Record<string, unknown>> {
	const title = (await placements()).find((p) => p.widgetId === 'title')
	expect(title, 'the dashboard has its title widget').toBeDefined()
	return title!
}

/**
 * Open the dashboard page.
 *
 * @param page The page.
 * @return void
 */
async function open(page: Page): Promise<void> {
	await page.goto(`${APP}/${dashboard!.slug}`)
	await expect(page.locator(`.launchpad-grid-item ${TITLE}`)).toHaveCount(1, {
		timeout: 30_000,
	})
}

test.beforeAll(async () => {
	admin = await adminContext()
	const name = `E2E Titel ${STAMP}`
	const created = await admin.post(`${API}/dashboard`, {
		data: { name, slug: name.toLowerCase().replace(/[^a-z0-9]+/g, '-') },
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	const body = await created.json()
	const dash = body.dashboard ?? body.data?.dashboard ?? body
	dashboard = {
		id: Number(dash.id),
		uuid: String(dash.uuid),
		slug: String(dash.slug),
		name,
	}
	for (const gridX of [0, 2, 4]) {
		const res = await admin.post(`${API}/dashboard/${dashboard.id}/widgets`, {
			data: {
				widgetId: 'label',
				gridX,
				gridY: 40,
				gridWidth: 2,
				gridHeight: 2,
				content: { text: `Teller ${gridX}` },
			},
		})
		expect(res.status(), await res.text()).toBeLessThan(300)
	}
})

test.afterAll(async () => {
	if (dashboard !== null) {
		await admin.delete(`${API}/dashboards/${dashboard.uuid}/screen-link`)
		await admin.delete(`${API}/dashboard/${dashboard.id}`)
	}
	await admin.dispose()
})

// @e2e dashboard-title-widget::a-new-dashboard-gets-its-title
// @e2e dashboard-title-widget::a-second-title-is-refused
// @e2e dashboard-title-widget::delete-through-the-api-is-refused
test('a new dashboard has one title at the top; a second one and a delete are refused', async () => {
	const title = await storedTitle()
	expect([title.gridX, title.gridY, title.gridHeight]).toEqual([0, 0, 2])

	const second = await admin.post(`${API}/dashboard/${dashboard!.id}/widgets`, {
		data: { widgetId: 'title' },
	})
	expect(second.status()).toBe(409)
	const removed = await admin.delete(`${API}/widgets/${title.id}`)
	expect(removed.status()).toBe(409)
	expect((await placements()).filter((p) => p.widgetId === 'title')).toHaveLength(
		1,
	)
})

// @e2e dashboard-title-widget::the-title-renders-in-the-grid
// @e2e dashboard-title-widget::the-title-widget-holds-more
// @e2e runtime-shell::only-meer-above-the-grid
// @e2e dashboard-title-widget::renaming-the-dashboard-renames-the-widget
// @e2e dashboard-title-widget::the-kind-of-dashboard-is-a-chip
test("the title is the page's one h1, in the grid, with More inside it and nothing above the grid", async ({
	browser,
}) => {
	const context = await browser.newContext({ viewport: SCREEN })
	await installBundleOverride(context)
	try {
		const page = await context.newPage()
		await open(page)
		// Nextcloud's own visually hidden h1 names the instance; launchpad adds one.
		await expect(page.locator('h1:not(.hidden-visually)')).toHaveCount(1)
		await expect(page.locator('h2', { hasText: dashboard!.name })).toHaveCount(0)
		await expect(page.locator(`.launchpad-grid-item ${TITLE} h1`)).toHaveText(
			dashboard!.name,
		)
		await expect(page.getByTestId('dashboard-page-header')).toHaveCount(0)
		const actions = page.locator(`${TITLE} [data-testid="title-widget-actions"]`)
		await expect(actions.locator(MORE_MENU)).toBeVisible()
		const titleBox = (await page.locator(TITLE).boundingBox())!
		const moreBox = (await actions.locator(MORE_MENU).boundingBox())!
		expect(
			moreBox.x + moreBox.width,
			'More stands at the right of the title widget',
		).toBeGreaterThan(titleBox.x + titleBox.width - 80)

		const title = await storedTitle()
		const content = {
			subline: 'description',
			greeting: true,
			showDate: true,
			showWeek: true,
		}
		const set = await admin.put(`${API}/widgets/${title.id}`, {
			data: { content },
		})
		expect(set.status(), await set.text()).toBeLessThan(300)
		await open(page)
		await expect(
			page.locator(`${TITLE} [data-testid="title-widget-kind"]`),
		).toHaveText(/Personal dashboard|Persoonlijk dashboard/)
		await expect(
			page.locator(`${TITLE} [data-testid="title-widget-kind"] svg`),
		).toHaveCount(1)
		await admin.put(`${API}/widgets/${title.id}`, {
			data: { content: { ...content, subline: 'greeting' } },
		})

		const renamed = `${dashboard!.name} hernoemd`
		const res = await admin.put(`${API}/dashboard/${dashboard!.id}`, {
			data: { name: renamed },
		})
		expect(res.status(), await res.text()).toBeLessThan(300)
		await open(page)
		await expect(page.locator(`${TITLE} h1`)).toHaveText(renamed)
		await admin.put(`${API}/dashboard/${dashboard!.id}`, {
			data: { name: dashboard!.name },
		})
	} finally {
		await context.close()
	}
})

// @e2e first-paint-shell::vandaag-paints-its-greeting-before-the-script-runs
// @e2e first-paint-shell::a-dashboard-without-a-greeting-paints-its-name
// @e2e dashboards::pieters-own-default-dashboard
test('before any script the title paints in its frame, greeting first, then the description line', async ({
	browser,
}) => {
	const context = await browser.newContext({
		viewport: SCREEN,
		javaScriptEnabled: false,
	})
	try {
		const page = await context.newPage()
		await page.goto(`${APP}/${dashboard!.slug}`)
		const frame = page.locator('.lp-fp__f--tt')
		await expect(frame.locator('h1')).toHaveText(dashboard!.name)
		await expect(frame.locator('.lp-fp__tx')).toHaveText(
			/Good (morning|afternoon|evening)|Goede(morgen|middag|navond)/,
		)
		// Nextcloud's own visually hidden h1 names the instance; launchpad adds one.
		await expect(page.locator('h1:not(.hidden-visually)')).toHaveCount(1)

		const title = await storedTitle()
		const res = await admin.put(`${API}/widgets/${title.id}`, {
			data: {
				content: {
					subline: 'description',
					greeting: true,
					showDate: true,
					showWeek: true,
				},
			},
		})
		expect(res.status(), await res.text()).toBeLessThan(300)
		await page.goto(`${APP}/${dashboard!.slug}`)
		await expect(frame.locator('.lp-fp__k')).toContainText(
			/Personal dashboard|Persoonlijk dashboard/,
		)
		await expect(frame.locator('.lp-fp__a')).toHaveCount(1)
		await expect(page.locator('.lp-fp__h')).toHaveCount(0)
	} finally {
		await context.close()
	}
})

// @e2e dashboard-title-widget::the-owner-cannot-remove-the-title
test('in edit mode the title says Fixed and its menu holds Configure only', async ({
	browser,
}) => {
	const context = await browser.newContext({ viewport: SCREEN })
	await installBundleOverride(context)
	try {
		const page = await context.newPage()
		await open(page)
		await enterEditMode(page)
		const widget = page
			.locator('.launchpad-grid-item')
			.filter({ has: page.locator(TITLE) })
		await expect(widget.getByTestId('widget-fixed-pill')).toBeVisible()
		await widget
			.getByTestId('cn-widget-edit-cog')
			.getByRole('button')
			.first()
			.click()
		const items = page.getByRole('menuitem')
		await expect(items).toHaveCount(1)
		await expect(items.first()).toHaveText(/Configure|Instellen/)
		await expect(page.getByTestId('widget-menu-note')).toBeVisible()
	} finally {
		await context.close()
	}
})

// @e2e dashboard-title-widget::configure-title-opens-under-the-title
test("Configure opens the board's 360 px Configure title window under the title; Apply changes the line, Cancel leaves it", async ({
	browser,
}) => {
	const title = await storedTitle()
	await admin.put(`${API}/widgets/${title.id}`, {
		data: { content: { ...(title.content as object), subline: 'greeting' } },
	})
	const context = await browser.newContext({ viewport: SCREEN })
	await installBundleOverride(context)
	try {
		const page = await context.newPage()
		await open(page)
		await enterEditMode(page)
		const widget = page
			.locator('.launchpad-grid-item')
			.filter({ has: page.locator(TITLE) })
		const openWindow = async () => {
			await widget
				.getByTestId('cn-widget-edit-cog')
				.getByRole('button')
				.first()
				.click()
			await page.getByRole('menuitem', { name: /Configure|Instellen/ }).click()
			const win = page.getByTestId('title-configure-window')
			await expect(win).toBeVisible()
			return win
		}

		const win = await openWindow()
		await expect(win).toHaveAttribute('role', 'dialog')
		await expect(
			page.getByRole('dialog', { name: /Set up widget/ }),
		).toHaveCount(0)
		const box = (await win.boundingBox())!
		const titleBox = (await widget.boundingBox())!
		expect(Math.round(box.width)).toBe(360)
		expect(box.y, 'the window stands under the title').toBeGreaterThanOrEqual(
			titleBox.y + titleBox.height - 12,
		)

		await win.getByRole('radio').nth(2).check({ force: true })
		await page.getByTestId('title-configure-cancel').click()
		await expect(win).toHaveCount(0)
		await expect
			.poll(
				async () =>
					((await storedTitle()).content as Record<string, unknown>)
						.subline,
			)
			.toBe('greeting')

		const again = await openWindow()
		await again.getByRole('radio').nth(2).check({ force: true })
		await page.getByTestId('title-configure-apply').click()
		await expect(again).toHaveCount(0)
		await expect(widget.getByTestId('title-widget-subline')).toHaveCount(0)
	} finally {
		await context.close()
		await admin.put(`${API}/widgets/${title.id}`, {
			data: { content: title.content },
		})
	}
})

// @e2e dashboard-title-widget::counters-beside-the-title
// @e2e dashboard-title-widget::one-row-shows-the-title-only
// @e2e dashboard-title-widget::the-title-stood-right-of-the-counters
test('beside the counters on one row; one row shows the title only; first at 390 px', async ({
	browser,
}) => {
	const title = await storedTitle()
	const res = await admin.put(`${API}/widgets/${title.id}`, {
		data: { gridX: 6, gridY: 0, gridWidth: 6, gridHeight: 1 },
	})
	expect(res.status(), await res.text()).toBeLessThan(300)
	const counters = (await placements()).filter((p) => p.widgetId === 'label')
	for (const [i, counter] of counters.entries()) {
		await admin.put(`${API}/widgets/${counter.id}`, {
			data: { gridX: i * 2, gridY: 0 },
		})
	}

	const context = await browser.newContext({ viewport: SCREEN })
	await installBundleOverride(context)
	try {
		const page = await context.newPage()
		await open(page)
		const titleBox = (await page.locator(TITLE).boundingBox())!
		const counterBox = (await page
			.locator('.launchpad-grid-item')
			.filter({ hasText: 'Teller 0' })
			.boundingBox())!
		expect(
			Math.abs(titleBox.y - counterBox.y),
			'the title and the counters share the row',
		).toBeLessThanOrEqual(12)
		expect(titleBox.x).toBeGreaterThan(counterBox.x)
		await expect(page.getByTestId('title-widget-subline')).toHaveCount(0)

		await page.setViewportSize({ width: 390, height: 844 })
		await expect
			.poll(
				async () =>
					page.evaluate(() => {
						const items = [
							...document.querySelectorAll('.launchpad-grid-item'),
						]
							.map((el) => ({
								title:
									el.querySelector('[data-widget-id="title"]')
									!== null,
								top: el.getBoundingClientRect().top,
							}))
							.sort((a, b) => a.top - b.top)
						return items[0]?.title === true
					}),
				{ timeout: 15_000 },
			)
			.toBe(true)
	} finally {
		await context.close()
	}
})

// @e2e dashboard-title-widget::kiosk-and-page-agree-on-the-title
test('the kiosk screen draws the title at the same place as the page', async ({
	browser,
}) => {
	const link = await admin.post(`${API}/dashboards/${dashboard!.uuid}/screen-link`)
	expect(link.status(), await link.text()).toBeLessThan(300)
	const token = String((await link.json()).token)
	// The kiosk draws the published version (REQ-PUB-001): capture the moved title as a version and publish it.
	const snapshot = await admin.post(
		`${API}/dashboards/${dashboard!.uuid}/versions`,
		{ data: { note: 'The title beside the counters' } },
	)
	expect(snapshot.status(), await snapshot.text()).toBeLessThan(300)
	const published = await admin.post(
		`${API}/dashboards/${dashboard!.uuid}/publish`,
	)
	expect(published.status(), await published.text()).toBe(200)
	const own = await browser.newContext({ viewport: SCREEN })
	const screen = await browser.newContext({
		viewport: SCREEN,
		storageState: LOGGED_OUT,
	})
	await installBundleOverride(own)
	await installBundleOverride(screen)
	try {
		const page = await own.newPage()
		await open(page)
		const onPage = await page.evaluate((selector) => {
			const grid = document
				.querySelector('.cn-dashboard-grid .grid-stack')!
				.getBoundingClientRect()
			const box = document
				.querySelector(selector)!
				.closest('.launchpad-grid-item')!
				.getBoundingClientRect()
			return {
				left: box.left - grid.left,
				top: box.top - grid.top,
				width: box.width,
			}
		}, TITLE)

		const player = await screen.newPage()
		await player.goto(`${APP}/kiosk/${token}`)
		const kioskTitle = player.locator(`.public-share-view__cell ${KIOSK_TITLE}`)
		await expect(kioskTitle.locator('h1')).toHaveText(dashboard!.name, {
			timeout: 30_000,
		})
		await expect(player.getByTestId('dashboard-page-header')).toHaveCount(0)
		await expect(
			kioskTitle.locator('[data-testid="launchpad-more-menu-trigger"]'),
		).toHaveCount(0)
		const onScreen = await player.evaluate((selector) => {
			const grid = document
				.querySelector('.public-share-view__grid')!
				.getBoundingClientRect()
			const box = document
				.querySelector(selector)!
				.closest('.public-share-view__cell')!
				.getBoundingClientRect()
			return {
				left: box.left - grid.left,
				top: box.top - grid.top,
				width: box.width,
			}
		}, `.public-share-view__cell ${KIOSK_TITLE}`)
		for (const side of ['left', 'top', 'width'] as const) {
			expect(
				Math.abs(onScreen[side] - onPage[side]),
				side,
			).toBeLessThanOrEqual(1)
		}
	} finally {
		await own.close()
		await screen.close()
	}
})
