/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A member of a group an admin template targets can START from that template:
 * More, New from a template, Use this template makes a normal dashboard of
 * their own with the template's widgets (admin-templates REQ-TMPL-025,
 * REQ-TMPL-018). Opening LaunchPad makes no copy: a template is a starting
 * point, never a live dashboard (organisation-default-is-a-normal-dashboard;
 * REQ-TMPL-019 is removed).
 *
 * It drives the documented flow: an administrator adds the shipped template
 * and gives it to a group; a brand-new member opens LaunchPad, sees no copy,
 * and then uses the template from the gallery. Someone outside the group is
 * not offered it, and cannot fork it by uuid.
 *
 * @e2e openspec/changes/organisation-default-is-a-normal-dashboard/specs/admin-templates/spec.md#req-tmpl-025
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import {
	deprovisionUser,
	loginAs,
	provisionThrowawayUser,
} from './fixtures/secondary-user.ts'
import { BASE_URL as BASE } from './support/baseUrl.ts'
import { basicAuth } from './support/basicAuth.ts'
import {
	expectOpenDashboard,
	openDashboardSwitcher,
} from './support/dashboardSwitcher.ts'

const ADMIN = {
	user: process.env.NC_ADMIN_USER ?? 'admin',
	pass: process.env.NC_ADMIN_PASS ?? 'admin',
}
const API = '/index.php/apps/launchpad/api'

let api: APIRequestContext
let group = ''
let member: { username: string; password: string } | null = null
let outsider: { username: string; password: string } | null = null
let templateId: number | null = null
let allowBefore: boolean | null = null

test.describe.configure({ mode: 'serial' })

// A brand-new account's first login builds its home folder, and that alone can
// take most of the default 60 s on a loaded instance. Measured on the first run
// of this spec: the page was showing the template when the default ran out.
test.setTimeout(180_000)

test.beforeAll(async () => {
	api = await pwRequest.newContext({
		baseURL: BASE,
		...basicAuth(ADMIN.user, ADMIN.pass),
		extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
	})

	const settings = await api.get(`${API}/admin/settings`)
	expect(settings.ok(), 'admin settings must be readable').toBe(true)
	allowBefore = (await settings.json()).allowUserDashboards === true
	// Use this template makes a personal dashboard, so personal dashboards
	// must be on.
	const put = await api.put(`${API}/admin/settings`, {
		data: { allowUserDashboards: true },
	})
	expect(put.ok(), 'personal dashboards must switch on').toBe(true)

	group = `e2e-werkdag-${Date.now()}`
	const madeGroup = await api.post('/ocs/v1.php/cloud/groups', {
		form: { groupid: group },
	})
	expect(madeGroup.ok(), 'the group must be created').toBe(true)

	member = await provisionThrowawayUser('e2e-werkdag-lid')
	outsider = await provisionThrowawayUser('e2e-werkdag-buiten')
	const joined = await api.post(
		`/ocs/v1.php/cloud/users/${encodeURIComponent(member.username)}/groups`,
		{ form: { groupid: group } },
	)
	expect(joined.ok(), 'the member must join the group').toBe(true)

	// The documented flow: add the shipped template (a fresh copy, so this
	// spec owns it), then give it to the group as the Templates page does.
	const installed = await api.post(
		`${API}/admin/templates/shipped/mijn-werkdag/install`,
		{
			data: { force: true },
		},
	)
	expect(installed.ok(), `install answered ${installed.status()}`).toBe(true)
	templateId = (await installed.json()).id
	const targeted = await api.put(`${API}/admin/templates/${templateId}`, {
		data: { targetGroups: [group] },
	})
	expect(targeted.ok(), 'the template must take the group').toBe(true)
})

test.afterAll(async () => {
	if (templateId !== null) {
		await api.delete(`${API}/admin/templates/${templateId}`)
	}
	for (const user of [member, outsider]) {
		if (user !== null) {
			await deprovisionUser(user.username)
		}
	}
	if (group !== '') {
		await api.delete(`/ocs/v1.php/cloud/groups/${encodeURIComponent(group)}`)
	}
	if (allowBefore !== null) {
		await api.put(`${API}/admin/settings`, {
			data: { allowUserDashboards: allowBefore },
		})
	}
	await api.dispose()
})

/**
 * The member's dashboards made from the template: `basedOnTemplate` for the
 * old first-visit copy, or the template's name for a gallery fork.
 *
 * @param request the member's request context.
 * @return the visible dashboards' names and `basedOnTemplate`.
 */
