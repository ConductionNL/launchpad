/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/conduction-dashboard-seed/specs/dashboard-motion/spec.md
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { entranceSteps, MAX_ENTRY_STEP } from '../dashboardMotion.js'

describe('entranceSteps', () => {
	it('orders the cards by row, then column, and leaves the title and the hero out', () => {
		const steps = entranceSteps([
			{ id: 1, widgetId: 'title', gridX: 0, gridY: 0 },
			{ id: 2, widgetId: 'today-first', gridX: 0, gridY: 1 },
			{ id: 5, widgetId: 'object-list', gridX: 0, gridY: 7 },
			{ id: 4, widgetId: 'stat', gridX: 6, gridY: 5 },
			{ id: 3, widgetId: 'stat', gridX: 0, gridY: 5 },
			{ id: 6, widgetId: 'calendar', gridX: 4, gridY: 7 },
		])
		expect([...steps.entries()]).toEqual([
			['3', 0],
			['4', 1],
			['5', 2],
			['6', 3],
		])
	})

	it('caps the step, so a long page does not keep its last cards waiting', () => {
		const placements = Array.from({ length: 20 }, (_, i) => ({
			id: i,
			widgetId: 'text',
			gridX: 0,
			gridY: i,
		}))
		expect(entranceSteps(placements).get('19')).toBe(MAX_ENTRY_STEP)
	})

	it('reads no placements as no steps', () => {
		expect(entranceSteps(null).size).toBe(0)
		expect(entranceSteps([null, { widgetId: 'text' }]).size).toBe(0)
	})
})

describe('motion.css', () => {
	const css = readFileSync(
		resolve(__dirname, '../../styles/motion.css'),
		'utf8',
	).replace(/\/\*[\s\S]*?\*\//g, '')

	it('gives its tokens zero specificity, so a theme can set them', () => {
		expect(css).toMatch(/:where\(:root\)\s*\{[^}]*--lp-motion-enter:\s*320ms/)
		expect(css).toMatch(/--lp-motion-fast:\s*160ms/)
		expect(css).toMatch(/--lp-motion-ease:\s*cubic-bezier\(0\.2, 0, 0, 1\)/)
		expect(css).toMatch(/--lp-motion-stagger:\s*50ms/)
	})

	it('staggers the entrance by the step and lifts only a figure', () => {
		expect(css).toMatch(
			/animation-delay:\s*calc\(var\(--lp-motion-step, 0\) \* var\(--lp-motion-stagger\)\)/,
		)
		const lift = css.match(
			/[^{}]*translateY\(calc\(-1 \* var\(--lp-motion-lift\)\)\)[^}]*\}/,
		)
		expect(lift).not.toBeNull()
		expect(css.slice(0, css.indexOf(lift[0]) + lift[0].length)).toContain(
			"[data-widget-id='stat']",
		)
	})

	it('stops every animation, transition and hover move under reduced motion', () => {
		const reduced = css.slice(
			css.indexOf('@media (prefers-reduced-motion: reduce)'),
		)
		expect(reduced).toMatch(/animation:\s*none/)
		expect(reduced).toMatch(/transition:\s*none/)
		expect(reduced).toMatch(/transform:\s*none/)
	})
})
