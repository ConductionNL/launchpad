/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Security tab clusters what reaches outside (admin-settings,
 * REQ-ADM-039): the cards Allowed websites, Services to discover, App
 * catalogue, Program and sign-on tiles, Embed tokens, Embed usage and Office
 * networks, in that order, each a card with an h2. General and Controls are
 * lighter for it: General holds Default settings, Launchpad as default app,
 * Custom CSS, Group-shared dashboards and Search shortcuts and none of the
 * moved cards; Controls holds no Embed usage, External image hosts or App
 * catalogue card. Runs as the admin (the project's storage state).
 *
 * Gate-19 @e2e traceability:
 *   @e2e admin-settings::everything-that-reaches-outside-is-on-one-tab
 *   @e2e admin-settings::general-and-controls-are-lighter
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { adminTab } from './support/adminTab.ts'

const ADMIN_PAGE = '/index.php/settings/admin/launchpad'

const SECURITY = [
	'Allowed websites',
	'Services to discover',
	'App catalogue',
	'Program and sign-on tiles',
	'Embed tokens',
	'Embed usage',
	'Office networks',
]

const GENERAL = [
	'Default settings',
	'Launchpad as default app',
	'Custom CSS',
	'Group-shared dashboards',
	'Search shortcuts',
]

const MOVED = [...SECURITY, 'External image hosts']

/**
 * Open an admin tab by its fragment and hand back its tabpanel.
 *
 * @param page the page.
 * @param id the tab id.
 * @return the tabpanel.
 */
async function openTab(page: Page, id: string): Promise<Locator> {
	await page.goto(`${ADMIN_PAGE}#${id}`)
	const tab = adminTab(page, id)
	await expect(tab).toHaveAttribute('aria-selected', 'true', { timeout: 60_000 })
	const panelId = await tab.getAttribute('aria-controls')
	return page.locator(`[id="${panelId}"]`)
}

/**
 * The h2 titles in a tabpanel, in document order, once the first expected one shows.
 *
 * @param panel the tabpanel.
 * @param first a title that must be there.
 * @return the titles.
 */
async function titles(panel: Locator, first: string): Promise<string[]> {
	await expect(
		panel.getByRole('heading', { level: 2, name: first, exact: true }),
	).toBeVisible({ timeout: 60_000 })
	return (await panel.locator('h2').allInnerTexts()).map((text) => text.trim())
}

test.describe('REQ-ADM-039 the Security tab clusters what reaches outside', () => {
	// @e2e admin-settings::everything-that-reaches-outside-is-on-one-tab
	test('the seven outside cards are on Security, in the drawn order, each with an h2', async ({
		page,
	}) => {
		const panel = await openTab(page, 'security')
		const shown = await titles(panel, SECURITY[0])
		const positions = SECURITY.map((title) => shown.indexOf(title))
		for (const [index, title] of SECURITY.entries()) {
			expect(
				positions[index],
				`${title} is on the Security tab (h2s: ${shown.join(' | ')})`,
			).toBeGreaterThanOrEqual(0)
		}
		expect(positions, 'in the drawn order').toEqual(
			[...positions].sort((a, b) => a - b),
		)
	})

	// @e2e admin-settings::general-and-controls-are-lighter
	test('General keeps its own cards and Controls none of the moved ones', async ({
		page,
	}) => {
		const general = await openTab(page, 'general')
		const onGeneral = await titles(general, GENERAL[0])
		for (const title of GENERAL) {
			expect(onGeneral, `General shows ${title}`).toContain(title)
		}
		for (const title of MOVED) {
			expect(onGeneral, `General has no ${title} card`).not.toContain(title)
		}

		const controls = await openTab(page, 'controls')
		const onControls = await titles(controls, 'Health')
		for (const title of [
			'Embed usage',
			'External image hosts',
			'App catalogue',
		]) {
			expect(onControls, `Controls has no ${title} card`).not.toContain(title)
		}
	})
})
