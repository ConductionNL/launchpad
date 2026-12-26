/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What a placement's own content options do to its card on the page, in a
 * browser: the header note it sets itself, its own title icon, where its link
 * sits, a card that keeps the height of its content, a head whose texts stay
 * as written for a Dutch reader, and a section heading with a link and no
 * rule. Every option is checked against the same placement without it, so the
 * "as before" scenarios are proven on the same page.
 *
 * The placements are seeded through the API (the scenarios are GIVEN a
 * placement with this content); everything asserted is read from the rendered
 * dashboard.
 *
 * Gate-19 @e2e traceability:
 *   @e2e widgets::configured-note
 *   @e2e widgets::a-card-with-its-own-icon
 *   @e2e widgets::a-card-without-one
 *   @e2e widgets::a-link-in-the-header
 *   @e2e widgets::an-existing-link-keeps-its-place
 *   @e2e widgets::a-short-list-keeps-its-own-height
 *   @e2e widgets::editing-keeps-the-authored-rows
 *   @e2e widgets::the-title-mail-stays-mail
 *   @e2e widgets::heading-with-a-link-and-no-rule
 *   @e2e widgets::default-unchanged
 *
 * @spec openspec/specs/widgets/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'
import type { SeededDashboard } from './support/dashboardFixture.ts'

import { expect, test } from '@playwright/test'
import { loginAs } from './fixtures/secondary-user.ts'
import {
	clearSeededWidgets,
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import { enterEditMode, MORE_MENU } from './support/dashboardSwitcher.ts'
import {
	adminContext,
	API,
	createPrincipal,
	removePrincipal,
} from './support/principals.ts'

const APP = '/index.php/apps/launchpad'
const STAMP = Date.now()

let admin: APIRequestContext
let dashboard: SeededDashboard | null = null

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)
test.use({ viewport: { width: 1600, height: 1000 } })

/**
 * Put one placement on the (otherwise empty) dashboard.
 *
 * @param api a context that may edit the dashboard.
 * @param dashboardId the dashboard.
 * @param data the placement: widgetId, grid, customTitle, content.
 * @return the placement id.
 */
async function place(
	api: APIRequestContext,
	dashboardId: number,
	data: Record<string, unknown>,
): Promise<number> {
	const res = await api.post(`${API}/dashboard/${dashboardId}/widgets`, { data })
	expect(res.status(), await res.text()).toBeLessThan(300)
	const body = await res.json()
	const placement = body.placement ?? body.data?.placement ?? body.data ?? body
	const id = Number(placement.id)
	expect(id, `no placement id in ${JSON.stringify(body)}`).toBeTruthy()
	// The create call keeps the content; the title is the update's field.
	if (typeof data.customTitle === 'string') {
		const titled = await api.put(`${API}/widgets/${id}`, {
			data: { customTitle: data.customTitle },
		})
		expect(titled.status(), await titled.text()).toBeLessThan(300)
	}
	return id
}

/**
 * Open the dashboard and wait for one placement's card.
 *
 * @param page the page.
 * @param id the placement.
 * @return the card.
 */
async function openCard(page: Page, id: number): Promise<Locator> {
	await page.goto('about:blank')
	await page.goto(`${APP}/`)
	await expect(page.locator(MORE_MENU)).toBeVisible({ timeout: 60_000 })
	const card = page.getByTestId(`widget-placement-${id}`)
	await expect(card).toBeVisible({ timeout: 30_000 })
	return card
}

/**
 * The card head (CnWidgetWrapper's header row).
 *
 * @param card the card.
 * @return the head.
 */
function head(card: Locator): Locator {
	return card.locator('.cn-widget-wrapper__header').first()
}

test.beforeAll(async () => {
	admin = await adminContext()
	dashboard = await seedActiveDashboard(admin, `E2E Kaartkop ${STAMP}`)
	await clearSeededWidgets(admin, dashboard.id)
})

test.afterAll(async () => {
	await removeSeededDashboard(admin, dashboard).catch(() => undefined)
	await admin.dispose()
})

