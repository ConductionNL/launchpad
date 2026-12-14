/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A widget on the page ground draws no frame in the board look outside edit
 * mode (board kvk/LpTeamLead "Nieuws van KVK"); edit mode keeps the card.
 *
 * @spec openspec/changes/archive/2026-12-04-kvk-team-lead-band-news/specs/widgets/spec.md
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { foldSource } from '../../../tests/vitest/support/foldSource.js'

const css = foldSource(
	readFileSync(resolve(__dirname, '../workspace.css'), 'utf8'),
).replace(/\/\*[\s\S]*?\*\//g, '')
const blocks = css.match(/[^{}]*\{[^}]*\}/g) ?? []

describe('workspace.css and a widget on the page ground', () => {
	const frame = blocks.find(
		(block) =>
			block.includes('.launchpad-widget--ground')
			&& block.includes('.cn-widget-wrapper.cn-widget-wrapper--nc-dashboard')
			&& block.includes('border-radius'),
	)

	it('draws no border, corner radius or background outside edit mode', () => {
		expect(frame).toBeDefined()
		expect(frame).toMatch(/border:\s*0;/)
		expect(frame).toMatch(/border-radius:\s*0/)
		expect(frame).toMatch(/background:\s*transparent/)
	})

	it('is scoped to the board look and leaves edit mode alone', () => {
		expect(frame).toMatch(/\.cn-look-board /)
		expect(frame).toContain(':not(.launchpad-widget--editing)')
	})

	it('outranks the board look card rule', () => {
		const card = blocks.find((block) =>
			/^\s*\.cn-look-board \.launchpad-container \.cn-widget-wrapper\.cn-widget-wrapper--nc-dashboard\s*\{/.test(
				block,
			),
		)
		expect(card).toBeDefined()
		expect(css.indexOf(frame)).toBeGreaterThan(css.indexOf(card))
	})
})
