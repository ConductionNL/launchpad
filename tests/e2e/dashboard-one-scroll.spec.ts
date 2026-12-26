/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A dashboard page scrolls in one place: the workspace grid. The dashboard
 * container inside it never scrolls on its own, whether the widgets fit the
 * window or run past it.
 */

import type { Page } from '@playwright/test'
import type { OwnDashboard } from './support/ownDashboard.ts'

import { expect, test } from '@playwright/test'
import {
	openOwnDashboard,
	seedTextWidget,
	setUpOwnDashboard,
	tearDownOwnDashboard,
} from './support/ownDashboard.ts'

const STAMP = `${Date.now()}`

let own: OwnDashboard

test.describe.configure({ mode: 'serial' })
test.setTimeout(120_000)

test.beforeAll(async () => {
	own = await setUpOwnDashboard('e2e-one-scroll', `E2E one scroll ${STAMP}`)
})

test.afterAll(async () => {
	await tearDownOwnDashboard(own)
})

/**
 * The visible elements that scroll vertically right now, outside the widgets.
 *
 * @param page The page.
 * @return Their class names.
 */
async function pageScrollers(page: Page): Promise<string[]> {
	return page.evaluate(() =>
		[...document.querySelectorAll<HTMLElement>('#content *')]
			.filter((el) => {
				if (
					el.closest('.grid-stack-item') !== null
					|| el.offsetParent === null
				) {
					return false
				}
				const overflow = getComputedStyle(el).overflowY
				return (
					(overflow === 'auto' || overflow === 'scroll')
					&& el.scrollHeight > el.clientHeight + 1
				)
			})
			.map((el) => String(el.className)),
	)
}

test('a dashboard that fits the window does not scroll', async ({ browser }) => {
	await seedTextWidget(
		own.owner.api,
		own.id,
		{ x: 0, y: 0, w: 4, h: 2 },
		`Kort ${STAMP}`,
	)
	const { context, page } = await openOwnDashboard(browser, own, 1)
	try {
		await expect.poll(() => pageScrollers(page)).toEqual([])
	} finally {
		await context.close()
	}
})

test('a dashboard taller than the window scrolls once, in the workspace grid', async ({
	browser,
}) => {
	await seedTextWidget(
		own.owner.api,
		own.id,
		{ x: 4, y: 0, w: 4, h: 24 },
		`Lang ${STAMP}`,
	)
	const { context, page } = await openOwnDashboard(browser, own, 2)
	try {
		await expect
			.poll(() => pageScrollers(page))
			.toEqual(['workspace-shell__grid'])
	} finally {
		await context.close()
	}
})
