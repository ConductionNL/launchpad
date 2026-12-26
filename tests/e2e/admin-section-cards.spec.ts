/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Admin tabs draw their blocks as the same settings cards as General
 * (REVIEW-LAUNCHPAD 53 and 59). The Sharing tab (board LpAdminSharing):
 * "Who may share, and with whom", "Order of groups", "Dashboard register" and
 * "Public start page" are each a CnSettingsSection with the title in its card
 * header, not bare h3 blocks with spacers between them, and a card looks the
 * same as a card on General. Versions and analytics (board LpAdminAnalytics):
 * views per dashboard, tile clicks, retention and widgets with visibility
 * rules, the same way. Controls (board LpAdminMaintenance, REQ-ADM-037): each
 * block a card, the two booleans switches in cards that end in Save. Runs as
 * the admin (the project's storage state).
 *
 * @spec openspec/specs/admin-settings/spec.md
 *
 * Gate-19 @e2e traceability:
 *   @e2e admin-settings::controls-keeps-its-blocks-as-cards
 *   @e2e admin-settings::sharing-looks-like-general
 *   @e2e admin-settings::demo-data-is-a-table-not-a-grid-of-pictures
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	readGroupOrder,
	writeGroupOrder,
} from './fixtures/role-feature-permissions.ts'
import { adminTab } from './support/adminTab.ts'
import { adminContext, createGroup, removeGroup } from './support/principals.ts'

const ADMIN_PAGE = '/index.php/settings/admin/launchpad'

const SHARING_CARDS = [
	['[data-test="dashboard-sharing-policy"]', 'Who may share, and with whom'],
	['[data-test="sharing-group-priority"]', 'Order of groups'],
	['[data-test="dashboard-registry-settings"]', 'Dashboard register'],
	['[data-test="public-start-settings"]', 'Public start page'],
] as const

const ANALYTICS_CARDS = [
	['[data-testid="admin-analytics-views"]', 'Views per dashboard'],
	['[data-testid="admin-analytics-tile-clicks"]', 'Tile clicks'],
	['[data-testid="admin-analytics-retention"]', 'Retention'],
	[
		'[data-test="conditional-visibility-overview"]',
		'Widgets with visibility rules',
	],
] as const

/** The card frame of a settings card: what makes two cards look alike. */
async function cardLook(card: Locator): Promise<Record<string, string>> {
	return card.evaluate((el) => {
		const s = getComputedStyle(el)
		return {
			background: s.backgroundColor,
			border: `${s.borderTopWidth} ${s.borderTopStyle} ${s.borderTopColor}`,
			radius: s.borderTopLeftRadius,
			padding: s.paddingTop,
		}
	})
}

const CONTROLS_CARDS = [
	['[data-test="health-panel"]', 'Health'],
	['[data-test="prometheus-metrics-panel"]', 'Prometheus metrics'],
	['.launchpad-export-import', 'Export and import'],
	['[data-test="bulk-ops"]', 'Bulk actions'],
	['.launchpad-confluence-import', 'Import from Confluence'],
	['[data-test="legacy-widget-bridge-toggle"]', 'Legacy Nextcloud widgets'],
	['[data-test="leaver-handover"]', 'Clean up'],
] as const

async function openTab(page: Page, id: string): Promise<void> {
	await page.goto(`${ADMIN_PAGE}#${id}`)
	await expect(adminTab(page, id)).toHaveAttribute('aria-selected', 'true', {
		timeout: 60_000,
	})
}

