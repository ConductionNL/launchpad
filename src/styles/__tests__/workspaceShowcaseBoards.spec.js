/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The LpDemo boards and LpIntranet: the title on its cell's edge outside edit
 * mode, the grid 20px under the top bar, a text card's first line 10px under
 * its title.
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { foldSource } from '../../../tests/vitest/support/foldSource.js'

const css = foldSource(
	readFileSync(resolve(__dirname, '../workspace.css'), 'utf8'),
).replace(/\/\*[\s\S]*?\*\//g, '')

/**
 * The declarations of the first rule whose selector list contains the text.
 *
 * @param {string} selector A selector, or part of one.
 * @return {string} The rule's body, or ''.
 */
function body(selector) {
	const block = css
		.match(/[^{}]+\{[^}]*\}/g)
		?.find((b) => b.split('{')[0].includes(selector))
	return block ? block.split('{')[1] : ''
}

describe('workspace.css on the showcase boards', () => {
	it("puts the title widget on its cell's edge outside edit mode", () => {
		expect(
			body(
				'.launchpad-widget:not(.launchpad-widget--editing) .lp-title-widget',
			),
		).toMatch(
			/padding:\s*var\(--lp-title-block-start-padding, 0\) max\(0px, calc\(var\(--lp-title-inline-padding, 8px\) - 8px\)\) var\(--lp-title-block-end-padding, 0\);/,
		)
		expect(body(':has(.lp-title-widget) .widget-renderer')).toMatch(
			/padding:\s*0;/,
		)
	})

	it("lets a title's inline inset through outside edit mode, beyond the grid item's 8px", () => {
		// @spec openspec/changes/archive/2026-12-04-kvk-team-lead-rhythm/specs/dashboard-title-widget/spec.md
		const rule = body(
			'.launchpad-widget:not(.launchpad-widget--editing) .lp-title-widget',
		)
		expect(rule).toContain('var(--lp-title-inline-padding, 8px)')
		expect(rule).not.toMatch(/padding:\s*0;/)
	})

	it('starts the grid 12px plus the 8px item margin under the top bar', () => {
		expect(body('#content.app-launchpad .launchpad-container')).toMatch(
			/padding-block-start:\s*12px/,
		)
	})

	it("sets a text card's first line 2px under the header's 8px", () => {
		expect(body('.cn-text-widget__content > :first-child')).toMatch(
			/margin-top:\s*2px/,
		)
	})
})
