/*!
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The title widget's layout options, measured on the page in a browser:
 * the vertical offset of the centred block (in view mode), the inline inset,
 * the cell end trim a theme reads, and hiding the page's controls. Each
 * option is checked against the same placement without it, so the default
 * is proven too.
 *
 * Gate-19 @e2e traceability:
 *   @e2e dashboard-title-widget::offset-up
 *   @e2e dashboard-title-widget::a-placement-with-a-negative-offset
 *   @e2e dashboard-title-widget::a-placement-without-an-offset
 *   @e2e dashboard-title-widget::inset-set
 *   @e2e dashboard-title-widget::a-placement-with-a-trim
 *   @e2e dashboard-title-widget::a-placement-without-a-trim
 *   @e2e dashboard-title-widget::band-without-more
 *   @e2e dashboard-title-widget::default-unchanged
 *
 * @spec openspec/specs/dashboard-title-widget/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { MORE_MENU } from './support/dashboardSwitcher.ts'
import { adminContext, API } from './support/principals.ts'

const APP = '/index.php/apps/launchpad'
const STAMP = Date.now()
const TITLE =
	'.launchpad-grid-item [data-widget-id="title"] [data-testid="title-widget"]'

let admin: APIRequestContext
let dashboard: { id: number; slug: string } | null = null
let titleId = ''

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)
test.use({ viewport: { width: 1920, height: 1080 } })

/** Where the title's parts sit on the page. */
interface Measure {
	widget: { top: number; left: number; height: number } // left: the grid cell's edge
	heading: { left: number; centre: number }
	block: { centre: number }
	paddingTop: number
	paddingBottom: number
	trim: string
}

/**
 * Store the title's content and open the dashboard in view mode.
 *
 * @param page the admin page.
 * @param content the title placement's content.
 * @return the measurements.
 */
async function render(
	page: Page,
	content: Record<string, unknown>,
): Promise<Measure> {
	const set = await admin.put(`${API}/widgets/${titleId}`, { data: { content } })
	expect(set.status(), await set.text()).toBeLessThan(300)
	await page.goto('about:blank')
	await page.goto(`${APP}/${dashboard?.slug}`)
	const title = page.locator(TITLE)
	await expect(title).toHaveCount(1, { timeout: 30_000 })
	await expect(title.locator('[data-testid="title-widget-title"]')).toBeVisible()
	return title.evaluate((el) => {
		const box = (node: Element | null) =>
			node?.getBoundingClientRect() ?? new DOMRect()
		const widget = box(el)
		const heading = box(el.querySelector('[data-testid="title-widget-title"]'))
		const block = box(el.querySelector('.lp-title-widget__text'))
		const style = getComputedStyle(el)
		const item = el.closest('.grid-stack-item') as HTMLElement | null
		// The placement's edge is its grid cell (the gridstack item); its
		// content sits inside the grid's 8px margin.
		const cell = el.closest('.grid-stack-item')
		const cellLeft = cell ? cell.getBoundingClientRect().left : widget.left
		return {
			widget: { top: widget.top, left: cellLeft, height: widget.height },
			heading: {
				left: heading.left,
				centre: heading.top + heading.height / 2,
			},
			block: { centre: block.top + block.height / 2 },
			paddingTop: parseFloat(style.paddingTop),
			paddingBottom: parseFloat(style.paddingBottom),
			trim: item?.style.getPropertyValue('--lp-cell-end-trim').trim() ?? '',
		}
	})
}