test.describe('REVIEW-LAUNCHPAD 53 the Sharing tab is drawn like the other admin tabs', () => {
	test('every Sharing block is a settings card with its title in the card header', async ({
		page,
	}) => {
		await page.setViewportSize({ width: 1440, height: 900 })
		await openTab(page, 'sharing')

		for (const [selector, title] of SHARING_CARDS) {
			const card = page.locator(selector)
			await expect(card, title).toBeVisible({ timeout: 60_000 })
			await expect(card, `${title} is a settings card`).toHaveAttribute(
				'data-testid',
				'cn-settings-section',
			)
			await expect(
				card.getByRole('heading', { name: title, exact: true }),
				title,
			).toHaveCount(1)
			await expect(
				card.locator('h3'),
				`${title} draws no bare h3 title`,
			).toHaveCount(0)
		}
	})

	test('a Sharing card looks the same as a General card', async ({ page }) => {
		await page.setViewportSize({ width: 1440, height: 900 })
		await openTab(page, 'general')
		const general = page.getByTestId('admin-default-settings')
		await expect(general).toBeVisible({ timeout: 60_000 })
		const expected = await cardLook(general)

		await openTab(page, 'sharing')
		for (const [selector, title] of SHARING_CARDS) {
			const card = page.locator(selector)
			await expect(card, title).toBeVisible({ timeout: 60_000 })
			expect(await cardLook(card), title).toEqual(expected)
		}
	})
})

test.describe('admin-settings: Sharing looks like General', () => {
	const STAMP = `${Date.now()}`
	const ORDERED = [`e2e-order-a-${STAMP}`, `e2e-order-b-${STAMP}`]
	const INACTIVE = `e2e-order-off-${STAMP}`
	let orderBefore: string[] | null = null

	test.beforeAll(async () => {
		const admin = await adminContext()
		for (const group of [...ORDERED, INACTIVE]) {
			await createGroup(admin, group)
		}
		orderBefore = await readGroupOrder(admin)
		await writeGroupOrder(admin, ['admin', ...ORDERED])
		await admin.dispose()
	})

	test.afterAll(async () => {
		const admin = await adminContext()
		if (orderBefore !== null) {
			await writeGroupOrder(admin, orderBefore)
		}
		for (const group of [...ORDERED, INACTIVE]) {
			await removeGroup(admin, group)
		}
		await admin.dispose()
	})

	test('Who may share ends in one Save at the right that alone stores; Order of groups is one numbered list with Up below the first row, one Save, and the inactive groups under a divider', async ({
		page,
	}) => {
		await page.setViewportSize({ width: 1440, height: 900 })
		await openTab(page, 'sharing')

		// "Who may share, and with whom": one Save, at the right of the card.
		const policy = page.locator('[data-test="dashboard-sharing-policy"]')
		await expect(policy).toBeVisible({ timeout: 60_000 })
		const policySave = policy.getByRole('button', { name: 'Save', exact: true })
		await expect(policySave).toHaveCount(1)
		const policyBox = (await policy.boundingBox())!
		const saveBox = (await policySave.boundingBox())!
		expect(
			policyBox.x + policyBox.width - (saveBox.x + saveBox.width),
			'Save sits at the right edge of the card',
		).toBeLessThanOrEqual(48)

		// Changing a choice stores nothing until Save is pressed.
		const writes: string[] = []
		page.on('request', (request) => {
			if (
				request.method() !== 'GET'
				&& /\/api\/admin\/(settings|sharing)/.test(request.url())
			) {
				writes.push(`${request.method()} ${request.url()}`)
			}
		})
		await policy.getByText('Nobody', { exact: true }).first().click()
		await page.waitForTimeout(1500)
		expect(writes, 'a choice alone stored the policy').toEqual([])

		// "Order of groups": one numbered list, Up usable on every row but the
		// first, one Save, and the inactive groups at the end of the same list.
		const order = page.locator('[data-test="sharing-group-priority"]')
		await expect(order).toBeVisible()
		const active = order.locator('ol.group-priority__list--active')
		await expect(active).toHaveCount(1)
		const rows = active.locator(':scope > li')
		await expect(rows).toHaveCount(3)
		for (let index = 0; index < 3; index++) {
			const up = rows.nth(index).getByRole('button', { name: /up$/ })
			if (index === 0) {
				await expect(up, 'the first row cannot move up').toBeDisabled()
			} else {
				await expect(up, `row ${index + 1} has Up`).toBeEnabled()
			}
		}
		await expect(
			order.getByRole('button', { name: 'Save', exact: true }),
		).toHaveCount(1)

		const inactive = order.locator('.group-priority__list--inactive')
		await expect(inactive).toContainText(INACTIVE)
		await expect(order.getByText('Inactive', { exact: true })).toBeVisible()
		const activeBox = (await active.boundingBox())!
		const inactiveBox = (await inactive.boundingBox())!
		expect(
			inactiveBox.y,
			'the inactive groups follow the active list',
		).toBeGreaterThan(activeBox.y + activeBox.height - 1)
		expect(
			Math.abs(inactiveBox.x - activeBox.x),
			'the inactive groups are not a second column',
		).toBeLessThanOrEqual(24)
	})
})