async function visibleItems(
	request: APIRequestContext,
): Promise<Array<{ name: string; type?: string; basedOnTemplate: number | null }>> {
	const visible = await request.get(`${API}/dashboards/visible`, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	expect(visible.ok()).toBe(true)
	return (await visible.json()).items
}

// @e2e admin-templates::opening-launchpad-makes-no-copy
test('opening LaunchPad makes no copy of the template', async ({ browser }) => {
	const { context, page } = await loginAs(
		browser,
		member!.username,
		member!.password,
	)
	try {
		await page.goto('/index.php/apps/launchpad/')
		await page.waitForSelector(
			'.workspace-shell, .launchpad-floating-controls',
			{ timeout: 30_000 },
		)
		const items = await visibleItems(context.request)
		expect(items.filter((d) => d.basedOnTemplate === templateId)).toHaveLength(0)
		expect(
			items.filter((d) => d.type === 'user' && d.name === 'Mijn werkdag'),
		).toHaveLength(0)
	} finally {
		await context.close()
	}
})

// @e2e admin-templates::a-member-of-a-targeted-group-starts-from-the-template
test('a member uses the template from the gallery and gets a dashboard of their own', async ({
	browser,
}) => {
	const { context, page } = await loginAs(
		browser,
		member!.username,
		member!.password,
	)
	try {
		await page.goto('/index.php/apps/launchpad/')
		await openDashboardSwitcher(page)
		await page
			.locator('[data-testid="launchpad-more-menu-item-new-from-template"]')
			.click()

		const gallery = page.locator('[data-testid="template-gallery"]')
		await expect(gallery).toBeVisible({ timeout: 15_000 })
		const card = gallery
			.locator('[data-testid="template-gallery-item"]')
			.filter({ hasText: 'Mijn werkdag' })
		await expect(card).toHaveCount(1)
		await card.locator('[data-testid="template-gallery-use"]').click()

		await expectOpenDashboard(page, 'Mijn werkdag', 30_000)

		// What the server holds: one personal dashboard of the member's own,
		// carrying the template's widgets. It is found in the member's list,
		// not through `GET /api/dashboard`: that answers what opens first, and
		// an organisation or group default goes before a person's own
		// dashboards unless they made this one their default.
		const visible = await context.request.get(`${API}/dashboards/visible`, {
			headers: { 'OCS-APIRequest': 'true' },
		})
		expect(visible.ok()).toBe(true)
		const forks = (
			(await visible.json()).items as Array<{
				id: number
				name: string
				type: string
				userId: string | null
			}>
		).filter((d) => d.name === 'Mijn werkdag' && d.type === 'user')
		expect(forks).toHaveLength(1)
		expect(forks[0].userId).toBe(member!.username)
		const mine = await context.request.get(`${API}/dashboard/${forks[0].id}`, {
			headers: { 'OCS-APIRequest': 'true' },
		})
		expect(mine.ok()).toBe(true)
		const body = await mine.json()
		expect(body.permissionLevel).toBe('full')
		expect(body.placements.length).toBeGreaterThanOrEqual(2)

		// The template itself is unchanged: still a template, still targeted.
		const template = await api.get(`${API}/admin/templates/${templateId}`)
		expect(template.ok()).toBe(true)
		const tpl = await template.json()
		expect((tpl.template ?? tpl).type).toBe('admin_template')
	} finally {
		await context.close()
	}
})

// @e2e admin-templates::someone-outside-the-group-is-not-offered-the-template
test('someone outside the group is not offered the template', async ({
	browser,
}) => {
	const { context } = await loginAs(
		browser,
		outsider!.username,
		outsider!.password,
	)
	try {
		const gallery = await context.request.get(`${API}/templates/gallery`, {
			headers: { 'OCS-APIRequest': 'true' },
		})
		expect(gallery.ok()).toBe(true)
		const offered = (await gallery.json()).templates as Array<{ name: string }>
		expect(offered.map((t) => t.name)).not.toContain('Mijn werkdag')

		const template = await api.get(`${API}/admin/templates/${templateId}`)
		const tpl = await template.json()
		const fork = await context.request.post(
			`${API}/dashboards/${(tpl.template ?? tpl).uuid}/fork`,
			{ headers: { 'OCS-APIRequest': 'true' }, data: {} },
		)
		expect(fork.status()).toBe(404)
	} finally {
		await context.close()
	}
})
