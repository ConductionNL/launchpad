/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The welcome banner in the plain look (default-widget-bundle REQ-DWB-009):
 * with `content.bannerLook: "plain"` the banner is one deep brand colour with
 * an edge of the same colour, no skyline, a 24px greeting, a 13px kicker and a
 * 14px line; without the key it keeps its own look (a 30px greeting).
 *
 * A throwaway account puts one banner on its own dashboard through the widget
 * API (seeding only) and reads the rendered card.
 *
 * Gate-19 @e2e traceability:
 *   @e2e default-widget-bundle::todays-banner
 *
 * @spec openspec/specs/default-widget-bundle/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	deprovisionUser,
	loginAs,
	provisionThrowawayUser,
} from './fixtures/secondary-user.ts'
import { contextFor } from './support/principals.ts'

const ADMIN = {
	user: process.env.ADMIN_USER ?? process.env.NC_ADMIN_USER ?? 'admin',
	pass: process.env.ADMIN_PASSWORD ?? process.env.NC_ADMIN_PASS ?? 'admin',
}
const API = '/index.php/apps/launchpad/api'

type Account = { username: string; password: string }

let account: Account | null = null
let dashboardId = 0

/**
 * An API context as the administrator, or as the given account.
 *
 * @param who the account; the administrator when omitted.
 * @return the context; the caller disposes it.
 */
async function apiAs(who?: Account): Promise<APIRequestContext> {
	return contextFor(who?.username ?? ADMIN.user, who?.password ?? ADMIN.pass)
}

/**
 * Replace the dashboard's banner with one that has the given content.
 *
 * @param content the extra header content.
 */
async function placeBanner(content: Record<string, unknown>): Promise<void> {
	const api = await apiAs(account!)
	try {
		const current = await api.get(`${API}/dashboard/${dashboardId}`)
		const body = await current.json()
		for (const placement of body.placements ?? body.data?.placements ?? []) {
			if (placement.widgetId === 'header') {
				await api.delete(`${API}/widgets/${placement.id}`)
			}
		}
		const widget = await api.post(`${API}/dashboard/${dashboardId}/widgets`, {
			data: {
				widgetId: 'header',
				gridX: 0,
				gridY: 2,
				gridWidth: 8,
				gridHeight: 3,
				content: {
					title: 'Today',
					banner: true,
					greeting: true,
					showDate: true,
					showWeek: true,
					...content,
				},
			},
		})
		expect(widget.status(), await widget.text()).toBeLessThan(300)
	} finally {
		await api.dispose()
	}
}

/**
 * The look of the banner on the page: its card, edge, skyline and text sizes.
 *
 * @param page the page.
 * @return the measured look.
 */
async function bannerLook(page: Page) {
	await page.goto('/index.php/apps/launchpad')
	const banner = page.locator('.launchpad-widget--banner')
	await expect(banner).toBeVisible({ timeout: 60_000 })
	return banner.evaluate((root) => {
		const style = (selector: string) =>
			getComputedStyle(root.querySelector(selector)!)
		const wrapper = getComputedStyle(root.querySelector('.cn-widget-wrapper')!)
		const header = style('.cn-header-widget')
		return {
			plain: root.classList.contains('launchpad-widget--banner-plain'),
			cardColour: header.backgroundColor,
			cardImage: header.backgroundImage,
			wrapperColour: wrapper.backgroundColor,
			edgeColour: wrapper.borderTopColor,
			edgeWidth: wrapper.borderTopWidth,
			kicker: style('.cn-header-widget__date').fontSize,
			greeting: style('.cn-header-widget__title').fontSize,
			line: style('.cn-header-widget__subtitle').fontSize,
			greetingText:
				root.querySelector('.cn-header-widget__title')!.textContent?.trim()
				?? '',
		}
	})
}

test.beforeAll(async () => {
	const admin = await apiAs()
	try {
		const enable = await admin.put(`${API}/admin/settings`, {
			data: { allowUserDash: true },
		})
		expect(enable.status(), await enable.text()).toBeLessThan(300)
	} finally {
		await admin.dispose()
	}
	account = await provisionThrowawayUser('e2e-banner')
	const api = await apiAs(account)
	try {
		const created = await api.post(`${API}/dashboard`, {
			data: { name: 'E2E banner', widgets: 'none' },
		})
		expect(created.status(), await created.text()).toBeLessThan(300)
		const body = await created.json()
		const dash = body.dashboard ?? body.data?.dashboard ?? body
		dashboardId = Number(dash.id)
		const activate = await api.post(`${API}/dashboard/${dash.id}/activate`)
		expect(activate.status(), await activate.text()).toBeLessThan(300)
		const preference = await api.post(`${API}/dashboards/default`, {
			data: { uuid: dash.uuid },
		})
		expect(preference.status(), await preference.text()).toBeLessThan(300)
	} finally {
		await api.dispose()
	}
})

test.afterAll(async () => {
	if (account) {
		await deprovisionUser(account.username)
	}
})

// @e2e default-widget-bundle::todays-banner
test('a plain banner is one deep card with its own edge, no skyline and a 24px greeting', async ({
	browser,
}) => {
	await placeBanner({ bannerLook: 'plain' })
	const { context, page } = await loginAs(
		browser,
		account!.username,
		account!.password,
	)
	try {
		const plain = await bannerLook(page)
		expect(plain.plain).toBe(true)
		expect(plain.cardImage).toBe('none')
		expect(plain.cardColour).not.toBe('rgba(0, 0, 0, 0)')
		expect(plain.wrapperColour).toBe(plain.cardColour)
		expect(plain.edgeWidth).toBe('1px')
		expect(plain.edgeColour).toBe(plain.cardColour)
		expect(plain.greeting).toBe('24px')
		expect(plain.kicker).toBe('13px')
		expect(plain.line).toBe('14px')
		expect(plain.greetingText).toMatch(/^Good (morning|afternoon|evening)/)
	} finally {
		await context.close()
	}
})

// @e2e default-widget-bundle::todays-banner
test('without the key the banner keeps its own look: the skyline and a 30px greeting', async ({
	browser,
}) => {
	await placeBanner({})
	const { context, page } = await loginAs(
		browser,
		account!.username,
		account!.password,
	)
	try {
		const own = await bannerLook(page)
		expect(own.plain).toBe(false)
		expect(own.cardImage).not.toBe('none')
		expect(own.greeting).toBe('30px')
	} finally {
		await context.close()
	}
})