test.describe('REVIEW-LAUNCHPAD 59 Versions and analytics is drawn like General', () => {
	test('every block is a settings card with its title as the card heading, framed like a General card', async ({
		page,
	}) => {
		await page.setViewportSize({ width: 1440, height: 900 })
		await openTab(page, 'general')
		const general = page.getByTestId('admin-default-settings')
		await expect(general).toBeVisible({ timeout: 60_000 })
		const expected = await cardLook(general)

		await openTab(page, 'versions-analytics')
		for (const [selector, title] of ANALYTICS_CARDS) {
			const card = page.locator(selector)
			await expect(card, title).toBeVisible({ timeout: 60_000 })
			await expect(
				card.getByRole('heading', { name: title, exact: true }),
				title,
			).toHaveCount(1)
			await expect(
				card.locator('h3, h4'),
				`${title} draws no bare h3/h4 title`,
			).toHaveCount(0)
			expect(await cardLook(card), title).toEqual(expected)
		}
	})
})

test.describe('REQ-ADM-037 Controls keeps its blocks as cards', () => {
	// @e2e admin-settings::controls-keeps-its-blocks-as-cards
	test('every Controls block is a card with an h2 title, framed like a General card', async ({
		page,
	}) => {
		await page.setViewportSize({ width: 1440, height: 900 })
		await openTab(page, 'general')
		const general = page.getByTestId('admin-default-settings')
		await expect(general).toBeVisible({ timeout: 60_000 })
		const expected = await cardLook(general)

		await openTab(page, 'controls')
		for (const [selector, title] of CONTROLS_CARDS) {
			const card = page.locator(selector).first()
			await expect(card, title).toBeVisible({ timeout: 60_000 })
			await expect(
				card.getByRole('heading', { name: title, exact: true, level: 2 }),
				title,
			).toHaveCount(1)
			expect(await cardLook(card), title).toEqual(expected)
		}
		// The cards that moved to Security are not on Controls.
		for (const moved of [
			'Embed usage',
			'External image hosts',
			'App catalogue',
		]) {
			await expect(
				page.getByRole('heading', { name: moved, exact: true }),
				moved,
			).toHaveCount(0)
		}
	})

	// @e2e admin-settings::controls-keeps-its-blocks-as-cards
	test('the two booleans are switches whose card ends in Save; switching alone stores nothing', async ({
		page,
	}) => {
		// Embed usage is a card of the Security tab (REQ-ADM-039).
		for (const [tab, card, save] of [
			[
				'security',
				'[data-test="embed-telemetry-toggle"]',
				'admin-embed-telemetry-save',
			],
			[
				'controls',
				'[data-test="legacy-widget-bridge-toggle"]',
				'admin-legacy-bridge-save',
			],
		]) {
			await openTab(page, tab)
			const box = page.locator(card)
			await expect(box.getByRole('switch')).toHaveCount(1, { timeout: 60_000 })
			await expect(box.getByTestId(save)).toBeVisible()
		}

		let writes = 0
		page.on('request', (request) => {
			if (
				request.method() === 'PUT'
				&& /\/api\/(admin\/settings|embed-settings\/telemetry)/.test(
					request.url(),
				)
			) {
				writes += 1
			}
		})
		// The switch's visible label takes the click (it covers the input).
		const box = page.locator('[data-test="legacy-widget-bridge-toggle"]')
		const bridge = box.getByRole('switch')
		const label = box.locator('.checkbox-radio-switch__content')
		// The switch is disabled until the stored setting has loaded; a click before that is lost.
		await expect(bridge).toBeEnabled({ timeout: 30_000 })
		const was = await bridge.isChecked()
		await label.click()
		await expect(bridge).toBeChecked({ checked: !was })
		await page.waitForTimeout(500)
		expect(writes, 'a switch alone stores nothing').toBe(0)
		await label.click()
	})
})

