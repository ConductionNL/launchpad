/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Where the title widget puts its figures and lines (dashboard-title-widget
 * REQ-TTL-012/013/014/018 and the figures-wrap requirement), measured on a
 * real dashboard in view mode.
 *
 * One dashboard is made for the file; each test stores the title placement's
 * content over the API and reloads. The figures count this instance's own
 * contracts or nothing at all: the layout is what is measured, and a figure
 * whose source cannot be read still draws its tile.
 *
 * Gate-19 @e2e traceability:
 *   @e2e dashboard-title-widget::figures-under-a-short-sentence
 *   @e2e dashboard-title-widget::figures-under-a-long-sentence
 *   @e2e dashboard-title-widget::default-stays-beside
 *   @e2e dashboard-title-widget::one-line
 *   @e2e dashboard-title-widget::a-placement-without-the-option
 *   @e2e dashboard-title-widget::a-team-lead-band-with-smaller-notes
 *   @e2e dashboard-title-widget::without-textgap-nothing-changes
 *   @e2e dashboard-title-widget::any-other-dashboard
 *   @e2e dashboard-title-widget::a-department-dashboard-names-itself-and-who-shared-it
 *   @e2e dashboard-title-widget::a-department-dashboard-with-its-chip-under-the-name
 *   @e2e dashboard-title-widget::default
 *   @e2e dashboard-title-widget::customize
 *
 * @spec openspec/specs/dashboard-title-widget/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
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
test.use({ viewport: { width: 1440, height: 900 } })

/**
 * A figure tile with a caption.
 *
 * @param caption the caption under the number.
 * @return the stat content.
 */
function figure(caption: string): Record<string, unknown> {
	return {
		caption,
		format: { style: 'decimal', decimals: 0 },
		source: { register: 'shillinq', schema: 'Contract', metric: 'count' },
	}
}

/** Where the text and the figures sit. */
interface Layout {
	text: { left: number; bottom: number; right: number }
	figures: { left: number; top: number; width: number }
	tiles: Array<{ width: number }>
	classes: string
	noteVar: string
	title: { bottom: number }
	line: { top: number }
}

/**
 * Store the title's content and open the dashboard in view mode.
 *
 * @param page the admin page.
 * @param content the title placement's content.
 * @return where its parts sit.
 */
async function render(
	page: Page,
	content: Record<string, unknown>,
): Promise<Layout> {
	const set = await admin.put(`${API}/widgets/${titleId}`, { data: { content } })
	expect(set.status(), await set.text()).toBeLessThan(300)
	await page.goto('about:blank')
	await page.goto(`${APP}/${dashboard?.slug}`)
	const title = page.locator(TITLE)
	await expect(title).toHaveCount(1, { timeout: 30_000 })
	await expect(title.locator('[data-testid="title-widget-title"]')).toBeVisible()
	if (Array.isArray(content.figures) && content.figures.length > 0) {
		await expect(title.locator('.cn-header-widget__figure')).toHaveCount(
			content.figures.length,
			{ timeout: 30_000 },
		)
	}
	return title.evaluate((el) => {
		const box = (node: Element | null) =>
			node?.getBoundingClientRect() ?? new DOMRect()
		const text = box(el.querySelector('.lp-title-widget__text'))
		const figures = box(
			el.querySelector(
				'[data-testid="title-widget-figures"] .cn-header-widget__figures',
			),
		)
		return {
			text: { left: text.left, bottom: text.bottom, right: text.right },
			figures: { left: figures.left, top: figures.top, width: figures.width },
			tiles: [...el.querySelectorAll('.cn-header-widget__figure')].map(
				(tile) => ({
					width: (
						tile.querySelector('.cn-kpi-card') ?? tile
					).getBoundingClientRect().width,
				}),
			),
			classes: el.className,
			noteVar: (el as HTMLElement).style.getPropertyValue(
				'--lp-title-figure-note-size',
			),
			title: {
				bottom: box(el.querySelector('[data-testid="title-widget-title"]'))
					.bottom,
			},
			line: {
				top: box(el.querySelector('[data-testid="title-widget-subline"]'))
					.top,
			},
		}
	})
}

/**
 * Change the dashboard's name or description, which the title reads.
 *
 * @param data the fields to store.
 */
async function setDashboard(data: Record<string, unknown>): Promise<void> {
	const res = await admin.put(`${API}/dashboard/${dashboard?.id}`, { data })
	expect(res.status(), await res.text()).toBeLessThan(300)
}

