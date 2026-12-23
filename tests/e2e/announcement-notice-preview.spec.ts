/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Preview a notice (REQ-ANN-004): an author writing a warning notice for a
 * group sees the warning banner as readers will, together with the number of
 * people the targeting reaches, and nothing is stored until she publishes.
 *
 * The group holds exactly the admin account, so "Reaches 1 person" is an
 * exact figure. The group is created over OCS and deleted afterwards.
 *
 * @e2e openspec/specs/announcements/spec.md
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { adminContext, API } from './support/principals.ts'

const STAMP = Date.now().toString(36)
const GROUP = `Burgerzaken${STAMP}`
const TITLE = `Onderhoud zaaksysteem zaterdag 08:00 tot 12:00 ${STAMP}`

let admin: APIRequestContext
let adminUser = 'admin'
let languageBefore = ''

test.setTimeout(150_000)

test.beforeAll(async () => {
	admin = await adminContext()
	const me = await admin.get('/ocs/v1.php/cloud/user?format=json')
	expect(me.status(), await me.text()).toBe(200)
	const data = (await me.json()).ocs.data
	adminUser = String(data.id)
	languageBefore = String(data.language ?? '')
	const lang = await admin.put(
		`/ocs/v1.php/cloud/users/${encodeURIComponent(adminUser)}`,
		{ form: { key: 'language', value: 'en' } },
	)
	expect(lang.ok(), await lang.text()).toBe(true)
	const group = await admin.post('/ocs/v1.php/cloud/groups', {
		form: { groupid: GROUP },
	})
	expect(group.ok(), await group.text()).toBe(true)
	const member = await admin.post(
		`/ocs/v1.php/cloud/users/${encodeURIComponent(adminUser)}/groups`,
		{ form: { groupid: GROUP } },
	)
	expect(member.ok(), await member.text()).toBe(true)
})

test.afterAll(async () => {
	if (admin) {
		await admin
			.delete(`/ocs/v1.php/cloud/groups/${encodeURIComponent(GROUP)}`)
			.catch(() => undefined)
		await admin
			.put(`/ocs/v1.php/cloud/users/${encodeURIComponent(adminUser)}`, {
				form: { key: 'language', value: languageBefore || 'en' },
			})
			.catch(() => undefined)
		await admin.dispose()
	}
})

// @e2e announcements::preview-a-notice
test('the editor previews a warning notice as the banner readers see, with how many people it reaches, and stores nothing', async ({
	page,
}) => {
	await page.addInitScript(() => {
		window.sessionStorage.setItem('launchpad:setup-wizard-offered', '1')
	})
	await page.goto('about:blank')
	await page.goto('/index.php/settings/admin/launchpad#announcements')
	await expect(page.getByTestId('announcement-new')).toBeVisible({
		timeout: 60_000,
	})
	await page.getByTestId('announcement-new').click()
	const editor = page.locator('[data-test="announcement-editor"]')
	await expect(editor).toBeVisible({ timeout: 10_000 })

	await editor
		.locator('input[data-test="editor-title"], [data-test="editor-title"] input')
		.first()
		.fill(TITLE)

	// Kind: notice, level: warning.
	await editor.locator('[data-test="editor-kind-notice"]').click()
	await editor.locator('[data-test="editor-level"]').click()
	await page.locator('.vs__dropdown-option', { hasText: 'Warning' }).click()

	// Target group.
	await editor.locator('[data-test="editor-groups"]').click()
	await page.keyboard.type(GROUP)
	await page.locator('.vs__dropdown-option', { hasText: GROUP }).click()

	// The preview pane shows the warning banner with the title, and the reach.
	const pane = editor.locator('[data-test="editor-preview-pane"]')
	const banner = pane.locator('[data-test="notice-banner"]')
	await expect(banner).toBeVisible()
	await expect(banner).toHaveClass(/notice-banner--warning/)
	await expect(banner).toContainText(TITLE)
	await expect(pane.locator('[data-test="editor-reach"]')).toHaveText(
		'Reaches 1 person',
		{ timeout: 15_000 },
	)
	await expect(pane.locator('[data-test="editor-preview-note"]')).toContainText(
		'Only you see this preview',
	)

	// Nobody else sees it: nothing is stored until Publish is chosen.
	const stored = await admin.get(`${API}/announcements/manage`)
	expect(stored.status()).toBe(200)
	const items = (await stored.json()).announcements as Array<{
		title: string | Record<string, string>
	}>
	const titles = items.map((item) =>
		typeof item.title === 'string'
			? item.title
			: Object.values(item.title).join(' '),
	)
	expect(titles.some((title) => title.includes(TITLE))).toBe(false)
	await expect(editor.locator('[data-test="editor-publish"]')).toBeVisible()
})
