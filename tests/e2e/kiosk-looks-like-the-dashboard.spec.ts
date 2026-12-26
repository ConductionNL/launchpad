/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The screen link renders the dashboard page itself (REQ-KIOSK-001, board
 * LpKiosk): the same widgets in the same order and at the same place on the
 * grid as on the dashboard page, without the Nextcloud top bar and without a
 * bar of the player's own. A widget that needs a login keeps its card and its
 * heading and shows its sign-in state (REQ-KIOSK-009).
 *
 * The admin owns the dashboard this file creates; it and its screen link are
 * removed in afterAll.
 *
 * Gate-19 @e2e traceability:
 *   @e2e dashboard-kiosk-mode::the-screen-link-renders-the-dashboard-page-without-the-top-bar
 *   @e2e dashboard-kiosk-mode::mail-and-my-cases-on-the-canteen-screen
 *   @e2e dashboard-kiosk-mode::a-widget-for-everyone-keeps-its-content
 *   @e2e dashboard-kiosk-mode::the-layout-does-not-shift
 *
 * The tile and logo boxes of the starter tiles a new dashboard carries are
 * compared against the page's content container at 1920 x 1080 and 1440 x 900, so a different inset, tile renderer or logo
 * size shows up even when the grids agree with each other (review item 44).
 * Run it against a branch build with LAUNCHPAD_BUNDLE_DIR (support/bundleOverride.ts).
 *
 * @e2e openspec/changes/archive/2026-11-29-kiosk-looks-like-the-dashboard/specs/dashboard-kiosk-mode/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { installBundleOverride } from './support/bundleOverride.ts'
import { publishWorkingCopy } from './support/dashboardsSpec.ts'
import { adminContext, API } from './support/principals.ts'

const APP = '/index.php/apps/launchpad'
const STAMP = Date.now()
const LOGGED_OUT = { cookies: [], origins: [] }
const SCREEN = { width: 1920, height: 1080 }
const SCREENS = [SCREEN, { width: 1440, height: 900 }]

type Box = { left: number; top: number; width: number; height: number }

let admin: APIRequestContext
let dashboard: { id: number; uuid: string; slug: string; name: string } | null = null
let token = ''

/**
 * The placements: a label for everyone, a widget that needs a login and that every server has (Recommended files),
 * and Unread mail in a row of its own. Mail is not on every instance: where it is missing, the page and the screen
 * both leave the card out and widen its row (REQ-WDG-074), so they still match.
 */
const PLACEMENTS = [
	{
		widgetId: 'label',
		gridX: 0,
		gridY: 0,
		gridWidth: 6,
		gridHeight: 2,
		content: { label: 'Kantine vandaag' },
	},
	{
		widgetId: 'nc-widget',
		customTitle: 'Aanbevolen bestanden',
		gridX: 0,
		gridY: 2,
		gridWidth: 3,
		gridHeight: 7,
		content: { widgetId: 'recommendations' },
	},
	{
		widgetId: 'label',
		gridX: 3,
		gridY: 2,
		gridWidth: 3,
		gridHeight: 2,
		content: { label: 'Na de bestanden' },
	},
	{
		widgetId: 'nc-widget',
		customTitle: 'Ongelezen mail',
		gridX: 0,
		gridY: 9,
		gridWidth: 3,
		gridHeight: 7,
		content: { widgetId: 'mail-unread' },
	},
	{
		widgetId: 'label',
		gridX: 3,
		gridY: 9,
		gridWidth: 3,
		gridHeight: 2,
		content: { label: 'Na de mail' },
	},
]

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)

test.beforeAll(async () => {
	admin = await adminContext()
	const name = `E2E Scherm ${STAMP}`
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
	for (const placement of PLACEMENTS) {
		const res = await admin.post(`${API}/dashboard/${dashboard.id}/widgets`, {
			data: placement,
		})
		expect(res.status(), await res.text()).toBeLessThan(300)
		// The create call does not take a custom title; the update call does.
		const { widgetId, gridX, gridY, gridWidth, gridHeight, content, ...rest } =
			placement as Record<string, unknown>
		if (Object.keys(rest).length > 0) {
			const made = await res.json()
			const id = made.id ?? made.data?.id ?? made.placement?.id
			const updated = await admin.put(`${API}/widgets/${id}`, { data: rest })
			expect(updated.status(), await updated.text()).toBeLessThan(300)
		}
	}
	// Viewers without a login see the published version, so publish what was placed (publication-is-a-version).
	await publishWorkingCopy(admin, dashboard.uuid)
	const link = await admin.post(`${API}/dashboards/${dashboard.uuid}/screen-link`)
	expect(link.status(), await link.text()).toBeLessThan(300)
	token = String((await link.json()).token)
	expect(token).not.toBe('')
})

