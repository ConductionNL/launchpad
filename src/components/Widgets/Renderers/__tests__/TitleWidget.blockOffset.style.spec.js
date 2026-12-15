/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * content.blockOffset pads one end of the title block through
 * --lp-title-block-*-padding. Outside edit mode workspace.css resets the
 * block's padding for its inline inset; it must keep those two variables, or
 * the offset does nothing on a live page. jsdom has no layout, so the
 * stylesheet is checked.
 *
 * @spec openspec/changes/archive/2026-12-04-title-block-offset-applies/specs/dashboard-title-widget/spec.md
 */

import { readFileSync as readRaw } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { squash } from '../../../../test-helpers/squash.js'

const readFileSync = (...args) => squash(readRaw(...args))

const strip = (css) => css.replace(/\/\*[\s\S]*?\*\//g, '')
const workspace = strip(
	readFileSync(resolve(__dirname, '../../../../styles/workspace.css'), 'utf8'),
)
const blocks = (css) => css.match(/[^{}]*\{[^}]*\}/g) ?? []

describe('TitleWidget block offset outside edit mode', () => {
	it('keeps the block paddings in the view-mode padding reset', () => {
		const rule = blocks(workspace).find((block) =>
			/:not\(\.launchpad-widget--editing\)\s*\.lp-title-widget\s*\{/.test(
				block,
			),
		)
		expect(rule).toBeDefined()
		expect(rule).toMatch(
			/padding:\s*var\(--lp-title-block-start-padding,\s*0\)\s.*\svar\(--lp-title-block-end-padding,\s*0\);/,
		)
	})
})
