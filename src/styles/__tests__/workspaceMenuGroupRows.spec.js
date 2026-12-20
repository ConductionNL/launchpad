/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A menu placement in tree style, opened fully, with `content.groupRows: true`
 * draws board LpToday's intranet menu (menu-widget REQ-MENU-015): each group
 * heading keeps its chevron at the start, pointing down, and its links stand
 * 22px in from a 2px rule. jsdom has no layout, so the stylesheets are read:
 * launchpad's workspace.css and nextcloud-vue's CnMenuTreeNode, whose caret
 * comes before the label and points down when open.
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const strip = (text) => text.replace(/\/\*[\s\S]*?\*\//g, '')
const css = strip(readFileSync(resolve(__dirname, '../workspace.css'), 'utf8'))
const node = readFileSync(
	resolve(
		__dirname,
		'../../../node_modules/@conduction/nextcloud-vue/src/components/CnMenuWidget/CnMenuTreeNode.vue',
	),
	'utf8',
)

const blocks = css.match(/[^{}]*\{[^}]*\}/g) ?? []
/**
 * @param {Array<string>} parts Text every selector part must hold.
 * @return {Array<string>} The group-rows blocks that hold them all.
 */
function groupRowBlocks(...parts) {
	return blocks.filter(
		(block) =>
			block.includes('.launchpad-widget--menu-group-rows')
			&& parts.every((part) => block.includes(part)),
	)
}

describe('the intranet menu drawn with group rows (REQ-MENU-015)', () => {
	// @spec openspec/specs/menu-widget/spec.md#requirement-req-menu-015-a-menu-placement-can-draw-its-groups-as-headings-over-indented-links
	it('shows the group heading chevron in a fully opened tree, at the start, pointing down', () => {
		// The board look hides the depth-1 carets of a fully opened tree ...
		expect(
			blocks.some(
				(block) =>
					!block.includes('.launchpad-widget--menu-group-rows')
					&& block.includes('.cn-menu-widget--expanded')
					&& block.includes('.cn-menu-tree-node__caret')
					&& /display:\s*none/.test(block),
			),
		).toBe(true)
		// ... and group rows bring them back, with one class more in the selector.
		const shown = groupRowBlocks(
			'.cn-menu-widget--expanded',
			'.cn-menu-tree-node--depth-1',
			'.cn-menu-tree-node__caret',
		)
		expect(shown.some((block) => /display:\s*inline-flex/.test(block))).toBe(
			true,
		)
		// The library draws the caret before the label, a chevron down that
		// stays unrotated while the node is open.
		expect(node.indexOf('cn-menu-tree-node__caret"')).toBeLessThan(
			node.indexOf('cn-menu-tree-node__label-button'),
		)
		expect(node).toContain('<ChevronDown')
		expect(strip(node)).toMatch(
			/\.cn-menu-tree-node__caret--open :deep\(\.material-design-icon\) \{\s*transform: none;/,
		)
	})

	// @spec openspec/specs/menu-widget/spec.md#requirement-req-menu-015-a-menu-placement-can-draw-its-groups-as-headings-over-indented-links
	it("stands the group's links 22px in from a 2px rule", () => {
		const rule = groupRowBlocks(
			'.cn-menu-tree-node--depth-1',
			'> .cn-menu-tree-node__children',
		)
		expect(rule).toHaveLength(1)
		expect(rule[0]).toMatch(/border-inline-start:\s*2px solid/)

		const links = groupRowBlocks(
			'.cn-menu-tree-node--depth-2',
			'> .cn-menu-tree-node__row {',
		)
		expect(links).toHaveLength(1)
		expect(links[0]).toMatch(/padding:\s*6px 0 6px 22px/)
	})
})
