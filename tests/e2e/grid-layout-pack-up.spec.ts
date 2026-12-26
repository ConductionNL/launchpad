/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Cards that keep their content's height pack upward in view mode
 * (grid-layout, "Cards that keep their content's height pack upward" and
 * "A card can start below every card of the rows above it"): the second row
 * closes up under the tallest first-row card, a card with `clear` starts
 * level with its row, and a dashboard without `sizeToContent` keeps every card
 * on its authored row.
 *
 * A throwaway account builds two dashboards of six text cards each (three on
 * grid row 0, three on grid row 6, six rows tall) and reads the rendered tops.
 *
 * Gate-19 @e2e traceability:
 *   @e2e grid-layout::the-kcc-pages-second-row-closes-up
 *   @e2e grid-layout::a-second-row-starts-level
 *   @e2e grid-layout::a-dashboard-without-size-to-content-cards
 *   @e2e grid-layout::other-dashboards-are-unchanged
 *
 * @spec openspec/specs/grid-layout/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	deprovisionUser,
	loginAs,
	provisionThrowawayUser,
} from './fixtures/secondary-user.ts'
import { contextFor } from './support/principals.ts'

const ADMIN = {
	user: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	pass: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const API = '/index.php/apps/launchpad/api'
const AUTHORED_ROWS = 6
const STEP = 68 // one grid row: a 60px cell and the 8px gap

type Account = { username: string; password: string }
type Box = { id: string; row: number; top: number; bottom: number }

let account: Account | null = null
let dashboardId = 0

/**
 * An API context as the administrator, or as the given account.
 *
 * @param who the account; the administrator when omitted.
 * @return the context; the caller disposes it.
 */
async function apiAs(who?: Account): Promise<APIRequestContext> {
	return contextFor(who?.username ?? ADMIN.user, who?.password ?? ADMIN.pass)
}

/**
 * Replace the dashboard's cards with two rows of three text cards.
 *
 * @param extra the content the cards share.
 * @param secondRow the content only the second row's cards carry.
 */
async function placeRows(
	extra: Record<string, unknown>,
	secondRow: Record<string, unknown>,
): Promise<void> {
	const api = await apiAs(account!)
	try {
		const current = await api.get(`${API}/dashboard/${dashboardId}`)
		const body = await current.json()
		for (const placement of body.placements ?? body.data?.placements ?? []) {
			if (placement.widgetId !== 'title') {
				await api.delete(`${API}/widgets/${placement.id}`)
			}
		}
		for (const gridY of [2, 2 + AUTHORED_ROWS]) {
			for (const gridX of [0, 4, 8]) {
				const widget = await api.post(
					`${API}/dashboard/${dashboardId}/widgets`,
					{
						data: {
							widgetId: 'text',
							gridX,
							gridY,
							gridWidth: 4,
							gridHeight: AUTHORED_ROWS,
							content: {
								text: `Card ${gridX}/${gridY}`,
								contentMode: 'markdown',
								...extra,
								...(gridY > 2 ? secondRow : {}),
							},
						},
					},
				)
				expect(widget.status(), await widget.text()).toBeLessThan(300)
			}
		}
	} finally {
		await api.dispose()
	}
}

/**
 * The rendered boxes of the text cards, with the authored row they sit on.
 *
 * @param page the page.
 * @return the boxes, first row then second row.
 */
async function cards(page: Page): Promise<Box[]> {
	await page.goto('/index.php/apps/launchpad')
	const items = page.locator(
		'.grid-stack > .grid-stack-item:has(.launchpad-widget[data-widget-id="text"])',
	)
	await expect(items).toHaveCount(6, { timeout: 60_000 })
	await expect(items.nth(5).locator('.launchpad-widget')).toBeVisible()
	await page.waitForTimeout(1500) // the grid packs after the first measure
	const boxes: Box[] = []
	for (let i = 0; i < 6; i++) {
		const node = items.nth(i)
		const box = (await node.boundingBox())!
		boxes.push({
			id: String(await node.getAttribute('gs-id')),
			row: Number(await node.getAttribute('gs-y')),
			top: box.y,
			bottom: box.y + box.height,
		})
	}
	return boxes.sort((a, b) => a.top - b.top || a.id.localeCompare(b.id))
}

test.beforeAll(async () => {
	const admin = await apiAs()
	try {
		const enable = await admin.put(`${API}/admin/settings`, {
			data: { allowUserDash: true },
		})
		expect(enable.status(), await enable.text()).toBeLessThan(300)
	} finally {
		await admin.dispose()
	}
	account = await provisionThrowawayUser('e2e-packup')
	const api = await apiAs(account)
	try {
		const created = await api.post(`${API}/dashboard`, {
			data: { name: 'E2E pack up', widgets: 'none' },
		})
		expect(created.status(), await created.text()).toBeLessThan(300)
		const body = await created.json()
		const dash = body.dashboard ?? body.data?.dashboard ?? body
		dashboardId = Number(dash.id)
		const activate = await api.post(`${API}/dashboard/${dash.id}/activate`)
		expect(activate.status(), await activate.text()).toBeLessThan(300)
		const preference = await api.post(`${API}/dashboards/default`, {
			data: { uuid: dash.uuid },
		})
		expect(preference.status(), await preference.text()).toBeLessThan(300)
	} finally {
		await api.dispose()
	}
})

test.afterAll(async () => {
	if (account) {
		await deprovisionUser(account.username)
	}
})

// @e2e grid-layout::a-dashboard-without-size-to-content-cards
// @e2e grid-layout::other-dashboards-are-unchanged
test('without sizeToContent every card stays on its authored row', async ({
	browser,
}) => {
	await placeRows({}, {})
	const { context, page } = await loginAs(
		browser,
		account!.username,
		account!.password,
	)
	try {
		const boxes = await cards(page)
		const first = boxes.slice(0, 3)
		const second = boxes.slice(3)
		expect(first.map((b) => b.row)).toEqual([2, 2, 2])
		expect(second.map((b) => b.row)).toEqual([
			2 + AUTHORED_ROWS,
			2 + AUTHORED_ROWS,
			2 + AUTHORED_ROWS,
		])
		for (const card of second) {
			expect(
				Math.abs(card.top - first[0].top - AUTHORED_ROWS * STEP),
				'the second row sits its authored rows lower',
			).toBeLessThanOrEqual(2)
		}
	} finally {
		await context.close()
	}
})

// @e2e grid-layout::the-kcc-pages-second-row-closes-up
test('size-to-content cards pack the second row up under the tallest first-row card', async ({
	browser,
}) => {
	await placeRows({ sizeToContent: true }, {})
	const { context, page } = await loginAs(
		browser,
		account!.username,
		account!.password,
	)
	try {
		const boxes = await cards(page)
		const first = boxes.slice(0, 3)
		const second = boxes.slice(3)
		const tallestBottom = Math.max(...first.map((b) => b.bottom))
		const authoredTop = first[0].top + AUTHORED_ROWS * STEP
		for (const card of second) {
			// The grid's margin sits inside each item, so the items abut: one grid gap shows between the cards.
			expect(
				Math.abs(card.top - tallestBottom),
				'directly under the tallest first-row card',
			).toBeLessThanOrEqual(2)
			expect(card.top, 'closed up from its authored row').toBeLessThan(
				authoredTop - 10,
			)
		}
	} finally {
		await context.close()
	}
})

// @e2e grid-layout::a-second-row-starts-level
test('cards with clear start level, below every card of the rows above', async ({
	browser,
}) => {
	await placeRows({ sizeToContent: true }, { clear: true })
	const { context, page } = await loginAs(
		browser,
		account!.username,
		account!.password,
	)
	try {
		const boxes = await cards(page)
		const first = boxes.slice(0, 3)
		const second = boxes.slice(3)
		const tallestBottom = Math.max(...first.map((b) => b.bottom))
		for (const card of second) {
			expect(
				Math.abs(card.top - second[0].top),
				'the second row starts level',
			).toBeLessThanOrEqual(1)
			expect(
				card.top,
				'it starts below every first-row card',
			).toBeGreaterThanOrEqual(tallestBottom - 1)
		}
	} finally {
		await context.close()
	}
})
