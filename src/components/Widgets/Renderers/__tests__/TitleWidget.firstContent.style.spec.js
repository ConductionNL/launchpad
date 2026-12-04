/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The first-paint shell draws the subline in a <p> that clips its text to the
 * line (.lp-fp__tw > * { overflow: hidden }). The title widget's subline must
 * clip the same way: otherwise the browser counts the mounted line as a larger
 * paint than the shell's and first useful content moves from the shell's
 * first paint to the mount. jsdom has no layout, so the stylesheets are checked.
 *
 * @spec openspec/specs/first-paint-shell/spec.md#requirement-first-paint-is-measured-against-the-speed-rule-req-fps-007
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const stripComments = (css) => css.replace(/\/\*[\s\S]*?\*\//g, '')
const sfc = readFileSync(resolve(__dirname, '../TitleWidget.vue'), 'utf8')
const style = stripComments((sfc.match(/<style[^>]*>([\s\S]*?)<\/style>/g) ?? []).join('\n'))
const template = readFileSync(resolve(__dirname, '../../../../../templates/index.php'), 'utf8')

function ruleBody (css, selector) {
	const at = css.indexOf(`${selector} {`)
	return at < 0 ? '' : css.slice(at, css.indexOf('}', at))
}

describe('TitleWidget subline clips as the first-paint shell does', () => {
	it('the shell clips its title lines', () => {
		expect(template).toMatch(/\.lp-fp__tw>\*\{[^}]*overflow:hidden/)
	})

	it('the mounted subline clips its text to the line', () => {
		expect(ruleBody(style, '.lp-title-widget__subline')).toContain('overflow: hidden;')
	})
})
