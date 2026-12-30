/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The title widget's figures keep their own size, whatever the header
 * widget writes inline on its root, and with figuresWrap they form a row under
 * the text at its left. The sizing is a stylesheet rule, which jsdom does not
 * compute, so the rule is read from the component's own style block.
 *
 * @spec openspec/specs/title-widget/spec.md#requirement-title-widget-figures-take-their-own-size
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const source = readFileSync(resolve(__dirname, '..', 'TitleWidget.vue'), 'utf8')
const styles = source.slice(source.indexOf('<style'))

/**
 * The declarations of the first rule whose selector matches exactly.
 *
 * @param {string} selector The selector text.
 * @return {string} The text between the braces, or an empty string.
 */
function rule(selector) {
	const start = styles.indexOf(`${selector} {`)
	if (start === -1) return ''
	const open = styles.indexOf('{', start)
	return styles.slice(open + 1, styles.indexOf('}', open))
}

describe('the title widget figures take their own size', () => {
	it("overrides the header widget's 100% width and height, so a wrapped row is not the cell's height", () => {
		const figures = rule('.lp-title-widget .lp-title-widget__figures')
		expect(figures).toMatch(/width:\s*auto\s*!important;/)
		expect(figures).toMatch(/height:\s*auto\s*!important;/)
		expect(figures).toMatch(/flex:\s*none;/)
	})

	it("hides the header widget's empty text column, so the tiles are not pushed 320px right", () => {
		const column = rule(
			'.lp-title-widget .lp-title-widget__figures :deep(.cn-header-widget__content)',
		)
		expect(column).toMatch(/display:\s*none\s*!important;/)
	})

	it('with figuresWrap lets the text and the tiles wrap onto separate rows, tiles at the left', () => {
		expect(rule('.lp-title-widget--figures-wrap')).toMatch(/flex-wrap:\s*wrap;/)
		expect(
			rule(
				'.lp-title-widget.lp-title-widget--figures-wrap .lp-title-widget__figures',
			),
		).toMatch(/align-self:\s*auto;/)
		expect(source).toContain("'lp-title-widget--figures-wrap': figuresWrap")
	})
})
