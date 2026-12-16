/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The three scenarios of the open change tile-form-board-sync (REQ-TILE-040
 * to REQ-TILE-042, a delta on `tiles`): the tile form as board
 * LpEditTile draws it, a group's sort order set from that form, and the
 * last availability check shown under its switch. Gate-19 reads a delta
 * scenario as `tiles::<slug>`, so until this file the three were uncited.
 *
 * THE FIXTURE
 * ===========
 * Pieter is a throwaway account (English, the scenarios' language) with one
 * personal dashboard, "My workspace":
 *   - "Case system", a single sign-on tile (`linkType: sso`, on a launch
 *     template this spec adds and removes) that opens in a new tab
 *     (`content.linkTarget: new-tab`);
 *   - "Work apps", a group of three tiles (Case system, Mail, Calendar). A
 *     group of tiles is a container on development, made here through the
 *     bookmark import, the one path that writes a container with children
 *     (as container-tile-sorting does). Its `content.sortBy` is the group's
 *     order; `last-used` is the stored name of "Last used first"
 *     (src/utils/tileSort.js).
 *
 * "For every reader": a tile's use is counted in the reader's own browser
 * (REQ-TSO), so the test opens the group in two browsers with different use
 * and requires each to put its own last-opened tile first.
 *
 * The availability test gives Case system a health ping on a small HTTP
 * server this spec starts (as service-health-ping does): Nextcloud must reach
 * it on HEALTH_PING_FIXTURE_HOST (then LIVE_TILE_FIXTURE_HOST, then
 * 127.0.0.1). When it cannot, the test skips and says so. The scenario's
 * "10:40" is the time of the last check, so the test reads that time from
 * `GET /api/health-ping/{id}` and requires the form to show it.
 *
 * Not serial on purpose: all three are expected red, and a serial file would
 * skip every test after the first.
 *
 * EXPECTED RED (the change's tasks.md has every item open)
 * ============
 * edit-the-case-system-tile: the form is "Edit Tile" with Title, Icon,
 *   colours and an "Opens" select (src/modals/TileEditor.vue); it has no
 *   group, no choice cards and no open-in cards.
 * sort-a-group-by-use: a tile inside a container has no form of its own, and
 *   the sort order is a field of the container form.
 * a-reachable-tile: the form shows no result of the last check.
 *
 * Written in the cloud lane without a live instance; not yet run.
 *
 * Gate-19 @e2e traceability:
 *   @e2e tiles::edit-the-case-system-tile
 *   @e2e tiles::icon-type
 *   @e2e tiles::edit-from-the-right-click-menu
 *   @e2e tiles::sort-a-group-by-use
 *   @e2e tiles::a-reachable-tile
 *   @e2e tiles::move-a-tile-from-the-dashboard-into-a-group
 *
 * move-a-tile-from-the-dashboard-into-a-group uses a group and a tile of its
 * own (Archive, Reports), so the other scenarios keep theirs. Its compulsory
 * line (a tile the administrator's start page makes compulsory does not move)
 * and the availability keys are held by the unit tests of Views
 * (src/views/__tests__/Views.groupTiles.methods.spec.js).
 *
 * @spec openspec/changes/archive/2026-11-25-tile-form-board-sync/specs/tiles/spec.md
 */

import type {
	APIRequestContext,
	Browser,
	BrowserContext,
	Locator,
	Page,
} from '@playwright/test'
import type { IncomingMessage, Server, ServerResponse } from 'node:http'
import type { AddressInfo } from 'node:net'
import type { OwnDashboard } from './support/ownDashboard.ts'

import { expect, test } from '@playwright/test'
import { createServer } from 'node:http'
import { readSettings, writeSettings } from './support/adminSettings.ts'
import { storedContent, tileOf } from './support/appTiles.ts'
import { enterEditMode } from './support/dashboardSwitcher.ts'
import { setLanguage } from './support/orWidget.ts'
import {
	nextLayoutSave,
	openOwnDashboard,
	placedWidgetCount,
	readPlacements,
	setUpOwnDashboard,
	tearDownOwnDashboard,
} from './support/ownDashboard.ts'
import { adminContext, API } from './support/principals.ts'
import { openPrivateHatch } from './support/privateHatch.ts'

const STAMP = `${Date.now()}`
const DASHBOARD = `My workspace ${STAMP}`
const GROUP = `Work apps ${STAMP}`
const CASE_SYSTEM = 'Case system'
const GROUP_TILES = [CASE_SYSTEM, 'Mail', 'Calendar']
const SSO_KEY = `e2e-idp-${STAMP}`
const CONFIG = '/ocs/v2.php/apps/provisioning_api/api/v1/config/apps/launchpad'
const FIXTURE_HOST =
	process.env.HEALTH_PING_FIXTURE_HOST
	|| process.env.LIVE_TILE_FIXTURE_HOST
	|| '127.0.0.1'

/** The form's fields, in the order REQ-TILE-040 names them. */
/** Board LpConfigureWidget: the tile form's title. */
const TILE_FORM_TITLE = 'Set up widget: App or link tile'

const FIELD_ORDER = [
	/^Name$/,
	/^Group$/,
	// Since app-link-tile-widget (board LpEditTile) the form starts with
	// "What does the tile open?" and has no Tile type: a sign-on tile shows
	// "How it opens" with its sign-on template and app id (REQ-TILE-040).
	/^How it opens$/,
	/^Sign-on template$/,
	/^App id$/,
	/^Internal address/,
	/^Open in$/,
	/^Icon$/,
	/^Sort order in this group$/,
	/^Check availability$/,
]

/**
 * The fields of the Appearance column beside them (LpEditTile as built by
 * app-link-tile-widget: preview, Tile colour, Text colour, what is on the tile).
 */
const APPEARANCE_FIELDS = [/^Tile colour$/, /^Text colour$/]

let own: OwnDashboard
let admin: APIRequestContext
let templatesBefore: unknown = []
let caseSystemId = 0
let groupId = 0
let groupContent: Record<string, any> = {}

test.setTimeout(150_000)

/**
 * Open Pieter's dashboard.
 *
 * @param browser The browser.
 * @return The context and page.
 */
async function open(
	browser: Browser,
): Promise<{ context: BrowserContext; page: Page }> {
	const count = await placedWidgetCount(own.owner.api, own.id)
	return openOwnDashboard(browser, own, count)
}

/**
 * Open Edit tile on a tile, in edit mode.
 *
 * @param page The page.
 * @param tile The tile element.
 * @param name The tile name.
 * @return The form dialog.
 */
async function openTileForm(
	page: Page,
	tile: Locator,
	name: string,
): Promise<Locator> {
	await enterEditMode(page)
	await tile
		.getByRole('button', { name: /tile menu|edit tile/i })
		.first()
		.click()
	// The tile menu opens a moment after the click; wait for it (or for a form opened directly).
	const item = page.getByRole('menuitem', { name: /edit tile/i })
	const form = page.getByRole('dialog', { name: TILE_FORM_TITLE })
	await expect(item.or(form).first()).toBeVisible({ timeout: 10_000 })
	if (await item.isVisible()) {
		await item.click()
	}
	await expect(form).toBeVisible({ timeout: 10_000 })
	await expect(
		form.getByRole('textbox', { name: 'Name', exact: true }),
	).toHaveValue(name)
	return form
}

/**
 * Click an option of the open select. NcSelect draws its list at the end of
 * the page, outside the dialog, so it is not reached by role from the form.
 *
 * @param page The page.
 * @param label The option's text.
 * @return Nothing.
 */
async function chooseOption(page: Page, label: string): Promise<void> {
	await page
		.locator('li[role="option"]')
		.filter({ hasText: label })
		.first()
		.click()
}

/**
 * The top of each named field's label in the form, in document order.
 *
 * @param form The form dialog.
 * @param label The field label.
 * @return The label's box.
 */
async function labelBox(
	form: Locator,
	label: RegExp,
): Promise<{ x: number; y: number }> {
	const field = form.getByText(label).first()
	await expect(field, `the form has no field ${label}`).toBeVisible()
	const box = await field.boundingBox()
	return { x: box!.x, y: box!.y }
}

test.beforeAll(async () => {
	admin = await adminContext()
	const settings = await readSettings(admin)
	templatesBefore = settings.ssoLaunchTemplates ?? []
	await writeSettings(admin, {
		ssoLaunchTemplates: [
			...(templatesBefore as unknown[]),
			{
				key: SSO_KEY,
				name: 'E2E IdP',
				urlTemplate: 'https://idp.e2e.invalid/start/{appId}',
			},
		],
	})

	own = await setUpOwnDashboard('e2e-tile-form', DASHBOARD)
	await setLanguage(own.owner, 'en')

	const created = await own.owner.api.post(`${API}/dashboard/${own.id}/tile`, {
		data: {
			title: CASE_SYSTEM,
			icon: 'ViewDashboardOutline',
			iconType: 'mdi',
			bgColor: '#1f6feb',
			textColor: '#ffffff',
			linkType: 'sso',
			linkValue: '',
			gridX: 0,
			gridY: 0,
			content: {
				sso: { template: SSO_KEY, appId: 'zaaksysteem' },
				linkTarget: 'new-tab',
			},
		},
	})
	expect(created.status(), await created.text()).toBe(201)
	caseSystemId = Number((await created.json()).id)

	const imported = await own.owner.api.post(
		`${API}/dashboard/${own.id}/tiles/import`,
		{
			data: {
				folders: [
					{
						name: GROUP,
						bookmarks: GROUP_TILES.map((title) => ({
							title,
							url: `https://example.invalid/${title.toLowerCase().replace(' ', '-')}`,
						})),
					},
				],
				bookmarks: [],
			},
		},
	)
	expect(imported.status(), await imported.text()).toBe(201)
	const container = (await imported.json()).placements[0]
	groupId = Number(container.id)
	groupContent = container.content
	expect(groupContent.placements).toHaveLength(GROUP_TILES.length)
	// The group starts as placed, so a last-used order can only come from the form.
	const manual = await own.owner.api.put(`${API}/widgets/${groupId}`, {
		data: { content: { ...groupContent, sortBy: 'manual' } },
	})
	expect(manual.status(), await manual.text()).toBeLessThan(300)
})

test.afterAll(async () => {
	await tearDownOwnDashboard(own)
	if (admin) {
		await writeSettings(admin, { ssoLaunchTemplates: templatesBefore })
		await admin.dispose()
	}
})

// @e2e tiles::edit-the-case-system-tile
// @e2e tiles::icon-type
test('Edit tile on Case system shows the fields in board order, with its single sign-on and New tab chosen', async ({
	browser,
}) => {
	const { context, page } = await open(browser)
	try {
		const form = await openTileForm(
			page,
			tileOf(page, caseSystemId),
			CASE_SYSTEM,
		)

		// Under the title: "<group> · <dashboard>".
		await expect(
			form.getByText(
				new RegExp(`· ${DASHBOARD.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}$`),
			),
		).toBeVisible()

		// The fields in order: top to bottom, and left to right on a shared row.
		const boxes = []
		for (const label of FIELD_ORDER) {
			boxes.push({ label, ...(await labelBox(form, label)) })
		}
		for (let i = 1; i < boxes.length; i++) {
			const [a, b] = [boxes[i - 1], boxes[i]]
			const sameRow = Math.abs(a.y - b.y) < 4
			expect(
				sameRow ? b.x > a.x : b.y > a.y,
				`${b.label} comes before ${a.label}`,
			).toBe(true)
		}
		// Name and Group side by side.
		expect(Math.abs(boxes[0].y - boxes[1].y)).toBeLessThan(4)

		// Tile colour and Text colour sit in the Appearance column, to the right
		// of every field above, under its heading and in that order.
		const appearance = await labelBox(form, /^Appearance$/)
		const columnStart = Math.max(...boxes.map((box) => box.x))
		let previousY = appearance.y
		for (const label of APPEARANCE_FIELDS) {
			const box = await labelBox(form, label)
			expect(box.x, `${label} is in the Appearance column`).toBeGreaterThan(
				columnStart,
			)
			expect(
				Math.abs(box.x - appearance.x),
				`${label} lines up with Appearance`,
			).toBeLessThan(8)
			expect(box.y, `${label} comes below what is above it`).toBeGreaterThan(
				previousY,
			)
			previousY = box.y
		}

		// A link tile that opens through single sign-on: the sign-on template and the app id.
		await expect(
			form
				.getByRole('radiogroup', { name: 'What does the tile open?' })
				.getByRole('radio', { name: /^A link/ }),
		).toBeChecked()
		await expect(
			form.getByRole('combobox', { name: 'Sign-on template' }),
		).toBeVisible()
		await expect(
			form.getByRole('textbox', { name: 'App id', exact: true }),
		).not.toHaveValue('')

		// Open in: three choice cards, New tab chosen.
		const openIn = form.getByRole('radiogroup', { name: 'Open in' })
		for (const card of [
			'Same tab',
			'New tab',
			'In Launchpad, next to the tiles',
		]) {
			await expect(
				openIn.getByRole('radio', { name: new RegExp(`^${card}`) }),
			).toBeVisible()
		}
		await expect(openIn.getByRole('radio', { name: /^New tab/ })).toBeChecked()

		// Icon type: Icon, URL or File, each with its own picker under it.
		const iconType = form.getByRole('radiogroup', { name: 'Icon type' })
		for (const card of ['Icon', 'URL', 'File']) {
			await expect(
				iconType.getByRole('radio', { name: card, exact: true }),
			).toBeVisible()
		}
		await expect(
			form.getByRole('button', { name: 'Choose an icon' }),
		).toBeVisible()
		await iconType.getByText('URL', { exact: true }).click()
		await expect(
			form.getByRole('textbox', { name: 'Icon address' }),
		).toBeVisible()
		await expect(
			form.getByRole('button', { name: 'Choose an icon' }),
		).toHaveCount(0)
		await iconType.getByText('File', { exact: true }).click()
		await expect(
			form.getByRole('button', { name: 'Choose a file' }),
		).toBeVisible()
		await expect(
			form.getByRole('textbox', { name: 'Icon address' }),
		).toHaveCount(0)

		// Delete tile at the bottom left, Cancel and Save at the bottom right.
		const del = (await form
			.getByRole('button', { name: 'Delete tile' })
			.boundingBox())!
		const cancel = (await form
			.getByRole('button', { name: 'Cancel' })
			.boundingBox())!
		const save = (await form
			.getByRole('button', { name: 'Save' })
			.boundingBox())!
		expect(del.x).toBeLessThan(cancel.x)
		expect(cancel.x).toBeLessThan(save.x)
		expect(Math.abs(del.y - save.y)).toBeLessThan(8)
	} finally {
		await context.close()
	}
})

// @e2e tiles::edit-from-the-right-click-menu
test('Edit from the right-click menu opens the same tile form, without a second Appearance block', async ({
	browser,
}) => {
	const { context, page } = await open(browser)
	try {
		await enterEditMode(page)
		await tileOf(page, caseSystemId).click({ button: 'right' })
		await expect(
			page.locator('[data-testid="widget-context-menu"]'),
		).toBeVisible({ timeout: 5_000 })
		await page.locator('[data-testid="ctx-edit"]').click()

		const form = page.getByRole('dialog', { name: TILE_FORM_TITLE })
		await expect(form).toBeVisible({ timeout: 10_000 })
		await expect(
			form.getByRole('textbox', { name: 'Name', exact: true }),
		).toHaveValue(CASE_SYSTEM)
		await expect(
			form.getByRole('radiogroup', { name: 'Icon type' }),
		).toBeVisible()
		await expect(form.getByText('Show title', { exact: true })).toHaveCount(0)
		await expect(form.getByRole('combobox', { name: 'Icon type' })).toHaveCount(
			0,
		)
		await form.getByRole('button', { name: 'Cancel' }).click()
	} finally {
		await context.close()
	}
})

// @e2e tiles::sort-a-group-by-use
test("setting Sort order in this group to Last used first orders Work apps by each reader's last use", async ({
	browser,
}) => {
	const group = (page: Page): Locator =>
		page.locator(`.grid-stack-item[gs-id="${groupId}"] .container-widget`)
	const drawnOrder = async (page: Page): Promise<string[]> => {
		const tiles = group(page).locator('.container-widget__child')
		await expect(tiles).toHaveCount(GROUP_TILES.length)
		const drawn: Array<{ label: string; top: number; left: number }> = []
		for (const tile of await tiles.all()) {
			const box = (await tile.boundingBox())!
			drawn.push({
				label: (await tile.innerText()).trim(),
				top: Math.round(box.y),
				left: Math.round(box.x),
			})
		}
		drawn.sort((a, b) => a.top - b.top || a.left - b.left)
		return drawn.map((entry) => entry.label)
	}

	const { context, page } = await open(browser)
	try {
		const caseTile = group(page)
			.locator('.container-widget__child')
			.filter({ hasText: CASE_SYSTEM })
		const form = await openTileForm(page, caseTile, CASE_SYSTEM)
		await expect(form.getByLabel('Group', { exact: true })).toHaveValue(GROUP)
		const sort = form.getByLabel('Sort order in this group')
		await sort.click()
		await chooseOption(page, 'Last used first')
		await form.getByRole('button', { name: 'Save' }).click()
		// REQ-EDIT-002: the tile form changes the draft; the edit-mode Save stores it.
		expect((await nextLayoutSave(page, own.id)).status()).toBeLessThan(300)
		expect((await storedContent(own.owner.api, own.id, groupId)).sortBy).toBe(
			'last-used',
		)
	} finally {
		await context.close()
	}

	// Two readers, two browsers: each opens a different tile last.
	for (const last of ['Calendar', 'Mail']) {
		const reader = await open(browser)
		try {
			reader.context.on('page', (popup) => {
				popup.close().catch(() => undefined)
			})
			const other = GROUP_TILES.find(
				(title) => title !== last && title !== CASE_SYSTEM,
			)!
			await group(reader.page).getByText(other, { exact: true }).click()
			await reader.page.waitForTimeout(50)
			await group(reader.page).getByText(last, { exact: true }).click()
			// The imported links open in a new tab (closed above); go back to
			// the workspace either way, in case one navigated this tab.
			await reader.page.goto('/index.php/apps/launchpad/')
			const order = await drawnOrder(reader.page)
			expect(order[0], `the reader who opened ${last} last`).toBe(last)
			expect(order[1]).toBe(other)
		} finally {
			await reader.context.close()
		}
	}
})

test.describe('availability', () => {
	let server: Server | undefined
	let base = ''
	let hostsBefore: string | null = null
	let closeHatch: (() => Promise<void>) | null = null

	test.beforeAll(async () => {
		server = createServer((_req: IncomingMessage, res: ServerResponse) => {
			res.writeHead(200, { 'Content-Type': 'text/plain' })
			res.end('ok')
		})
		await new Promise<void>((resolve) =>
			server!.listen(0, '0.0.0.0', () => resolve()),
		)
		base = `http://${FIXTURE_HOST}:${(server.address() as AddressInfo).port}`
		const res = await admin.get(`${CONFIG}/healthping_allowed_hosts?format=json`)
		const data = res.ok() ? (await res.json())?.ocs?.data?.data : null
		hostsBefore = typeof data === 'string' && data !== '' ? data : null
		const hosts = hostsBefore ? (JSON.parse(hostsBefore) as string[]) : []
		const write = await admin.post(
			`${CONFIG}/healthping_allowed_hosts?format=json`,
			{
				form: {
					value: JSON.stringify([...new Set([...hosts, FIXTURE_HOST])]),
				},
			},
		)
		expect(write.ok(), `allow-list -> ${write.status()}`).toBeTruthy()
		// The fixture listens on a loopback address: open the private-address
		// hatch for these tests (REQ-ASET-022); afterAll restores it.
		closeHatch = await openPrivateHatch(admin)
	})

	test.afterAll(async () => {
		await closeHatch?.().catch(() => undefined)
		if (hostsBefore === null) {
			await admin.delete(`${CONFIG}/healthping_allowed_hosts?format=json`)
		} else {
			await admin.post(`${CONFIG}/healthping_allowed_hosts?format=json`, {
				form: { value: hostsBefore },
			})
		}
		if (server?.listening) {
			server.closeAllConnections()
			await new Promise<void>((resolve) => server!.close(() => resolve()))
		}
	})

	// @e2e tiles::a-reachable-tile
	test('with Check availability on, the form reads "Reachable at the last check, today <time of that check>"', async ({
		browser,
	}) => {
		const content = await storedContent(own.owner.api, own.id, caseSystemId)
		const ping = await own.owner.api.put(`${API}/widgets/${caseSystemId}`, {
			data: {
				content: {
					...content,
					healthPingEnabled: true,
					healthUrl: `${base}/ok`,
					expectedStatus: 200,
					pingInterval: 60,
				},
			},
		})
		expect(ping.status(), await ping.text()).toBeLessThan(300)

		// The last check, as the server holds it.
		let reading: { state?: string; checkedAt?: string } = {}
		await expect
			.poll(
				async () => {
					const res = await own.owner.api.get(
						`${API}/health-ping/${caseSystemId}`,
					)
					reading = res.ok() ? await res.json() : {}
					return reading.state
				},
				{ timeout: 20_000 },
			)
			.toBeDefined()
		test.skip(
			reading.state !== 'online',
			`Nextcloud never reached the fixture server on ${FIXTURE_HOST}; set HEALTH_PING_FIXTURE_HOST to an address it reaches`,
		)
		expect(reading.checkedAt, 'the reading has no time').toBeTruthy()

		const { context, page } = await open(browser)
		try {
			const time = await page.evaluate(
				(iso) =>
					new Date(iso).toLocaleTimeString('en-GB', {
						hour: '2-digit',
						minute: '2-digit',
					}),
				reading.checkedAt!,
			)
			const form = await openTileForm(
				page,
				tileOf(page, caseSystemId),
				CASE_SYSTEM,
			)
			const check = form
				.getByRole('switch', { name: 'Check availability' })
				.or(form.getByRole('checkbox', { name: 'Check availability' }))
			await expect(check.first()).toBeChecked()
			await expect(
				form.getByText(`Reachable at the last check, today ${time}`),
			).toBeVisible()
		} finally {
			await context.close()
		}
	})
})

// @e2e tiles::move-a-tile-from-the-dashboard-into-a-group
test('choosing a group in Edit tile moves a dashboard tile into that group, keeping its settings', async ({
	browser,
}) => {
	// A group and a tile of this test's own, so the other scenarios keep theirs.
	const archive = `Archive ${STAMP}`
	const imported = await own.owner.api.post(
		`${API}/dashboard/${own.id}/tiles/import`,
		{
			data: {
				folders: [
					{
						name: archive,
						bookmarks: [
							{
								title: 'Old intranet',
								url: 'https://example.invalid/old',
							},
						],
					},
				],
				bookmarks: [],
			},
		},
	)
	expect(imported.status(), await imported.text()).toBe(201)
	const archiveId = Number((await imported.json()).placements[0].id)

	const created = await own.owner.api.post(`${API}/dashboard/${own.id}/tile`, {
		data: {
			title: 'Reports',
			icon: 'ChartBar',
			iconType: 'mdi',
			bgColor: '#1f6feb',
			textColor: '#ffffff',
			linkType: 'url',
			linkValue: 'https://reports.example.invalid',
			gridX: 0,
			gridY: 6,
		},
	})
	expect(created.status(), await created.text()).toBe(201)
	const reportsId = Number((await created.json()).id)
	const settings = await own.owner.api.put(`${API}/widgets/${reportsId}`, {
		data: {
			content: { internalUrl: 'http://reports.local', linkTarget: 'new-tab' },
		},
	})
	expect(settings.status(), await settings.text()).toBeLessThan(300)

	const { context, page } = await open(browser)
	try {
		const form = await openTileForm(page, tileOf(page, reportsId), 'Reports')
		await form.getByRole('combobox', { name: 'Group', exact: true }).click()
		await chooseOption(page, archive)
		await form.getByRole('button', { name: 'Save' }).click()
		// REQ-EDIT-002: the move into the group is in the draft until Save.
		expect((await nextLayoutSave(page, own.id)).status()).toBeLessThan(300)

		// The group holds Reports as a tile at its bottom, with its settings.
		await expect
			.poll(
				async () =>
					(await readPlacements(own.owner.api, own.id)).some(
						(p) => Number(p.id) === reportsId,
					),
				{
					timeout: 10_000,
				},
			)
			.toBe(false)
		const group = await storedContent(own.owner.api, own.id, archiveId)
		expect(group.placements).toHaveLength(2)
		const tile = group.placements[1]
		expect(tile.type).toBe('tile')
		expect(tile.gridY).toBeGreaterThanOrEqual(
			group.placements[0].gridY + group.placements[0].gridHeight,
		)
		expect(tile.content).toMatchObject({
			title: 'Reports',
			linkType: 'url',
			linkValue: 'https://reports.example.invalid',
			internalUrl: 'http://reports.local',
			linkTarget: 'new-tab',
		})
		await expect(
			page
				.locator(
					`.grid-stack-item[gs-id="${archiveId}"] .container-widget__child`,
				)
				.filter({ hasText: 'Reports' }),
		).toBeVisible()
	} finally {
		await context.close()
	}
})
