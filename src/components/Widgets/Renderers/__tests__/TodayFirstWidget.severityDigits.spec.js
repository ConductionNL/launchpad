import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

// Board conduction/LpToday draws white digits on the red and orange hexes of
// 'Vandaag eerst'. Nextcloud's --color-error-text and --color-warning-text are
// text colours for the page ground, so using them painted the digit dark.
const source = readFileSync(resolve(__dirname, '../TodayFirstWidget.vue'), 'utf8')
const style = source.slice(source.indexOf('<style'))

function markRules(modifier) {
	const pattern = new RegExp(
		`__item--${modifier} \\.today-first__mark \\{([^}]*)\\}`,
		'g',
	)
	return [...style.matchAll(pattern)].map((match) => match[1])
}

describe('TodayFirstWidget severity hex digits', () => {
	it.each(['error', 'warning'])(
		'draws the %s digit in the severity text colour, not a page text colour',
		(modifier) => {
			const rules = markRules(modifier)
			expect(rules.length).toBe(2)
			for (const rule of rules) {
				expect(rule).toContain('color: var(--today-first-severity-text)')
				expect(rule).not.toMatch(/--color-(error|warning)-text/)
			}
		},
	)

	it('defaults the severity text colour to white', () => {
		expect(style).toMatch(/--today-first-severity-text:\s*#ffffff;/)
	})
})
