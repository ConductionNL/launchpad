/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The card head's reported total, its note size and a header link's lead
 * text, read from the rendered dashboard: an object list with
 * `content.headerCount: true` draws its number of matching records right
 * after its title (the number is checked against what OpenRegister answers
 * for the same register and schema), a widget that reports no count draws no
 * number, a placement's header note renders at the 13px default, and a header
 * link's `lead` shows as text before the link.
 *
 * Gate-19 @e2e traceability:
 *   @e2e widgets::list-with-headercount
 *   @e2e widgets::no-count-reported
 *   @e2e widgets::default
 *   @e2e widgets::team-strip
 *
 * @spec openspec/specs/widgets/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, test } from '@playwright/test'
import {
	clearSeededWidgets,
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import { MORE_MENU } from './support/dashboardSwitcher.ts'
import { OBJECTS } from './support/filterBus.ts'
import { adminContext, API } from './support/principals.ts'

const STAMP = Date.now()

let admin: APIRequestContext
let dashboard: SeededDashboard | null = null

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)
test.use({ viewport: { width: 1600, height: 1000 } })

/**
 * Put one placement on the dashboard and give it its title.
 *
 * @param data the placement: widgetId, grid, customTitle, content.
 * @return the placement id.
 */
async function place(data: Record<string, unknown>): Promise<number> {
	const res = await admin.post(`${API}/dashboard/${dashboard!.id}/widgets`, {
		data,
	})
	expect(res.status(), await res.text()).toBeLessThan(300)
	const body = await res.json()
	const id = Number(
		(body.placement ?? body.data?.placement ?? body.data ?? body).id,
	)
	expect(id, JSON.stringify(body)).toBeTruthy()
	if (typeof data.customTitle === 'string') {
		const titled = await admin.put(`${API}/widgets/${id}`, {
			data: { customTitle: data.customTitle },
		})
		expect(titled.status(), await titled.text()).toBeLessThan(300)
	}
	return id
}

/**
 * Open the dashboard and wait for one card.
 *
 * @param page the page.
 * @param id the placement.
 * @return the card.
 */
async function openCard(page: Page, id: number): Promise<Locator> {
	await page.goto('about:blank')
	await page.goto('/index.php/apps/launchpad/')
	await expect(page.locator(MORE_MENU)).toBeVisible({ timeout: 60_000 })
	const card = page.getByTestId(`widget-placement-${id}`)
	await expect(card).toBeVisible({ timeout: 30_000 })
	return card
}

test.beforeAll(async () => {
	admin = await adminContext()
	dashboard = await seedActiveDashboard(admin, `E2E Kaarttelling ${STAMP}`)
	await clearSeededWidgets(admin, dashboard.id)
})

test.afterAll(async () => {
	await removeSeededDashboard(admin, dashboard).catch(() => undefined)
	await admin.dispose()
})

// @e2e widgets::list-with-headercount
// @e2e widgets::no-count-reported
test('an object list with headerCount shows its number of records right after its title; a widget without a count shows none', async ({
	page,
}) => {
	const list = await place({
		widgetId: 'object-list',
		gridX: 0,
		gridY: 1,
		gridWidth: 6,
		gridHeight: 6,
		customTitle: 'Termijnen in gevaar',
		content: {
			register: 'launchpad',
			schema: 'dashboard',
			columns: [{ key: 'title', label: 'Title' }],
			headerCount: true,
		},
	})
	const plain = await place({
		widgetId: 'announcements',
		gridX: 6,
		gridY: 1,
		gridWidth: 6,
		gridHeight: 6,
		customTitle: 'Mededelingen',
		content: {},
	})
	// What OpenRegister holds for the list's register and schema (this
	// spec's own dashboard is one of them, so it is never zero).
	const total = await admin.get(`${OBJECTS}/dashboard?_limit=1`)
	expect(total.status(), await total.text()).toBe(200)
	const body = await total.json()
	const expected = Number(body.total ?? body.results?.length)
	expect(expected).toBeGreaterThan(0)

	const card = await openCard(page, list)
	const count = card.getByTestId('widget-head-count')
	await expect(count).toHaveText(String(expected), { timeout: 30_000 })
	const title = card.getByText('Termijnen in gevaar', { exact: true }).first()
	const tBox = (await title.boundingBox())!
	const cBox = (await count.boundingBox())!
	expect(cBox.x, 'right after the title').toBeGreaterThan(tBox.x + tBox.width - 1)
	expect(
		cBox.x - (tBox.x + tBox.width),
		'next to it, not at the far end',
	).toBeLessThan(40)

	const other = page.getByTestId(`widget-placement-${plain}`)
	await expect(
		other.getByText('Mededelingen', { exact: true }).first(),
	).toBeVisible()
	await expect(other.getByTestId('widget-head-count')).toHaveCount(0)
	await admin.delete(`${API}/widgets/${list}`)
	await admin.delete(`${API}/widgets/${plain}`)
})

// @e2e widgets::default
// @e2e widgets::team-strip
test("a header note renders at 13px by default, and a header link's lead shows as text before the link", async ({
	page,
}) => {
	const id = await place({
		widgetId: 'announcements',
		gridX: 0,
		gridY: 1,
		gridWidth: 12,
		gridHeight: 4,
		customTitle: 'Team',
		content: {
			headerNote: "11 collega's",
			headerLink: {
				label: 'weekstart om 09:30 in kamer 3.08',
				href: '/index.php/apps/calendar/',
				placement: 'header',
				lead: 'Ruud Hofstede is teamleider · ',
			},
		},
	})
	const card = await openCard(page, id)
	const note = card.getByTestId('widget-head-note')
	await expect(note).toHaveText("11 collega's")
	expect(await note.evaluate((el) => getComputedStyle(el).fontSize)).toBe('13px')

	const link = card.getByRole('link', { name: 'weekstart om 09:30 in kamer 3.08' })
	await expect(link).toBeVisible()
	const lead = card.getByText('Ruud Hofstede is teamleider ·')
	await expect(lead).toBeVisible()
	expect(
		await lead.evaluate((el) => el.closest('a') === null),
		'the lead is text, not part of the link',
	).toBe(true)
	const lBox = (await lead.boundingBox())!
	const kBox = (await link.boundingBox())!
	expect(lBox.x + lBox.width, 'before the link').toBeLessThanOrEqual(kBox.x + 1)
	expect(
		Math.abs(lBox.y + lBox.height / 2 - (kBox.y + kBox.height / 2)),
		"on the link's line",
	).toBeLessThan(8)
	await admin.delete(`${API}/widgets/${id}`)
})
