/*!
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An embedded chart on a website, checked for WCAG 2.1 AA in a browser:
 * axe-core finds nothing inside the embed, and a keyboard user tabs into the
 * iframe, through every control with a visible focus ring, and out again on
 * either side (no trap).
 *
 * Gate-19 @e2e traceability:
 *   @e2e embedded-analytics::101-wcag-aa-rendering-requirements
 *   @e2e embedded-analytics::108-keyboard-navigation-tested-in-embed-iframe
 *
 * @spec openspec/specs/embedded-analytics/spec.md
 */

import type { APIRequestContext, Frame, Page } from '@playwright/test'
import type { Server } from 'node:http'
import type { AddressInfo } from 'node:net'

import AxeBuilder from '@axe-core/playwright'
import { expect, test } from '@playwright/test'
import { createServer } from 'node:http'
import { BASE_URL } from './support/baseUrl.ts'
import { clearSeededWidgets } from './support/dashboardFixture.ts'
import { adminContext, API, publishForRecipients } from './support/principals.ts'

const APP = '/index.php/apps/launchpad'
const STAMP = Date.now().toString(36)
const TEXT_MARKER = `Embed a11y marker ${STAMP}`
const WCAG_TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)

let admin: APIRequestContext
let dashboard: { id: number; uuid: string } | null = null
let server: Server
let site = ''
let jwt = ''
let tokenId = ''

/**
 * Open the site: a button, the embed, another button.
 *
 * @param page a page without a Nextcloud session.
 * @return the embed's frame, once the dashboard shows.
 */
async function openSite(page: Page): Promise<Frame> {
	const src = `${BASE_URL}${APP}/embed/dashboard/${dashboard?.uuid}?token=${encodeURIComponent(jwt)}`
	await page.goto(`${site}/?src=${encodeURIComponent(src)}`)
	const frameLocator = page.frameLocator('#embed')
	await expect(
		frameLocator.locator('.public-share-view__widget', { hasText: TEXT_MARKER }),
	).toBeVisible({ timeout: 30_000 })
	await expect(frameLocator.getByText('Wijken').first()).toBeVisible()
	const frame = (await page.locator('#embed').elementHandle())?.contentFrame()
	expect(frame).toBeTruthy()
	return frame as Frame
}

