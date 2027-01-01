/*!
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The embed SDK on a real host page: several embeds on one page that keep
 * their events apart, removing one handler while another keeps receiving,
 * resize answered by the iframe, and a refused token that render() reports
 * with its code at once.
 *
 * The host page is a small server on 127.0.0.1 (another origin than the
 * instance), loading the UMD bundle the instance serves, as a website
 * embedding LaunchPad would. embedded-analytics.spec.ts covers the first
 * handshake and one drill-down; this file covers what a host page does
 * with the embeds after that.
 *
 * Gate-19 @e2e traceability:
 *   @e2e embedded-analytics::610-multiple-embeds-on-same-page
 *   @e2e embedded-analytics::69-event-listener-management
 *   @e2e embedded-analytics::65-resize-api-for-responsive-layout
 *   @e2e embedded-analytics::68-error-handling-in-sdk
 *
 * @spec openspec/specs/embedded-analytics/spec.md
 */

import type { APIRequestContext, BrowserContext, Page } from '@playwright/test'
import type { Server } from 'node:http'
import type { AddressInfo } from 'node:net'

import { expect, request, test } from '@playwright/test'
import { createServer } from 'node:http'
import { BASE_URL } from './support/baseUrl.ts'
import { adminContext, API, publishForRecipients } from './support/principals.ts'

const APP = '/index.php/apps/launchpad'
const SDK = `${BASE_URL}${APP}/embed-sdk/embed-sdk.umd.js`
const STAMP = Date.now().toString(36)
const TEXT_MARKER = `Embed SDK marker ${STAMP}`

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)

/** What the host page keeps on `window`. */
interface HostWindow {
	state: string[]
	events: Array<Array<{ handler: string; payload: unknown }>>
	embeds: Array<{
		on: (type: string, handler: (payload: unknown) => void) => unknown
		off: (type: string, handler?: (payload: unknown) => void) => unknown
		resize: () => Promise<{ width: number; height: number }>
	}>
	handlers: Record<string, (payload: unknown) => void>
}

/**
 * The host page: loads the SDK from `?sdk=`, makes one container per entry
 * of the JSON array in `?configs=` and renders each. `window.state[i]` is
 * `ready` or `failed:<code>:<message>`; `window.embeds[i]` is the embed.
 */
const HOST_PAGE =
	'<!doctype html><html lang="en"><head><meta charset="utf-8"><title>SDK host page</title></head>'
	+ '<body><script>window.state = []; window.events = []; window.embeds = []; window.handlers = {};</script>'
	+ '<script src="{SDK}"></script>'
	+ '<script>'
	+ 'const configs = JSON.parse(new URLSearchParams(location.search).get("configs"));'
	+ 'configs.forEach((config, i) => {'
	+ '  const box = document.createElement("div"); box.id = "e" + i; box.style.width = "900px"; box.style.height = "500px";'
	+ '  document.body.appendChild(box); window.state[i] = "loading"; window.events[i] = [];'
	+ '  window.LaunchPadEmbed.render(box, config).then('
	+ '    (embed) => { window.embeds[i] = embed; window.state[i] = "ready"; },'
	+ '    (failure) => { window.state[i] = "failed:" + (failure.code || "") + ":" + failure.message; });'
	+ '});'
	+ '</script></body></html>'

let admin: APIRequestContext
let anon: APIRequestContext
let dashboard: { id: number; uuid: string } | null = null
let server: Server
let hostOrigin = ''
let context: BrowserContext | null = null
const issuedIds: string[] = []

/**
 * Issue a drill-down token for the seeded dashboard, framed by the host page.
 *
 * @return the JWT.
 */
async function issueToken(): Promise<string> {
	const res = await admin.post(`${API}/embed-tokens`, {
		data: {
			name: `e2e sdk ${STAMP} ${issuedIds.length}`,
			subject: { type: 'dashboard', id: dashboard?.uuid },
			scope: {
				mode: 'read-with-interactions',
				allowedFilters: [],
				allowedActions: ['drillDown'],
			},
			hostOrigins: [hostOrigin],
		},
	})
	const text = await res.text()
	expect(res.status(), `POST /api/embed-tokens: ${text}`).toBe(201)
	const body = JSON.parse(text)
	issuedIds.push(String(body.id))
	return String(body.jwt)
}