test.afterAll(async () => {
	if (dashboard !== null) {
		await admin.delete(`${API}/dashboards/${dashboard.uuid}/screen-link`)
		await admin.delete(`${API}/dashboard/${dashboard.id}`)
	}
	await admin.dispose()
})

/**
 * Every widget's box relative to the grid, in DOM order, by placement id.
 *
 * @param page The page.
 * @param grid The grid selector.
 * @param cell The selector of one widget's card, carrying `data-placement-id`.
 * @return The boxes.
 */
async function boxes(
	page: Page,
	grid: string,
	cell: string,
): Promise<Array<{ id: string } & Box>> {
	return page.evaluate(
		({ grid, cell }) => {
			const root = document.querySelector(grid)!.getBoundingClientRect()
			return [...document.querySelectorAll(cell)].map((el) => {
				const box = el.getBoundingClientRect()
				return {
					id: (el as HTMLElement).dataset.placementId ?? '',
					left: box.left - root.left,
					top: box.top - root.top,
					width: box.width,
					height: box.height,
				}
			})
		},
		{ grid, cell },
	)
}

// @e2e dashboard-kiosk-mode::the-screen-link-renders-the-dashboard-page-without-the-top-bar
// @e2e dashboard-kiosk-mode::the-layout-does-not-shift
// @e2e widgets::the-canteen-screen-without-mail
test('the screen link shows the dashboard page without a top bar, widgets at the same place', async ({
	browser,
}) => {
	const own = await browser.newContext({ viewport: SCREEN })
	const screen = await browser.newContext({
		viewport: SCREEN,
		storageState: LOGGED_OUT,
	})
	await installBundleOverride(own)
	await installBundleOverride(screen)
	try {
		const page = await own.newPage()
		await page.goto(`${APP}/${dashboard!.slug}`)
		// A new dashboard may also carry the starter widgets; every widget counts. Unread mail is left out where Mail is missing.
		const onPageCells = page.locator('.launchpad-grid-item[data-placement-id]')
		await expect
			.poll(() => onPageCells.count(), { timeout: 30_000 })
			.toBeGreaterThanOrEqual(PLACEMENTS.length - 1)
		const pageCount = await onPageCells.count()
		const onPage = await boxes(
			page,
			'.cn-dashboard-grid .grid-stack',
			'.grid-stack-item-content .launchpad-grid-item[data-placement-id]',
		)

		const player = await screen.newPage()
		await player.goto(`${APP}/kiosk/${token}`)
		const kiosk = player.getByTestId('kiosk-dashboard')
		await expect(kiosk.locator('.public-share-view__cell')).toHaveCount(
			pageCount,
			{ timeout: 30_000 },
		)
		const onScreen = await boxes(
			player,
			'.public-share-view__grid',
			'.public-share-view__cell[data-placement-id]',
		)

		await expect(player.locator('#header')).toHaveCount(0)
		await expect(
			player.locator(
				'.kiosk-player__band, [data-testid="kiosk-clock"], [data-testid="kiosk-position"]',
			),
		).toHaveCount(0)
		await expect(kiosk.getByRole('heading', { level: 1 })).toHaveText(
			dashboard!.name,
		)
		await expect(player.getByTestId('kiosk-dots')).toHaveCount(0)

		expect(
			onScreen.map((b) => b.id),
			'the same widgets in the same order',
		).toEqual(onPage.map((b) => b.id))
		onPage.forEach((expected, i) => {
			const actual = onScreen[i]
			for (const side of ['left', 'top', 'width', 'height'] as const) {
				expect(
					Math.abs(actual[side] - expected[side]),
					`placement ${expected.id} ${side}`,
				).toBeLessThanOrEqual(1)
			}
		})
	} finally {
		await own.close()
		await screen.close()
	}
})