// @e2e widgets::configured-note
test("a placement's own header note shows right of the card title when its widget reports none", async ({
	page,
}) => {
	const id = await place(admin, dashboard!.id, {
		widgetId: 'announcements',
		gridX: 0,
		gridY: 1,
		gridWidth: 6,
		gridHeight: 4,
		customTitle: 'Vandaag eerst',
		content: { headerNote: 'uit Dossiq en je agenda' },
	})
	const card = await openCard(page, id)
	const note = card.getByTestId('widget-head-note')
	await expect(note).toHaveText('uit Dossiq en je agenda')
	await expect(head(card)).toContainText('Vandaag eerst')
	const titleBox = (await head(card)
		.getByText('Vandaag eerst', { exact: true })
		.boundingBox())!
	const noteBox = (await note.boundingBox())!
	expect(noteBox.x, 'the note sits right of the title').toBeGreaterThan(
		titleBox.x + titleBox.width,
	)
	expect(
		Math.abs(
			noteBox.y + noteBox.height / 2 - (titleBox.y + titleBox.height / 2),
		),
		"on the title's row",
	).toBeLessThan(12)
	await admin.delete(`${API}/widgets/${id}`)
})

// @e2e widgets::a-card-with-its-own-icon
// @e2e widgets::a-card-without-one
test("a placement's own title icon shows left of its title; a placement without one has no icon there", async ({
	page,
}) => {
	const withIcon = await place(admin, dashboard!.id, {
		widgetId: 'announcements',
		gridX: 0,
		gridY: 1,
		gridWidth: 6,
		gridHeight: 4,
		customTitle: 'Agenda',
		content: { titleIcon: 'Calendar' },
	})
	const without = await place(admin, dashboard!.id, {
		widgetId: 'announcements',
		gridX: 6,
		gridY: 1,
		gridWidth: 6,
		gridHeight: 4,
		customTitle: 'Agenda zonder',
		content: {},
	})
	const card = await openCard(page, withIcon)
	const title = head(card).getByText('Agenda', { exact: true })
	await expect(title).toBeVisible()
	const icon = head(card).locator('svg').first()
	await expect(icon).toBeVisible()
	const iconBox = (await icon.boundingBox())!
	const titleBox = (await title.boundingBox())!
	expect(
		iconBox.x + iconBox.width,
		'the icon sits left of the title',
	).toBeLessThanOrEqual(titleBox.x + 1)
	expect(Math.round(iconBox.width), 'at the 18px the wrapper asks for').toBe(18)

	const plain = page.getByTestId(`widget-placement-${without}`)
	await expect(
		head(plain).getByText('Agenda zonder', { exact: true }),
	).toBeVisible()
	// Nothing in the head before the title: the title is the head's first box.
	const plainTitle = (await head(plain)
		.getByText('Agenda zonder', { exact: true })
		.boundingBox())!
	const before = await head(plain).evaluate(
		(el, x) =>
			[...el.querySelectorAll('svg, img')].filter((n) => {
				const b = n.getBoundingClientRect()
				return b.width > 0 && b.right <= x + 1
			}).length,
		plainTitle.x,
	)
	expect(before, 'no icon left of the title').toBe(0)
	await admin.delete(`${API}/widgets/${withIcon}`)
	await admin.delete(`${API}/widgets/${without}`)
})

// @e2e widgets::a-link-in-the-header
// @e2e widgets::an-existing-link-keeps-its-place
test('a header link with placement "header" sits right of the title and not in the footer; one without a placement stays at the foot', async ({
	page,
}) => {
	const inHeader = await place(admin, dashboard!.id, {
		widgetId: 'announcements',
		gridX: 0,
		gridY: 1,
		gridWidth: 6,
		gridHeight: 5,
		customTitle: 'Zaken',
		content: {
			headerLink: {
				label: 'Werkvoorraad',
				href: '/index.php/apps/dossiq/',
				placement: 'header',
			},
		},
	})
	const atFoot = await place(admin, dashboard!.id, {
		widgetId: 'announcements',
		gridX: 6,
		gridY: 1,
		gridWidth: 6,
		gridHeight: 5,
		customTitle: 'Agenda',
		content: {
			headerLink: { label: 'Open agenda', href: '/index.php/apps/calendar/' },
		},
	})
	const card = await openCard(page, inHeader)
	const link = card.getByRole('link', { name: 'Werkvoorraad' })
	await expect(link).toHaveCount(1)
	await expect(link).toBeVisible()
	await expect(link).toHaveAttribute('href', /\/apps\/dossiq\/$/)
	const cardBox = (await card.boundingBox())!
	const linkBox = (await link.boundingBox())!
	const titleBox = (await head(card)
		.getByText('Zaken', { exact: true })
		.boundingBox())!
	expect(linkBox.x, 'right of the title').toBeGreaterThan(
		titleBox.x + titleBox.width,
	)
	expect(
		Math.abs(
			linkBox.y + linkBox.height / 2 - (titleBox.y + titleBox.height / 2),
		),
		"on the title's row",
	).toBeLessThan(12)
	expect(linkBox.y, 'in the top part of the card, not the footer').toBeLessThan(
		cardBox.y + cardBox.height / 3,
	)

	const foot = page.getByTestId(`widget-placement-${atFoot}`)
	const footLink = foot.getByRole('link', { name: 'Open agenda' })
	await expect(footLink).toHaveCount(1)
	await expect(footLink).toBeVisible()
	const footBox = (await foot.boundingBox())!
	const footLinkBox = (await footLink.boundingBox())!
	const footTitle = (await head(foot)
		.getByText('Agenda', { exact: true })
		.boundingBox())!
	expect(footLinkBox.y, 'below the title').toBeGreaterThan(
		footTitle.y + footTitle.height,
	)
	expect(
		footLinkBox.y + footLinkBox.height,
		'at the foot of the card',
	).toBeGreaterThan(footBox.y + footBox.height * 0.66)
	await admin.delete(`${API}/widgets/${inHeader}`)
	await admin.delete(`${API}/widgets/${atFoot}`)
})

