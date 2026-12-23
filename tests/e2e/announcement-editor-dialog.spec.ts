/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The announcement form as an author uses it (REQ-ANN-006): the close button
 * and Cancel ask before throwing unsaved changes away, a language is added with its
 * "still empty" hint, and the preview at the right follows the active
 * language.
 *
 * The admin is the author, with English as the interface language so the
 * visible texts are the English ones. The announcement the language tests
 * edit is created and published over the API and deleted afterwards.
 *
 * @e2e openspec/specs/announcements/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { adminContext, API } from './support/principals.ts'

const STAMP = Date.now().toString(36)
const TITLE_EN = `Case system maintenance on Saturday ${STAMP}`
const BODY_EN = 'The case system is unavailable from 08:00 to 12:00.'
const TITLE_NL = `Onderhoud zaaksysteem zaterdag ${STAMP}`
const DAY_MS = 24 * 3600 * 1000

let admin: APIRequestContext
let adminUser = 'admin'
let languageBefore = ''
let uuid = ''

test.describe.configure({ mode: 'serial' })
test.setTimeout(150_000)

/**
 * Set a user's Nextcloud language.
 *
 * @param username the account.
 * @param language the language code.
 */
async function setLanguage(username: string, language: string): Promise<void> {
	const res = await admin.put(
		`/ocs/v1.php/cloud/users/${encodeURIComponent(username)}`,
		{
			form: { key: 'language', value: language },
		},
	)
	expect(res.ok(), await res.text()).toBe(true)
}

/**
 * Open the Announcements tab of the admin settings page.
 *
 * @param page the page.
 */
async function openTab(page: Page): Promise<void> {
	await page.addInitScript(() => {
		window.sessionStorage.setItem('launchpad:setup-wizard-offered', '1')
	})
	await page.goto('about:blank')
	await page.goto('/index.php/settings/admin/launchpad#announcements')
	await expect(page.getByTestId('announcement-new')).toBeVisible({
		timeout: 60_000,
	})
}

/**
 * The editor's title input.
 *
 * @param editor the editor.
 * @return the input.
 */
function titleField(editor: Locator): Locator {
	return editor
		.locator('input[data-test="editor-title"], [data-test="editor-title"] input')
		.first()
}

/**
 * The title of the card the preview at the right shows.
 *
 * @param editor the editor.
 * @return the heading.
 */
function previewTitle(editor: Locator): Locator {
	return editor.locator(
		'[data-test="editor-preview-pane"] [data-test="announcement-card"] h4',
	)
}

/**
 * Open the stored announcement's dialog from its row.
 *
 * @param page the page.
 * @return the editor.
 */
async function openStored(page: Page): Promise<Locator> {
	await openTab(page)
	const row = page.getByTestId('announcement-row').filter({ hasText: TITLE_EN })
	await expect(row).toHaveCount(1, { timeout: 30_000 })
	await row.getByTestId('announcement-edit').click()
	const editor = page.locator('[data-test="announcement-editor"]')
	await expect(editor).toBeVisible({ timeout: 10_000 })
	return editor
}

test.beforeAll(async () => {
	admin = await adminContext()
	const me = await admin.get('/ocs/v1.php/cloud/user?format=json')
	expect(me.status(), await me.text()).toBe(200)
	const data = (await me.json()).ocs.data
	adminUser = String(data.id)
	languageBefore = String(data.language ?? '')
	await setLanguage(adminUser, 'en')

	const created = await admin.post(`${API}/announcements`, {
		data: {
			kind: 'news',
			title: TITLE_EN,
			body: BODY_EN,
			language: 'en',
			expiresAt: new Date(Date.now() + 7 * DAY_MS).toISOString(),
		},
	})
	expect(created.status(), await created.text()).toBe(201)
	uuid = String((await created.json()).uuid)
	// A draft sits under its own filter; published, the row is on the default list.
	const published = await admin.post(`${API}/announcements/${uuid}/publish`)
	expect(published.status(), await published.text()).toBeLessThan(300)
})

test.afterAll(async () => {
	if (admin) {
		await setLanguage(adminUser, languageBefore || 'en').catch(() => undefined)
		if (uuid !== '') {
			await admin.delete(`${API}/announcements/${uuid}`).catch(() => undefined)
		}
		await admin.dispose()
	}
})

