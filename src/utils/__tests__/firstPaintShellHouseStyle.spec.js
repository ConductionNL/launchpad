import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const template = readFileSync(
	resolve(__dirname, '../../../templates/index.php'),
	'utf8',
)

/**
 * Read one declaration of one rule of the shell's inline stylesheet.
 *
 * @param {string} selector The rule's selector, as written in the template.
 * @param {string} property The property to read.
 * @return {string|undefined} The declared value.
 */
function declared(selector, property) {
	const escaped = selector.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
	const rule = (template.match(new RegExp(`(?:^|\\})${escaped}\\{([^}]*)\\}`, 'm'))
		?? [])[1]
	if (rule === undefined) {
		return undefined
	}
	const found = rule
		.split(/;(?![^(]*\))/)
		.map((part) => part.trim())
		.find((part) => part.startsWith(`${property}:`))
	return found?.slice(property.length + 1).trim()
}

/**
 * Resolve every var() in a value the way the browser does: a set custom
 * property wins, an unset one falls back to its default. Theme variables
 * that a house style does not own (the ones in `theme`) stay named.
 *
 * @param {string} value The declared value.
 * @param {Record<string, string>} style The custom properties the house style sets.
 * @return {string} The computed value, theme variables left as var(--name).
 */
function computed(value, style) {
	let out = value
	for (let guard = 0; guard < 20; guard++) {
		const next = out.replace(
			/var\((--[\w-]+)(?:,((?:[^()]|\([^()]*\))*))?\)/,
			(whole, name, fallback) => {
				if (name in style) {
					return style[name]
				}
				if (fallback === undefined) {
					return `theme(${name})`
				}
				return fallback.trim()
			},
		)
		if (next === out) {
			break
		}
		out = next
	}
	return out.replace(/theme\((--[\w-]+)\)/g, 'var($1)')
}

// @spec openspec/specs/first-paint-shell/spec.md#requirement-req-fps-011-the-shell-draws-the-loaded-pages-ground-and-card-shape
describe('a house style shapes the first-paint shell cards', () => {
	// Scenario first-paint-shell::a-house-style-that-sets-nothing
	it('keeps 12px corners and the 1px frame on --color-background-hover when the house style sets nothing', () => {
		const style = {}
		expect(computed(declared('.lp-fp__d', 'border-radius'), style)).toBe('12px')
		expect(computed(declared('.lp-fp__d', 'border'), style)).toBe(
			'1px solid var(--color-border-dark)',
		)
		expect(computed(declared('.lp-fp__d', 'border-top'), style)).toBe(
			'1px solid var(--color-border-dark)',
		)
		expect(computed(declared('.lp-fp__c', 'background'), style)).toBe(
			'var(--color-background-hover)',
		)
	})

	// Scenario first-paint-shell::a-house-style-with-square-cards-and-a-top-line
	it("draws square cards with the 4px line along the top on the style's content surface", () => {
		const style = {
			'--lp-first-paint-card-radius': '0px',
			'--lp-first-paint-card-accent': '4px solid #01689b',
			'--nldesign-component-content-surface-background-color': '#f3f3f3',
		}
		expect(computed(declared('.lp-fp__d', 'border-radius'), style)).toBe('0px')
		expect(computed(declared('.lp-fp__d', 'border-top'), style)).toBe(
			'4px solid #01689b',
		)
		// The other three sides keep the 1px frame: only the top carries the line.
		expect(computed(declared('.lp-fp__d', 'border'), style)).toBe(
			'1px solid var(--color-border-dark)',
		)
		expect(computed(declared('.lp-fp__c', 'background'), style)).toBe('#f3f3f3')
	})
})
