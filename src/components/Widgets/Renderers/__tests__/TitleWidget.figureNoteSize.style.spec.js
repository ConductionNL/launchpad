/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * content.figureNoteSize: the note line under a figure's caption takes its own
 * size, only under the opt-in class; the caption keeps the library's size.
 * jsdom has no layout, so the stylesheet itself is checked.
 *
 * @spec openspec/changes/archive/2026-12-04-title-figure-note-size/specs/dashboard-title-widget/spec.md
 */

import { readFileSync as readRaw } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { squash } from '../../../../test-helpers/squash.js'

const readFileSync = (...args) => squash(readRaw(...args))

const sfc = readFileSync(resolve(__dirname, '../TitleWidget.vue'), 'utf8')
const style = (sfc.match(/<style[^>]*>([\s\S]*?)<\/style>/g) ?? [])
	.join('\n')
	.replace(/\/\*[\s\S]*?\*\//g, '')

describe('TitleWidget figure note size', () => {
	it('sizes only the note, only under the opt-in class', () => {
		const rule = style.match(
			/\.lp-title-widget--figure-note-size \.lp-title-widget__figures :deep\(\.cn-stat-widget__note\)\s*\{([^}]*)\}/,
		)
		expect(rule).not.toBeNull()
		expect(rule[1]).toContain('font-size: var(--lp-title-figure-note-size)')
		// No other rule sizes the note, so placements without the option keep the library's size.
		expect(style.match(/cn-stat-widget__note/g)).toHaveLength(1)
	})
})
