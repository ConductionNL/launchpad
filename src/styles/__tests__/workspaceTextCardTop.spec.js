/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A text card with a title reads from the top left (boards LpIntranet,
 * LpWorkspace): the text widget centres its text inline, so the workspace
 * stylesheet aligns it to the start, only in a card that has a header.
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { foldSource } from '../../../tests/vitest/support/foldSource.js'

const css = foldSource(
	readFileSync(resolve(__dirname, '../workspace.css'), 'utf8'),
).replace(/\/\*[\s\S]*?\*\//g, '')

describe('workspace.css and a titled text card', () => {
	it('aligns the text widget to the top left only when its card has a header', () => {
		const rule = css
			.match(/([^{}]*\.cn-text-widget)\s*\{([^}]*)\}/g)
			?.find((block) => block.includes('align-items'))
		expect(rule).toBeDefined()
		expect(rule).toContain(
			':has(> .cn-widget-wrapper__header .cn-widget-wrapper__title)',
		)
		expect(rule).toMatch(/align-items:\s*flex-start !important/)
		expect(rule).toMatch(/justify-content:\s*flex-start !important/)
	})
})
