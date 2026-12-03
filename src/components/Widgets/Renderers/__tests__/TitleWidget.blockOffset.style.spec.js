/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * content.blockOffset pads one end of the title block through
 * --lp-title-block-*-padding. Outside edit mode workspace.css resets the
 * block's padding for its inline inset; it must keep those two variables, or
 * the offset does nothing on a live page. content.figureNumbersAsHeading sets
 * the numbers in a placement's heading face. jsdom has no layout, so the
 * stylesheets are checked.
 *
 * @spec openspec/changes/title-block-offset-applies/specs/dashboard-title-widget/spec.md
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const strip = (css) => css.replace(/\/\*[\s\S]*?\*\//g, '')
const workspace = strip(readFileSync(resolve(__dirname, '../../../../styles/workspace.css'), 'utf8'))
const sfc = readFileSync(resolve(__dirname, '../TitleWidget.vue'), 'utf8')
const style = strip((sfc.match(/<style[^>]*>([\s\S]*?)<\/style>/g) ?? []).join('\n'))
const blocks = (css) => css.match(/[^{}]*\{[^}]*\}/g) ?? []

describe('TitleWidget block offset outside edit mode', () => {
	it('keeps the block paddings in the view-mode padding reset', () => {
		const rule = blocks(workspace).find((block) => /:not\(\.launchpad-widget--editing\)\s*\.lp-title-widget\s*\{/.test(block))
		expect(rule).toBeDefined()
		expect(rule).toMatch(/padding:\s*var\(--lp-title-block-start-padding,\s*0\)\s.*\svar\(--lp-title-block-end-padding,\s*0\);/)
	})
})

describe('TitleWidget figure numbers as a heading', () => {
	const rules = blocks(style).filter((block) => block.includes('.lp-title-widget--figure-numbers-as-heading'))

	it('sets the numbers in the named face at line height 1.2 without letter spacing', () => {
		const rule = rules.find((block) => block.includes('.cn-kpi-card__value'))
		expect(rule).toMatch(/font-family:\s*var\(--cn-title-figure-number-font-family,\s*inherit\)/)
		expect(rule).toMatch(/line-height:\s*1\.2/)
		expect(rule).toMatch(/letter-spacing:\s*0/)
	})

	it('leaves the numbers of a title without the option alone', () => {
		for (const block of blocks(style).filter((b) => b.includes('.cn-kpi-card__value'))) {
			expect(block).toContain('.lp-title-widget--figure-numbers-as-heading')
		}
	})

	it('reads the summary line height from a --cn-* variable a placement can pass', () => {
		expect(style).toMatch(/line-height:\s*var\(--cn-title-summary-line-height,\s*var\(--lp-title-summary-line-height,\s*1\.4\)\)/)
	})
})
