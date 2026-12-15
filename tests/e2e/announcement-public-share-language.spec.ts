/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An announcement on a public share, in a browser that asks for German
 * (announcement-texts-per-language REQ-ATL-004): the share's page resolves
 * the announcement to the language the page was requested in when the
 * announcement has it, else to its primary. The announcement has English
 * (primary) and Dutch, not German, so the visitor reads English, and nothing
 * the page or its requests carry holds the Dutch title or text.
 *
 * Gate-19 @e2e traceability:
 *   @e2e announcement-texts-per-language::a-public-share-asks-for-german
 *
 * @spec openspec/specs/announcement-texts-per-language/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	clearSeededWidgets,
	removeSeededDashboard,
	seedActiveDashboard,
} from './support/dashboardFixture.ts'
import { adminContext, API, publishForRecipients } from './support/principals.ts'
import {
	readAllowUserDashboards,
	restoreAllowUserDashboards,
} from './support/widgets.ts'

const STAMP = Date.now()
const TITLE = {
	en: `Office closed on Friday ${STAMP}`,
	nl: `Kantoor vrijdag dicht ${STAMP}`,
}
const BODY = {
	en: `The front desk reopens on Monday ${STAMP}.`,
	nl: `De balie is maandag weer open ${STAMP}.`,
}

test.setTimeout(150_000)

let admin: APIRequestContext
let allowBefore: boolean | null = null
let dashboard: Awaited<ReturnType<typeof seedActiveDashboard>> | null = null
let announcement = ''
let token = ''

test.beforeAll(async () => {
	test.setTimeout(180_000)
	admin = await adminContext()
	allowBefore = await readAllowUserDashboards(admin)
	dashboard = await seedActiveDashboard(admin, `Public share language ${STAMP}`)
	await clearSeededWidgets(admin, dashboard.id)
	const widget = await admin.post(`${API}/dashboard/${dashboard.id}/widgets`, {
		data: {
			widgetId: 'announcements',
			gridX: 0,
			gridY: 0,
			gridWidth: 8,
			gridHeight: 6,
			content: {},
		},
	})
	expect(widget.status(), await widget.text()).toBeLessThan(300)
	await publishForRecipients(admin, dashboard.id)

	const until = new Date(Date.now() + 86_400_000).toISOString()
	const created = await admin.post(`${API}/announcements`, {
		data: {
			kind: 'news',
			level: 'info',
			language: 'en',
			title: TITLE,
			body: BODY,
			expiresAt: until,
			targetGroups: [],
		},
	})
	expect(created.status(), await created.text()).toBe(201)
	announcement = String((await created.json()).uuid)
	const published = await admin.post(
		`${API}/announcements/${announcement}/publish`,
	)
	expect(published.status(), await published.text()).toBeLessThan(300)

	const share = await admin.post(
		`${API}/dashboards/${dashboard.uuid}/public-share`,
		{
			data: { expiresAt: '2099-12-31T23:59:59Z' },
		},
	)
	expect(share.status(), await share.text()).toBeLessThan(300)
	const body = await share.json()
	token = String(body.token ?? body.data?.token ?? body.share?.token ?? '')
	expect(token, JSON.stringify(body)).not.toBe('')
})

test.afterAll(async () => {
	if (admin) {
		if (announcement !== '') {
			await admin
				.delete(`${API}/announcements/${announcement}`)
				.catch(() => undefined)
		}
		await removeSeededDashboard(admin, dashboard).catch(() => undefined)
		await restoreAllowUserDashboards(admin, allowBefore).catch(() => undefined)
		await admin.dispose()
	}
})

// @e2e announcement-texts-per-language::a-public-share-asks-for-german
test('a German visitor of a public share reads the English primary, and receives no Dutch text', async ({
	browser,
}) => {
	const context = await browser.newContext({
		storageState: { cookies: [], origins: [] },
		locale: 'de-DE',
		extraHTTPHeaders: { 'Accept-Language': 'de-DE,de;q=0.9' },
	})
	const bodies: Array<{ url: string; text: string }> = []
	try {
		const page = await context.newPage()
		page.on('response', async (response) => {
			const type = response.headers()['content-type'] ?? ''
			if (/json|html/.test(type)) {
				bodies.push({
					url: response.url(),
					text: await response.text().catch(() => ''),
				})
			}
		})
		const response = await page.goto(`/index.php/apps/launchpad/s/${token}`)
		expect(response?.status(), 'the share opens for a visitor').toBeLessThan(400)
		await expect(page.locator('.public-share-view')).toBeVisible({
			timeout: 30_000,
		})
		// The page was asked for in German.
		await expect(page.locator('html')).toHaveAttribute('lang', /^de/)

		const item = page.getByText(TITLE.en, { exact: true })
		await expect(item).toBeVisible({ timeout: 30_000 })
		await expect(page.getByText(TITLE.nl)).toHaveCount(0)
		await expect(page.getByText(BODY.nl)).toHaveCount(0)

		// Nothing the visitor received holds the other language.
		expect(
			bodies.some((body) => body.text.includes(TITLE.en)),
			'the English title came over the wire',
		).toBe(true)
		for (const body of bodies) {
			expect(body.text, `${body.url} carries no Dutch title`).not.toContain(
				TITLE.nl,
			)
			expect(body.text, `${body.url} carries no Dutch text`).not.toContain(
				BODY.nl,
			)
		}
	} finally {
		await context.close()
	}
})
