/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Profile fields and Detail fields read alike (admin-settings, REQ-ADM-037):
 * each tab is one card with the fields as a table (Label, Key, Type, Edit and
 * Remove), under it the sub-heading "New profile field" / "New detail field"
 * with the add form ending in "Add field", and Edit on a row opens the same
 * form in the dialog shell with the row's values filled in.
 *
 * One field of each kind is seeded through the app's own admin API, so the
 * table and the Edit dialog are always there to assert (the older checks in
 * admin-section-cards.spec.ts return early on an instance without fields).
 * The profile definitions are put back as they were afterwards.
 *
 * Gate-19 @e2e traceability:
 *   @e2e admin-settings::profile-fields-and-detail-fields-read-alike
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { adminTab } from './support/adminTab.ts'
import { adminContext } from './support/principals.ts'

const ADMIN_PAGE = '/index.php/settings/admin/launchpad'
const API = '/index.php/apps/launchpad/api'
const RUN = Date.now()
const PROFILE = { key: `e2e_room_${RUN}`, label: `E2E Room ${RUN}`, type: 'text' }
const DETAIL = { key: `e2e_owner_${RUN}`, label: `E2E Owner ${RUN}`, type: 'text' }

let admin: APIRequestContext
let previousProfile: unknown[] = []
let detailId: number | null = null

/**
 * Open an admin tab by its fragment.
 *
 * @param page the page.
 * @param id the tab id.
 */
async function openTab(page: Page, id: string): Promise<void> {
	await page.goto(`${ADMIN_PAGE}#${id}`)
	await expect(adminTab(page, id)).toHaveAttribute('aria-selected', 'true', {
		timeout: 60_000,
	})
}

/**
 * Assert the card reads as the scenario says, and that Edit opens the row.
 *
 * @param page the page.
 * @param card the tab's card.
 * @param kind 'profile' or 'detail'.
 * @param field the seeded field.
 * @param rowId the row test id.
 * @param editId the Edit button test id.
 */
async function readsAlike(
	page: Page,
	card: Locator,
	kind: 'profile' | 'detail',
	field: { key: string; label: string },
	rowId: string,
	editId: string,
): Promise<void> {
	const title = kind === 'profile' ? 'Profile fields' : 'Detail fields'
	await expect(card).toBeVisible({ timeout: 60_000 })
	await expect(
		card.getByRole('heading', { name: title, exact: true, level: 2 }),
	).toHaveCount(1)

	// The fields as a table: Label, Key and Type columns, a row per field with Edit and Remove.
	const table = card.locator('table')
	await expect(table).toHaveCount(1)
	const headers = (await table.locator('th').allInnerTexts()).map((text) =>
		text.trim(),
	)
	for (const column of ['Label', 'Key', 'Type']) {
		expect(headers, `${title} has a ${column} column`).toContain(column)
	}
	const row = card.getByTestId(rowId).filter({ hasText: field.label })
	await expect(row).toHaveCount(1, { timeout: 30_000 })
	await expect(row).toContainText(field.key)
	await expect(row.getByRole('button', { name: 'Edit' })).toBeVisible()
	await expect(row.getByRole('button', { name: 'Remove' })).toBeVisible()

	// Under it the add form, ending in Add field.
	const sub = kind === 'profile' ? 'New profile field' : 'New detail field'
	await expect(
		card.getByRole('heading', { name: sub, exact: true, level: 3 }),
	).toHaveCount(1)
	await expect(card.getByRole('button', { name: 'Add field' })).toBeVisible()

	// Edit opens the same form in the dialog shell, with the row's values.
	await row.getByTestId(editId).click()
	const dialog = page.getByRole('dialog', {
		name: kind === 'profile' ? 'Edit profile field' : 'Edit detail field',
	})
	await expect(dialog).toBeVisible({ timeout: 15_000 })
	await expect(dialog.getByLabel('Label', { exact: true })).toHaveValue(
		field.label,
	)
	// The key is an input where it may change, and shown read-only where it may not (detail fields).
	const keyInput = dialog.getByLabel('Key', { exact: true })
	if ((await keyInput.count()) > 0) {
		await expect(keyInput).toHaveValue(field.key)
	} else {
		await expect(dialog).toContainText(field.key)
	}
	await dialog.getByRole('button', { name: 'Cancel' }).click()
	await expect(dialog).toBeHidden()
}

test.beforeAll(async () => {
	admin = await adminContext()
	const before = await admin.get(`${API}/profile-fields/definitions`)
	expect(before.status(), await before.text()).toBe(200)
	previousProfile = ((await before.json()).fields ?? []) as unknown[]
	const put = await admin.put(`${API}/profile-fields/definitions`, {
		data: { fields: [...previousProfile, PROFILE] },
	})
	expect(put.status(), await put.text()).toBe(200)
	const created = await admin.post(`${API}/admin/metadata-fields`, {
		data: DETAIL,
	})
	expect(created.status(), await created.text()).toBeLessThan(300)
	detailId = Number((await created.json()).id)
})

test.afterAll(async () => {
	if (!admin) {
		return
	}
	try {
		await admin.put(`${API}/profile-fields/definitions`, {
			data: { fields: previousProfile },
		})
		if (detailId !== null) {
			await admin.delete(`${API}/admin/metadata-fields/${detailId}`)
		}
	} finally {
		await admin.dispose()
	}
})

test.describe('REQ-ADM-037 Profile fields and Detail fields read alike', () => {
	// @e2e admin-settings::profile-fields-and-detail-fields-read-alike
	test('both tabs are one card with the fields table, the add form and the edit dialog', async ({
		page,
	}) => {
		await openTab(page, 'profile-fields')
		await readsAlike(
			page,
			page.getByTestId('profile-fields-card'),
			'profile',
			PROFILE,
			'profile-field-row',
			'profile-field-edit',
		)

		await openTab(page, 'detail-fields')
		await readsAlike(
			page,
			page.getByTestId('metadata-fields-settings'),
			'detail',
			DETAIL,
			'metadata-field-row',
			'metadata-field-edit',
		)
	})
})
