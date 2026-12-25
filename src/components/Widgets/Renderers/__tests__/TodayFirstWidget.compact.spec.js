/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The today-first banner is a compact header (Ruben, 21 Dec 2026): on cloud's
 * Vandaag it is 4 grid rows (218px at 1728 wide) and clipped its own action
 * buttons, because the whole banner took 56px of top room for the docked
 * More menu on top of 40px padding. Nothing inside may clip: the row is held
 * to the banner's height, the menu moves only the card, and a long list
 * scrolls inside the card.
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const source = readFileSync(resolve(__dirname, '../TodayFirstWidget.vue'), 'utf8')
const css = source.slice(source.indexOf('<style')).replace(/\/\*[\s\S]*?\*\//g, '')

describe('TodayFirstWidget compact header', () => {
	it('holds its one row to the banner height with compact padding', () => {
		expect(css).toMatch(
			/\.today-first \{[^}]*grid-template-rows: minmax\(0, 1fr\);[^}]*padding: 20px 28px;/,
		)
	})

	it('never pads the whole banner for the docked menu', () => {
		expect(css).not.toMatch(
			/\.today-first:has\(\.today-first__controls:not\(:empty\)\) \{[^}]*padding-top/,
		)
		expect(css).toMatch(
			/\.today-first:has\(\.today-first__controls:not\(:empty\)\) \.today-first__card \{[^}]*max-height: calc\(100% - 36px\);/,
		)
	})

	it('keeps the card inside the banner and scrolls a long list', () => {
		expect(css).toMatch(/\.today-first__card \{[^}]*max-height: 100%;/)
		expect(css).toMatch(/\.today-first__list \{[^}]*overflow-y: auto;/)
	})

	it('draws compact 36px actions, above the WCAG 2.2 24px target size', () => {
		expect(css).toMatch(/\.today-first__action \{[^}]*min-height: 36px;/)
		expect(css).toMatch(/\.today-first__greeting \{[^}]*font-size: 26px;/)
	})
})
