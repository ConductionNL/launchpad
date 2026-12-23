/*!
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
})
