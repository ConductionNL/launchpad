/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The start page opens on the welcome banner (board LpIntranet "Welkom"):
 * the organisation as kicker, the greeting and the date line, at fewer
 * columns, with the Conduction, Sendent and Nextcloud tiles and the weather
 * beside it in the same row. Neither the banner nor the weather card shows an
 * inner scrollbar, and the loading line never runs into More.
 *
 * Reads the start page every installation gets (REQ-DWB-008); the repair step
 * gives an existing start page the same row.
 *
 *   @e2e default-widget-bundle::the-start-page-opens-on-the-welcome-banner-row
 *   @e2e default-widget-bundle::the-title-widget-heads-the-banner-row
 *
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 */

import { expect, test } from '@playwright/test'

test.beforeEach(async ({ page }) => {
	await page.setViewportSize({ width: 1440, height: 1000 })
})

test('the start page opens on the welcome banner with the brand tiles and the weather in its row', async ({
	page,
}) => {
	test.setTimeout(120_000)
	await page.goto('/index.php/apps/launchpad/start')

	const banner = page.locator(
		'.launchpad-grid-item:has(.launchpad-widget--banner)',
	)
	await expect(banner).toBeVisible({ timeout: 30_000 })
	await expect(banner.locator('.cn-header-widget__date')).not.toHaveText('')
	await expect(banner.locator('.cn-header-widget__title')).toHaveText(
		/^Good (morning|afternoon|evening)|^Goede(morgen|middag|navond)/,
	)
	await expect(banner.locator('.cn-header-widget__subtitle')).toContainText(
		/week \d+/,
	)

	const bannerBox = (await banner.boundingBox())!
	const grid = (await page
		.locator('.launchpad-grid-item')
		.first()
		.locator('xpath=..')
		.boundingBox())!
	expect(
		bannerBox.width,
		'the banner takes fewer than the full columns',
	).toBeLessThan(grid.width * 0.7)

	const rowItems = page.locator('.launchpad-grid-item:has(.cn-dash-tile-widget)')
	await expect(rowItems.first()).toBeVisible({ timeout: 30_000 })
	const tops: number[] = []
	for (let i = 0; i < (await rowItems.count()); i++) {
		const box = await rowItems.nth(i).boundingBox()
		if (box !== null && Math.abs(box.y - bannerBox.y) <= 2) {
			tops.push(box.x)
		}
	}
	expect(
		tops.length,
		'the brand tiles stand beside the banner',
	).toBeGreaterThanOrEqual(3)
	for (const x of tops) {
		expect(x, 'each tile is to the right of the banner').toBeGreaterThan(
			bannerBox.x + bannerBox.width - 1,
		)
	}

	const weather = page.locator(
		'.launchpad-grid-item:has(.launchpad-widget[data-widget-id="weather"])',
	)
	const weatherBox = (await weather.boundingBox())!
	expect(
		Math.abs(weatherBox.y - bannerBox.y),
		'the weather shares the row',
	).toBeLessThanOrEqual(2)
})

test('under the title with More, one row of equal height: banner, Conduction, Sendent, Nextcloud and the weather', async ({
	page,
}) => {
	test.setTimeout(120_000)
	await page.goto('/index.php/apps/launchpad/start')
	const banner = page.locator(
		'.launchpad-grid-item:has(.launchpad-widget--banner)',
	)
	await expect(banner).toBeVisible({ timeout: 30_000 })

	const title = page.locator('.launchpad-grid-item:has([data-widget-id="title"])')
	await expect(
		title.locator(
			'[data-testid="title-widget-actions"] [data-testid="launchpad-more-menu-trigger"]',
		),
	).toBeVisible()
	const titleBox = (await title.boundingBox())!
	const bannerBox = (await banner.boundingBox())!
	expect(bannerBox.y, 'the row starts under the title').toBeGreaterThanOrEqual(
		titleBox.y + titleBox.height - 1,
	)

	const row: Array<{ name: string; x: number }> = [
		{ name: 'banner', x: bannerBox.x },
	]
	for (const name of ['Conduction', 'Sendent', 'Nextcloud']) {
		const tile = page
			.locator('.launchpad-grid-item:has(.cn-dash-tile-widget)')
			.filter({ hasText: name })
			.first()
		const box = (await tile.boundingBox())!
		expect(
			Math.abs(box.y - bannerBox.y),
			`${name} shares the banner's row`,
		).toBeLessThanOrEqual(2)
		expect(
			Math.abs(box.height - bannerBox.height),
			`${name} is as tall as the banner`,
		).toBeLessThanOrEqual(2)
		row.push({ name, x: box.x })
	}
	const weatherBox = (await page
		.locator(
			'.launchpad-grid-item:has(.launchpad-widget[data-widget-id="weather"])',
		)
		.boundingBox())!
	expect(Math.abs(weatherBox.y - bannerBox.y)).toBeLessThanOrEqual(2)
	expect(
		Math.abs(weatherBox.height - bannerBox.height),
		'the weather is as tall as the banner',
	).toBeLessThanOrEqual(2)
	row.push({ name: 'weather', x: weatherBox.x })
	expect(row.map((item) => item.name)).toEqual(
		[...row].sort((a, b) => a.x - b.x).map((item) => item.name),
	)

	const kicker = (await banner.locator('.cn-header-widget__date').boundingBox())!
	expect(kicker.y, 'the kicker is not clipped at the top').toBeGreaterThanOrEqual(
		bannerBox.y,
	)
	const line = (await banner.locator('.cn-header-widget__subtitle').boundingBox())!
	expect(
		line.y + line.height,
		'the date line is not clipped at the bottom',
	).toBeLessThanOrEqual(bannerBox.y + bannerBox.height)
})

test('the banner and the weather card show no inner scrollbar', async ({ page }) => {
	test.setTimeout(120_000)
	await page.goto('/index.php/apps/launchpad/start')
	await expect(page.locator('.launchpad-widget--banner')).toBeVisible({
		timeout: 30_000,
	})

	for (const width of [1440, 1280, 1024]) {
		await page.setViewportSize({ width, height: 1000 })
		for (const type of ['header', 'weather']) {
			const content = page
				.locator(
					`.launchpad-widget[data-widget-id="${type}"] .cn-widget-wrapper__content`,
				)
				.first()
			const scrolls = await content.evaluate((node) => {
				const style = getComputedStyle(node)
				const scrollable = /(auto|scroll)/.test(
					style.overflowY + style.overflowX,
				)
				return (
					scrollable
					&& (node.scrollHeight > node.clientHeight + 1
						|| node.scrollWidth > node.clientWidth + 1)
				)
			})
			expect(scrolls, `${type} has no inner scrollbar at ${width}px`).toBe(
				false,
			)
		}
	}
})

test('a long loading line grows to the left of More, never under it', async ({
	page,
}) => {
	await page.goto('/index.php/apps/launchpad/start')
	const slot = page.getByTestId('launchpad-status-slot')
	await expect(slot).toBeAttached({ timeout: 30_000 })

	const overlap = await slot.evaluate((node) => {
		let line = node.querySelector('.launchpad-status-line')
		if (line === null) {
			line = document.createElement('p')
			line.className = 'launchpad-status-line'
			node.appendChild(line)
		}
		line.textContent =
			'Still loading 1 widget, a longer line than the slot holds'
		const more = node
			.parentElement!.querySelector('.lp-more-menu')!
			.getBoundingClientRect()
		const range = document.createRange()
		range.selectNodeContents(line)
		return range.getBoundingClientRect().right - more.left
	})
	expect(overlap, 'the loading text ends before More').toBeLessThanOrEqual(0)
})