test.beforeAll(async () => {
	admin = await adminContext()
	const name = `E2E Titelopties ${STAMP}`
	const created = await admin.post(`${API}/dashboard`, {
		data: { name, slug: name.toLowerCase().replace(/[^a-z0-9]+/g, '-') },
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	const body = await created.json()
	const dash = body.dashboard ?? body.data?.dashboard ?? body
	dashboard = { id: Number(dash.id), slug: String(dash.slug) }
	const detail = await admin.get(`${API}/dashboard/${dashboard.id}`)
	const placements = ((await detail.json()).placements ?? []) as Array<{
		id: number
		widgetId: string
	}>
	const title = placements.find((p) => p.widgetId === 'title')
	expect(title, 'the dashboard has its title widget').toBeDefined()
	titleId = String(title?.id)
})

test.afterAll(async () => {
	if (dashboard !== null) {
		await admin.delete(`${API}/dashboard/${dashboard.id}`)
	}
	await admin.dispose()
})

// @e2e dashboard-title-widget::offset-up
// @e2e dashboard-title-widget::a-placement-with-a-negative-offset
// @e2e dashboard-title-widget::a-placement-without-an-offset
// @e2e dashboard-title-widget::default-unchanged
test('a negative block offset lifts the greeting by that many pixels in view mode, without resizing the title', async ({
	page,
}) => {
	const plain = await render(page, { subline: 'greeting', greeting: true })
	expect(
		plain.paddingTop,
		'without an offset the block has no vertical padding',
	).toBe(0)
	expect(plain.paddingBottom).toBe(0)
	expect(
		Math.abs(plain.block.centre - (plain.widget.top + plain.widget.height / 2)),
		'centred',
	).toBeLessThanOrEqual(1)

	const up12 = await render(page, {
		subline: 'greeting',
		greeting: true,
		blockOffset: -12,
	})
	expect(up12.widget.height, 'the placement keeps its size').toBeCloseTo(
		plain.widget.height,
		0,
	)
	expect(up12.block.centre - plain.block.centre).toBeCloseTo(-12, 0)

	const up15 = await render(page, {
		subline: 'greeting',
		greeting: true,
		blockOffset: -15,
	})
	expect(up15.paddingBottom).toBe(30)
	expect(up15.paddingTop).toBe(0)
	expect(up15.block.centre - plain.block.centre).toBeCloseTo(-15, 0)

	// Out of range is the default again.
	const tooFar = await render(page, {
		subline: 'greeting',
		greeting: true,
		blockOffset: -40,
	})
	expect(tooFar.paddingBottom).toBe(0)
	expect(tooFar.block.centre).toBeCloseTo(plain.block.centre, 0)
})

// @e2e dashboard-title-widget::inset-set
// @e2e dashboard-title-widget::default-unchanged-titles-inline-inset-is-configurable
// @e2e dashboard-title-widget::default-unchanged
test('the inline inset moves the greeting 16px in from the left edge; without it the edge is 8px', async ({
	page,
}) => {
	const plain = await render(page, { subline: 'greeting', greeting: true })
	expect(plain.heading.left - plain.widget.left).toBeCloseTo(8, 0)

	const inset = await render(page, {
		subline: 'greeting',
		greeting: true,
		inlineInset: 16,
	})
	expect(inset.heading.left - inset.widget.left).toBeCloseTo(16, 0)

	const outOfRange = await render(page, {
		subline: 'greeting',
		greeting: true,
		inlineInset: 80,
	})
	expect(outOfRange.heading.left - outOfRange.widget.left).toBeCloseTo(8, 0)
})

// @e2e dashboard-title-widget::a-placement-with-a-trim
// @e2e dashboard-title-widget::a-placement-without-a-trim
test("a cell end trim is written on the title's grid item, and nothing is without it", async ({
	page,
}) => {
	const trimmed = await render(page, {
		subline: 'greeting',
		greeting: true,
		cellEndTrim: 19.4,
	})
	expect(trimmed.trim).toBe('19.4px')

	const plain = await render(page, { subline: 'greeting', greeting: true })
	expect(plain.trim).toBe('')
	expect(plain.widget.height, 'the page looks as before').toBeCloseTo(
		trimmed.widget.height,
		0,
	)
})

// @e2e dashboard-title-widget::band-without-more
// @e2e dashboard-title-widget::default-unchanged-title-can-hide-the-pages-controls
// @e2e dashboard-title-widget::default-unchanged
test("a title that hides the page's controls shows no More anywhere; without the option More sits at its top right", async ({
	page,
}) => {
	await render(page, { subline: 'greeting', greeting: true })
	const title = page.locator(TITLE)
	const more = title
		.locator('[data-testid="title-widget-actions"]')
		.locator(MORE_MENU)
	await expect(more).toBeVisible({ timeout: 30_000 })
	const titleBox = (await title.boundingBox())!
	const moreBox = (await more.boundingBox())!
	expect(
		moreBox.x + moreBox.width,
		'More sits at the right of the title',
	).toBeGreaterThan(titleBox.x + titleBox.width * 0.75)
	expect(moreBox.y, 'and at its top').toBeLessThan(
		titleBox.y + titleBox.height / 2,
	)

	await render(page, { subline: 'greeting', greeting: true, showControls: false })
	await expect(page.locator(TITLE)).toBeVisible()
	// Wait until the controls were docked, then see that none of them shows.
	await expect(page.locator(MORE_MENU)).toHaveCount(1, { timeout: 30_000 })
	await expect(page.locator(MORE_MENU)).toBeHidden()
	await expect(page.getByRole('button', { name: /^(More|Meer)$/ })).toHaveCount(0)
})
