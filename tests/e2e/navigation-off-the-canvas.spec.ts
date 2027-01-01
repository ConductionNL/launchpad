/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The navigation off the dashboard canvas (runtime-shell REQ-SHELL-009,
 * REQ-SHELL-020). The canvas renders no navigation panel and carries its
 * destinations in the workspace's More menu; every other page of the app
 * renders the standard app navigation with the active entry, no More and no
 * end padding for one.
 *
 * @e2e openspec/changes/archive/2026-12-04-standard-navigation-on-app-pages/specs/runtime-shell/spec.md
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { readFileSync } from 'fs'
import path from 'path'
import {
	deprovisionUser,
	loginAs,
	provisionThrowawayUser,
} from './fixtures/secondary-user.ts'
import { openSettingsGroup } from './support/dashboardSwitcher.ts'

let member: { username: string; password: string } | null = null

test.setTimeout(180_000)

test.beforeAll(async () => {
	member = await provisionThrowawayUser('e2e-navoff')
})

test.afterAll(async () => {
	if (member !== null) {
		await deprovisionUser(member.username)
	}
})

/** The navigation's destinations a member must find in More on the canvas. */
const DESTINATIONS = [
	'Documentation',
	'StoreMenu',
	'ReportsMenu',
	'FlowsMenu',
	'FeaturesRoadmapMenu',
]

/** The app's pages off the canvas and the entry each marks active. */
const APP_PAGES: Array<[string, string]> = [
	['store', 'StoreMenu'],
	['reports', 'ReportsMenu'],
	['reports/dashboards', 'ReportsMenu'],
	['flows', 'FlowsMenu'],
	['features-roadmap', 'FeaturesRoadmapMenu'],
]

/**
 * Whether Marketplace sits in the Settings foldout. Task 1.3 of the change
 * moves `StoreMenu` from the footer to `settings`; it waits on a decision
 * (hydra gate-107 / ADR-114 Decision 4 keep Store in the footer), so the
 * spec reads the section from the manifest the app ships instead of assuming
 * either place. Once 1.3 lands the assertions below are the change's.
 */
const STORE_IN_FOLDOUT = (
	JSON.parse(
		readFileSync(path.resolve(__dirname, '../../src/manifest.json'), 'utf8'),
	).menu as Array<{ id: string; section?: string }>
).some((entry) => entry.id === 'StoreMenu' && entry.section === 'settings')

/** The entries that sit in the Settings foldout. */
const IN_FOLDOUT = [
	...(STORE_IN_FOLDOUT ? ['StoreMenu'] : []),
	'admin-templates',
	'ReportsMenu',
	'FlowsMenu',
]

async function expectNoPanel(page: Page): Promise<void> {
	await expect(page.locator('[data-testid="cn-nav"]')).toHaveCount(0)
	await expect(page.locator('#app-navigation-vue')).toHaveCount(0)
	const contentBox = await page.locator('#app-content-vue').boundingBox()
	expect(contentBox?.x ?? 999).toBeLessThan(40)
	const viewport = page.viewportSize()
	expect(viewport, 'the page has a viewport').not.toBeNull()
	expect(contentBox?.width ?? 0).toBeGreaterThan(viewport!.width - 80)
}

/**
 * Whether a navigation entry is drawn as the active one.
 *
 * @param entry The `cn-nav-entry-<id>` element.
 * @return True when it, or its link, carries the active state.
 */
async function isActiveEntry(entry: Locator): Promise<boolean> {
	return entry.evaluate((el) => {
		const marked = (node: Element) =>
			node.classList.contains('active')
			|| node.classList.contains('app-navigation-entry--active')
			|| node.getAttribute('aria-current') === 'page'
		return marked(el) || Array.from(el.querySelectorAll('*')).some(marked)
	})
}