test.beforeAll(async () => {
	admin = await adminContext()
	const name = `E2E Titelcijfers ${STAMP}`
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

// @e2e dashboard-title-widget::figures-under-a-short-sentence
// @e2e dashboard-title-widget::default-unchanged-figures-can-always-stand-under-the-text
test("with figuresBelow five figures form a row under a short sentence, from the text's left edge", async ({
	page,
}) => {
	const five = ['zaken', 'termijnen', 'over tijd', 'vragen', 'afspraken'].map(
		figure,
	)
	const below = await render(page, {
		heading: 'greeting',
		greeting: true,
		subline: 'none',
		figures: five,
		figuresBelow: true,
	})
	expect(below.classes).toContain('lp-title-widget--figures-below')
	expect(
		below.figures.top,
		'the figures start under the text',
	).toBeGreaterThanOrEqual(below.text.bottom - 1)
	expect(
		Math.abs(below.figures.left - below.text.left),
		"at the text's left edge",
	).toBeLessThanOrEqual(1)

	const beside = await render(page, {
		heading: 'greeting',
		greeting: true,
		subline: 'none',
		figures: five,
	})
	expect(
		beside.figures.left,
		'without the option they stand beside the short sentence',
	).toBeGreaterThan(beside.text.right - 1)
})

// @e2e dashboard-title-widget::figures-under-a-long-sentence
// @e2e dashboard-title-widget::default-stays-beside
test('with figuresWrap four figures wrap under a sentence too wide to sit beside them; without it they stay beside', async ({
	page,
}) => {
	const four = [
		'zaken op mijn naam',
		'termijnen deze week',
		'over tijd',
		'vragen van het KCC',
	].map(figure)
	const long =
		'Goedemorgen. Vandaag staan er veel zaken, termijnen, vragen en afspraken voor je klaar, en de balie is tot vijf uur open voor iedereen die langskomt.'
	await setDashboard({ name: long })
	const wrapped = await render(page, {
		subline: 'none',
		figures: four,
		figuresWrap: true,
	})
	expect(wrapped.classes).toContain('lp-title-widget--figures-wrap')
	expect(
		wrapped.figures.top,
		'the figures form a row under the sentence',
	).toBeGreaterThanOrEqual(wrapped.text.bottom - 1)
	expect(
		Math.abs(wrapped.figures.left - wrapped.text.left),
		"starting at the text's left edge",
	).toBeLessThanOrEqual(1)

	const beside = await render(page, { subline: 'none', figures: four })
	expect(beside.classes).not.toContain('lp-title-widget--figures-wrap')
	expect(beside.figures.left, 'the figures stand beside the text').toBeGreaterThan(
		beside.text.right - 1,
	)
	await setDashboard({ name: `E2E Titelcijfers ${STAMP}` })
})

// @e2e dashboard-title-widget::one-line
// @e2e dashboard-title-widget::default-unchanged-figure-lines-can-stay-on-one-line
test('figureLinesOneLine keeps "werkdagen doorlooptijd" on one line in a tile wider than 128px', async ({
	page,
}) => {
	// A fixed value: a figure whose source cannot be read draws no caption.
	const oneFigure = {
		caption: 'werkdagen doorlooptijd',
		staticValue: 12,
		format: { style: 'decimal', decimals: 0 },
	}
	const content = {
		heading: 'greeting',
		greeting: true,
		subline: 'none',
		figures: [oneFigure],
		figureLinesOneLine: true,
	}
	await render(page, content)
	const caption = page.locator(TITLE).locator('.cn-kpi-card__caption-line').first()
	await expect(caption).toContainText('werkdagen doorlooptijd')
	const lines = await caption.evaluate((el) => {
		const range = document.createRange()
		range.selectNodeContents(el)
		return new Set([...range.getClientRects()].map((r) => Math.round(r.top)))
			.size
	})
	expect(lines, 'the caption stands on one line').toBe(1)
	const layout = await render(page, content)
	expect(layout.classes).toContain('lp-title-widget--figure-lines-one-line')
	const card = page.locator(TITLE).locator('.cn-header-widget__figure').first()
	await expect
		.poll(async () => (await card.boundingBox())?.width ?? 0, {
			message: 'wider than its 128px minimum',
			timeout: 15_000,
		})
		.toBeGreaterThan(128)

	// Without the option the same caption wraps inside the 128px tile.
	const wrapped = await render(page, { ...content, figureLinesOneLine: undefined })
	expect(wrapped.classes).not.toContain('lp-title-widget--figure-lines-one-line')
	const wrappedCaption = page
		.locator(TITLE)
		.locator('.cn-kpi-card__caption-line')
		.first()
	await expect(wrappedCaption).toContainText('werkdagen doorlooptijd')
	const wrappedLines = await wrappedCaption.evaluate((el) => {
		const range = document.createRange()
		range.selectNodeContents(el)
		return new Set([...range.getClientRects()].map((r) => Math.round(r.top)))
			.size
	})
	expect(wrappedLines, 'without the option the caption wraps').toBeGreaterThan(1)
})

// @e2e dashboard-title-widget::a-placement-without-the-option
test('without figureNoteSize no note-size class or variable is set; with it both are', async ({
	page,
}) => {
	const figures = [figure('zaken'), figure('termijnen')]
	const plain = await render(page, {
		heading: 'greeting',
		greeting: true,
		subline: 'none',
		figures,
	})
	expect(plain.classes).not.toContain('lp-title-widget--figure-note-size')
	expect(plain.noteVar).toBe('')

	const sized = await render(page, {
		heading: 'greeting',
		greeting: true,
		subline: 'none',
		figures,
		figureNoteSize: 12,
	})
	expect(sized.classes).toContain('lp-title-widget--figure-note-size')
	expect(sized.noteVar).toBe('12px')
})

// @e2e dashboard-title-widget::a-team-lead-band-with-smaller-notes
test("with figureNoteSize 12 each figure's note line is 12px and its caption keeps its size", async ({
	page,
}) => {
	const noted = (caption: string) => ({
		caption,
		staticValue: 7,
		format: { style: 'decimal', decimals: 0 },
		note: `${caption} deze week`,
	})
	const content = {
		heading: 'greeting',
		greeting: true,
		subline: 'none',
		figures: [noted('zaken'), noted('termijnen')],
	}
	const sizes = async () =>
		page.locator(TITLE).evaluate((el) => {
			const px = (node: Element | null) =>
				node ? getComputedStyle(node).fontSize : ''
			return {
				notes: [
					...el.querySelectorAll(
						'.cn-stat-widget__note:not(.cn-stat-widget__line--placeholder)',
					),
				].map(px),
				captions: [
					...el.querySelectorAll(
						'.cn-stat-widget__caption:not(.cn-stat-widget__line--placeholder)',
					),
				].map(px),
			}
		})

	await render(page, { ...content, figureNoteSize: 12 })
	await expect(
		page.locator(`${TITLE} [data-testid="cn-stat-widget-note"]`),
	).toHaveCount(2)
	const sized = await sizes()
	expect(sized.notes, 'each note line is 12px').toEqual(['12px', '12px'])

	await render(page, content)
	const plain = await sizes()
	expect(
		plain.notes,
		'without the option the notes keep the library size',
	).not.toContain('12px')
	expect(sized.captions, 'both captions were measured').toHaveLength(2)
	expect(sized.captions, 'the caption keeps its size').toEqual(plain.captions)
})

// @e2e dashboard-title-widget::without-textgap-nothing-changes
test('without textGap the title and its line stand 4px apart, as with textGap 4; textGap 20 opens it by 16px', async ({
	page,
}) => {
	await setDashboard({ description: 'Het team van de afdeling vergunningen' })
	const base = { subline: 'description' }
	const plain = await render(page, base)
	const four = await render(page, { ...base, textGap: 4 })
	const twenty = await render(page, { ...base, textGap: 20 })
	const gap = (l: Layout) => l.line.top - l.title.bottom
	expect(gap(plain), 'the default is the 4px gap').toBeCloseTo(gap(four), 0)
	expect(gap(plain), 'the line is there').toBeGreaterThan(-50)
	expect(gap(twenty) - gap(plain)).toBeCloseTo(16, 0)
})

// @e2e dashboard-title-widget::any-other-dashboard
test("a title without heading shows the dashboard's name; with heading greeting it greets", async ({
	page,
}) => {
	await setDashboard({ name: `E2E Titelcijfers ${STAMP}` })
	await render(page, { subline: 'none' })
	const heading = page.locator(TITLE).locator('[data-testid="title-widget-title"]')
	await expect(heading).toHaveText(`E2E Titelcijfers ${STAMP}`)

	await render(page, { heading: 'greeting', greeting: true, subline: 'none' })
	await expect(heading).not.toHaveText(`E2E Titelcijfers ${STAMP}`)
	await expect(heading).toContainText('admin')
})

// @e2e dashboard-title-widget::a-department-dashboard-names-itself-and-who-shared-it
// @e2e dashboard-title-widget::a-department-dashboard-with-its-chip-under-the-name
test("kindText is the chip's text, and textGap 16 puts the chip 16px under the name", async ({
	page,
}) => {
	const kindText = 'Department dashboard · shared by Marieke Jansen'
	const own = await render(page, { subline: 'description', kindText, textGap: 16 })
	const kind = page.locator(TITLE).locator('[data-testid="title-widget-kind"]')
	await expect(kind).toHaveText(kindText)
	expect(
		own.line.top - own.title.bottom,
		'the chip stands 16px under the name',
	).toBeCloseTo(16, 0)

	await render(page, { subline: 'description' })
	await expect(kind, 'without kindText the computed kind is shown').not.toHaveText(
		kindText,
	)
	await expect(kind).toBeVisible()
})

// @e2e dashboard-title-widget::default
// @e2e dashboard-title-widget::customize
test('the More button reads "More" by default and "Customize widgets" with menuButton customize, opening the same menu', async ({
	page,
}) => {
	await render(page, { subline: 'none' })
	const actions = page
		.locator(TITLE)
		.locator('[data-testid="title-widget-actions"]')
	await expect(
		actions.getByRole('button', { name: 'More', exact: true }),
	).toBeVisible({ timeout: 30_000 })
	await expect(
		actions.getByRole('button', { name: 'Customize widgets' }),
	).toHaveCount(0)

	await render(page, { subline: 'none', menuButton: 'customize' })
	const customize = actions.getByRole('button', { name: 'Customize widgets' })
	await expect(customize).toBeVisible({ timeout: 30_000 })
	await expect(
		actions.getByRole('button', { name: 'More', exact: true }),
	).toHaveCount(0)
	await customize.click()
	await expect(page.getByRole('menu').first()).toBeVisible()
	await expect(page.getByRole('menuitem').first()).toBeVisible()
})
