/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The active-filters card takes its corners from the widget radius, so a
 * house style that squares its cards (--cn-widget-radius: 0) squares it too
 * (board LpManagement with ds=baarn draws the filter card square).
 *
 * @spec openspec/specs/cross-widget-filter/spec.md#requirement-req-cwf-007-filter-stack-ui-shows-every-active-clause-with-its-source
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const css = readFileSync(resolve(__dirname, '../workspace.css'), 'utf8').replace(
	/\/\*[\s\S]*?\*\//g,
	'',
)

describe('workspace.css and the active-filters card', () => {
	it('rounds the card with the widget radius, 12px when no style sets it', () => {
		const rule = css.match(
			/\.launchpad-container \.active-filters--card \{([^}]*)\}/,
		)
		expect(rule).not.toBeNull()
		expect(rule[1]).toMatch(
			/border-radius:\s*var\(--cn-widget-radius,\s*12px\);/,
		)
	})

	it('hard-codes no corner radius for the card', () => {
		const rule = css.match(
			/\.launchpad-container \.active-filters--card \{([^}]*)\}/,
		)
		expect(rule[1]).not.toMatch(/border-radius:\s*\d+px/)
	})
})
