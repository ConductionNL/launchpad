import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const source = readFileSync(resolve(__dirname, '../AttentionWidget.vue'), 'utf8')

/**
 * The declarations of the first rule whose selector contains the text.
 *
 * @param {string} selector A selector fragment.
 * @return {string} The declarations, whitespace collapsed.
 */
function rule(selector) {
	const start = source.indexOf(selector)
	expect(start, `a rule for ${selector}`).toBeGreaterThan(-1)
	const open = source.indexOf('{', start)
	const close = source.indexOf('}', open)
	return source
		.slice(open + 1, close)
		.replace(/\s+/g, ' ')
		.trim()
}

// @spec openspec/specs/widgets/spec.md#requirement-req-att-when-001
describe('the attention list colours its text, not the theme links', () => {
	it('draws a warning or error "when" in the severity text colour, never the pale background colour', () => {
		expect(rule('.attention-widget__item--error .attention-widget__when')).toBe(
			'color: var(--color-error-text);',
		)
		expect(
			rule('.attention-widget__item--warning .attention-widget__when'),
		).toBe('color: var(--color-warning-text);')
		expect(source).not.toMatch(
			/__item--(error|warning) \.attention-widget__when\s*\{[^}]*var\(--color-(error|warning)\)/,
		)
	})

	it('draws plain rows with dark titles, grey reasons and no underline, above a theme that colours every link', () => {
		const title = rule(
			'.attention-widget--plain-rows\n\t.attention-widget__row.attention-widget__row',
		)
		expect(title).toContain('var(--color-main-text)')
		expect(title).toContain('text-decoration: none !important;')
		expect(title).toMatch(/color: var\([^;]*\) !important;/)

		const reason = rule(
			'.attention-widget--plain-rows\n\t.attention-widget__row:not(#attention-a):not(#attention-b)\n\t.attention-widget__reason',
		)
		expect(reason).toContain('var(--color-text-maxcontrast)')
		expect(reason).toContain('text-decoration: none !important;')
	})
})
