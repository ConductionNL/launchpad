/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * widget-style-config "The kvk team lead lead-time chart": the kvk-boards seed's
 * Doorlooptijd placement sets the over-norm fill to the kvk warning token and
 * the value to the main text colour, and WidgetWrapper draws an over-norm row
 * in the warning tone with exactly those two variables. jsdom has no layout,
 * so the seed and the stylesheet are checked.
 *
 * @spec openspec/specs/widget-style-config/spec.md#requirement-a-placement-can-colour-the-bars-past-a-charts-norm
 */

import { readFileSync as readRaw } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { squash } from '../../test-helpers/squash.js'

const root = resolve(__dirname, '../../..')
const seed = JSON.parse(
	readRaw(resolve(root, 'data/demo-seed/kvk-boards.json'), 'utf8'),
)
const sfc = squash(readRaw(resolve(__dirname, '../WidgetWrapper.vue'), 'utf8'))
const style = (sfc.match(/<style[^>]*>([\s\S]*?)<\/style>/g) ?? [])
	.join('\n')
	.replace(/\/\*[\s\S]*?\*\//g, '')

/**
 * Every widget placement of the seed, wherever it is nested.
 *
 * @param {unknown} node A part of the seed.
 * @return {Array<object>}
 */
function placements(node) {
	if (Array.isArray(node)) {
		return node.flatMap(placements)
	}
	if (node === null || typeof node !== 'object') {
		return []
	}
	const own = typeof node.widgetId === 'string' ? [node] : []
	return own.concat(Object.values(node).flatMap(placements))
}

const leadTime = placements(seed).filter(
	(p) => p.styleConfig?.cssVars?.['--cn-chart-bar-over-norm-fill'] !== undefined,
)

describe('kvk team lead lead-time chart', () => {
	it('the seed colours its over-norm bars with the kvk warning token and the value in the main text colour', () => {
		expect(leadTime).toHaveLength(1)
		const vars = leadTime[0].styleConfig.cssVars
		expect(vars['--cn-chart-bar-over-norm-fill']).toMatch(
			/^var\(--kvk-basis-color-warning-color-default, /,
		)
		expect(vars['--cn-chart-bar-over-norm-value-color']).toBe(
			'var(--color-main-text)',
		)
		expect(leadTime[0].content.headerNote).toContain('werkdagen')
	})

	it('an over-norm row in the warning tone reads exactly those two variables', () => {
		const rule = (name) =>
			new RegExp(
				`\\.cn-chart-widget__bar-row--over-norm\\.cn-chart-widget__bar-row--warning[^{]*\\{[^}]*var\\(${name},`,
			)
		expect(style).toMatch(rule('--cn-chart-bar-over-norm-fill'))
		expect(style).toMatch(rule('--cn-chart-bar-over-norm-value-color'))
	})
})
