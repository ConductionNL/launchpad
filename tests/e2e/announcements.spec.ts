/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Announcements as a reader sees them (engagement-announcements): a published
 * notice is a banner above the reader's dashboard with the check and the x
 * (announcements-managed-in-settings REQ-ANN-005), and a news item can be
 * liked and commented on through Nextcloud's comments in its own view
 * (REQ-ANN-011).
 *
 * The admin writes; a throwaway member reads, on a dashboard the admin
 * shares with them that holds the announcements widget.
 *
 * @e2e openspec/specs/announcements/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import {
	deprovisionUser,
	loginAs,
	provisionThrowawayUser,
} from './fixtures/secondary-user.ts'
import { BASE_URL } from './support/baseUrl.ts'
import { installBundleOverride } from './support/bundleOverride.ts'
import { publishForRecipients } from './support/principals.ts'

const ADMIN = {
	user: process.env.NC_ADMIN_USER ?? 'admin',
	pass: process.env.NC_ADMIN_PASS ?? 'admin',
}
const API = '/index.php/apps/launchpad/api'
const STAMP = `${Date.now()}`

/*
 * A basic-auth API context with an explicitly empty jar, so the project's
 * stored admin session is never sent along with another user's credentials.
 */
async function apiAs(user: string, pass: string): Promise<APIRequestContext> {
	return request.newContext({
		baseURL: BASE_URL,
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {
			'OCS-APIRequest': 'true',
			Authorization: `Basic ${Buffer.from(`${user}:${pass}`).toString('base64')}`,
		},
	})
}

let admin: APIRequestContext
let member: { username: string; password: string } | null = null
let dashboardId = 0
const announcements: string[] = []
const tomorrow = () => new Date(Date.now() + 24 * 3600 * 1000).toISOString()

async function publishAnnouncement(data: Record<string, unknown>): Promise<string> {
	const created = await admin.post(`${API}/announcements`, { data })
	expect(created.status(), await created.text()).toBe(201)
	const uuid = (await created.json()).uuid as string
	announcements.push(uuid)
	const published = await admin.post(`${API}/announcements/${uuid}/publish`)
	expect(published.status(), await published.text()).toBeLessThan(300)
	return uuid
}

/**
 * The answer the page carries for one API read in its `workspaceApiReads`
 * initial state (base64 JSON in a hidden input), without a request.
 *
 * @param page The page.
 * @param path The read's path below /apps/launchpad.
 * @return The carried answer.
 */
async function carriedRead(page: Page, path: string): Promise<unknown> {
	const value = await page
		.locator('#initial-state-launchpad-workspaceApiReads')
		.getAttribute('value')
	expect(value, 'the page carries its API reads').toBeTruthy()
	const reads = JSON.parse(
		Buffer.from(value!, 'base64').toString('utf8'),
	) as Array<{ path?: string; data?: unknown }>
	const read = reads.find((entry) => entry?.path === path)
	expect(read, `the page carries ${path}`).toBeTruthy()
	return read!.data
}

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)

