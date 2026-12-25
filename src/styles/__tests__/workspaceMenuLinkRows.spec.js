/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A menu placement in tree style, opened fully, with `content.linkRows: true`
 * draws board LpDepartment's guide (menu-widget REQ-MENU-014): each link a row
 * of at least 34px with a chevron at its end, its text 8px inside the card's
 * 18px inset. jsdom has no layout, so the stylesheet is read; the class that
 * turns these rules on is WidgetWrapper.menuLinkRows.spec.js's.
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const strip = (text) => text.replace(/\/\*[\s\S]*?\*\//g, '')
const css = strip(readFileSync(resolve(__dirname, '../workspace.css'), 'utf8'))
const blocks = css.match(/[^{}]*\{[^}]*\}/g) ?? []

/**
 * @param {Array<string>} parts Text every selector part must hold.
 * @return {Array<string>} The link-rows blocks that hold them all.
 */
function linkRowBlocks(...parts) {
	return blocks.filter(
		(block) =>
			block.includes('.launchpad-widget--menu-link-rows')
			&& parts.every((part) => block.includes(part)),
	)
}

/**
 * @param {string} block A rule block.
 * @return {string} Its selector, without the declarations.
 */
const selectorOf = (block) => block.slice(0, block.indexOf('{'))

describe("the department page's guide drawn with link rows (REQ-MENU-014)", () => {
	// @spec openspec/specs/menu-widget/spec.md#requirement-req-menu-014-a-menu-placement-can-draw-its-links-as-rows
	it('draws each link as a row of at least 34px with a chevron at its end', () => {
		const rows = linkRowBlocks('.cn-menu-tree-node--depth-2').filter((block) =>
			/>\s*\.cn-menu-tree-node__row\s*$/.test(selectorOf(block)),
		)
		expect(rows).toHaveLength(1)
		expect(rows[0]).toMatch(/min-height:\s*34px/)
		expect(rows[0]).toMatch(/display:\s*flex/)

		// The label takes the room, so the chevron drawn after it sits at the end.
		const label = linkRowBlocks(
			'.cn-menu-tree-node--depth-2',
			'.cn-menu-tree-node__label-button',
		)
		expect(label.some((block) => /flex:\s*1 1 auto/.test(block))).toBe(true)
		const chevron = linkRowBlocks(
			'.cn-menu-tree-node--depth-2',
			'.cn-menu-tree-node__row::after',
		)
		expect(chevron).toHaveLength(1)
		expect(chevron[0]).toMatch(/content:\s*''/)
		expect(chevron[0]).toMatch(/flex:\s*none/)
		expect(chevron[0]).toMatch(
			/mask:\s*url\("data:image\/svg\+xml,[^"]*M8\.59,16\.58L13\.17,12/,
		)
	})

	it("starts the first link's text 8px inside the card's 18px inset", () => {
		const content = linkRowBlocks('.cn-widget-wrapper__content')
		expect(content.some((block) => /padding-inline:\s*18px/.test(block))).toBe(
			true,
		)

		const rows = linkRowBlocks('.cn-menu-tree-node--depth-2').filter((block) =>
			/>\s*\.cn-menu-tree-node__row\s*$/.test(selectorOf(block)),
		)
		expect(rows[0]).toMatch(/padding:\s*0 8px !important/)
	})
})