/**
 * The SDK config of the seeded dashboard.
 *
 * @param token the JWT.
 * @return the config render() takes.
 */
function configFor(token: string): Record<string, unknown> {
	return {
		baseUrl: `${BASE_URL}${APP}`,
		token,
		subjectType: 'dashboard',
		subjectId: dashboard?.uuid,
		timeout: 20_000,
	}
}

/**
 * Open the host page rendering one embed per config, without a Nextcloud
 * session, and wait until every embed settled.
 *
 * @param configs the configs.
 * @return the page.
 */
async function openHost(configs: Array<Record<string, unknown>>): Promise<Page> {
	const page = await (context as BrowserContext).newPage()
	const query = new URLSearchParams({ sdk: SDK, configs: JSON.stringify(configs) })
	await page.goto(`${hostOrigin}/?${query}`)
	await expect
		.poll(
			() =>
				page.evaluate(() =>
					(window as unknown as HostWindow).state.every(
						(state) => state !== 'loading',
					),
				),
			{ timeout: 45_000 },
		)
		.toBe(true)
	return page
}

/**
 * The events each embed's handlers received so far.
 *
 * @param page the host page.
 * @return per embed, the handler names in order.
 */
function received(page: Page): Promise<string[][]> {
	return page.evaluate(() =>
		(window as unknown as HostWindow).events.map((list) =>
			list.map((event) => event.handler),
		),
	)
}

/**
 * Click the first drill-down tile inside one embed.
 *
 * @param page the host page.
 * @param index the embed.
 * @return nothing.
 */
async function drillDown(page: Page, index: number): Promise<void> {
	await page.locator(`#e${index}`).scrollIntoViewIfNeeded()
	const tile = page
		.frameLocator(`#e${index} iframe`)
		.locator('a.public-share-view__tile')
		.first()
	await expect(tile).toBeVisible({ timeout: 30_000 })
	await tile.click()
}