// @e2e widgets::a-short-list-keeps-its-own-height
// @e2e widgets::editing-keeps-the-authored-rows
test("a six-row card that keeps its content's height ends under its content in view mode and takes six rows in edit mode", async ({
	page,
}) => {
	const fitted = await place(admin, dashboard!.id, {
		widgetId: 'announcements',
		gridX: 0,
		gridY: 1,
		gridWidth: 6,
		gridHeight: 6,
		customTitle: 'Kort',
		content: { sizeToContent: true },
	})
	const authored = await place(admin, dashboard!.id, {
		widgetId: 'announcements',
		gridX: 6,
		gridY: 1,
		gridWidth: 6,
		gridHeight: 6,
		customTitle: 'Zes rijen',
		content: {},
	})
	await openCard(page, fitted)
	const cell = (id: number) =>
		page
			.locator('.grid-stack-item')
			.filter({ has: page.getByTestId(`widget-placement-${id}`) })
	await expect(cell(fitted)).toHaveCount(1)
	await expect(cell(authored)).toHaveCount(1)
	// The plain placement is the six-row reference on the same grid.
	await expect
		.poll(async () => (await cell(fitted).boundingBox())!.height, {
			timeout: 15_000,
		})
		.toBeLessThan((await cell(authored).boundingBox())!.height - 40)
	const view = (await cell(fitted).boundingBox())!
	const six = (await cell(authored).boundingBox())!
	expect(view.height, 'still a card with its head and content').toBeGreaterThan(40)

	await enterEditMode(page)
	await expect
		.poll(async () => Math.round((await cell(fitted).boundingBox())!.height), {
			timeout: 15_000,
		})
		.toBe(Math.round(six.height))
	await admin.delete(`${API}/widgets/${fitted}`)
	await admin.delete(`${API}/widgets/${authored}`)
})

// @e2e widgets::the-title-mail-stays-mail
test('for a Dutch reader a card titled "Mail" with headerTextAsWritten reads "Mail", and one without it "E-mail"', async ({
	browser,
}) => {
	const reader = await createPrincipal(admin, 'kaartkop-nl')
	try {
		const lang = await admin.put(
			`/ocs/v1.php/cloud/users/${encodeURIComponent(reader.username)}`,
			{
				form: { key: 'language', value: 'nl' },
			},
		)
		expect(lang.status(), await lang.text()).toBe(200)
		// Personal dashboards are allowed (the admin's seed in beforeAll); the
		// reader makes their own and opens it.
		const created = await reader.api.post(`${API}/dashboard`, {
			data: { name: `E2E Mail ${STAMP}` },
		})
		expect(created.status(), await created.text()).toBeLessThan(300)
		const made = await created.json()
		const own = {
			id: Number((made.dashboard ?? made.data?.dashboard ?? made).id),
		}
		const activate = await reader.api.post(`${API}/dashboard/${own.id}/activate`)
		expect(activate.status(), await activate.text()).toBeLessThan(300)
		const preference = await reader.api.post(`${APP}/api/dashboards/default`, {
			data: { uuid: (made.dashboard ?? made.data?.dashboard ?? made).uuid },
		})
		expect(preference.status(), await preference.text()).toBeLessThan(300)
		await clearSeededWidgets(reader.api, own.id)
		const asWritten = await place(reader.api, own.id, {
			widgetId: 'announcements',
			gridX: 0,
			gridY: 1,
			gridWidth: 6,
			gridHeight: 4,
			customTitle: 'Mail',
			content: { headerTextAsWritten: true },
		})
		const translated = await place(reader.api, own.id, {
			widgetId: 'announcements',
			gridX: 6,
			gridY: 1,
			gridWidth: 6,
			gridHeight: 4,
			customTitle: 'Mail',
			content: {},
		})
		const { page } = await loginAs(browser, reader.username, reader.password)
		const card = await openCard(page, asWritten)
		await expect(head(card).getByText('Mail', { exact: true })).toBeVisible()
		await expect(head(card)).not.toContainText('E-mail')
		const other = page.getByTestId(`widget-placement-${translated}`)
		await expect(
			head(other).getByText('E-mail', { exact: true }),
			'the catalogue translates it without the option',
		).toBeVisible()
		await page.context().close()
	} finally {
		await removePrincipal(admin, reader).catch(() => undefined)
	}
})

