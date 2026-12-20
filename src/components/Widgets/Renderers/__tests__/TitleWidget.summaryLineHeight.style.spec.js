/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The summary sentence under the heading takes its line height from
 * --cn-title-summary-line-height and keeps 1.4 when a placement does not set
 * it. jsdom has no layout, so the stylesheet itself is checked.
 *
 * @spec openspec/specs/kvk-team-lead-band-figures/spec.md
 * @spec openspec/specs/kvk-team-lead-greeting-band/spec.md
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const sfc = readFileSync(resolve(__dirname, '../TitleWidget.vue'), 'utf8')
const style = (sfc.match(/<style[^>]*>([\s\S]*?)<\/style>/g) ?? [])
	.join('\n')
	.replace(/\/\*[\s\S]*?\*\//g, '')
	.replace(/\s+/g, ' ')

describe('TitleWidget summary line height', () => {
	it('draws the summary at 1.4 unless a placement sets --cn-title-summary-line-height', () => {
		const rules = style.match(/\.lp-title-widget__summary \{([^}]*)\}/g) ?? []
		expect(rules).toHaveLength(1)
		expect(rules[0]).toContain(
			'line-height: var(--cn-title-summary-line-height, 1.4);',
		)
		// No other rule sets the summary's line height, so the fallback is what renders.
		expect(
			style.match(/lp-title-widget__summary[^{]*\{[^}]*line-height/g),
		).toHaveLength(1)
	})
})
