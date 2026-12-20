/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Writing an announcement in two languages in the editor (announcement-texts-
 * per-language REQ-ATL-001, REQ-ATL-003): an author whose Nextcloud language
 * is Dutch opens New announcement and gets Dutch as the primary language,
 * writes the title and text in Dutch, adds English and writes them again,
 * keeps one category, and publishes. Then she makes English primary in the
 * edit dialog, and no text changes language.
 *
 * The author is the admin account, whose language is set to Dutch for this
 * file and put back afterwards.
 *
 * Gate-19 @e2e traceability:
 *   @e2e announcement-texts-per-language::a-new-announcement-takes-the-authors-language
 *   @e2e announcement-texts-per-language::a-news-item-in-two-languages
 *   @e2e announcement-texts-per-language::make-english-primary
 *
 * @spec openspec/specs/announcement-texts-per-language/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { adminContext, API } from './support/principals.ts'

const STAMP = Date.now()
const TITLE = {
	nl: `Nieuwe werkwijze Woo-verzoeken ${STAMP}`,
	en: `New way of working for Woo requests ${STAMP}`,
}
const BODY = {
	nl: 'Woo-verzoeken lopen vanaf maandag via het zaaksysteem.',
	en: 'From Monday, Woo requests go through the case system.',
}
const CATEGORY = `Informatie ${STAMP}`

test.describe.configure({ mode: 'serial' })
test.setTimeout(150_000)

interface ManagedAnnouncement {
	uuid: string
	title: unknown
	body: unknown
	category: unknown
	language: string
	languages?: string[]
}

let admin: APIRequestContext
let adminUser = 'admin'
let languageBefore = ''
let uuid = ''

/**
 * Set a user's Nextcloud language through the provisioning API.
 *
 * @param username the user.
 * @param language the language code.
 * @return nothing.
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
 * The announcement as the manager API returns it.
 *
 * @return the record.
 */
async function managed(): Promise<ManagedAnnouncement> {
	const res = await admin.get(`${API}/announcements/manage`)
	expect(res.status(), await res.text()).toBe(200)
	const found = ((await res.json()).announcements as ManagedAnnouncement[]).find(
		(item) => item.uuid === uuid,
	)
	expect(found, 'the announcement is listed').toBeTruthy()
	return found!
}

/**
 * Open the Announcements tab of Admin settings.
 *
 * @param page the page.
 * @return nothing.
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
 * The editor's title field input.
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
 * The editor's text field.
 *
 * @param editor the editor.
 * @return the textarea.
 */
function bodyField(editor: Locator): Locator {
	return editor
		.locator(
			'textarea[data-test="editor-body"], [data-test="editor-body"] textarea',
		)
		.first()
}

