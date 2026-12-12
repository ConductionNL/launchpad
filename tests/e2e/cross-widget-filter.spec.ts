/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright end-to-end tests for the cross-widget filter bus
 * (drill-down-cross-widget-filter): the URL restore of Task 22, the reset of
 * Task 25 and the active-filters panel of Task 26.
 *
 * The filter state is set through the `f` URL parameter, the way a bookmark
 * restores it. The widget-click halves of these tasks are in
 * cross-widget-filter-clicks.spec.ts.
 *
 * Gate-19 @e2e traceability:
 *   @e2e cross-widget-filter::url-restores-in-a-fresh-browser
 *   @e2e cross-widget-filter::reset-keeps-only-the-pinned-clause
 *   @e2e cross-widget-filter::reset-on-empty-bus-changes-nothing
 *   @e2e cross-widget-filter::panel-shows-sources-and-removes-one
 *   @e2e cross-widget-filter::url-encodes-active-filter-state
 *   @e2e cross-widget-filter::reset-clears-non-pinned-clauses-keeps-pinned
 *   @e2e cross-widget-filter::reset-on-empty-bus-is-a-no-op
 *   @e2e cross-widget-filter::active-filters-panel-shows-all-clauses-with-source
 *   @e2e cross-widget-filter::malformed-url-parameter-does-not-crash
 *
 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/specs/cross-widget-filter/spec.md
 */

import type { Clause, SeededUser } from './support/filterBus.ts'

import { expect, test } from '@playwright/test'
import {
	chip,
	currentFilterParam,
	decodeFilterParam,
	filterParam,
	openFiltered,
	provisionUserWithDashboard,
	removeUser,
} from './support/filterBus.ts'

const PINNED: Clause = {
	dimension: 'provincieCode',
	operator: 'eq',
	value: 'PV26',
	source: 'userExplicit',
	pinned: true,
}

const FIVE: Clause[] = [
	PINNED,
	{ dimension: 'gemeenteCode', operator: 'eq', value: 'GM0355' },
	{ dimension: 'status', operator: 'in', value: ['open', 'in behandeling'] },
	{ dimension: 'jaar', operator: 'eq', value: 2026 },
	{ dimension: 'categorie', operator: 'notNull' },
]

let user: SeededUser | null = null

test.beforeAll(async () => {
	user = await provisionUserWithDashboard('e2e-cwf')
})

test.afterAll(async () => {
	await removeUser(user)
})