test.beforeAll(async () => {
	admin = await adminContext()
	server = createServer((req, res) => {
		const url = new URL(req.url ?? '/', 'http://127.0.0.1')
		const src = (url.searchParams.get('src') ?? '')
			.replace(/&/g, '&amp;')
			.replace(/"/g, '&quot;')
		res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' })
		res.end(
			'<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Site</title></head><body>'
				+ '<button id="before">Before the embed</button>'
				+ `<iframe id="embed" title="Embedded dashboard" width="900" height="700" src="${src}"></iframe>`
				+ '<button id="after">After the embed</button></body></html>',
		)
	})
	await new Promise<void>((resolve) => server.listen(0, '127.0.0.1', resolve))
	site = `http://127.0.0.1:${(server.address() as AddressInfo).port}`

	const created = await admin.post(`${API}/dashboard`, {
		data: { name: `Embed a11y e2e ${STAMP}` },
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	const dash = (await created.json()).dashboard
	dashboard = { id: Number(dash.id), uuid: String(dash.uuid) }
	// Only the widgets this test places: the seeded starter tiles carry their
	// own brand colours, which are content, not the embed's rendering.
	await clearSeededWidgets(admin, dashboard.id)
	for (const data of [
		{
			widgetId: 'chart',
			gridX: 0,
			gridY: 0,
			gridWidth: 6,
			gridHeight: 4,
			content: {
				title: 'Wijken',
				chartKind: 'bar-list',
				series: [{ name: 'Meldingen', data: [3, 1] }],
				categories: ['Centrum', 'Noord'],
			},
		},
		{
			widgetId: 'text',
			gridX: 6,
			gridY: 0,
			gridWidth: 6,
			gridHeight: 2,
			content: { text: TEXT_MARKER },
		},
		// Two links to reach by keyboard, in colours that pass AA.
		{
			widgetId: 'tile',
			gridX: 0,
			gridY: 4,
			gridWidth: 3,
			gridHeight: 2,
			tileType: 'custom',
			tileTitle: 'Meldingen',
			tileBackgroundColor: '#123456',
			tileTextColor: '#ffffff',
			tileLinkType: 'url',
			tileLinkValue: 'https://example.org/meldingen',
		},
		{
			widgetId: 'tile',
			gridX: 3,
			gridY: 4,
			gridWidth: 3,
			gridHeight: 2,
			tileType: 'custom',
			tileTitle: 'Vergunningen',
			tileBackgroundColor: '#123456',
			tileTextColor: '#ffffff',
			tileLinkType: 'url',
			tileLinkValue: 'https://example.org/vergunningen',
		},
	]) {
		const widget = await admin.post(`${API}/dashboard/${dashboard.id}/widgets`, {
			data,
		})
		expect(widget.status(), await widget.text()).toBe(201)
	}
	await publishForRecipients(admin, dashboard.id)

	const res = await admin.post(`${API}/embed-tokens`, {
		data: {
			name: `e2e a11y ${STAMP}`,
			subject: { type: 'dashboard', id: dashboard.uuid },
			scope: {
				mode: 'read-with-interactions',
				allowedFilters: [],
				allowedActions: ['drillDown'],
			},
			hostOrigins: [site],
		},
	})
	const text = await res.text()
	expect(res.status(), text).toBe(201)
	const body = JSON.parse(text)
	jwt = String(body.jwt)
	tokenId = String(body.id)
})

test.afterAll(async () => {
	if (tokenId) {
		await admin.post(`${API}/embed-tokens/${tokenId}/revoke`, {
			data: { reason: 'no_longer_needed' },
		})
	}
	if (dashboard) {
		await admin.delete(`${API}/dashboard/${dashboard.id}`)
	}
	if (server) {
		await new Promise<void>((resolve) => server.close(() => resolve()))
	}
	await admin?.dispose()
})

test.use({ storageState: { cookies: [], origins: [] } })

// @e2e embedded-analytics::101-wcag-aa-rendering-requirements
test('axe-core finds no WCAG 2.1 AA violation inside the embedded chart', async ({
	page,
}) => {
	await openSite(page)
	const results = await new AxeBuilder({ page })
		.include('#embed')
		.withTags(WCAG_TAGS)
		.analyze()
	const summary = results.violations.map(
		(v) =>
			`${v.id}: ${v.nodes.map((n) => n.target.join(' ') + ' ' + n.failureSummary).join(', ')}`,
	)
	expect(summary, 'WCAG 2.1 AA violations in the embed').toEqual([])
	// axe looked inside the frame, not only at the host page.
	const passedInFrame = results.passes.some((rule) =>
		rule.nodes.some((node) => node.target.length > 1),
	)
	expect(passedInFrame, 'axe checked nodes inside the iframe').toBe(true)
})

// @e2e embedded-analytics::108-keyboard-navigation-tested-in-embed-iframe
test('a keyboard user tabs into the embed, through every control with a visible focus, and out again', async ({
	page,
}) => {
	const frame = await openSite(page)
	const focusables = await frame.evaluate(
		() =>
			Array.from(
				document.querySelectorAll<HTMLElement>(
					'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
				),
			).filter(
				(el) => el.offsetParent !== null || el.getClientRects().length > 0,
			).length,
	)

	expect(focusables, 'the embedded chart has controls to reach').toBeGreaterThan(0)
	await page.locator('#before').focus()
	const visited: string[] = []
	let left = false
	for (let step = 0; step < focusables + 5; step++) {
		await page.keyboard.press('Tab')
		if (await page.evaluate(() => document.activeElement?.id === 'after')) {
			left = true
			break
		}
		const focus = await frame.evaluate(() => {
			const el = document.activeElement as HTMLElement | null
			if (!el || el === document.body) {
				return null
			}
			const style = getComputedStyle(el)
			const ring =
				(style.outlineStyle !== 'none' && parseFloat(style.outlineWidth) > 0)
				|| (style.boxShadow !== 'none' && style.boxShadow !== '')
			const rect = el.getBoundingClientRect()
			return {
				key: `${el.tagName}:${el.textContent?.trim().slice(0, 40)}:${Math.round(rect.top)}:${Math.round(rect.left)}`,
				ring,
			}
		})
		if (focus) {
			expect(focus.ring, `${focus.key} shows where the focus is`).toBe(true)
			visited.push(focus.key)
		}
	}
	expect(
		left,
		'Tab leaves the embed for the next control on the site (no trap)',
	).toBe(true)
	expect(
		new Set(visited).size,
		'every control inside the embed was reached once',
	).toBe(focusables)

	// And back: Shift+Tab from after the embed walks into it and out the other side.
	let back = false
	for (let step = 0; step < focusables + 5; step++) {
		await page.keyboard.press('Shift+Tab')
		if (await page.evaluate(() => document.activeElement?.id === 'before')) {
			back = true
			break
		}
	}
	expect(back, 'Shift+Tab leaves the embed backwards').toBe(true)
})
