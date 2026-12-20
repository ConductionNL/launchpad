/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A placement can colour a bar-list row past its norm through
 * --cn-chart-bar-over-norm-fill / --cn-chart-bar-over-norm-value-color; left
 * unset, both fall back to the library's own colours. jsdom has no layout,
 * so the stylesheet itself is checked.
 *
 * @spec openspec/changes/archive/2026-12-04-chart-over-norm-colours/specs/widget-style-config/spec.md
 */

import { readFileSync as readRaw } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { squash } from '../../test-helpers/squash.js'

const readFileSync = (...args) => squash(readRaw(...args))

const sfc = readFileSync(resolve(__dirname, '../WidgetWrapper.vue'), 'utf8')
const style = (sfc.match(/<style[^>]*>([\s\S]*?)<\/style>/g) ?? [])
	.join('\n')
	.replace(/\/\*[\s\S]*?\*\//g, '')

describe('WidgetWrapper over-norm bar colours', () => {
	it('the fill defaults to the library warning fill', () => {
		expect(style).toContain(
			'background: var(--cn-chart-bar-over-norm-fill, var(--color-element-warning, var(--color-warning)));',
		)
	})

	it('the value defaults to the library warning text colour', () => {
		expect(style).toContain(
			'color: var(--cn-chart-bar-over-norm-value-color, var(--color-warning-text, var(--color-warning)));',
		)
	})

	it('applies only to over-norm rows in the warning tone', () => {
		const rules = style.match(/[^{}]*--cn-chart-bar-over-norm-[a-z-]+,/g) ?? []
		expect(rules.length).toBe(2)
		expect(
			style.match(
				/\.cn-chart-widget__bar-row--over-norm\.cn-chart-widget__bar-row--warning/g,
			),
		).toHaveLength(2)
	})

	// @spec openspec/specs/widget-style-config/spec.md#requirement-a-placement-can-colour-the-bars-past-a-charts-norm
	it("falls back to exactly the library's own warning fill and value colours", () => {
		const library = readFileSync(
			resolve(
				__dirname,
				'../../../node_modules/@conduction/nextcloud-vue/src/components/CnChartWidget/CnChartWidget.vue',
			),
			'utf8',
		)
		const declared = (selector, property) => {
			const at = library.indexOf(selector + ' {')
			expect(at).toBeGreaterThan(-1)
			const body = library.slice(at, library.indexOf('}', at))
			return body.match(new RegExp(property + ': (var\\(.*\\));'))[1]
		}
		const fill = declared(
			'.cn-chart-widget__bar-row--warning .cn-chart-widget__bar-fill',
			'background',
		)
		const value = declared(
			'.cn-chart-widget__bar-row--warning .cn-chart-widget__bar-value',
			'color',
		)
		expect(style).toContain(
			`background: var(--cn-chart-bar-over-norm-fill, ${fill});`,
		)
		expect(style).toContain(
			`color: var(--cn-chart-bar-over-norm-value-color, ${value});`,
		)
	})
})
