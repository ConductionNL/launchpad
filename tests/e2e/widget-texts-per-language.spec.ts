/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright end-to-end tests for openspec/specs/widget-texts-per-language:
 * every render path shows a widget text in the reader's language with the
 * dashboard's primary language as fallback (REQ-WTL-003), and the Languages
 * tab shows how complete each language is and removes one (REQ-WTL-006).
 *
 * Every dashboard here is Dutch (primary) and English, owned by a throwaway
 * account. The GIVEN (the dashboard, its languages, the widgets with their
 * per-language texts) is seeded through the placement API, in the one shape
 * that API takes: a plain string (the primary's value) or a language map.
 * What the scenario observes is the page a reader gets: the workspace, the
 * first paint shell without script, a kiosk screen, a public share in a
 * German browser, and the dashboard settings' Languages tab.
 *
 * API-only scenarios of this spec (round-trip, refusals, the fold, the 410 on
 * a tree write) belong in the Newman collection, not here.
 *
 * Gate-19 @e2e traceability:
 *   @e2e widget-texts-per-language::reader-in-english
 *   @e2e widget-texts-per-language::first-paint-matches-the-mounted-card
 *   @e2e widget-texts-per-language::a-card-inside-a-container
 *   @e2e widget-texts-per-language::a-launcher-tiles-own-title
 *   @e2e widget-texts-per-language::kiosk-screen-in-english
 *   @e2e widget-texts-per-language::public-share-in-german
 *   @e2e widget-texts-per-language::completeness
 *   @e2e widget-texts-per-language::remove-a-language
 *
 * @spec openspec/specs/widget-texts-per-language/spec.md
 */

import type {
	APIRequestContext,
	Browser,
	BrowserContext,
	Locator,
	Page,
} from '@playwright/test'
import type { Principal } from './support/principals.ts'

import { expect, request, test } from '@playwright/test'
import { loginAs } from './fixtures/secondary-user.ts'
import { BASE_URL } from './support/baseUrl.ts'
import { clearSeededWidgets } from './support/dashboardFixture.ts'
import {
	openDashboardSettings,
	switchToDashboard,
} from './support/dashboardSwitcher.ts'
import { readPlacements } from './support/ownDashboard.ts'
import {
	adminContext,
	API,
	assertActingAs,
	createPrincipal,
	removePrincipal,
} from './support/principals.ts'

const APP = '/index.php/apps/launchpad'
const RUN = Date.now()

/** The read-only grid's text widget body (src/components/PublicDashboardGrid.vue). */
const PUBLIC_WIDGET_TEXT = '.public-share-view__widget-text'
/** A widget's text on the kiosk screen, in the layer on screen only. */
const KIOSK_TEXT = `[data-testid="kiosk-layer-current"] ${PUBLIC_WIDGET_TEXT}`

type Dashboard = { id: number; uuid: string; name: string }

let admin: APIRequestContext
let allowBefore: boolean | null = null
const people: Principal[] = []
const playlists: number[] = []

test.describe.configure({ mode: 'serial' })
test.setTimeout(150_000)
test.use({ viewport: { width: 1600, height: 1000 } })

/**
 * Set a user's Nextcloud language through the provisioning API.
 *
 * @param username the account.
 * @param language a language Nextcloud ships.
 * @return nothing.
 */
async function setLanguage(username: string, language: string): Promise<void> {
	const res = await admin.put(
		`/ocs/v2.php/cloud/users/${encodeURIComponent(username)}?format=json`,
		{
			form: { key: 'language', value: language },
		},
	)
	expect(res.status(), `language=${language}: ${await res.text()}`).toBe(200)
}

/**
 * A throwaway account with the first-open notes settled.
 *
 * @param prefix a readable prefix.
 * @return the principal.
 */
async function person(prefix: string): Promise<Principal> {
	const who = await createPrincipal(admin, prefix)
	people.push(who)
	await assertActingAs(who.api, who.username)
	await setLanguage(who.username, 'en')
	const seen = await who.api.put(`${API}/preferences/support-dialog-seen`, {
		data: { value: '1' },
	})
	expect(seen.status(), await seen.text()).toBeLessThan(300)
	return who
}

/**
 * The owner's active dashboard, Dutch (primary) and English, without widgets.
 * The English variant comes with the account's language; Dutch is added and
 * promoted before any widget exists, so no text is rewritten by the promotion.
 *
 * @param who the owner.
 * @param label a readable label.
 * @return the dashboard.
 */
async function bilingual(who: Principal, label: string): Promise<Dashboard> {
	const name = `E2E Talen ${label} ${RUN}`
	const res = await who.api.post(`${API}/dashboard`, {
		data: { name, description: `Dashboard ${label}` },
	})
	expect(res.status(), await res.text()).toBeLessThan(300)
	const dash = (await res.json()).dashboard
	const made = { id: Number(dash.id), uuid: String(dash.uuid), name }
	expect(
		(await who.api.post(`${API}/dashboard/${made.id}/activate`)).status(),
	).toBeLessThan(300)
	expect(
		(
			await who.api.post(`${API}/dashboards/default`, {
				data: { uuid: made.uuid },
			})
		).status(),
	).toBeLessThan(300)
	const nl = await who.api.post(`${API}/dashboards/${made.uuid}/translations`, {
		data: { languageCode: 'nl', name: `${name} NL` },
	})
	expect(nl.status(), await nl.text()).toBe(201)
	const promoted = await who.api.post(
		`${API}/dashboards/${made.uuid}/translations/nl/set-primary`,
	)
	expect(promoted.status(), await promoted.text()).toBe(200)
	const list = (
		await (
			await who.api.get(`${API}/dashboards/${made.uuid}/translations`)
		).json()
	).translations
	expect(list.map((v: { languageCode: string }) => v.languageCode).sort()).toEqual(
		['en', 'nl'],
	)
	expect(
		Number(
			list.find((v: { languageCode: string }) => v.languageCode === 'nl')
				.isPrimary,
		),
	).toBe(1)
	await clearSeededWidgets(who.api, made.id)
	return made
}

/**
 * Place a widget; column texts (`customTitle`, `tileTitle`) go through the
 * update, which takes a plain string or a language map.
 *
 * @param who the owner.
 * @param dashboardId the dashboard.
 * @param data the placement.
 * @return the placement id.
 */
async function place(
	who: Principal,
	dashboardId: number,
	data: Record<string, unknown>,
): Promise<number> {
	const { customTitle, tileTitle, ...rest } = data
	const res = await who.api.post(`${API}/dashboard/${dashboardId}/widgets`, {
		data: rest,
	})
	expect(res.status(), await res.text()).toBeLessThan(300)
	const body = await res.json()
	const placement = body.placement ?? body.data?.placement ?? body.data ?? body
	const id = Number(placement.id)
	expect(id, `no placement id in ${JSON.stringify(body)}`).toBeTruthy()
	const columns: Record<string, unknown> = {}
	if (customTitle !== undefined) {
		columns.customTitle = customTitle
	}
	if (tileTitle !== undefined) {
		columns.tileTitle = tileTitle
	}
	if (Object.keys(columns).length > 0) {
		const titled = await who.api.put(`${API}/widgets/${id}`, { data: columns })
		expect(titled.status(), await titled.text()).toBeLessThan(300)
	}
	return id
}

/**
 * The dashboard's placements as the owner reads them.
 *
 * @param who the owner.
 * @param dashboardId the dashboard.
 * @return the placements.
 */
async function placements(
	who: Principal,
	dashboardId: number,
): Promise<Array<Record<string, any>>> {
	return readPlacements(who.api, dashboardId)
}

/**
 * Save the working copy as a version and publish it (publication-is-a-version):
 * a kiosk screen and a share show the published version.
 *
 * @param who the owner.
 * @param uuid the dashboard.
 * @return nothing.
 */
async function publish(who: Principal, uuid: string): Promise<void> {
	const saved = await who.api.post(`${API}/dashboards/${uuid}/versions`, {
		data: { note: 'e2e languages' },
	})
	expect(saved.status(), await saved.text()).toBeLessThan(300)
	const res = await who.api.post(`${API}/dashboards/${uuid}/publish`)
	expect(res.status(), await res.text()).toBeLessThan(300)
}

/**
 * Sign in as the person with the walkthrough suppressed.
 *
 * @param browser the browser.
 * @param who the person.
 * @return the context and page.
 */
async function signIn(
	browser: Browser,
	who: Principal,
): Promise<{ context: BrowserContext; page: Page }> {
	const session = await loginAs(browser, who.username, who.password)
	await session.context.addInitScript(() => {
		try {
			window.localStorage.setItem('cn-walkthrough-seen:launchpad', '999.0.0')
			window.localStorage.setItem('cn-support-dialog-shown:launchpad', '1')
		} catch {
			// The server-side preference is the real mechanism.
		}
	})
	return session
}

/**
 * A card on the workspace, once the page has mounted it.
 *
 * @param page the page.
 * @param id the placement.
 * @return the card.
 */
async function card(page: Page, id: number): Promise<Locator> {
	const found = page.getByTestId(`widget-placement-${id}`)
	await expect(found).toBeVisible({ timeout: 60_000 })
	return found
}

/**
 * A card's header.
 *
 * @param found the card.
 * @return its header.
 */
function head(found: Locator): Locator {
	return found.locator('.cn-widget-wrapper__header').first()
}

test.beforeAll(async () => {
	admin = await adminContext()
	const settings = await admin.get(`${API}/admin/settings`)
	expect(settings.status(), await settings.text()).toBe(200)
	allowBefore = (await settings.json()).allowUserDashboards === true
	const enable = await admin.put(`${API}/admin/settings`, {
		data: { allowUserDash: true },
	})
	expect(enable.status(), await enable.text()).toBe(200)
})

test.afterAll(async () => {
	for (const id of playlists) {
		await admin.delete(`${API}/kiosk/playlists/${id}`).catch(() => undefined)
	}
	for (const who of people) {
		await removePrincipal(admin, who)
	}
	if (allowBefore !== null) {
		await admin.put(`${API}/admin/settings`, {
			data: { allowUserDash: allowBefore },
		})
	}
	await admin.dispose()
})

test.describe("REQ-WTL-003 the workspace and its first paint show the reader's language", () => {
	test('Jan, reading in English, sees each English text and the Dutch one where English is missing; the first paint prints the same title', async ({
		browser,
	}) => {
		// @e2e widget-texts-per-language::reader-in-english
		// @e2e widget-texts-per-language::first-paint-matches-the-mounted-card
		const jan = await person('e2e-wtl-jan')
		const dash = await bilingual(jan, 'Jan')
		const both = await place(jan, dash.id, {
			widgetId: 'announcements',
			gridX: 0,
			gridY: 0,
			gridWidth: 6,
			gridHeight: 4,
			customTitle: { nl: 'Wachttijd KCC', en: 'KCC waiting time' },
		})
		const dutchOnly = await place(jan, dash.id, {
			widgetId: 'announcements',
			gridX: 6,
			gridY: 0,
			gridWidth: 6,
			gridHeight: 4,
			customTitle: 'Alleen Nederlands',
		})
		const text = await place(jan, dash.id, {
			widgetId: 'text',
			gridX: 0,
			gridY: 4,
			gridWidth: 6,
			gridHeight: 2,
			content: {
				text: { nl: 'Goedemorgen allemaal', en: 'Good morning all' },
				contentMode: 'markdown',
			},
		})
		// The GIVEN as stored: the map comes back as sent.
		const stored = await placements(jan, dash.id)
		expect(stored.find((p) => Number(p.id) === both)?.customTitle).toEqual({
			nl: 'Wachttijd KCC',
			en: 'KCC waiting time',
		})

		const { context, page } = await signIn(browser, jan)
		try {
			await page.goto(`${APP}/`)
			const english = await card(page, both)
			await expect(head(english)).toContainText('KCC waiting time')
			await expect(head(english)).not.toContainText('Wachttijd')
			// No English value: the Dutch (primary) one.
			await expect(head(await card(page, dutchOnly))).toContainText(
				'Alleen Nederlands',
			)
			const body = await card(page, text)
			await expect(body).toContainText('Good morning all')
			await expect(body).not.toContainText('Goedemorgen')
			// One field without English is no reason for the page-wide note.
			await expect(
				page.locator('[data-testid="dashboard-language-fallback"]'),
			).toHaveCount(0)
		} finally {
			await context.close()
		}

		// The first paint, before any script: the server resolved the same title.
		const shell = await signIn(browser, jan)
		try {
			await shell.page.route(/\/apps\/launchpad\/js\//, (route) =>
				route.abort(),
			)
			await shell.page.goto(`${APP}/`)
			const frame = shell.page.locator(
				`#launchpad-first-paint [data-placement-id="${both}"]`,
			)
			await expect(frame).toHaveCount(1)
			await expect(frame).toContainText('KCC waiting time')
			await expect(frame).not.toContainText('Wachttijd')
			await expect(
				shell.page.locator(
					`#launchpad-first-paint [data-placement-id="${dutchOnly}"]`,
				),
			).toContainText('Alleen Nederlands')
		} finally {
			await shell.context.close()
		}
	})

	test('a label inside a container shows its English text, as the same label on the grid does', async ({
		browser,
	}) => {
		// @e2e widget-texts-per-language::a-card-inside-a-container
		const jan = await person('e2e-wtl-jan-box')
		const dash = await bilingual(jan, 'Container')
		const containerTitle = { nl: `Bak ${RUN}`, en: `Box ${RUN}` }
		await place(jan, dash.id, {
			widgetId: 'container',
			gridX: 0,
			gridY: 0,
			gridWidth: 6,
			gridHeight: 4,
			content: {
				title: containerTitle,
				backgroundColor: 'transparent',
				padding: 'medium',
				placements: [
					{
						type: 'label',
						content: {
							text: { nl: 'Binnen de bak', en: 'Inside the box' },
						},
						gridX: 0,
						gridY: 0,
						gridWidth: 4,
						gridHeight: 2,
					},
				],
			},
		})
		const top = await place(jan, dash.id, {
			widgetId: 'label',
			gridX: 6,
			gridY: 0,
			gridWidth: 4,
			gridHeight: 1,
			content: { text: { nl: 'Op het raster', en: 'On the grid' } },
		})

		const { context, page } = await signIn(browser, jan)
		try {
			await page.goto(`${APP}/`)
			await expect(await card(page, top)).toContainText('On the grid')
			const box = page.locator('.container-widget').filter({
				has: page.locator('.container-widget__title', {
					hasText: containerTitle.en,
				}),
			})
			await expect(box).toBeVisible({ timeout: 30_000 })
			await expect(box).toContainText('Inside the box')
			await expect(box).not.toContainText('Binnen de bak')
			// Never the map itself as text.
			await expect(box).not.toContainText('{')
		} finally {
			await context.close()
		}
	})

	test('a tile titled only in its tileTitle column reads "Chatten" to a Dutch reader, on the grid and inside a container', async ({
		browser,
	}) => {
		// @e2e widget-texts-per-language::a-launcher-tiles-own-title
		const jan = await person('e2e-wtl-jan-tile')
		const dash = await bilingual(jan, 'Tegel')
		const created = await jan.api.post(`${API}/dashboard/${dash.id}/tile`, {
			data: {
				title: 'Chat',
				icon: '💬',
				iconType: 'emoji',
				bgColor: '#1f5f8b',
				textColor: '#ffffff',
				linkType: 'url',
				linkValue: 'https://example.org/chat',
				gridX: 0,
				gridY: 0,
			},
		})
		expect(created.status(), await created.text()).toBe(201)
		const tile = Number((await created.json()).id)
		// The tile's name lives in its column only, per language; the content has no title.
		const stored = (await placements(jan, dash.id)).find(
			(p) => Number(p.id) === tile,
		)!
		const content = {
			...(typeof stored.content === 'string'
				? JSON.parse(stored.content || '{}')
				: (stored.content ?? {})),
		}
		delete content.title
		const named = await jan.api.put(`${API}/widgets/${tile}`, {
			data: { tileTitle: { en: 'Chat', nl: 'Chatten' }, content },
		})
		expect(named.status(), await named.text()).toBe(200)
		await place(jan, dash.id, {
			widgetId: 'container',
			gridX: 4,
			gridY: 0,
			gridWidth: 6,
			gridHeight: 4,
			content: {
				title: `Tegels ${RUN}`,
				sortBy: 'alphabetical',
				backgroundColor: 'transparent',
				padding: 'medium',
				placements: [
					{
						type: 'tile',
						tileTitle: { en: 'Zebra', nl: 'Aap' },
						content: {
							icon: '✉️',
							iconType: 'emoji',
							backgroundColor: '#1f5f8b',
							textColor: '#ffffff',
							linkType: 'url',
							linkValue: 'https://example.org/mail',
						},
						gridX: 0,
						gridY: 0,
						gridWidth: 2,
						gridHeight: 2,
					},
					{
						type: 'tile',
						content: {
							title: 'Mier',
							icon: '📅',
							iconType: 'emoji',
							backgroundColor: '#1f5f8b',
							textColor: '#ffffff',
							linkType: 'url',
							linkValue: 'https://example.org/agenda',
						},
						gridX: 2,
						gridY: 0,
						gridWidth: 2,
						gridHeight: 2,
					},
				],
			},
		})
		await setLanguage(jan.username, 'nl')

		const { context, page } = await signIn(browser, jan)
		try {
			await page.goto(`${APP}/`)
			const gridTile = page.locator(`.grid-stack-item[gs-id="${tile}"]`)
			await expect(gridTile).toContainText('Chatten', { timeout: 60_000 })
			await expect(gridTile).not.toContainText('{')
			const box = page.locator('.container-widget').filter({
				has: page.locator('.container-widget__title', {
					hasText: `Tegels ${RUN}`,
				}),
			})
			await expect(box).toBeVisible()
			await expect(box).toContainText('Aap')
			await expect(box).not.toContainText('Zebra')
			await expect(box).not.toContainText('{')
			// Sorted A to Z by the Dutch text: "Aap" before "Mier" (by English, "Zebra" would come last).
			const words = await box.innerText()
			expect(words.indexOf('Mier'), words).toBeGreaterThanOrEqual(0)
			expect(words.indexOf('Aap'), words).toBeLessThan(words.indexOf('Mier'))
		} finally {
			await context.close()
		}
	})
})

test.describe('REQ-WTL-003 the anonymous render paths are resolved on the server', () => {
	test('a kiosk screen opened with ?lang=en shows the English texts and falls back per field to Dutch', async ({
		browser,
	}) => {
		// @e2e widget-texts-per-language::kiosk-screen-in-english
		const sanne = await person('e2e-wtl-kiosk')
		const dash = await bilingual(sanne, 'Kiosk')
		await place(sanne, dash.id, {
			widgetId: 'text',
			gridX: 0,
			gridY: 0,
			gridWidth: 6,
			gridHeight: 2,
			content: {
				text: {
					nl: `Welkom op het scherm ${RUN}`,
					en: `Welcome to the screen ${RUN}`,
				},
				contentMode: 'markdown',
			},
		})
		await place(sanne, dash.id, {
			widgetId: 'text',
			gridX: 6,
			gridY: 0,
			gridWidth: 6,
			gridHeight: 2,
			content: {
				text: `Alleen in het Nederlands ${RUN}`,
				contentMode: 'markdown',
			},
		})
		await publish(sanne, dash.uuid)
		const made = await admin.post(`${API}/kiosk/playlists`, {
			data: {
				name: `E2E talen ${RUN}`,
				entries: [{ dashboardUuid: dash.uuid, dwellSeconds: 60 }],
				refreshSeconds: 300,
			},
		})
		expect(made.status(), await made.text()).toBe(201)
		const playlist = await made.json()
		playlists.push(Number(playlist.id))

		const screen = await browser.newContext({
			storageState: { cookies: [], origins: [] },
		})
		try {
			const page = await screen.newPage()
			await page.goto(`${APP}/kiosk/${playlist.token}?lang=en`)
			const texts = page.locator(KIOSK_TEXT)
			await expect(
				texts.filter({ hasText: `Welcome to the screen ${RUN}` }),
			).toBeVisible({ timeout: 30_000 })
			await expect(
				texts.filter({ hasText: `Alleen in het Nederlands ${RUN}` }),
			).toBeVisible()
			await expect(
				page.locator('[data-testid="kiosk-layer-current"]'),
			).not.toContainText('Welkom op het scherm')

			// The same link without a language shows the primary.
			await page.goto(`${APP}/kiosk/${playlist.token}`)
			await expect(
				texts.filter({ hasText: `Welkom op het scherm ${RUN}` }),
			).toBeVisible({ timeout: 30_000 })
			await expect(
				page.locator('[data-testid="kiosk-layer-current"]'),
			).not.toContainText('Welcome to the screen')
		} finally {
			await screen.close()
		}
	})

	test('a public share opened by a German browser shows the Dutch texts, holds no English, and says it is in the primary language', async ({
		browser,
	}) => {
		// @e2e widget-texts-per-language::public-share-in-german
		const sanne = await person('e2e-wtl-share')
		const dash = await bilingual(sanne, 'Deel')
		await place(sanne, dash.id, {
			widgetId: 'text',
			gridX: 0,
			gridY: 0,
			gridWidth: 6,
			gridHeight: 2,
			content: {
				text: { nl: `Openingstijden ${RUN}`, en: `Opening hours ${RUN}` },
				contentMode: 'markdown',
			},
		})
		await publish(sanne, dash.uuid)
		const created = await sanne.api.post(
			`${API}/dashboards/${dash.uuid}/public-share`,
			{
				data: { expiresAt: '2099-12-31T23:59:59Z' },
			},
		)
		expect(created.status(), await created.text()).toBe(201)
		const token = (await created.json()).token

		const visitor = await browser.newContext({
			storageState: { cookies: [], origins: [] },
			locale: 'de-DE',
			extraHTTPHeaders: { 'Accept-Language': 'de-DE,de;q=0.9' },
		})
		try {
			const page = await visitor.newPage()
			const data = page.waitForResponse(
				(r) => r.url().includes(`/s/${token}/data`),
				{ timeout: 60_000 },
			)
			await page.goto(`${APP}/s/${token}`)
			const payload = await (await data).text()
			await expect(
				page
					.locator(PUBLIC_WIDGET_TEXT)
					.filter({ hasText: `Openingstijden ${RUN}` }),
			).toBeVisible({ timeout: 30_000 })
			// The payload is resolved on the server: the other language is not in it.
			expect(payload).toContain(`Openingstijden ${RUN}`)
			expect(payload).not.toContain('Opening hours')
			// "Shown in the primary language", in the visitor's German (l10n/de.js).
			await expect(
				page.locator('[data-testid="dashboard-language-fallback"]'),
			).toHaveText('In der primären Sprache angezeigt')
		} finally {
			await visitor.close()
		}

		// A share link that names English gets English, and no note.
		const anon = await request.newContext({
			baseURL: BASE_URL,
			storageState: { cookies: [], origins: [] },
		})
		try {
			const english = await (
				await anon.get(`${APP}/s/${token}/data?lang=en`)
			).json()
			expect(JSON.stringify(english.placements)).toContain(
				`Opening hours ${RUN}`,
			)
			expect(english.languages).toMatchObject({
				currentLanguage: 'en',
				isFallback: false,
			})
		} finally {
			await anon.dispose()
		}
	})
})

test.describe('REQ-WTL-006 the Languages tab shows how complete each language is', () => {
	test('English reads "2 of 3 widget texts, 1 fall back to Dutch"; removing English takes its texts out of every widget', async ({
		browser,
	}) => {
		// @e2e widget-texts-per-language::completeness
		// @e2e widget-texts-per-language::remove-a-language
		const sanne = await person('e2e-wtl-tab')
		const dash = await bilingual(sanne, 'Tab')
		const ids = [
			await place(sanne, dash.id, {
				widgetId: 'announcements',
				gridX: 0,
				gridY: 0,
				gridWidth: 4,
				gridHeight: 3,
				customTitle: { nl: 'Nieuws', en: 'News' },
			}),
			await place(sanne, dash.id, {
				widgetId: 'announcements',
				gridX: 4,
				gridY: 0,
				gridWidth: 4,
				gridHeight: 3,
				customTitle: { nl: 'Agenda', en: 'Calendar' },
			}),
			await place(sanne, dash.id, {
				widgetId: 'announcements',
				gridX: 8,
				gridY: 0,
				gridWidth: 4,
				gridHeight: 3,
				customTitle: 'Werkvoorraad',
			}),
		]

		const { context, page } = await signIn(browser, sanne)
		try {
			await page.goto(`${APP}/`)
			await switchToDashboard(page, dash.name)
			await openDashboardSettings(page)
			await page.locator('[data-test="config-tab-languages"]').click()
			const panel = page.locator('[data-test="config-panel-languages"]')
			await expect(panel).toBeVisible()
			const rows = panel.locator('[data-testid="language-row"]')
			const row = (language: string) =>
				rows.filter({
					has: page.locator('.languages-tab__head strong', {
						hasText: new RegExp(`^${language}$`),
					}),
				})
			await expect(
				row('English').getByTestId('language-completeness'),
			).toContainText('2 of 3 widget texts, 1 fall back to Dutch')
			await expect(
				row('Dutch').getByTestId('language-completeness'),
			).toContainText('All 3 widget texts filled')

			await row('English').getByTestId('language-delete').click()
			const confirm = page.locator('[data-testid="language-remove-confirm"]')
			await expect(confirm).toBeVisible()
			await expect(confirm).toContainText('English')
			const removed = page.waitForResponse(
				(r) =>
					r.url().includes(`/dashboards/${dash.uuid}/translations/en`)
					&& r.request().method() === 'DELETE',
			)
			await confirm.getByRole('button', { name: 'Remove language' }).click()
			expect((await removed).status()).toBeLessThan(300)
			await expect(rows).toHaveCount(1)
			await expect(row('English')).toHaveCount(0)
		} finally {
			await context.close()
		}

		const after = await placements(sanne, dash.id)
		for (const id of ids) {
			const title = after.find((p) => Number(p.id) === id)?.customTitle
			expect(JSON.stringify(title), `placement ${id}`).not.toContain('"en"')
		}
		expect(after.find((p) => Number(p.id) === ids[0])?.customTitle).toEqual(
			'Nieuws',
		)
	})
})
