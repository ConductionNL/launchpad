/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The More menu's Dashboards column after Ruben's review of 27 Nov 2026
 * (REVIEW-LAUNCHPAD items 4-8, openspec change more-menu-favourites): no
 * left panel, the favourites as a short list, "More" unfolding every
 * dashboard in place with a star each, and "Powered by" in the menu.
 *
 * Gate-19 @e2e traceability:
 *   @e2e runtime-shell::new-dashboard-from-the-full-list
 *   @e2e runtime-shell::no-favourites-yet
 *   @e2e runtime-shell::expand-and-collapse
 *   @e2e runtime-shell::opening-the-menu-fetches-nothing
 *   @e2e runtime-shell::star-a-dashboard
 *   @e2e runtime-shell::unstar-a-dashboard
 *   @e2e runtime-shell::the-logos-are-in-the-menu
 *   @e2e runtime-shell::open-a-dashboard-from-the-full-list
 *   @e2e dashboards::no-download-in-the-header
 *
 * @spec openspec/changes/archive/2026-11-28-more-menu-favourites/tasks.md#task-12
 */

import type {
	APIRequestContext,
	Browser,
	BrowserContext,
	Page,
} from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'
import type { Principal } from './support/principals.ts'

import { expect, request, test } from '@playwright/test'
import { loginAs } from './fixtures/secondary-user.ts'
import { BASE_URL } from './support/baseUrl.ts'
import { basicAuth } from './support/basicAuth.ts'
import {
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import { MORE_MENU } from './support/dashboardSwitcher.ts'
import { API, createPrincipal, removePrincipal } from './support/principals.ts'

const ADMIN = {
	user: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	pass: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}

/** More dashboards than the old folded list of eight held. */
const COUNT = 9
const RUN = Date.now()
const TRIGGER = `${MORE_MENU} [data-testid="launchpad-more-menu-trigger"]`
const LIST = '[data-testid="launchpad-more-menu-dashboard-list"]'
const UNFOLD = '[data-testid="launchpad-more-menu-item-all-dashboards"]'
const HINT = '[data-testid="launchpad-more-menu-favourites-hint"]'
const HINT_TEXT = 'Star a dashboard to keep it here'
const TITLE =
	'[data-testid="launchpad-more-menu-group-dashboards"] .lp-more-menu__title'
const NEW = '[data-testid="launchpad-more-menu-item-new-dashboard"]'

let api: APIRequestContext
let seeded: SeededDashboard | null = null
let member: Principal | null = null
const own: Array<{ id: number; uuid: string; name: string }> = []

test.describe.configure({ mode: 'serial' })

test.beforeAll(async () => {
	api = await request.newContext({
		baseURL: BASE_URL,
		...basicAuth(ADMIN.user, ADMIN.pass),
		extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
	})
	// Also turns personal dashboards on, which the member's own need.
	seeded = await seedActiveDashboard(api, `E2E favourites ${RUN}`)
	member = await createPrincipal(api, 'e2e-fav-member')
	for (let i = 0; i < COUNT; i++) {
		const created = await member.api.post(`${API}/dashboard`, {
			data: { name: `Fav ${i} ${RUN}` },
		})
		expect(created.status(), await created.text()).toBeLessThan(300)
		const body = await created.json()
		const dash = body.dashboard ?? body.data?.dashboard ?? body
		own.push({ id: Number(dash.id), uuid: dash.uuid, name: `Fav ${i} ${RUN}` })
	}
	// The member's chosen start dashboard is the one the page opens; since
	// start-page-stays-vandaag `dashboards/active` only records the last used.
	const preference = await member.api.post(`${API}/dashboards/default`, {
		data: { uuid: own[0].uuid },
	})
	expect(preference.status(), await preference.text()).toBeLessThan(300)
})

test.afterAll(async () => {
	if (member !== null) {
		for (const d of own) {
			await member.api.delete(`${API}/dashboard/${d.id}`)
		}
	}
	await removeSeededDashboard(api, seeded)
	await removePrincipal(api, member)
	await api?.dispose()
})

/**
 * Log the member in.
 *
 * @param browser the browser.
 * @return the context and page; the caller closes the context.
 */
async function memberSession(
	browser: Browser,
): Promise<{ context: BrowserContext; page: Page }> {
	expect(member, 'the member was not provisioned').not.toBeNull()
	return loginAs(
		browser,
		(member as Principal).username,
		(member as Principal).password,
	)
}

/**
 * Open LaunchPad and open More.
 *
 * @param page the page.
 */
async function openMore(page: Page): Promise<void> {
	await page.goto('/index.php/apps/launchpad/')
	await expect(page.locator(MORE_MENU)).toBeVisible({ timeout: 30_000 })
	await page.locator(TRIGGER).click()
	await expect(page.locator(LIST)).toBeVisible()
}

/**
 * The labels of the Dashboards column's dashboard rows (More, Less and New
 * dashboard stand below the list).
 *
 * @param page the page.
 * @return the labels.
 */
async function rows(page: Page): Promise<string[]> {
	return (
		await page.locator(`${LIST} .lp-more-menu__label`).allTextContents()
	).map((l) => l.trim())
}

test('the dashboard has no Dashboards panel and its header keeps only More', async ({
	browser,
}) => {
	const { context, page } = await memberSession(browser)
	try {
		await page.goto('/index.php/apps/launchpad/')
		await expect(page.locator(MORE_MENU)).toBeVisible({ timeout: 30_000 })
		await expect(page.locator('.dashboard-switcher-sidebar')).toHaveCount(0)
		await expect(page.getByTestId('dashboard-download')).toHaveCount(0)
		await expect(
			page.getByTestId('title-widget-actions').locator('button:visible'),
		).toHaveCount(1)
	} finally {
		await context.close()
	}
})

// @e2e runtime-shell::no-favourites-yet
test('without favourites the column shows the open dashboard, the starring line and More (REQ-SHELL-014)', async ({
	browser,
}) => {
	const { context, page } = await memberSession(browser)
	try {
		await openMore(page)
		expect(await rows(page)).toEqual([own[0].name])
		await expect(page.locator(HINT)).toHaveText(HINT_TEXT)
		await expect(page.locator(TITLE)).toHaveText('Dashboards')
		// The open dashboard's row carries its (empty) star.
		await expect(page.locator(`${LIST} .lp-more-menu__star`)).toHaveCount(1)
		await expect(page.locator(UNFOLD)).toContainText('More')
		// The count is every other dashboard the member can open (checked
		// against the expanded list in the next test).
		await expect(page.locator(UNFOLD)).toContainText(/\d+ more dashboards/)
	} finally {
		await context.close()
	}
})

// @e2e runtime-shell::expand-and-collapse
// @e2e runtime-shell::opening-the-menu-fetches-nothing
test('More turns the column into All dashboards with a star per row, New dashboard below it, and Less folds it (REQ-SHELL-015)', async ({
	browser,
}) => {
	const { context, page } = await memberSession(browser)
	try {
		await openMore(page)
		// Opening More and pressing More fetch nothing (the page carries the list).
		const requests: string[] = []
		page.on('request', (r) => {
			if (r.url().includes('/apps/launchpad/api/')) {
				requests.push(r.url())
			}
		})
		await page.locator(UNFOLD).click()
		await expect(
			page.locator('[data-testid="launchpad-more-menu-panel"]'),
		).toBeVisible()
		await expect(page.locator(UNFOLD)).toHaveAttribute('aria-expanded', 'true')
		await expect(page.locator(TITLE)).toHaveText('All dashboards')
		const all = await rows(page)
		for (const d of own) {
			expect(all).toContain(d.name)
		}
		await expect(page.locator(UNFOLD)).toContainText('Less')
		await expect(page.locator(NEW)).toBeVisible()
		// New dashboard and Less stand below the scrolling list, not in it.
		await expect(page.locator(`${LIST} ${NEW}`)).toHaveCount(0)
		const stars = page.locator(`${LIST} .lp-more-menu__star`)
		expect(await stars.count()).toBeGreaterThanOrEqual(COUNT)
		for (const pressed of await stars.evaluateAll((els) =>
			els.map((el) => el.getAttribute('aria-pressed')),
		)) {
			expect(pressed).toBe('false')
		}
		// Only the one-time detail-field read of Filter by detail (REQ-SHELL-019).
		expect(
			requests.filter((url) => !url.endsWith('/api/metadata-fields')),
		).toEqual([])

		await page.locator(UNFOLD).click()
		expect(await rows(page)).toEqual([own[0].name])
		await expect(page.locator(UNFOLD)).toContainText(
			`${all.length - 1} more dashboards`,
		)
	} finally {
		await context.close()
	}
})

// @e2e runtime-shell::star-a-dashboard
// @e2e runtime-shell::unstar-a-dashboard
test('a star is stored for the person, survives a reload, and unstarring removes it (REQ-SHELL-016)', async ({
	browser,
}) => {
	const { context, page } = await memberSession(browser)
	try {
		await openMore(page)
		await page.locator(UNFOLD).click()
		const last = own[COUNT - 1]
		const star = page.locator(
			`[data-testid="launchpad-more-menu-star-dashboard-${last.id}"]`,
		)
		await expect(star).toHaveAttribute(
			'aria-label',
			`Add to favourites: ${last.name}`,
		)
		const stored = page.waitForResponse(
			(r) =>
				r.url().endsWith(`/api/dashboards/${last.uuid}/favourite`)
				&& r.request().method() === 'POST',
		)
		await star.click()
		const answer = await stored
		expect(answer.status()).toBe(200)
		expect((await answer.json()).favourites).toEqual([last.uuid])
		await expect(star).toHaveAttribute('aria-pressed', 'true')
		await expect(star).toHaveCSS('color', 'rgb(240, 180, 0)')
		// Starring neither switches nor closes the menu.
		await expect(
			page.locator('[data-testid="launchpad-more-menu-panel"]'),
		).toBeVisible()
		await expect(
			page.locator(
				`[data-testid="launchpad-more-menu-item-dashboard-${own[0].id}"]`,
			),
		).toHaveAttribute('aria-checked', 'true')

		await page.reload()
		await expect(page.locator(MORE_MENU)).toBeVisible({ timeout: 30_000 })
		await page.locator(TRIGGER).click()
		expect(await rows(page)).toEqual([last.name])
		await expect(page.locator(HINT)).toHaveCount(0)
		await expect(page.locator(UNFOLD)).toContainText(/\d+ more dashboards/)

		// Unstar from the short list.
		const removed = page.waitForResponse(
			(r) =>
				r.url().endsWith(`/api/dashboards/${last.uuid}/favourite`)
				&& r.request().method() === 'DELETE',
		)
		await page
			.locator(`[data-testid="launchpad-more-menu-star-dashboard-${last.id}"]`)
			.click()
		expect((await removed).status()).toBe(200)
		expect(await rows(page)).toEqual([own[0].name])
		await expect(page.locator(HINT)).toBeVisible()
		// The start dashboard is unchanged: a fresh load still opens the first one.
		await page.reload()
		await expect(page.locator(MORE_MENU)).toBeVisible({ timeout: 30_000 })
		await page.locator(TRIGGER).click()
		await expect(
			page.locator(
				`[data-testid="launchpad-more-menu-item-dashboard-${own[0].id}"]`,
			),
		).toHaveAttribute('aria-checked', 'true')
	} finally {
		await context.close()
	}
})

test('the server refuses a favourite on a dashboard the person cannot open with 404 (REQ-SHELL-016)', async () => {
	expect(member).not.toBeNull()
	expect(seeded).not.toBeNull()
	const hidden = await api.post(`${API}/dashboard`, {
		data: { name: `Hidden ${RUN}` },
	})
	expect(hidden.status(), await hidden.text()).toBeLessThan(300)
	const body = await hidden.json()
	const dash = body.dashboard ?? body.data?.dashboard ?? body
	try {
		const refused = await (member as Principal).api.post(
			`${API}/dashboards/${dash.uuid}/favourite`,
		)
		expect(refused.status()).toBe(404)
		const unknown = await (member as Principal).api.delete(
			`${API}/dashboards/no-such-uuid/favourite`,
		)
		expect(unknown.status()).toBe(404)
	} finally {
		await api.delete(`${API}/dashboard/${dash.id}`)
	}
})

// @e2e runtime-shell::open-a-dashboard-from-the-full-list
test('choosing a dashboard in the expanded list opens it and closes the menu (REQ-SHELL-015)', async ({
	browser,
}) => {
	const { context, page } = await memberSession(browser)
	try {
		await openMore(page)
		await page.locator(UNFOLD).click()
		const target = own[2]
		await page
			.locator(
				`${LIST} [data-testid="launchpad-more-menu-item-dashboard-${target.id}"]`,
			)
			.click()
		await expect(
			page.locator('[data-testid="launchpad-more-menu-panel"]'),
		).toBeHidden()
		await page.locator(TRIGGER).click()
		await expect(
			page.locator(
				`[data-testid="launchpad-more-menu-item-dashboard-${target.id}"]`,
			),
		).toHaveAttribute('aria-checked', 'true')
		// Without favourites the folded column shows only the open dashboard: now the chosen one.
		expect(await rows(page)).toEqual([target.name])
	} finally {
		await context.close()
	}
})

test('New dashboard in the expanded list creates "My workspace" and opens it (REQ-SHELL-015)', async ({
	browser,
}) => {
	const { context, page } = await memberSession(browser)
	let createdId: number | null = null
	try {
		await openMore(page)
		await page.locator(UNFOLD).click()
		const created = page.waitForResponse(
			(r) =>
				/\/api\/dashboard$/.test(r.url()) && r.request().method() === 'POST',
		)
		await page.locator(NEW).click()
		const answer = await created
		expect(answer.status(), await answer.text()).toBeLessThan(300)
		const body = await answer.json()
		const dash = body.dashboard ?? body.data?.dashboard ?? body
		createdId = Number(dash.id)
		expect(dash.name).toBe('My workspace')
		await page.locator(TRIGGER).click()
		await expect(
			page.locator(
				`[data-testid="launchpad-more-menu-item-dashboard-${createdId}"]`,
			),
		).toHaveAttribute('aria-checked', 'true')
	} finally {
		if (createdId !== null && member !== null) {
			await member.api.delete(`${API}/dashboard/${createdId}`)
		}
		await context.close()
	}
})

test("the open dashboard's star sits inside its tinted row (board LpMore)", async ({
	browser,
}) => {
	const { context, page } = await memberSession(browser)
	try {
		await openMore(page)
		const row = page
			.locator(
				'[data-testid="launchpad-more-menu-dashboard-list"] .lp-more-menu__row--checked',
			)
			.first()
		await expect(row).toBeVisible()
		const star = row.locator('.lp-more-menu__star')
		await expect(star).toBeVisible()
		const tint = await row.evaluate((el) => getComputedStyle(el).backgroundColor)
		expect(tint).not.toBe('rgba(0, 0, 0, 0)')
		const rowBox = await row.boundingBox()
		const starBox = await star.boundingBox()
		expect(starBox!.x + starBox!.width).toBeLessThanOrEqual(
			rowBox!.x + rowBox!.width + 0.5,
		)
	} finally {
		await context.close()
	}
})

// @e2e runtime-shell::the-logos-are-in-the-menu
test('Powered by is the menu footer, and Download is in This dashboard between Duplicate and Set as default (REQ-SHELL-017, REQ-DPD-003)', async ({
	browser,
}) => {
	const { context, page } = await memberSession(browser)
	try {
		await openMore(page)
		const footer = page.locator(
			'[data-testid="launchpad-more-menu-panel"] [data-testid="more-menu-footer"]',
		)
		await expect(footer).toBeVisible()
		await expect(footer).toContainText('Powered by')
		for (const href of ['https://sendent.com', 'https://conduction.nl']) {
			await expect(footer.locator(`a[href="${href}"]`)).toHaveAttribute(
				'rel',
				'noopener noreferrer',
			)
			await expect(footer.locator(`a[href="${href}"]`)).toHaveAttribute(
				'target',
				'_blank',
			)
		}
		const group = page.locator(
			'[data-testid="launchpad-more-menu-group-this-dashboard"]',
		)
		await expect(
			group.locator('[data-testid="launchpad-more-menu-item-download"]'),
		).toBeVisible()
		const ids = await group
			.locator('.lp-more-menu__item')
			.evaluateAll((els) => els.map((el) => el.getAttribute('data-testid')))
		const at = (id: string) => ids.indexOf(`launchpad-more-menu-item-${id}`)
		expect(at('download')).toBeGreaterThan(at('duplicate'))
		expect(at('download')).toBeLessThan(at('set-default'))
	} finally {
		await context.close()
	}
})

// @e2e dashboards::no-download-in-the-header
test('the header shows no Download button; This dashboard in More lists Download (REQ-DPD-003)', async ({
	browser,
}) => {
	const { context, page } = await memberSession(browser)
	try {
		await expect(page.locator(MORE_MENU)).toBeVisible({ timeout: 30_000 })
		// Nothing outside the More menu offers a download.
		await expect(page.getByRole('button', { name: /download/i })).toHaveCount(0)
		await expect(page.getByRole('link', { name: /download/i })).toHaveCount(0)
		await expect(page.locator('[data-testid*="download"]:visible')).toHaveCount(
			0,
		)

		await openMore(page)
		const group = page.locator(
			'[data-testid="launchpad-more-menu-group-this-dashboard"]',
		)
		const download = group.locator(
			'[data-testid="launchpad-more-menu-item-download"]',
		)
		await expect(download).toBeVisible()
		await expect(download).toContainText(/Download/)
		// The only download control on the page is the one in This dashboard.
		await expect(page.locator('[data-testid*="download"]:visible')).toHaveCount(
			1,
		)
	} finally {
		await context.close()
	}
})

test('a long dashboard title is cut off with an ellipsis, no horizontal scroll (review item 27)', async ({
	browser,
}) => {
	const long = `A very long dashboard title that does not fit the More menu at all, not even close ${RUN}`
	const created = await (member as Principal).api.post(`${API}/dashboard`, {
		data: { name: long },
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	const body = await created.json()
	const dash = body.dashboard ?? body.data?.dashboard ?? body
	const { context, page } = await memberSession(browser)
	try {
		await openMore(page)
		await page.locator(UNFOLD).click()
		await expect(page.locator(TITLE)).toHaveText('All dashboards')
		const item = page.locator(
			`[data-testid="launchpad-more-menu-item-dashboard-${dash.id}"]`,
		)
		await expect(item).toBeVisible()
		await expect(item).toHaveAttribute('title', long)
		await expect(item).toHaveAccessibleName(new RegExp(`^${long}`))
		const label = item.locator('.lp-more-menu__label')
		expect(await label.evaluate((el) => getComputedStyle(el).textOverflow)).toBe(
			'ellipsis',
		)
		expect(
			await label.evaluate((el) => el.scrollWidth > el.clientWidth),
			'the title is cut off',
		).toBe(true)
		for (const selector of ['[data-testid="launchpad-more-menu-panel"]', LIST]) {
			const sizes = await page.locator(selector).evaluate((el) => ({
				scroll: el.scrollWidth,
				client: el.clientWidth,
			}))
			expect(sizes.scroll, `${selector} scrolls sideways`).toBeLessThanOrEqual(
				sizes.client,
			)
		}
	} finally {
		await context.close()
		await (member as Principal).api.delete(`${API}/dashboard/${dash.id}`)
	}
})

test('in All dashboards a long title ends in an ellipsis and its star stays fully inside the menu (review item 49)', async ({
	browser,
}) => {
	const long = `My copy of Demo drill-down: 50.000 meldingen, a title far too long for the menu ${RUN}`
	const created = await (member as Principal).api.post(`${API}/dashboard`, {
		data: { name: long },
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	const body = await created.json()
	const dash = body.dashboard ?? body.data?.dashboard ?? body
	const { context, page } = await memberSession(browser)
	try {
		await openMore(page)
		await page.locator(UNFOLD).click()
		await expect(page.locator(TITLE)).toHaveText('All dashboards')
		const item = page.locator(
			`[data-testid="launchpad-more-menu-item-dashboard-${dash.id}"]`,
		)
		await item.scrollIntoViewIfNeeded()
		await expect(item).toHaveAttribute('title', long)
		const label = item.locator('.lp-more-menu__label')
		expect(
			await label.evaluate((el) => el.scrollWidth > el.clientWidth),
			'the title ends in an ellipsis',
		).toBe(true)

		const panel = await page
			.locator('[data-testid="launchpad-more-menu-panel"]')
			.boundingBox()
		const list = await page.locator(LIST).boundingBox()
		const rows = page.locator(`${LIST} .lp-more-menu__row`)
		for (let index = 0; index < (await rows.count()); index++) {
			const star = rows.nth(index).locator('.lp-more-menu__star')
			if ((await star.count()) === 0) {
				continue
			}
			const box = await star.boundingBox()
			expect(
				box!.width,
				'the star keeps its full width',
			).toBeGreaterThanOrEqual(31.5)
			expect(
				box!.x + box!.width,
				'the star is not clipped by the list',
			).toBeLessThanOrEqual(list!.x + list!.width + 0.5)
			expect(
				box!.x + box!.width,
				'the star is inside the menu',
			).toBeLessThanOrEqual(panel!.x + panel!.width + 0.5)
		}
	} finally {
		await context.close()
		await (member as Principal).api.delete(`${API}/dashboard/${dash.id}`)
	}
})

test('both Powered by logos load, folded and unfolded (review item 26)', async ({
	browser,
}) => {
	const { context, page } = await memberSession(browser)
	try {
		await openMore(page)
		// The theme shows one set: sendent, and Conduction's hex mark and wordmark (review item 48).
		const logos = page.locator(
			'[data-testid="launchpad-more-menu-panel"] [data-testid="more-menu-footer"] img:visible',
		)
		const loaded = async (): Promise<number[]> =>
			logos.evaluateAll((imgs) =>
				(imgs as HTMLImageElement[]).map((img) =>
					img.complete ? img.naturalWidth : 0,
				),
			)
		await expect(logos).toHaveCount(3)
		await expect
			.poll(loaded)
			.toEqual([expect.any(Number), expect.any(Number), expect.any(Number)])
		expect(
			(await loaded()).every((width) => width > 0),
			'folded: both logos load',
		).toBe(true)

		await page.locator(UNFOLD).click()
		await expect(page.locator(TITLE)).toHaveText('All dashboards')
		await expect
			.poll(async () => (await loaded()).every((width) => width > 0), {
				message: 'unfolded: both logos load',
			})
			.toBe(true)
		for (const box of await logos.evaluateAll((imgs) =>
			imgs.map((img) => img.getBoundingClientRect().width),
		)) {
			expect(box).toBeGreaterThan(0)
		}
	} finally {
		await context.close()
	}
})

/**
 * Open More's Settings group and list its item test ids.
 *
 * @param page the page.
 * @return the data-testid of every item in the group, in order.
 */
async function settingsGroupIds(page: Page): Promise<string[]> {
	await openMore(page)
	const panel = page.locator('[data-testid="launchpad-more-menu-panel"]')
	await panel.locator('[data-testid="launchpad-more-menu-settings"]').click()
	const group = panel.locator('[data-testid="launchpad-more-menu-group-settings"]')
	await expect(group).toBeVisible()
	return group
		.locator('.lp-more-menu__item')
		.evaluateAll((els) => els.map((el) => el.getAttribute('data-testid') ?? ''))
}

test('Settings lists Announcements after Admin settings for whoever may manage announcements, and not for a member (task 10)', async ({
	page,
	browser,
}) => {
	// The suite's admin may manage announcements.
	const ids = await settingsGroupIds(page)
	const at = (id: string) => ids.indexOf(`launchpad-more-menu-item-${id}`)
	expect(at('announcements-link')).toBeGreaterThan(-1)
	expect(at('announcements-link')).toBe(at('admin-settings-link') + 1)
	const link = page.locator(
		'[data-testid="launchpad-more-menu-item-announcements-link"]',
	)
	await expect(link).toHaveAttribute(
		'href',
		/\/settings\/admin\/launchpad#announcements$/,
	)

	const { context, page: memberPage } = await memberSession(browser)
	try {
		const memberIds = await settingsGroupIds(memberPage)
		expect(memberIds).not.toContain(
			'launchpad-more-menu-item-announcements-link',
		)
	} finally {
		await context.close()
	}
})
