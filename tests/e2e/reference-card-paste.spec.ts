/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright end-to-end test for the dashboard reference card in Text
 * (openspec change `dashboard-reference-cards`, task 7).
 *
 * A colleague who has a dashboard shared with them pastes its link into a
 * Text document. The test signs in as that colleague, opens a markdown file
 * in Text and pastes the link. The card must show the dashboard's name.
 * Accounts and the dashboard are throwaway and removed in afterAll.
 *
 * Gate-19 @e2e traceability:
 *   @e2e reference-card-paste::a-launchpad-dashboard-link-shows-a-card
 *
 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#scenario-a-launchpad-dashboard-link-shows-a-card
 */

import type { APIRequestContext } from '@playwright/test'
import type { Principal } from './support/principals.ts'

import { expect, test } from '@playwright/test'
import { loginAs } from './fixtures/secondary-user.ts'
import {
	adminContext,
	API,
	createPrincipal,
	publishForRecipients,
	removePrincipal,
	seedDashboardWithWidget,
} from './support/principals.ts'

test.describe.configure({ timeout: 180_000 })

let admin: APIRequestContext
let reader: Principal | undefined
let dashboardId: number | undefined

test.beforeAll(async () => {
	admin = await adminContext()
})

test.afterAll(async () => {
	if (dashboardId !== undefined) {
		await admin.delete(`${API}/dashboard/${dashboardId}`)
	}
	if (reader !== undefined) {
		await removePrincipal(admin, reader)
	}
	await admin.dispose()
})

test('a Launchpad dashboard link pasted in Text shows a card with the dashboard name', async ({
	browser,
	baseURL,
}) => {
	const name = `Incidents ${Date.now()}`
	reader = await createPrincipal(admin, 'ref-card')
	const seeded = await seedDashboardWithWidget(admin, name)
	dashboardId = seeded.id

	const shared = await admin.post(`${API}/dashboard/${seeded.id}/shares`, {
		data: {
			shareType: 'user',
			shareWith: reader.username,
			permissionLevel: 'view_only',
		},
	})
	expect(shared.status()).toBeLessThan(300)
	await publishForRecipients(admin, seeded.id)

	// The colleague's own markdown file, made over WebDAV, to open in Text.
	const put = await reader.api.put(
		`/remote.php/dav/files/${reader.username}/reference-card.md`,
		{ data: '' },
	)
	expect(put.status()).toBeLessThan(300)
	// The header is the file id padded to eight digits plus the instance id.
	const fileId = /^0*(\d+)/.exec(put.headers()['oc-fileid'] ?? '')?.[1]
	expect(fileId).toBeTruthy()

	const link = `${baseURL}/index.php/apps/launchpad/#dashboard/${seeded.uuid}`
	const { context, page } = await loginAs(
		browser,
		reader.username,
		reader.password,
	)
	try {
		await page.goto(`/index.php/apps/files/files/${fileId}?dir=/&openfile=true`)
		const editor = page.locator('.ProseMirror[contenteditable="true"]').first()
		await expect(editor).toBeVisible({ timeout: 60_000 })
		await editor.focus()

		// A paste event carrying the link, as a browser makes it.
		await editor.evaluate((element, text) => {
			const data = new DataTransfer()
			data.setData('text/plain', text)
			element.dispatchEvent(
				new ClipboardEvent('paste', {
					clipboardData: data,
					bubbles: true,
					cancelable: true,
				}),
			)
		}, link)

		const card = page
			.locator(
				'.widget-default, .reference-widget, .rich-object-reference, .widgets--list',
			)
			.first()
		await expect(card.getByText(name)).toBeVisible({ timeout: 60_000 })
	} finally {
		await context.close()
	}
})