test.describe('REQ-ADM-037 Profile fields is one card with a table, an add form and the edit dialog', () => {
	test('the card holds the fields table and "New profile field"; Edit opens the row in the dialog shell', async ({
		page,
	}) => {
		await openTab(page, 'profile-fields')
		const card = page.getByTestId('profile-fields-card')
		await expect(card).toBeVisible({ timeout: 60_000 })
		await expect(
			card.getByRole('heading', {
				name: 'Profile fields',
				exact: true,
				level: 2,
			}),
		).toHaveCount(1)
		await expect(
			card.getByRole('heading', {
				name: 'New profile field',
				exact: true,
				level: 3,
			}),
		).toHaveCount(1)
		await expect(card.getByTestId('profile-field-add')).toBeVisible()

		const rows = card.getByTestId('profile-field-row')
		if ((await rows.count()) === 0) {
			return
		}
		const label = (await rows.first().locator('td').first().innerText()).trim()
		await rows.first().getByTestId('profile-field-edit').click()
		const dialog = page.getByRole('dialog', { name: 'Edit profile field' })
		await expect(dialog).toBeVisible()
		await expect(dialog.getByLabel('Label', { exact: true })).toHaveValue(label)
		await dialog.getByRole('button', { name: 'Cancel' }).click()
		await expect(dialog).toBeHidden()
	})
})

test.describe('REQ-ADM-037 Detail fields reads like Profile fields', () => {
	test('one card with the fields table and "New detail field"; Edit opens the row in the dialog shell', async ({
		page,
	}) => {
		await openTab(page, 'detail-fields')
		const card = page.getByTestId('metadata-fields-settings')
		await expect(card).toBeVisible({ timeout: 60_000 })
		await expect(
			card.getByRole('heading', {
				name: 'Detail fields',
				exact: true,
				level: 2,
			}),
		).toHaveCount(1)
		await expect(
			card.getByRole('heading', {
				name: 'New detail field',
				exact: true,
				level: 3,
			}),
		).toHaveCount(1)
		await expect(card.getByTestId('metadata-field-add')).toBeVisible()

		const rows = card.getByTestId('metadata-field-row')
		if ((await rows.count()) === 0) {
			return
		}
		const label = (await rows.first().locator('td').first().innerText()).trim()
		await rows.first().getByTestId('metadata-field-edit').click()
		const dialog = page.getByRole('dialog', { name: 'Edit detail field' })
		await expect(dialog).toBeVisible()
		await expect(dialog.getByLabel('Label', { exact: true })).toHaveValue(label)
		await dialog.getByRole('button', { name: 'Cancel' }).click()
		await expect(dialog).toBeHidden()
	})
})

test.describe('REQ-ADM-037 Demo data is a table, not a grid of pictures', () => {
	// @e2e admin-settings::demo-data-is-a-table-not-a-grid-of-pictures
	test('the showcases are rows of one table in one card, each with a status pill and its actions', async ({
		page,
	}) => {
		await openTab(page, 'demo-data')
		const card = page.getByTestId('admin-demo-showcases')
		await expect(card).toBeVisible({ timeout: 60_000 })
		await expect(
			card.getByRole('heading', {
				name: 'Demo data showcases',
				exact: true,
				level: 2,
			}),
		).toHaveCount(1)
		await expect(card.locator('img')).toHaveCount(0)
		const rows = card.locator('tbody tr')
		await expect(rows.first()).toBeVisible()
		for (const row of await rows.all()) {
			await expect(row.locator('.launchpad-demo-showcases__pill')).toHaveCount(
				1,
			)
			await expect(row.getByRole('button')).not.toHaveCount(0)
		}
	})
})