async function expectNavigation(page: Page, activeId: string): Promise<void> {
	const nav = page.locator('[data-testid="cn-nav"]')
	await expect(nav, 'the app navigation is rendered').toBeVisible({
		timeout: 30_000,
	})
	// No floating More and no end padding reserved for it.
	await expect(page.locator('[data-testid="launchpad-page-menu"]')).toHaveCount(0)
	await expect(
		page.locator('#app-content-vue [data-testid="launchpad-more-menu-trigger"]'),
	).toHaveCount(0)
	const padding = await page
		.locator('#app-content-vue')
		.evaluate((el) => getComputedStyle(el).paddingInlineEnd)
	expect(parseFloat(padding), 'no end padding for a More button').toBeLessThan(40)
	if (IN_FOLDOUT.includes(activeId)) {
		// REQ-SHELL-020: the foldout is open on load when the active entry sits in it.
		await expect(
			nav
				.locator('[data-testid="cn-nav-settings"] [aria-expanded="true"]')
				.first(),
		).toBeVisible()
	}
	const active = nav.locator(`[data-testid="cn-nav-entry-${activeId}"]`)
	await expect(active).toBeVisible()
	expect(await isActiveEntry(active), `${activeId} is the active entry`).toBe(true)
	for (const other of [...DESTINATIONS, 'dashboards'].filter(
		(id) => id !== activeId && id !== 'Documentation',
	)) {
		const entry = nav.locator(`[data-testid="cn-nav-entry-${other}"]`)
		if ((await entry.count()) > 0 && (await entry.isVisible())) {
			expect(
				await isActiveEntry(entry),
				`${other} is not active on this page`,
			).toBe(false)
		}
	}
}

// @e2e runtime-shell::no-route-renders-the-panel
// @e2e runtime-shell::the-dashboard-view-carries-its-destinations-in-more
// @e2e runtime-shell::no-destination-is-lost
// @e2e runtime-shell::more-stays-on-the-canvas
test('the dashboard canvas has no panel and every destination in More', async ({
	browser,
}) => {
	const { context, page } = await loginAs(
		browser,
		member!.username,
		member!.password,
	)
	try {
		await page.goto('/index.php/apps/launchpad/')
		const more = page.locator('[data-testid="launchpad-more-menu"]')
		await expect(more).toBeVisible({ timeout: 30_000 })
		await expectNoPanel(page)
		await more.locator('[data-testid="launchpad-more-menu-trigger"]').click()
		await expect(
			page.locator('[data-testid="launchpad-more-menu-panel"]'),
		).toBeVisible()
		await openSettingsGroup(page)
		for (const id of DESTINATIONS) {
			await expect(
				page.locator(`[data-testid="launchpad-more-menu-item-${id}"]`),
				`${id} is not in More`,
			).toBeVisible()
		}
		// The dashboards are in More's column. Its More/Less toggle only shows
		// when the folded column leaves dashboards out (#3442,
		// more-menu-nothing-hidden.spec.ts), which depends on how many
		// dashboards the instance holds, so it is not asserted here.
		await expect(
			page.locator('[data-testid="launchpad-more-menu-dashboard-list"]'),
		).toBeVisible()
		await expect(
			page.locator(
				'[data-testid="launchpad-more-menu-item-personal-settings"]',
			),
		).toBeVisible()
		await expect(
			page.locator(
				'[data-testid="launchpad-more-menu-item-admin-settings-link"]',
			),
		).toHaveCount(0)
	} finally {
		await context.close()
	}
})

// @e2e runtime-shell::no-route-renders-the-panel
// @e2e runtime-shell::another-page-carries-more-at-its-top
// @e2e runtime-shell::the-marketplace-shows-the-navigation
test('every app page off the canvas renders the navigation with its active entry and no More', async ({
	browser,
}) => {
	const { context, page } = await loginAs(
		browser,
		member!.username,
		member!.password,
	)
	try {
		for (const [route, activeId] of APP_PAGES) {
			await page.goto(`/index.php/apps/launchpad/${route}`)
			await expectNavigation(page, activeId)
		}
	} finally {
		await context.close()
	}
})