test.beforeAll(async () => {
	admin = await apiAs(ADMIN.user, ADMIN.pass)
	const enable = await admin.put(`${API}/admin/settings`, {
		data: { allowUserDash: true },
	})
	expect(enable.status(), await enable.text()).toBeLessThan(300)

	member = await provisionThrowawayUser('e2e-reader')

	// The news widget sits on a dashboard the admin shares with the reader,
	// the way an intranet page reaches its readers.
	const created = await admin.post(`${API}/dashboard`, {
		data: { name: `Nieuws ${STAMP}` },
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	const dash = (await created.json()).dashboard
	dashboardId = Number(dash.id)
	const widget = await admin.post(`${API}/dashboard/${dash.id}/widgets`, {
		data: {
			widgetId: 'announcements',
			gridX: 0,
			gridY: 0,
			gridWidth: 6,
			gridHeight: 6,
			content: {},
		},
	})
	expect(widget.status(), await widget.text()).toBeLessThan(300)
	await publishForRecipients(admin, Number(dash.id))
	const share = await admin.post(`${API}/dashboard/${dash.id}/shares`, {
		data: {
			shareType: 'user',
			shareWith: member.username,
			permissionLevel: 'view_only',
		},
	})
	expect(share.status(), await share.text()).toBeLessThan(300)

	const reader = await apiAs(member.username, member.password)
	try {
		// A new account's first request also sets up its home folder, which takes a while.
		const active = await reader.post(`${API}/dashboards/default`, {
			data: { uuid: dash.uuid },
			timeout: 60_000,
		})
		expect(active.status(), await active.text()).toBeLessThan(300)
	} finally {
		await reader.dispose()
	}
})

test.afterAll(async () => {
	for (const uuid of announcements) {
		await admin.delete(`${API}/announcements/${uuid}`)
	}
	if (dashboardId !== 0) {
		await admin.delete(`${API}/dashboard/${dashboardId}`)
	}
	if (member !== null) {
		await deprovisionUser(member.username)
	}
	await admin.dispose()
})

// @e2e announcements::notice-without-an-end-time
test('a notice without an end time is not published', async () => {
	// Since announcement-show-until (REQ-ANN-001) the server already refuses
	// to create an announcement without "Show until", so it never reaches
	// publish.
	const created = await admin.post(`${API}/announcements`, {
		data: {
			kind: 'notice',
			level: 'warning',
			title: `Zonder einde ${STAMP}`,
			dismissible: true,
		},
	})
	expect(created.status(), await created.text()).toBe(400)
	expect(await created.text()).toMatch(/Show until|expiresAt|end time/)
})

// @e2e announcements::maintenance-banner
// @e2e announcements::the-check-hides-the-banner
test("a published notice is a banner above the reader's dashboard; every notice has the check and the x, and both close it", async ({
	browser,
}) => {
	const fixed = `Onderhoud zaaksysteem ${STAMP}`
	const closable = `Nieuwe koffieautomaat ${STAMP}`
	// A stored "may not be dismissed" is ignored: that notice gets the x too.
	const fixedUuid = await publishAnnouncement({
		kind: 'notice',
		level: 'warning',
		title: fixed,
		dismissible: false,
		expiresAt: tomorrow(),
	})
	const closableUuid = await publishAnnouncement({
		kind: 'notice',
		level: 'info',
		title: closable,
		dismissible: true,
		expiresAt: tomorrow(),
	})

	const { context, page } = await loginAs(
		browser,
		member!.username,
		member!.password,
	)
	try {
		await page.goto('/index.php/apps/launchpad/')
		const region = page.locator('[data-test="notice-region"]')
		const warning = region.locator('.notice-banner').filter({ hasText: fixed })
		await expect(warning).toBeVisible({ timeout: 30_000 })
		await expect(warning.locator('.notice-banner__level')).not.toHaveText('')
		await expect(warning.locator('[data-test="notice-dismiss"]')).toHaveCount(1)
		await warning.locator('[data-test="notice-confirm"]').click()
		await expect(warning).toHaveCount(0)

		const info = region.locator('.notice-banner').filter({ hasText: closable })
		await info.locator('[data-test="notice-dismiss"]').click()
		await expect(info).toHaveCount(0)

		// The page carries the reader's read state (workspace-carries-its-boot-reads):
		// after a reload both notices are in it, confirmed (check) and closed (x).
		await page.reload()
		const read = (await carriedRead(page, '/api/announcements/read-state')) as {
			confirmed?: string[]
			closed?: string[]
		}
		expect(read.confirmed ?? []).toContain(fixedUuid)
		expect([...(read.confirmed ?? []), ...(read.closed ?? [])]).toContain(
			closableUuid,
		)
		await expect(
			page.locator('.notice-banner').filter({ hasText: fixed }),
		).toHaveCount(0)
		await expect(
			page.locator('.notice-banner').filter({ hasText: closable }),
		).toHaveCount(0)
	} finally {
		await context.close()
	}
})

// @e2e announcements::pieter-likes-and-comments
// @e2e announcements::open-an-announcement
test('a reader opens a news item and likes and comments on it in its view, which counts both', async ({
	browser,
}) => {
	const title = `Nieuwe werkplekken ${STAMP}`
	const comment = `Komen er ook sta-bureaus? ${STAMP}`
	await publishAnnouncement({
		kind: 'news',
		title,
		body: 'Op de 3e verdieping.',
		allowComments: true,
		expiresAt: tomorrow(),
	})

	const { context, page } = await loginAs(
		browser,
		member!.username,
		member!.password,
	)
	try {
		await installBundleOverride(context)
		await page.goto('/index.php/apps/launchpad/')
		const card = page
			.locator('[data-test="announcement-card"]')
			.filter({ hasText: title })
		await expect(card).toBeVisible({ timeout: 30_000 })
		// The widget only shows: no like or comment button on the card.
		await expect(
			card.locator(
				'[data-test="announcement-like"], [data-test="announcement-comments"]',
			),
		).toHaveCount(0)

		await card.locator('[data-test="announcement-open"]').click()
		const view = page.locator('[data-test="announcement-modal"]')
		await view.locator('[data-test="announcement-like"]').click()
		await expect(view.locator('[data-test="announcement-like"]')).toHaveText(/1/)
		await view.getByLabel('Write a comment').fill(comment)
		await view.getByRole('button', { name: 'Send' }).click()
		await expect(
			view.locator('[data-test="announcement-comment-list"]'),
		).toContainText(comment)

		await page.reload()
		const reloaded = page
			.locator('[data-test="announcement-card"]')
			.filter({ hasText: title })
		await reloaded
			.locator('[data-test="announcement-open"]')
			.click({ timeout: 30_000 })
		const again = page.locator('[data-test="announcement-modal"]')
		await expect(again.locator('[data-test="announcement-like"]')).toHaveText(
			/1/,
			{ timeout: 30_000 },
		)
		await expect(
			again.locator('[data-test="announcement-comment-count"]'),
		).toContainText('1')
	} finally {
		await context.close()
	}

	const comments = await admin.get(
		`${API}/announcements/${announcements.at(-1)}/comments`,
	)
	expect(comments.status(), await comments.text()).toBe(200)
	expect(JSON.stringify(await comments.json())).toContain(comment)
})