test.beforeAll(async () => {
	admin = await adminContext()
	const me = await admin.get('/ocs/v1.php/cloud/user?format=json')
	expect(me.status(), await me.text()).toBe(200)
	const data = (await me.json()).ocs.data
	adminUser = String(data.id)
	languageBefore = String(data.language ?? '')
	await setLanguage(adminUser, 'nl')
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

// @e2e announcement-texts-per-language::a-new-announcement-takes-the-authors-language
// @e2e announcement-texts-per-language::a-news-item-in-two-languages
test('a Dutch author writes an announcement in Dutch and English, with one category', async ({
	page,
}) => {
	await openTab(page)
	await page.getByTestId('announcement-new').click()
	const editor = page.locator('[data-test="announcement-editor"]')
	await expect(editor).toBeVisible({ timeout: 10_000 })

	// Her language is the primary one of the form, and the only one so far.
	const dutch = editor.getByTestId('editor-language-nl')
	await expect(dutch).toHaveAttribute('aria-pressed', 'true')
	await expect(dutch).toContainText('Hoofdtaal')
	await expect(editor.locator('.cn-language-switch__language')).toHaveCount(1)

	await titleField(editor).fill(TITLE.nl)
	await bodyField(editor).fill(BODY.nl)
	// REQ-ANN-020: the category picker takes a typed new category on Enter.
	const categoryInput = editor
		.locator(
			'input[data-test="editor-category"], [data-test="editor-category"] input',
		)
		.first()
	await categoryInput.fill(CATEGORY)
	await categoryInput.press('Enter')

	// Add English, and write the title and text again.
	await editor
		.getByTestId('editor-add-language')
		.getByRole('button')
		.first()
		.click()
	await page.getByTestId('editor-add-en').click()
	const english = editor.getByTestId('editor-language-en')
	await expect(english).toBeVisible()
	if ((await english.getAttribute('aria-pressed')) !== 'true') {
		await english.click()
	}
	await expect(english).toHaveAttribute('aria-pressed', 'true')
	await expect(titleField(editor)).toHaveValue('')
	await titleField(editor).fill(TITLE.en)
	await bodyField(editor).fill(BODY.en)
	await expect(english).toContainText('2 van 2')
	// Dutch still holds its own text.
	await dutch.click()
	await expect(titleField(editor)).toHaveValue(TITLE.nl)
	await expect(bodyField(editor)).toHaveValue(BODY.nl)

	// Show until is required before Publish is enabled (#3464).
	const until = new Date(Date.now() + 7 * 86_400_000)
	const pad = (value: number) => String(value).padStart(2, '0')
	await editor
		.locator('[data-test="editor-expires-at"]')
		.fill(
			`${until.getFullYear()}-${pad(until.getMonth() + 1)}-${pad(until.getDate())}T17:00`,
		)
	const created = page.waitForResponse(
		(res) =>
			res.url().includes('/api/announcements')
			&& res.request().method() === 'POST'
			&& !res.url().includes('/publish'),
	)
	await editor.locator('[data-test="editor-publish"]').click()
	const response = await created
	expect(response.status(), await response.text()).toBe(201)
	uuid = String((await response.json()).uuid)
	await expect(editor).toHaveCount(0, { timeout: 30_000 })

	const stored = await managed()
	expect(stored.language).toBe('nl')
	expect(stored.title).toEqual({ nl: TITLE.nl, en: TITLE.en })
	expect(stored.body).toEqual({ nl: BODY.nl, en: BODY.en })
	expect(stored.category).toBe(CATEGORY)
	// The list shows the author's language.
	await expect(
		page.getByTestId('announcement-row').filter({ hasText: TITLE.nl }),
	).toHaveCount(1)
})

// @e2e announcement-texts-per-language::make-english-primary
test('making English primary keeps every text in its language', async ({ page }) => {
	expect(uuid, 'the first test published the announcement').not.toBe('')
	await openTab(page)
	const row = page.getByTestId('announcement-row').filter({ hasText: TITLE.nl })
	await row.getByTestId('announcement-edit').click()
	const editor = page.locator('[data-test="announcement-editor"]')
	await expect(editor).toBeVisible({ timeout: 10_000 })
	await expect(editor.getByTestId('editor-language-nl')).toContainText('Hoofdtaal')

	const english = editor.getByTestId('editor-language-en')
	await english.click()
	await expect(english).toHaveAttribute('aria-pressed', 'true')
	await editor
		.getByTestId('editor-language-menu')
		.getByRole('button')
		.first()
		.click()
	await page.getByTestId('editor-make-primary').click()
	await expect(english).toContainText('Hoofdtaal')
	await expect(editor.getByTestId('editor-language-nl')).not.toContainText(
		'Hoofdtaal',
	)
	// The texts did not move.
	await expect(titleField(editor)).toHaveValue(TITLE.en)
	await editor.getByTestId('editor-language-nl').click()
	await expect(titleField(editor)).toHaveValue(TITLE.nl)

	const saved = page.waitForResponse(
		(res) =>
			res.url().includes(`/api/announcements/${uuid}`)
			&& res.request().method() === 'PUT',
	)
	await editor.locator('[data-test="editor-publish"]').click()
	const response = await saved
	expect(response.status(), await response.text()).toBe(200)

	const stored = await managed()
	expect(stored.language).toBe('en')
	expect(stored.title).toEqual({ en: TITLE.en, nl: TITLE.nl })
	expect(stored.body).toEqual({ en: BODY.en, nl: BODY.nl })
	expect(stored.category).toBe(CATEGORY)

	// A reader in Dutch still reads Dutch, and in English English.
	const read = await admin.get(`${API}/announcements/${uuid}`)
	expect((await read.json()).title).toBe(TITLE.nl)
})
