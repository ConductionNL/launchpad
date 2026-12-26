/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An announcement's title and text per language (announcement-texts-per-language
 * REQ-ATL-004): a reader in English sees the English notice, and after their
 * Nextcloud language is set to Dutch the same notice in Dutch, on the banner
 * and in the API the widget reads. A text without a Dutch value falls back to
 * the primary, field by field.
 *
 * @spec openspec/specs/announcement-texts-per-language/spec.md#requirement-every-path-shows-the-readers-language-with-the-primary-as-fallback-req-atl-004
 */

import type { APIRequestContext } from '@playwright/test'
import type { Principal } from './support/principals.ts'

import { expect, test } from '@playwright/test'
import { loginAs } from './fixtures/secondary-user.ts'
import {
	adminContext,
	API,
	createPrincipal,
	removePrincipal,
} from './support/principals.ts'

const STAMP = Date.now()
const TITLE = {
	en: `Case system maintenance ${STAMP}`,
	nl: `Onderhoud zaaksysteem ${STAMP}`,
}
const BODY = { en: 'You cannot open cases then.' }
const PIETER_TITLE = {
	en: `Planned downtime ${STAMP}`,
	nl: `Geplande storing ${STAMP}`,
}
const PIETER_BODY = {
	en: 'The portal is closed on Sunday morning.',
	nl: 'Het portaal is zondagochtend gesloten.',
}

let admin: APIRequestContext
let reader: Principal
let uuid = ''
let pieterUuid = ''

/**
 * Set a user's Nextcloud language through the provisioning API.
 *
 * @param username the user.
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

test.beforeAll(async () => {
	admin = await adminContext()
	reader = await createPrincipal(admin, 'atl')
	await setLanguage(reader.username, 'en')
	const until = new Date(Date.now() + 86_400_000).toISOString()
	const created = await admin.post(`${API}/announcements`, {
		data: {
			kind: 'notice',
			level: 'warning',
			language: 'en',
			title: TITLE,
			body: BODY,
			expiresAt: until,
			targetGroups: [],
		},
	})
	expect(created.status(), await created.text()).toBe(201)
	uuid = (await created.json()).uuid
	const published = await admin.post(`${API}/announcements/${uuid}/publish`)
	expect(published.status(), await published.text()).toBeLessThan(300)
})

test.afterAll(async () => {
	if (admin) {
		for (const id of [uuid, pieterUuid]) {
			if (id !== '') {
				await admin
					.delete(`${API}/announcements/${id}`)
					.catch(() => undefined)
			}
		}
		if (reader) {
			await removePrincipal(admin, reader.username).catch(() => undefined)
		}
		await admin.dispose()
	}
})

// @e2e announcement-texts-per-language::a-missing-translation-falls-back-per-field
test('a reader sees the notice in English, then in Dutch after changing their language', async ({
	browser,
}) => {
	const manage = await admin.get(`${API}/announcements/manage`)
	const stored = (await manage.json()).announcements.find(
		(item: { uuid: string }) => item.uuid === uuid,
	)
	expect(stored.title).toEqual(TITLE)
	expect(stored.language).toBe('en')

	const { context, page } = await loginAs(
		browser,
		reader.username,
		reader.password,
	)
	try {
		await page.goto('/index.php/apps/launchpad/')
		const banner = page
			.locator('[data-test="notice-banner"]')
			.filter({ hasText: String(STAMP) })
		await expect(banner).toContainText(TITLE.en, { timeout: 60_000 })

		await setLanguage(reader.username, 'nl')
		await page.reload()
		await expect(banner).toContainText(TITLE.nl, { timeout: 60_000 })
		// The text has no Dutch value: it falls back to the primary, on its own.
		await expect(banner).toContainText(BODY.en)

		const read = await reader.api.get(`${API}/announcements/${uuid}`)
		const payload = await read.json()
		expect(payload.title).toBe(TITLE.nl)
		expect(payload.language).toBe('nl')
		expect(payload.isFallback).toBe(true)
		expect(JSON.stringify(payload)).not.toContain(TITLE.en)
	} finally {
		await context.close()
	}
})

// @e2e announcement-texts-per-language::pieter-reads-in-english-then-in-dutch
test('a notice with English and Dutch title and text reads in each language, with the read button translated', async ({
	browser,
}) => {
	// One banner shows at a time: take the first test's notice away first.
	await admin.delete(`${API}/announcements/${uuid}`)
	uuid = ''
	const until = new Date(Date.now() + 86_400_000).toISOString()
	const both = await admin.post(`${API}/announcements`, {
		data: {
			kind: 'notice',
			level: 'warning',
			language: 'en',
			title: PIETER_TITLE,
			body: PIETER_BODY,
			expiresAt: until,
			targetGroups: [],
		},
	})
	expect(both.status(), await both.text()).toBe(201)
	pieterUuid = (await both.json()).uuid
	const bothPublished = await admin.post(
		`${API}/announcements/${pieterUuid}/publish`,
	)
	expect(bothPublished.status(), await bothPublished.text()).toBeLessThan(300)

	const { context, page } = await loginAs(
		browser,
		reader.username,
		reader.password,
	)
	try {
		await setLanguage(reader.username, 'en')
		await page.goto('/index.php/apps/launchpad/')
		const banner = page
			.locator('[data-test="notice-banner"]')
			.filter({ hasText: PIETER_TITLE.en })
		await expect(banner).toContainText(PIETER_TITLE.en, { timeout: 60_000 })
		await expect(banner).toContainText(PIETER_BODY.en)
		await expect(banner.locator('[data-test="notice-confirm"]')).toContainText(
			'Read',
		)

		await setLanguage(reader.username, 'nl')
		await page.reload()
		const dutch = page
			.locator('[data-test="notice-banner"]')
			.filter({ hasText: PIETER_TITLE.nl })
		await expect(dutch).toContainText(PIETER_TITLE.nl, { timeout: 60_000 })
		await expect(dutch).toContainText(PIETER_BODY.nl)
		await expect(dutch).not.toContainText(PIETER_TITLE.en)
		await expect(dutch).not.toContainText(PIETER_BODY.en)
		await expect(dutch.locator('[data-test="notice-confirm"]')).toContainText(
			'Gelezen',
		)
	} finally {
		await context.close()
	}
})
