/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Nextcloud's own search in the top bar, on the two shapes it has had.
 *
 * Nextcloud 35 draws it as a text field (`.unified-search-input__field`) whose
 * typing opens a results popover (`.unified-search-modal-root`, holding
 * `#unified-search-results`) under it. Nextcloud 34 drew a button
 * (`.unified-search-input__button`) that opened a dialog with its own text
 * box. The helpers below take whichever the instance renders.
 */

import type { Locator, Page } from '@playwright/test'

import { expect } from '@playwright/test'

/**
 * The top bar's search control: the field on Nextcloud 35, the button on 34.
 *
 * @param page a page with the top bar loaded.
 * @return the control.
 */
export function headerSearchControl(page: Page): Locator {
	return page
		.locator('#header .unified-search-input__field')
		.or(page.locator('#header .unified-search-input__button'))
		.first()
}

/**
 * Type a term into Nextcloud's top bar search and return where its results show.
 *
 * On a page whose app has its own search first (Deck on Nextcloud 34), "Search
 * everywhere" is taken to reach the instance-wide results.
 *
 * @param page a page with the top bar loaded.
 * @param term the term to type.
 * @return the results popover (Nextcloud 35) or dialog (Nextcloud 34).
 */
export async function searchFromHeader(page: Page, term: string): Promise<Locator> {
	const control = headerSearchControl(page)
	await expect(control).toBeVisible({ timeout: 20_000 })
	const field = page.locator('#header input.unified-search-input__input')
	if ((await field.count()) > 0) {
		await field.first().fill(term)
		const popover = page.locator('.unified-search-modal-root')
		await expect(popover).toBeVisible({ timeout: 15_000 })
		return popover
	}

	await control.click()
	const dialog = page
		.locator('.unified-search-modal')
		.or(page.getByRole('dialog', { name: /search/i }))
		.first()
	const everywhere = page
		.locator('#header')
		.getByRole('button', { name: /search everywhere/i })
	await expect(dialog.or(everywhere).first()).toBeVisible({ timeout: 15_000 })
	if (await everywhere.isVisible()) {
		// thematiq's field label lies over the button while the local search is open.
		await everywhere.dispatchEvent('click')
	}
	await expect(dialog).toBeVisible({ timeout: 15_000 })
	await dialog.getByRole('textbox').first().fill(term)
	return dialog
}

/**
 * One result row in a provider group of the search results.
 *
 * Nextcloud 35 (stable35 since December 2026) draws each result as a listbox
 * option whose anchor has no `href`: it opens `resourceUrl` from a click
 * handler. Earlier builds put the URL on the anchor. The row is therefore found
 * by its link where there is one, and otherwise by its visible text.
 *
 * @param section a provider group (`.result`) of the results.
 * @param urlPart a fragment of the result's resourceUrl (a uuid, `widget=<id>`).
 * @param text text the row shows, unique to the result (its title).
 * @return the row, or its link on builds that render one.
 */
export function searchResultRow(
	section: Locator,
	urlPart: string,
	text: string,
): Locator {
	return section
		.locator(`a[href*="${urlPart}"]`)
		.or(section.getByRole('option').filter({ hasText: text }))
		.first()
}
