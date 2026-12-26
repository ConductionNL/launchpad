/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * #3437: the welcome banner's text (the primary colour's text token) stays
 * readable on both themes. Its gradient starts where the text is, in the
 * primary colour mixed away from the text colour, and runs to the light end
 * away from the text; the skyline along its foot is faint enough not to wash
 * the date line out.
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const css = readFileSync(resolve(__dirname, '../workspace.css'), 'utf8')
	.replace(/\/\*[\s\S]*?\*\//g, '')
	.replace(/\s+/g, ' ')
	.replace(/\( /g, '(')
	.replace(/ \)/g, ')')
const SELECTOR = /\.launchpad-widget--banner \.cn-header-widget\s*\{/
const RELATIVE = '@supports (color: rgb(from red r g b))'
const supported = css.slice(css.indexOf(RELATIVE))
const band = css
	.slice(0, css.indexOf(RELATIVE))
	.match(/[^{}]*\{[^}]*\}/g)
	?.find((block) => SELECTOR.test(block))
const relativeBand = supported
	.match(/[^{}]*\{[^}]*\}/g)
	?.find((block) => SELECTOR.test(block))

describe('workspace.css and the welcome banner (#3437)', () => {
	it('starts its gradient in the primary colour mixed away from its text colour', () => {
		expect(relativeBand).toBeDefined()
		expect(relativeBand).toMatch(
			/linear-gradient\(\s*var\(--lp-band-angle\),\s*color-mix\(in srgb, var\(--color-primary-element\) 65%, rgb\(from var\(--color-primary-element-text\) calc\(255 - r\) calc\(255 - g\) calc\(255 - b\)\)\) 0%/,
		)
		expect(relativeBand).not.toContain('#000000')
	})

	it('gives a browser without relative colours a plain gradient, outside the @supports block', () => {
		expect(band).toBeDefined()
		expect(css.indexOf(RELATIVE)).toBeGreaterThan(-1)
		expect(band).toContain('linear-gradient(')
		expect(band).not.toContain('rgb(from')
	})

	it('mirrors the gradient in a right-to-left language, so the deep end stays under the text', () => {
		expect(band).toMatch(/--lp-band-angle:\s*60deg/)
		expect(css).toMatch(
			/\.cn-header-widget:dir\(rtl\)\s*\{\s*--lp-band-angle:\s*-60deg;/,
		)
	})

	it('draws the skyline at most 8% white', () => {
		const skyline = css
			.match(/[^{}]*\{[^}]*\}/g)
			?.find((block) =>
				/\.launchpad-widget--banner \.cn-header-widget::before\s*\{/.test(
					block,
				),
			)
		expect(skyline).toBeDefined()
		const alpha = skyline.match(/background: rgb\(255 255 255 \/ ([\d.]+)%\)/)
		expect(alpha).not.toBeNull()
		expect(Number(alpha[1])).toBeLessThanOrEqual(8)
	})

	it('masks the skyline in, never paints it as a background image (no largest-contentful-paint candidate)', () => {
		const skyline = css
			.match(/[^{}]*\{[^}]*\}/g)
			?.find((block) =>
				/\.launchpad-widget--banner \.cn-header-widget::before\s*\{/.test(
					block,
				),
			)
		expect(skyline).toMatch(/(^|[;{ ])mask: var\(--lp-band-skyline\)/)
		expect(band).not.toMatch(/background-image:[^;]*--lp-band-skyline/)
		expect(relativeBand).not.toMatch(/background-image:[^;]*--lp-band-skyline/)
	})
})
