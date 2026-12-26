/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin settings page (`/settings/admin/launchpad`) shows the twelve
 * tabs the Beheer boards draw (admin-page-in-nextcloud-settings, REQ-ADM-032): Embeds and Search shortcuts are cards of
 * General, Communities a section of Group dashboards, App catalogue a
 * section of Controls; an old tab fragment opens the tab that holds it, on
 * that section, with the embed form's pre-selection kept. Runs as the admin
 * (the project's storage state).
 *
 * @e2e openspec/changes/archive/2026-11-28-admin-page-in-nextcloud-settings/specs/admin-settings/spec.md
 *   @e2e admin-settings::the-security-tab-by-its-link
 *   @e2e admin-settings::a-folded-tab-opens-its-section
 */

import { expect, test } from '@playwright/test'
import { adminTab } from './support/adminTab.ts'
import { appValue, runOcc } from './support/occ.ts'

const MIGRATED_KEY = 'org_navigation_migrated'

const ADMIN_PAGE = '/index.php/settings/admin/launchpad'

const DRAWN = [
	'general',
	'announcements',
	'templates',
	'roles-permissions',
	'sharing',
	'security',
	'kiosk',
	'versions-analytics',
	'controls',
	'demo-data',
	'group-dashboards',
	'detail-fields',
	'profile-fields',
]

test.describe('REQ-ADM-032 the administration shows the twelve drawn tabs', () => {
	// @e2e admin-settings::the-tab-strip-as-drawn
	test('the tab strip shows the drawn tabs, General holds Search shortcuts and Security holds Embed tokens', async ({
		page,
	}) => {
		await page.setViewportSize({ width: 1440, height: 900 })
		await page.goto(`${ADMIN_PAGE}#general`)
		const strip = page.getByTestId('cn-admin-settings-tabs')
		await expect(strip).toBeVisible({ timeout: 60_000 })
		await expect(strip.getByRole('tab')).toHaveCount(DRAWN.length)
		for (const id of DRAWN) {
			await expect(adminTab(page, id), `tab ${id}`).toHaveCount(1)
		}
		await expect(strip.getByRole('tab').first()).toHaveText('General')
		await expect(strip.getByRole('tab').last()).toHaveText('Profile fields')

		await expect(
			page.locator(
				'[data-admin-section="search-shortcuts"] [data-testid="search-shortcuts-tab"]',
			),
		).toBeVisible()
		await expect(page.locator('[data-admin-section="embeds"]')).toHaveCount(0)
		await adminTab(page, 'security').click()
		await expect(
			page.locator('[data-admin-section="embeds"] [data-test="embeds-tab"]'),
		).toBeVisible({ timeout: 30_000 })
	})

	// @e2e admin-settings::an-old-address-opens-its-section
	test('an old tab address opens the tab that holds it, on that section', async ({
		page,
	}) => {
		const cases: Array<[string, string, string]> = [
			['app-catalogue', 'security', '[data-testid="app-catalogue-tab"]'],
			['communities', 'group-dashboards', '[data-testid="communities-tab"]'],
			['search-shortcuts', 'general', '[data-testid="search-shortcuts-tab"]'],
			['embeds', 'security', '[data-test="embeds-tab"]'],
		]
		for (const [former, host, content] of cases) {
			await page.goto(`${ADMIN_PAGE}#${former}`)
			await expect(page).toHaveURL(
				new RegExp(`/settings/admin/launchpad#${former}$`),
			)
			await expect(adminTab(page, host)).toHaveAttribute(
				'aria-selected',
				'true',
				{ timeout: 60_000 },
			)
			const section = page.locator(`[data-admin-section="${former}"]`)
			// The marker may sit on the content's own root (App catalogue) or on a wrapper.
			await expect(
				page.locator(
					`[data-admin-section="${former}"]${content}, [data-admin-section="${former}"] ${content}`,
				),
			).toBeVisible()
			await expect(section, `${former} is scrolled into view`).toBeInViewport()
		}

		// The former route address redirects to the same fragment.
		await page.goto('/index.php/apps/launchpad/admin/app-catalogue')
		await expect(page).toHaveURL(/\/settings\/admin\/launchpad#app-catalogue$/)
		await expect(adminTab(page, 'security')).toHaveAttribute(
			'aria-selected',
			'true',
			{ timeout: 60_000 },
		)
		await expect(
			page.locator('[data-admin-section="app-catalogue"]'),
		).toBeInViewport()
	})

	// @e2e admin-settings::no-orange-button-on-the-admin-page
	test('every tab opens by its fragment inside its tabpanel, without a buildiq control', async ({
		page,
	}) => {
		for (const id of DRAWN) {
			await page.goto(`${ADMIN_PAGE}#${id}`)
			await expect(adminTab(page, id), `tab ${id}`).toHaveAttribute(
				'aria-selected',
				'true',
				{ timeout: 60_000 },
			)
			await expect(
				page.getByRole('tabpanel').first(),
				`tabpanel of ${id}`,
			).toBeVisible()
			await expect(
				page.locator('a[href*="cn_edit"]'),
				`no edit link on ${id}`,
			).toHaveCount(0)
		}
	})

	// @e2e admin-settings::the-old-organisation-menu-address
	test('the old organisation menu address opens General and says where the menu went', async ({
		page,
	}) => {
		// The sentence names the dashboard a migration put the menu on, so an
		// instance that never had an organisation menu gets a recorded one
		// for the length of the test (OrgMenuMigration::CONFIG_KEY).
		const before = await appValue(MIGRATED_KEY)
		// Every instance has the start page (REQ-DWB-008); the admin may own no dashboard of their own.
		const list = await page.request.get(
			'/index.php/apps/launchpad/api/dashboards/visible',
			{ headers: { 'OCS-APIRequest': 'true' } },
		)
		const target = (await list.json()).items[0]
		expect(target, 'the admin sees a dashboard').toBeTruthy()
		await runOcc(
			'config:app:set',
			'launchpad',
			MIGRATED_KEY,
			`--value=${JSON.stringify({ dashboardUuid: target.uuid, placementIds: [] })}`,
		)
		// Nextcloud keeps app config in the web server's local cache (APCu) for
		// a few seconds, and an occ write cannot clear it there. Wait until the
		// former read answers with the recorded dashboard, so the page reads it too.
		await expect
			.poll(
				async () => {
					const gone = await page.request.get(
						'/index.php/apps/launchpad/api/admin/org-navigation',
						{ headers: { 'OCS-APIRequest': 'true' } },
					)
					return (await gone.json()).dashboardUuid
				},
				{ timeout: 15_000 },
			)
			.toBe(target.uuid)
		try {
			await page.goto(`${ADMIN_PAGE}#org-navigation`)
			await expect(adminTab(page, 'general')).toHaveAttribute(
				'aria-selected',
				'true',
				{ timeout: 60_000 },
			)
			await expect(
				page.getByRole('tab', { name: /Organisation menu/i }),
			).toHaveCount(0)
			const section = page.locator('[data-admin-section="org-navigation"]')
			await expect(section).toContainText(
				'The organisation menu is now the Menu widget',
			)
			await expect(
				section.getByTestId('admin-org-menu-moved-link'),
			).toHaveText(target.name)
		} finally {
			await (before === null
				? runOcc('config:app:delete', 'launchpad', MIGRATED_KEY)
				: runOcc(
						'config:app:set',
						'launchpad',
						MIGRATED_KEY,
						`--value=${before}`,
					))
		}
	})

	// @e2e admin-settings::a-link-into-the-embeds-keeps-its-pre-selection
	test('a link into the embeds keeps the dashboard pre-selection', async ({
		page,
	}) => {
		const query = new URLSearchParams({
			tab: 'embeds',
			embedType: 'dashboard',
			embedId: 'e2e-drawn-tabs-uuid',
			embedDashboard: '1',
		})
		await page.goto(`${ADMIN_PAGE}?${query}#embeds`)
		await expect(page).toHaveURL(
			(url) =>
				url.pathname.endsWith('/settings/admin/launchpad')
				&& url.hash === '#embeds'
				&& url.searchParams.get('embedType') === 'dashboard'
				&& url.searchParams.get('embedId') === 'e2e-drawn-tabs-uuid'
				&& url.searchParams.get('embedDashboard') === '1',
		)
		await expect(page.locator('[data-test="embed-token-form"]')).toBeVisible({
			timeout: 60_000,
		})
	})

	// @e2e admin-settings::the-security-tab-by-its-link
	test('the Security link opens the Security tab with its content inside its tabpanel', async ({
		page,
	}) => {
		await page.goto(`${ADMIN_PAGE}#security`)
		const tab = adminTab(page, 'security')
		await expect(tab).toHaveAttribute('aria-selected', 'true', {
			timeout: 60_000,
		})
		const panel = page.locator(
			`[role="tabpanel"]#${await tab.getAttribute('aria-controls')}`,
		)
		await expect(panel).toBeVisible()
		// Its cards, App catalogue and Embed tokens among them, sit inside that tabpanel.
		await expect(
			panel.locator('[data-testid="app-catalogue-tab"]'),
		).toBeVisible()
		await expect(
			panel.locator('[data-admin-section="embeds"] [data-test="embeds-tab"]'),
		).toBeVisible()
	})

	// @e2e admin-settings::a-folded-tab-opens-its-section
	test('#embeds opens Security at its Embed tokens card, and the strip has no Embeds tab', async ({
		page,
	}) => {
		await page.goto(`${ADMIN_PAGE}#embeds`)
		await expect(adminTab(page, 'security')).toHaveAttribute(
			'aria-selected',
			'true',
			{ timeout: 60_000 },
		)
		const section = page.locator('[data-admin-section="embeds"]')
		await expect(section.locator('[data-test="embeds-tab"]')).toBeVisible()
		await expect(section).toBeInViewport()
		const strip = page.getByTestId('cn-admin-settings-tabs')
		await expect(adminTab(page, 'embeds')).toHaveCount(0)
		await expect(strip.getByRole('tab', { name: /embed/i })).toHaveCount(0)
	})
})
