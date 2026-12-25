/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Placing a card from the widget picker, as LpChooseWidget draws it
 * (widget-picker-board-sync, REQ-WDG-040): a click on a card only chooses
 * it (the card shows a check), and the picker's primary "Add widget"
 * button places the chosen card. A Launchpad type then opens the Add
 * Widget form on that type; a Nextcloud widget, an app tile or the office
 * pack is placed and the picker closes.
 *
 * @spec openspec/specs/widgets/spec.md#requirement-the-widget-picker-as-lpchoosewidget-draws-it-req-wdg-040
 */

import type { Locator } from '@playwright/test'

import { expect } from '@playwright/test'

/** The picker's primary button that places the chosen card. */
export const WIDGET_PICKER_ADD = '[data-testid="cn-widget-picker-add"]'

/**
 * Choose a card in the open widget picker and place it with "Add widget".
 *
 * @param card the card to place, e.g. `page.locator('[data-testid="widget-picker-type-label"]')`.
 * @return nothing; the card's own action has run (form opened or widget placed).
 */
export async function chooseAndAdd(card: Locator): Promise<void> {
	await card.click()
	// A card that carries its own form (the App or link tile) opens that form on
	// the click itself and the picker gives way (nextcloud-vue#3271): there is
	// no Add step. Every other card is chosen and waits for Add widget.
	const chosen = card.and(card.page().locator('[aria-pressed="true"]'))
	await expect
		.poll(async () => (await card.count()) === 0 || (await chosen.count()) > 0, {
			timeout: 5_000,
		})
		.toBe(true)
	if ((await card.count()) === 0) {
		return
	}
	const add = card.page().locator(WIDGET_PICKER_ADD)
	await expect(add).toBeEnabled({ timeout: 5_000 })
	await add.click()
}