// @e2e runtime-shell::the-marketplace-shows-the-navigation
test("the Marketplace navigation: Dashboards in main, Documentation and Features & roadmap in the footer, a member's Settings", async ({
	browser,
}) => {
	const { context, page } = await loginAs(
		browser,
		member!.username,
		member!.password,
	)
	try {
		await page.goto('/index.php/apps/launchpad/store')
		const nav = page.locator('[data-testid="cn-nav"]')
		await expectNavigation(page, 'StoreMenu')
		// The main list is CnAppNav's `ul.app-navigation__list`; the footer
		// list carries `cn-app-nav__footer-list` and the foldout its own list.
		const main = await nav
			.locator('ul.app-navigation__list [data-testid^="cn-nav-entry-"]')
			.evaluateAll((els) => els.map((el) => el.getAttribute('data-testid')))
		expect(main).toEqual(['cn-nav-entry-dashboards'])
		const footer = await nav
			.locator('.cn-app-nav__footer-list [data-testid^="cn-nav-entry-"]')
			.evaluateAll((els) => els.map((el) => el.getAttribute('data-testid')))
		expect(footer).toEqual(
			STORE_IN_FOLDOUT
				? ['cn-nav-entry-Documentation', 'cn-nav-entry-FeaturesRoadmapMenu']
				: [
						'cn-nav-entry-Documentation',
						'cn-nav-entry-StoreMenu',
						'cn-nav-entry-FeaturesRoadmapMenu',
					],
		)
		const settings = nav.locator('[data-testid="cn-nav-settings"]')
		if (!STORE_IN_FOLDOUT) {
			// Marketplace is not in the foldout, so it does not open on load.
			await settings.locator('[aria-expanded="false"]').first().click()
		}
		await expect(
			settings.locator('[data-testid="cn-nav-personal-settings"]'),
		).toBeVisible()
		const foldout = await settings
			.locator('[data-testid^="cn-nav-entry-"]')
			.evaluateAll((els) => els.map((el) => el.getAttribute('data-testid')))
		const memberFoldout = [
			...(STORE_IN_FOLDOUT ? ['cn-nav-entry-StoreMenu'] : []),
			'cn-nav-entry-ReportsMenu',
			'cn-nav-entry-FlowsMenu',
		]
		expect(foldout.slice(0, memberFoldout.length)).toEqual(memberFoldout)
		await expect(
			settings.locator('[data-testid="cn-nav-admin-settings"]'),
		).toHaveCount(0)
		await expect(
			settings.locator('[data-testid="cn-nav-entry-admin-templates"]'),
		).toHaveCount(0)
	} finally {
		await context.close()
	}
})

// @e2e runtime-shell::a-flow-keeps-flows-active
test('a flow keeps Flows active, with the foldout open', async ({ page }) => {
	await page.goto('/index.php/apps/launchpad/flows')
	await expectNavigation(page, 'FlowsMenu')
	// A flow id that does not exist still renders the flow page's chrome.
	await page.goto('/index.php/apps/launchpad/flows/e2e-no-such-flow')
	await expectNavigation(page, 'FlowsMenu')
})

// @e2e runtime-shell::an-administrator-sees-the-admin-links
test('an administrator sees the admin links in the foldout, in order, with Reports active', async ({
	page,
}) => {
	await page.goto('/index.php/apps/launchpad/reports/dashboards')
	await expectNavigation(page, 'ReportsMenu')
	const settings = page.locator(
		'[data-testid="cn-nav"] [data-testid="cn-nav-settings"]',
	)
	const ids = await settings
		.locator('[data-testid^="cn-nav-"]')
		.evaluateAll((els) => els.map((el) => el.getAttribute('data-testid') ?? ''))
	const order = [
		'cn-nav-personal-settings',
		'cn-nav-admin-settings',
		...(STORE_IN_FOLDOUT ? ['cn-nav-entry-StoreMenu'] : []),
		'cn-nav-entry-admin-templates',
		'cn-nav-entry-ReportsMenu',
		'cn-nav-entry-FlowsMenu',
	]
	const at = order.map((id) => ids.indexOf(id))
	expect(
		at.every((i) => i >= 0),
		`all of ${order.join(', ')} in ${ids.join(', ')}`,
	).toBe(true)
	expect([...at].sort((a, b) => a - b)).toEqual(at)
	const admin = settings.locator('[data-testid="cn-nav-admin-settings"] a').first()
	await expect(admin).toHaveAttribute('href', /\/settings\/admin\/launchpad/)
	await expect(admin).toHaveAttribute('target', '_blank')
})

// @e2e runtime-shell::dashboards-leads-back-to-the-canvas
test('Dashboards in the navigation leads back to the canvas, without the navigation and with More', async ({
	browser,
}) => {
	const { context, page } = await loginAs(
		browser,
		member!.username,
		member!.password,
	)
	try {
		await page.goto('/index.php/apps/launchpad/features-roadmap')
		await expectNavigation(page, 'FeaturesRoadmapMenu')
		await page
			.locator('[data-testid="cn-nav-entry-dashboards"] a')
			.first()
			.click()
		await expect(
			page.locator('[data-testid="launchpad-more-menu"]'),
		).toBeVisible({ timeout: 30_000 })
		await expectNoPanel(page)
	} finally {
		await context.close()
	}
})

// @e2e runtime-shell::no-route-renders-the-panel
test("the admin page lives in Nextcloud's settings and renders no launchpad navigation", async ({
	page,
}) => {
	await page.goto('/index.php/settings/admin/launchpad#templates')
	await expect(
		page.locator('#app-navigation, #app-navigation-vue').first(),
	).toBeVisible({ timeout: 30_000 })
	await expect(page.locator('[data-testid="cn-nav"]')).toHaveCount(0)
	await expect(page.locator('[data-testid="launchpad-page-menu"]')).toHaveCount(0)
})