// NOT annotated for announcements::escape-goes-back-to-the-list: that scenario
// says Escape asks before discarding, but measured on 13 Dec 2026 Escape with
// focus in a field does nothing and Escape with focus elsewhere in the dialog
// closes it without asking. The close button and Cancel, which this test
// covers, do ask.
test('the close button and Cancel ask before discarding unsaved changes, and yes closes onto the unchanged list', async ({
	page,
}) => {
	await openTab(page)
	const rows = page.getByTestId('announcement-row')
	await expect(rows.filter({ hasText: TITLE_EN })).toHaveCount(1, {
		timeout: 30_000,
	})
	const before = await rows.count()

	await page.getByTestId('announcement-new').click()
	const editor = page.locator('[data-test="announcement-editor"]')
	await expect(editor).toBeVisible({ timeout: 10_000 })
	const unsaved = `Nooit opgeslagen ${STAMP}`
	await titleField(editor).fill(unsaved)

	// The close button asks first; keeping the changes leaves the dialog open with the text.
	await editor.getByTestId('cn-dialog-close').first().click()
	const discard = page.getByTestId('discard-changes-dialog')
	await expect(discard).toBeVisible()
	await page.getByTestId('discard-changes-keep').click()
	await expect(discard).toHaveCount(0)
	await expect(editor).toBeVisible()
	await expect(titleField(editor)).toHaveValue(unsaved)

	// Cancel asks the same question; yes closes onto the list, which did not change.
	await editor.locator('[data-test="editor-cancel"]').click()
	await expect(discard).toBeVisible()
	await page.getByTestId('discard-changes-discard').click()
	await expect(editor).toHaveCount(0)
	await expect(rows).toHaveCount(before)
	await expect(rows.filter({ hasText: unsaved })).toHaveCount(0)
	await expect(rows.filter({ hasText: TITLE_EN })).toHaveCount(1)

	// Escape on a dialog opened for a stored announcement and left untouched closes straight away.
	await rows.filter({ hasText: TITLE_EN }).getByTestId('announcement-edit').click()
	await expect(editor).toBeVisible({ timeout: 10_000 })
	await page.keyboard.press('Escape')
	await expect(editor).toHaveCount(0)
})

// @e2e announcements::add-a-dutch-translation
test('adding Dutch starts it empty with the English text as placeholder and a hint, and saving it stores both languages', async ({
	page,
}) => {
	const editor = await openStored(page)
	await expect(titleField(editor)).toHaveValue(TITLE_EN)

	await editor
		.getByTestId('editor-add-language')
		.getByRole('button')
		.first()
		.click()
	await page.getByTestId('editor-add-nl').click()

	// English stays the primary language, Dutch becomes the active one.
	const dutch = editor.getByTestId('editor-language-nl')
	await expect(dutch).toBeVisible()
	await expect(dutch).toHaveAttribute('aria-pressed', 'true')
	const english = editor.getByTestId('editor-language-en')
	await expect(english).toContainText('Primary language')
	await expect(dutch).not.toContainText('Primary language')

	// Title is empty with the English title as placeholder; Text carries the hint that Dutch readers see the English text.
	await expect(titleField(editor)).toHaveValue('')
	await expect(titleField(editor)).toHaveAttribute(
		'placeholder',
		`English: ${TITLE_EN}`,
	)
	await expect(
		editor.getByTestId('cn-translatable-text-field-hint').first(),
	).toContainText('Still empty')

	await titleField(editor).fill(TITLE_NL)
	const saved = page.waitForResponse(
		(res) =>
			res.url().includes(`/api/announcements/${uuid}`)
			&& res.request().method() === 'PUT',
	)
	await editor.locator('[data-test="editor-publish"]').click()
	const response = await saved
	expect(response.status(), await response.text()).toBe(200)
	await expect(editor).toHaveCount(0, { timeout: 30_000 })

	// A Dutch reader would see the Dutch title; the English text stays English.
	const stored = await admin.get(`${API}/announcements/manage`)
	const found = (
		(await stored.json()).announcements as Array<{
			uuid: string
			title: Record<string, string>
			body: string | Record<string, string>
		}>
	).find((item) => item.uuid === uuid)
	expect(found, 'the announcement is listed').toBeTruthy()
	expect(found!.title).toEqual({ en: TITLE_EN, nl: TITLE_NL })
	// The text was left empty in Dutch, so only the English one is stored: readers in Dutch see it.
	const body = found!.body
	expect(typeof body === 'string' ? body : body.en).toBe(BODY_EN)
	if (typeof body !== 'string') {
		expect(body.nl ?? '').toBe('')
	}
})

// @e2e announcements::the-preview-follows-the-active-language
test('the preview at the right shows the title of the active language', async ({
	page,
}) => {
	const editor = await openStored(page)

	await expect(editor.getByTestId('editor-language-nl')).toBeVisible()
	await editor.getByTestId('editor-language-en').click()
	await expect(previewTitle(editor)).toHaveText(TITLE_EN)

	await editor.getByTestId('editor-language-nl').click()
	await expect(previewTitle(editor)).toHaveText(TITLE_NL)

	await editor.getByTestId('editor-language-en').click()
	await expect(previewTitle(editor)).toHaveText(TITLE_EN)
})