// @e2e widgets::heading-with-a-link-and-no-rule
// @e2e widgets::default-unchanged
test('a section heading with a link and showRule false draws the link at its right and no line under it; a plain one keeps its rule', async ({
	page,
}) => {
	const linked = await place(admin, dashboard!.id, {
		widgetId: 'section-heading',
		gridX: 0,
		gridY: 1,
		gridWidth: 12,
		gridHeight: 1,
		content: {
			title: 'Snel naar',
			link: {
				label: 'Snelkoppelingen aanpassen',
				href: '/index.php/settings/user',
			},
			showRule: false,
		},
	})
	const plain = await place(admin, dashboard!.id, {
		widgetId: 'section-heading',
		gridX: 0,
		gridY: 3,
		gridWidth: 12,
		gridHeight: 1,
		content: { title: 'Mijn werk', description: 'Wat er vandaag ligt' },
	})
	await openCard(page, linked)
	const heading = page
		.getByTestId(`widget-placement-${linked}`)
		.getByTestId('section-heading-widget')
	await expect(heading.getByRole('heading', { name: 'Snel naar' })).toBeVisible()
	const link = heading.getByTestId('section-heading-link')
	await expect(link).toHaveText('Snelkoppelingen aanpassen')
	const hBox = (await heading.boundingBox())!
	const lBox = (await link.boundingBox())!
	const tBox = (await heading
		.getByRole('heading', { name: 'Snel naar' })
		.boundingBox())!
	expect(lBox.x, 'the link sits right of the title').toBeGreaterThan(
		tBox.x + tBox.width,
	)
	expect(lBox.x + lBox.width, "at the heading's right edge").toBeGreaterThan(
		hBox.x + hBox.width - 4,
	)
	const rule = await heading.evaluate((el) => {
		const s = getComputedStyle(el)
		return { width: s.borderBottomWidth, color: s.borderBottomColor }
	})
	expect(rule.color, 'no line under the heading').toBe('rgba(0, 0, 0, 0)')

	const other = page
		.getByTestId(`widget-placement-${plain}`)
		.getByTestId('section-heading-widget')
	await expect(other.getByRole('heading', { name: 'Mijn werk' })).toBeVisible()
	await expect(other).toContainText('Wat er vandaag ligt')
	await expect(other.getByTestId('section-heading-link')).toHaveCount(0)
	const plainRule = await other.evaluate((el) => {
		const s = getComputedStyle(el)
		return { width: s.borderBottomWidth, color: s.borderBottomColor }
	})
	expect(plainRule.width).toBe('1px')
	expect(plainRule.color, 'the plain heading keeps its rule').not.toBe(
		'rgba(0, 0, 0, 0)',
	)
	const colours = await other.evaluate((el) => {
		const probe = document.createElement('span')
		probe.style.color = 'var(--color-main-text)'
		el.appendChild(probe)
		const main = getComputedStyle(probe).color
		probe.remove()
		return { main, title: getComputedStyle(el.querySelector('h2')!).color }
	})
	expect(colours.title, 'in the main text colour').toBe(colours.main)
	await admin.delete(`${API}/widgets/${linked}`)
	await admin.delete(`${API}/widgets/${plain}`)
})