test.beforeAll(async ({ browser }) => {
	admin = await adminContext()
	anon = await request.newContext({
		baseURL: BASE_URL,
		storageState: { cookies: [], origins: [] },
	})
	const bundle = await anon.get(SDK)
	expect(
		bundle.status(),
		`the instance serves the SDK; build it with \`npm run build:embed-sdk\`: ${SDK}`,
	).toBe(200)

	server = createServer((req, res) => {
		const url = new URL(req.url ?? '/', 'http://127.0.0.1')
		res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' })
		res.end(
			HOST_PAGE.replace(
				'{SDK}',
				(url.searchParams.get('sdk') ?? '').replace(/"/g, '&quot;'),
			),
		)
	})
	await new Promise<void>((resolve) => server.listen(0, '127.0.0.1', resolve))
	hostOrigin = `http://127.0.0.1:${(server.address() as AddressInfo).port}`

	const created = await admin.post(`${API}/dashboard`, {
		data: { name: `Embed SDK e2e ${STAMP}` },
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	const dash = (await created.json()).dashboard
	dashboard = { id: Number(dash.id), uuid: String(dash.uuid) }
	const widget = await admin.post(`${API}/dashboard/${dashboard.id}/widgets`, {
		data: {
			widgetId: 'text',
			gridX: 0,
			gridY: 4,
			gridWidth: 6,
			gridHeight: 2,
			content: { text: TEXT_MARKER },
		},
	})
	expect(widget.status(), await widget.text()).toBe(201)
	await publishForRecipients(admin, dashboard.id)

	// Tall enough to hold the three embeds the first test stacks.
	context = await browser.newContext({
		storageState: { cookies: [], origins: [] },
		viewport: { width: 1280, height: 1700 },
	})
})

test.afterAll(async () => {
	await context?.close()
	for (const id of issuedIds) {
		await admin.post(`${API}/embed-tokens/${id}/revoke`, {
			data: { reason: 'no_longer_needed' },
		})
	}
	if (dashboard) {
		await admin.delete(`${API}/dashboard/${dashboard.id}`)
	}
	if (server) {
		await new Promise<void>((resolve) => server.close(() => resolve()))
	}
	await anon?.dispose()
	await admin?.dispose()
})

// @e2e embedded-analytics::610-multiple-embeds-on-same-page
// @e2e embedded-analytics::69-event-listener-management
test('three embeds on one page keep their events apart, and off() removes only the handler it names', async () => {
	const configs = [
		configFor(await issueToken()),
		configFor(await issueToken()),
		configFor(await issueToken()),
	]
	const page = await openHost(configs)
	expect(
		await page.evaluate(() => (window as unknown as HostWindow).state),
	).toEqual(['ready', 'ready', 'ready'])
	await expect(page.locator('iframe')).toHaveCount(3)

	// Handler `a` on every embed; a second handler `b` on the middle one.
	await page.evaluate(() => {
		const host = window as unknown as HostWindow
		host.embeds.forEach((embed, i) => {
			host.handlers[`a${i}`] = (payload) =>
				host.events[i].push({ handler: 'a', payload })
			embed.on('drillDown', host.handlers[`a${i}`])
		})
		host.handlers.b1 = (payload) =>
			host.events[1].push({ handler: 'b', payload })
		host.embeds[1].on('drillDown', host.handlers.b1)
	})

	await drillDown(page, 1)
	await expect
		.poll(() => received(page), { timeout: 10_000 })
		.toEqual([[], ['a', 'b'], []])

	// off() with the handler: `a` stops on the middle embed, `b` goes on.
	await page.evaluate(() => {
		const host = window as unknown as HostWindow
		host.embeds[1].off('drillDown', host.handlers.a1)
	})
	await drillDown(page, 1)
	await expect
		.poll(() => received(page), { timeout: 10_000 })
		.toEqual([[], ['a', 'b', 'b'], []])

	// The other embeds still have their own `a`, and only they hear their clicks.
	await drillDown(page, 2)
	await expect
		.poll(() => received(page), { timeout: 10_000 })
		.toEqual([[], ['a', 'b', 'b'], ['a']])
	await drillDown(page, 0)
	await expect
		.poll(() => received(page), { timeout: 10_000 })
		.toEqual([['a'], ['a', 'b', 'b'], ['a']])
	await page.close()
})

// @e2e embedded-analytics::65-resize-api-for-responsive-layout
test('resize() posts the new container size and resolves once the iframe answers', async () => {
	const page = await openHost([configFor(await issueToken())])
	expect(
		await page.evaluate(() => (window as unknown as HostWindow).state),
	).toEqual(['ready'])
	await expect(page.frameLocator('#e0 iframe').getByText(TEXT_MARKER)).toBeVisible(
		{ timeout: 30_000 },
	)

	for (const [width, height] of [
		[600, 400],
		[1100, 700],
	]) {
		const answer = await page.evaluate(
			async ([w, h]) => {
				const box = document.getElementById('e0') as HTMLElement
				box.style.width = `${w}px`
				box.style.height = `${h}px`
				return (window as unknown as HostWindow).embeds[0].resize()
			},
			[width, height],
		)
		expect(answer.width, 'the iframe measured the new width').toBe(width)
		expect(answer.height).toBeGreaterThan(0)
		const inner = await page
			.frameLocator('#e0 iframe')
			.locator('html')
			.evaluate((el) => el.clientWidth)
		expect(inner, 'the embed lays out at the new width').toBe(width)
	}
	await page.close()
})

// @e2e embedded-analytics::68-error-handling-in-sdk
test('render() rejects at once with the refusal code for a forged or a revoked token', async () => {
	const [header, claims] = (await issueToken()).split('.')
	const forged = `${header}.${claims}.AAAA`
	const revoked = await issueToken()
	const revoke = await admin.post(
		`${API}/embed-tokens/${issuedIds[issuedIds.length - 1]}/revoke`,
		{ data: { reason: 'no_longer_needed' } },
	)
	expect(revoke.status(), await revoke.text()).toBeLessThan(300)

	const started = Date.now()
	const page = await openHost([configFor(forged), configFor(revoked)])
	const states = await page.evaluate(() => (window as unknown as HostWindow).state)
	expect(states[0], 'a forged signature is reported with its code').toMatch(
		/^failed:invalid_token:/,
	)
	expect(states[1], 'a revoked token is reported with its code').toMatch(
		/^failed:token_revoked:/,
	)
	// configFor() waits 20 s for an answer: the refusal arrives long before that.
	expect(Date.now() - started).toBeLessThan(15_000)
	// A refused render() removes its iframe again.
	await expect(page.locator('iframe')).toHaveCount(0)
	await page.close()
})
