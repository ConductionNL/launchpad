/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The list layout's placement variables: --cn-attention-list-offset-top moves
 * the list under its title, --cn-attention-title-line-height,
 * --cn-attention-reason-line-height and --cn-attention-reason-white-space set
 * the rows' line heights and let the reason wrap, and
 * --cn-attention-title-color colours plain-row titles. Unset, every one falls
 * back to the look from before the variables. jsdom has no layout, so the
 * stylesheet itself is checked.
 *
 * @spec openspec/specs/attention/spec.md#requirement-a-placement-sets-the-list-rows-line-heights-and-lets-the-reason-wrap
 * @spec openspec/specs/attention/spec.md#requirement-a-placement-can-move-the-attention-list-under-its-title-and-colour-its-row-titles
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const sfc = readFileSync(resolve(__dirname, '../AttentionWidget.vue'), 'utf8')
const style = (sfc.match(/<style[^>]*>([\s\S]*?)<\/style>/g) ?? [])
	.join('\n')
	.replace(/\/\*[\s\S]*?\*\//g, '')
	.replace(/\s+/g, ' ')

/**
 * The declarations of the rule with exactly this selector.
 *
 * @param {string} selector The selector, whitespace collapsed.
 * @return {string} The declarations, whitespace collapsed.
 */
function rule(selector) {
	const start = style.indexOf(`${selector} {`)
	expect(start, `a rule for ${selector}`).toBeGreaterThan(-1)
	const open = style.indexOf('{', start)
	return style.slice(open + 1, style.indexOf('}', open)).trim()
}

/**
 * The value a declaration resolves to when no placement variable is set: the
 * fallback of every --cn-* or --launchpad-* var(), or null (the declaration
 * inherits) when one has none.
 *
 * @param {string} value A declaration value.
 * @return {string|null} The unset value, or null when it inherits.
 */
function unset(value) {
	const match = value
		.trim()
		.match(/^var\(\s*--(?:cn|launchpad)-[\w-]+\s*(?:,\s*(.*))?\)$/)
	if (match === null) {
		return value.trim()
	}
	return match[1] === undefined ? null : unset(match[1])
}

/**
 * One declaration's value in a rule.
 *
 * @param {string} declarations The rule's declarations.
 * @param {string} property The property.
 * @return {string} Its value, without `!important`.
 */
function value(declarations, property) {
	const match = declarations.match(
		new RegExp(`(?:^|;)\\s*${property}:\\s*([^;]*);`),
	)
	expect(match, `${property} in ${declarations}`).not.toBeNull()
	return match[1].replace(/\s*!important$/, '').trim()
}

const list = '.attention-widget--list .attention-widget__list'
const title = '.attention-widget--list .attention-widget__title'
const reason = '.attention-widget--list .attention-widget__reason'
const plainTitle =
	'.attention-widget--plain-rows .attention-widget__row:not(#attention-a):not(#attention-b) .attention-widget__title'

describe('attention list placement variables', () => {
	it('moves the list by --cn-attention-list-offset-top, and by nothing without it', () => {
		const margin = value(rule(list), 'margin-top')
		expect(margin).toMatch(/^var\(--cn-attention-list-offset-top\b/)
		expect(unset(margin)).toBe('0px')
	})

	it('without the variables the rows keep inherited line heights and a one-line reason cut with an ellipsis', () => {
		expect(unset(value(rule(title), 'line-height'))).toBeNull()
		expect(unset(value(rule(reason), 'line-height'))).toBeNull()
		const declarations = rule(reason)
		expect(unset(value(declarations, 'white-space'))).toBe('nowrap')
		expect(value(declarations, 'overflow')).toBe('hidden')
		expect(value(declarations, 'text-overflow')).toBe('ellipsis')
	})

	it('takes the line heights and the reason white space from the three variables, so `normal` gives normal lines and a wrapping reason', () => {
		expect(value(rule(title), 'line-height')).toBe(
			'var(--cn-attention-title-line-height)',
		)
		expect(value(rule(reason), 'line-height')).toBe(
			'var(--cn-attention-reason-line-height)',
		)
		expect(value(rule(reason), 'white-space')).toMatch(
			/^var\(--cn-attention-reason-white-space\b/,
		)
		// No other list rule fixes them, so the variable is what renders.
		expect(
			style.match(/--list [^{,]*attention-widget__title \{[^}]*line-height/g),
		).toHaveLength(1)
		expect(
			style.match(/--list [^{,]*attention-widget__reason \{[^}]*white-space/g),
		).toHaveLength(1)
	})

	it('colours plain-row titles from --cn-attention-title-color, else as before', () => {
		const colour = value(rule(plainTitle), 'color')
		expect(colour).toMatch(/^var\(\s*--cn-attention-title-color\b/)
		expect(unset(colour)).toBe('var(--color-main-text)')
	})
})
