/**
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

const css = readFileSync(resolve(__dirname, '../workspace.css'), 'utf8').replace(/\/\*[\s\S]*?\*\//g, '')
const band = css.match(/[^{}]*\{[^}]*\}/g)?.find((block) => /\.launchpad-widget--banner \.cn-header-widget\s*\{/.test(block))

describe('workspace.css and the welcome banner (#3437)', () => {
	it('starts its gradient in the primary colour mixed away from its text colour', () => {
		expect(band).toBeDefined()
		const images = band.match(/background-image:[^;]*;/g)
		const last = images.at(-1)
		expect(last).toMatch(/linear-gradient\(\s*60deg,\s*color-mix\(in srgb, var\(--color-primary-element\) 65%, rgb\(from var\(--color-primary-element-text\) calc\(255 - r\) calc\(255 - g\) calc\(255 - b\)\)\) 0%/)
		expect(last).not.toContain('#000000')
	})

	it('keeps a plain gradient first for a browser without relative colours', () => {
		const images = band.match(/background-image:[^;]*;/g)
		expect(images).toHaveLength(2)
		expect(images[0]).not.toContain('rgb(from')
	})

	it('draws the skyline at most 8% white', () => {
		for (const opacity of band.match(/fill-opacity='([\d.]+)'/g)) {
			expect(Number(opacity.match(/[\d.]+/)[0])).toBeLessThanOrEqual(0.08)
		}
	})
})
