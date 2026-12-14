/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The workspace stylesheet leaves the links widget's own layouts alone:
 * card, inline and icon-only are drawn by CnLinksWidget, with their icons
 * (openspec/specs/links-widget, REQ-LNKS-004 and -005). A page-wide rule on
 * `.cn-links-widget` restyles every links widget on every dashboard.
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { foldSource } from '../../../tests/vitest/support/foldSource.js'

const css = foldSource(readFileSync(resolve(__dirname, '../workspace.css'), 'utf8'))

describe('workspace.css and the links widget', () => {
	it('targets the links widget only inside the board look', () => {
		const selectors = (
			css.replace(/\/\*[\s\S]*?\*\//g, '').match(/[^{}]+(?=\{)/g) ?? []
		).flatMap((list) => list.split(/,(?![^(]*\))/))
		const linkRules = selectors.filter((selector) =>
			selector.includes('.cn-links-widget'),
		)
		for (const selector of linkRules) {
			expect(selector.trim()).toMatch(/^\.cn-look-board /)
		}
	})
})