// @e2e dashboard-kiosk-mode::mail-and-my-cases-on-the-canteen-screen
// @e2e dashboard-kiosk-mode::a-widget-for-everyone-keeps-its-content
test('a widget that needs a login shows its sign-in state under its own heading', async ({
	browser,
}) => {
	const screen = await browser.newContext({
		viewport: SCREEN,
		storageState: LOGGED_OUT,
	})
	await installBundleOverride(screen)
	try {
		const player = await screen.newPage()
		await player.goto(`${APP}/kiosk/${token}`)
		const own = player
			.locator('.public-share-view__cell')
			.filter({ hasText: 'Aanbevolen bestanden' })
		await expect(own).toHaveCount(1, { timeout: 30_000 })
		await expect(
			own.getByRole('heading', { name: 'Aanbevolen bestanden' }),
		).toBeVisible()
		const state = own.getByTestId('kiosk-signin-state')
		await expect(state).toBeVisible()
		await expect(state).toContainText(
			/Meld je aan om dit te zien|Sign in to see this/,
		)
		await expect(own.locator('button, form, input')).toHaveCount(0)

		await expect(player.getByTestId('kiosk-dashboard')).toContainText(
			'Kantine vandaag',
		)
		await expect(player.getByTestId('kiosk-dashboard')).toContainText(
			'Na de bestanden',
		)
		await expect(player.getByTestId('kiosk-dashboard')).toContainText(
			'Na de mail',
		)
	} finally {
		await screen.close()
	}
})

/**
 * The boxes that make a dashboard look like itself, relative to the page's
 * content container: the title, every tile, its logo and its name.
 *
 * @param page The page.
 * @param cell The selector of one widget's cell, carrying `data-placement-id`.
 * @return The boxes, by name.
 */
async function looks(page: Page, cell: string): Promise<Record<string, Box>> {
	return page.evaluate((cell) => {
		const root = document
			.querySelector('.launchpad-container')!
			.getBoundingClientRect()
		const out: Record<
			string,
			{ left: number; top: number; width: number; height: number }
		> = {}
		const put = (name: string, el: Element | null) => {
			if (el === null) {
				return
			}
			const box = el.getBoundingClientRect()
			out[name] = {
				left: box.left - root.left,
				top: box.top - root.top,
				width: box.width,
				height: box.height,
			}
		}
		// The title widget draws the same h1 on both; the screen's cell carries no data-widget-id.
		put(
			'page title',
			document.querySelector('.lp-title-widget__title')
				?? document.querySelector('.launchpad-page-header__title'),
		)
		for (const el of document.querySelectorAll(cell)) {
			const tile = el.querySelector('.cn-dash-tile-widget')
			if (tile === null) {
				continue
			}
			const id = (el as HTMLElement).dataset.placementId
			put(`tile ${id}`, tile)
			put(`tile ${id} logo`, tile.querySelector('img'))
			put(`tile ${id} name`, tile.querySelector('.cn-dash-tile-widget__title'))
		}
		return out
	}, cell)
}

for (const size of SCREENS) {
	// @e2e dashboard-kiosk-mode::the-screen-link-renders-the-dashboard-page-without-the-top-bar
	test(`at ${size.width} x ${size.height} the tiles, logos and title sit and size as on the dashboard page`, async ({
		browser,
	}) => {
		const own = await browser.newContext({ viewport: size })
		const screen = await browser.newContext({
			viewport: size,
			storageState: LOGGED_OUT,
		})
		await installBundleOverride(own)
		await installBundleOverride(screen)
		try {
			const page = await own.newPage()
			await page.goto(`${APP}/${dashboard!.slug}`)
			const tileOnPage = page.locator(
				'.launchpad-grid-item[data-placement-id] .cn-dash-tile-widget img',
			)
			await expect(tileOnPage.first()).toBeVisible({ timeout: 30_000 })
			const onPage = await looks(
				page,
				'.grid-stack-item-content .launchpad-grid-item[data-placement-id]',
			)

			const player = await screen.newPage()
			await player.goto(`${APP}/kiosk/${token}`)
			await expect(
				player
					.locator('.public-share-view__cell .cn-dash-tile-widget img')
					.first(),
			).toBeVisible({ timeout: 30_000 })
			const onScreen = await looks(
				player,
				'.public-share-view__cell[data-placement-id]',
			)

			const logo = Object.entries(onPage).find(([name]) =>
				name.endsWith(' logo'),
			)
			expect(logo, 'the dashboard shows a tile logo').toBeDefined()
			expect(
				logo![1].height,
				'a tile logo is 64 px tall on the page',
			).toBeCloseTo(64, 0)
			expect(
				Object.keys(onScreen).sort(),
				'the same tiles, logos and title',
			).toEqual(Object.keys(onPage).sort())
			for (const [name, expected] of Object.entries(onPage)) {
				// The page's title shares its row with More, which the screen does not have.
				const sides =
					name === 'page title'
						? (['left', 'top', 'height'] as const)
						: (['left', 'top', 'width', 'height'] as const)
				for (const side of sides) {
					expect(
						Math.abs(onScreen[name][side] - expected[side]),
						`${name} ${side}`,
					).toBeLessThanOrEqual(1)
				}
			}
		} finally {
			await own.close()
			await screen.close()
		}
	})
}