test.describe('cross-widget filter (REQ-CWF-003, REQ-CWF-006, REQ-CWF-007)', () => {
	// @e2e cross-widget-filter::url-restores-in-a-fresh-browser
	// @e2e cross-widget-filter::url-encodes-active-filter-state
	test('a filtered URL restores the same filters in a fresh browser context', async ({
		browser,
	}) => {
		// Two separate logins of a new account do not fit the default 60 s on a loaded box.
		test.setTimeout(120_000)
		const clauses: Clause[] = [
			{ dimension: 'gemeenteCode', operator: 'eq', value: 'GM0355' },
			{ dimension: 'status', operator: 'in', value: ['open'] },
		]
		const first = await openFiltered(browser, user!, clauses)
		let copied: string
		try {
			await expect(chip(first.page, 'gemeenteCode')).toContainText('GM0355')
			await expect(chip(first.page, 'status')).toContainText('open')
			copied = first.page.url()
			// The address holds both clauses in its f parameter.
			const value = currentFilterParam(first.page)
			expect(value).not.toBeNull()
			expect(decodeFilterParam(value!).map((c) => [c.d, c.v])).toEqual([
				['gemeenteCode', 'GM0355'],
				['status', ['open']],
			])
		} finally {
			await first.context.close()
		}

		// A second, separate login, the way an incognito window opens a bookmark.
		const second = await openFiltered(browser, user!)
		try {
			await second.page.goto(copied)
			await expect(chip(second.page, 'gemeenteCode')).toContainText('GM0355')
			await expect(chip(second.page, 'status')).toContainText('open')
		} finally {
			await second.context.close()
		}
	})

	// @e2e cross-widget-filter::reset-keeps-only-the-pinned-clause
	// @e2e cross-widget-filter::reset-clears-non-pinned-clauses-keeps-pinned
	test('Reset filters clears every non-pinned clause, keeps the pinned one and drops f', async ({
		browser,
	}) => {
		const { context, page } = await openFiltered(browser, user!, FIVE)
		try {
			const chips = page.locator('[data-testid="active-filters"] [data-dimension]')
			await expect(chips).toHaveCount(5)

			await page.getByRole('button', { name: 'Reset filters' }).click()

			await expect(chips).toHaveCount(1)
			await expect(chip(page, 'provincieCode')).toContainText('PV26')
			await expect(
				chip(page, 'provincieCode').locator('[data-testid="active-filter-lock"]'),
			).toBeVisible()
			// The URL sync rewrites `f` after its 500 ms debounce: only the pinned clause is left.
			await expect
				.poll(() => {
					const value = currentFilterParam(page)
					return value === null ? null : decodeFilterParam(value).map((c) => c.d)
				}, { timeout: 5_000 })
				.toEqual(['provincieCode'])
			// Nothing left to clear: the button is gone.
			await expect(page.getByRole('button', { name: 'Reset filters' })).toHaveCount(0)
		} finally {
			await context.close()
		}
	})

	// @e2e cross-widget-filter::reset-on-empty-bus-changes-nothing
	// @e2e cross-widget-filter::reset-on-empty-bus-is-a-no-op
	test('an unfiltered dashboard shows no panel, no reset and no f parameter', async ({
		browser,
	}) => {
		const { context, page } = await openFiltered(browser, user!)
		try {
			await expect(page.locator('[data-testid="active-filters"]')).toHaveCount(0)
			await expect(page.getByRole('button', { name: 'Reset filters' })).toHaveCount(0)
			await page.waitForTimeout(1_000)
			expect(currentFilterParam(page)).toBeNull()
		} finally {
			await context.close()
		}
	})

	// @e2e cross-widget-filter::panel-shows-sources-and-removes-one
	// @e2e cross-widget-filter::active-filters-panel-shows-all-clauses-with-source
	test('the panel marks each source, has no remove button on a pinned clause and removes one clause', async ({
		browser,
	}) => {
		const clauses: Clause[] = [
			{
				dimension: 'gemeenteCode',
				operator: 'eq',
				value: 'GM0355',
				source: 'widgetClick',
				sourceWidgetId: 'e2e-gemeente-chart',
			},
			{ dimension: 'status', operator: 'eq', value: 'open' },
			PINNED,
		]
		const { context, page } = await openFiltered(browser, user!, clauses)
		try {
			await expect(page.locator('[data-testid="active-filters"]')).toContainText(
				'Active filters',
			)
			// A restored clause carries no source note; the pinned one a lock and no remove button.
			await expect(chip(page, 'status').locator('[data-testid="active-filter-source"]')).toHaveCount(0)
			await expect(chip(page, 'status').locator('[data-testid="active-filter-remove"]')).toHaveCount(1)
			await expect(chip(page, 'provincieCode').locator('[data-testid="active-filter-lock"]')).toBeVisible()
			await expect(chip(page, 'provincieCode').locator('[data-testid="active-filter-remove"]')).toHaveCount(0)

			await chip(page, 'status').locator('[data-testid="active-filter-remove"]').click()

			await expect(chip(page, 'status')).toHaveCount(0)
			await expect(chip(page, 'provincieCode')).toHaveCount(1)
			await expect
				.poll(() => {
					const value = currentFilterParam(page)
					return value === null ? [] : decodeFilterParam(value).map((c) => c.d).sort()
				}, { timeout: 5_000 })
				.not.toContain('status')
		} finally {
			await context.close()
		}
	})

	// @e2e cross-widget-filter::malformed-url-parameter-does-not-crash
	test('a malformed f parameter opens the dashboard unfiltered, with one console warning and no toast', async ({
		browser,
	}) => {
		const { context, page } = await openFiltered(browser, user!)
		try {
			const warnings: string[] = []
			page.on('console', (message) => {
				if (message.text().includes('the filter in the URL could not be read')) {
					warnings.push(message.text())
				}
			})
			await page.goto('/index.php/apps/launchpad?f=not-json%25%25')
			await expect(page.locator('[data-testid="launchpad-more-menu"]')).toBeVisible({ timeout: 30_000 })
			await expect.poll(() => warnings.length, { timeout: 10_000 }).toBe(1)
			await expect(page.locator('[data-testid="active-filters"]')).toHaveCount(0)
			await expect(page.locator('.toastify')).toHaveCount(0)
			await page.waitForTimeout(1_000)
			expect(warnings).toHaveLength(1)
		} finally {
			await context.close()
		}
	})

	test('filterParam encodes clauses the way the dashboard reads them', () => {
		// Guard for the helper itself: short keys, base64url without padding.
		const value = filterParam([PINNED])
		expect(value).not.toMatch(/[+/=]/)
		expect(decodeFilterParam(value)).toEqual([
			{ d: 'provincieCode', o: 'eq', v: 'PV26', s: 'userExplicit', p: true },
		])
	})
})
