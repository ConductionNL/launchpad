/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * "Only the listed addresses are asked" (tiles, REQ-TILE-044). The Services
 * to discover list holds Grafana at port 3110 and Uptime Kuma at port 3111,
 * and only Grafana answers. Opening the form on "An app" asks those two
 * addresses and no other: a stand-in on port 3112 that is NOT on the list
 * and answers like a service counts every request and must see none, and the
 * Uptime Kuma stand-in (port 3111, answers 503) must see at least one. Grafana
 * is listed with its port, Uptime Kuma is not.
 *
 * The stand-ins listen on this runner; Nextcloud reaches them at
 * `E2E_SERVICES_HOST` (default `http://localhost`). A runner where one of the
 * three ports is taken skips the test and says so.
 *
 * The ports are this spec's own: the server keeps each address's answer for
 * five minutes (FoundServicesService::CACHE_TTL_SECONDS), so on the Grafana
 * default 3000, which tiles-add-tiles-dialog.spec.ts also asks, an earlier
 * spec's answer stood in for this one's request and no request was counted.
 *
 * Gate-19 @e2e traceability:
 *   @e2e tiles::only-the-listed-addresses-are-asked
 *
 * @spec openspec/specs/tiles/spec.md
 */

import type { Browser, BrowserContext, Locator } from '@playwright/test'
import type { IncomingMessage, Server, ServerResponse } from 'node:http'
import type { OwnDashboard } from './support/ownDashboard.ts'

import { expect, test } from '@playwright/test'
import { createServer } from 'node:http'
import { enterEditMode } from './support/dashboardSwitcher.ts'
import { setLanguage } from './support/orWidget.ts'
import {
	openOwnDashboard,
	placedWidgetCount,
	setUpOwnDashboard,
	tearDownOwnDashboard,
} from './support/ownDashboard.ts'
import { adminContext, API } from './support/principals.ts'

const HOST = process.env.E2E_SERVICES_HOST?.trim() || 'http://localhost'
const GRAFANA_PORT = 3110
const KUMA_PORT = 3111
const UNLISTED_PORT = 3112
const DISCOVERABLE = `${API}/admin/discoverable-services`

let own: OwnDashboard
let earlier: unknown[] = []
const servers: Server[] = []
const hits = new Map<number, number>()

test.setTimeout(120_000)

/**
 * Start a stand-in on a port that counts every request and answers with a status.
 *
 * @param port The port.
 * @param grafana Whether it answers as Grafana does (200) or with 503.
 * @return Whether it is listening.
 */
async function standIn(port: number, grafana: boolean): Promise<boolean> {
	hits.set(port, 0)
	const server = createServer((req: IncomingMessage, res: ServerResponse) => {
		hits.set(port, (hits.get(port) ?? 0) + 1)
		if (!grafana) {
			res.writeHead(503)
			res.end()
			return
		}
		if ((req.url ?? '').startsWith('/api/health')) {
			res.writeHead(200, { 'Content-Type': 'application/json' })
			res.end(
				JSON.stringify({ commit: 'e2e', database: 'ok', version: '10.4.0' }),
			)
			return
		}
		res.writeHead(200, { 'Content-Type': 'text/html' })
		res.end(
			'<!doctype html><html><head><title>Grafana</title></head><body>Grafana</body></html>',
		)
	})
	const up = await new Promise<boolean>((resolve) => {
		server.once('error', () => resolve(false))
		server.listen(port, '0.0.0.0', () => resolve(true))
	})
	if (up) {
		servers.push(server)
	}
	return up
}

let listening = false

test.beforeAll(async () => {
	own = await setUpOwnDashboard('e2e-asks-listed', `My workspace ${Date.now()}`)
	await setLanguage(own.owner, 'en')
	const ups = [
		await standIn(GRAFANA_PORT, true),
		await standIn(KUMA_PORT, false),
		await standIn(UNLISTED_PORT, true),
	]
	listening = ups.every(Boolean)

	// GIVEN the list holds Grafana and Uptime Kuma, and only Grafana answers.
	const admin = await adminContext()
	try {
		const read = await admin.get(DISCOVERABLE)
		expect(read.status(), await read.text()).toBe(200)
		earlier = (await read.json()).services ?? []
		const put = await admin.put(DISCOVERABLE, {
			data: {
				services: [
					{ name: 'Grafana', url: `${HOST}:${GRAFANA_PORT}` },
					{ name: 'Uptime Kuma', url: `${HOST}:${KUMA_PORT}` },
				],
			},
		})
		expect(put.status(), await put.text()).toBe(200)
	} finally {
		await admin.dispose()
	}
})

test.afterAll(async () => {
	const admin = await adminContext()
	try {
		await admin.put(DISCOVERABLE, { data: { services: earlier } })
	} finally {
		await admin.dispose()
	}
	for (const server of servers) {
		if (server.listening) {
			server.closeAllConnections()
			await new Promise<void>((resolve) => server.close(() => resolve()))
		}
	}
	await tearDownOwnDashboard(own)
})

/**
 * Open the dashboard, enter edit mode and open the App or link tile form on "An app".
 *
 * @param browser The browser.
 * @return The context and the "Choose the app" list.
 */
async function openChooser(
	browser: Browser,
): Promise<{ context: BrowserContext; chooser: Locator }> {
	const count = await placedWidgetCount(own.owner.api, own.id)
	const { context, page } = await openOwnDashboard(browser, own, count)
	await enterEditMode(page)
	await page.getByTestId('cn-page-edit-bar-add-widget').click()
	const card = page.getByTestId('widget-picker-type-tile')
	await expect(card).toContainText('App or link tile')
	await card.click()
	await page.getByTestId('tile-mode').getByText('An app', { exact: true }).click()
	const chooser = page.getByTestId('tile-app-chooser')
	await expect(chooser).toBeVisible({ timeout: 10_000 })
	return { context, chooser }
}

// @e2e tiles::only-the-listed-addresses-are-asked
test('opening the form asks Grafana and Uptime Kuma, never an unlisted address, and lists only Grafana', async ({
	browser,
}) => {
	test.skip(
		!listening,
		`one of ports ${GRAFANA_PORT}, ${KUMA_PORT} or ${UNLISTED_PORT} is taken on this runner`,
	)
	for (const port of hits.keys()) {
		hits.set(port, 0)
	}

	const { context, chooser } = await openChooser(browser)
	try {
		const row = chooser
			.getByTestId('tile-app-row-found')
			.filter({ hasText: 'Grafana' })
		await expect(row, 'Grafana is not listed').toBeVisible({ timeout: 15_000 })
		const meta = row.getByTestId('tile-app-meta')
		await expect(meta).toContainText('Running')
		await expect(meta).toContainText(`port ${GRAFANA_PORT}`)
		await expect(
			chooser
				.getByTestId('tile-app-row-found')
				.filter({ hasText: 'Uptime Kuma' }),
			'Uptime Kuma does not answer and must not be listed',
		).toHaveCount(0)

		// Every listed address was asked, no other was.
		expect(hits.get(GRAFANA_PORT), 'Grafana was not asked').toBeGreaterThan(0)
		expect(hits.get(KUMA_PORT), 'Uptime Kuma was not asked').toBeGreaterThan(0)
		expect(hits.get(UNLISTED_PORT), 'an address off the list was asked').toBe(0)
	} finally {
		await context.close()
	}
})
