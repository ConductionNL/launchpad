/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * content.figureLinesOneLine: a figure tile is as wide as its longest line.
 * The library's tile is an inline-size container, whose size containment
 * kept the tile at its minimum width and cut long captions off (board
 * kvk/LpTeamLead "werkdagen doorlooptijd"). jsdom has no layout, so the
 * stylesheet itself is checked.
 *
 * @spec openspec/changes/archive/2026-12-04-kvk-team-lead-band-news/specs/dashboard-title-widget/spec.md
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const sfc = readFileSync(resolve(__dirname, '../TitleWidget.vue'), 'utf8')
const style = (sfc.match(/<style[^>]*>([\s\S]*?)<\/style>/g) ?? [])
	.join('\n')
	.replace(/\/\*[\s\S]*?\*\//g, '')
const blocks = style.match(/[^{}]*\{[^}]*\}/g) ?? []
const oneLine = blocks.filter((block) =>
	block.includes('.lp-title-widget--figure-lines-one-line'),
)

describe('TitleWidget figure lines on one line', () => {
	it('keeps each caption line from wrapping', () => {
		const rule = oneLine.find((block) =>
			block.includes('.cn-kpi-card__caption-line'),
		)
		expect(rule).toMatch(/white-space:\s*nowrap/)
	})

	it('lets the tile size to its lines: no inline-size containment on the tile', () => {
		const rule = oneLine.find((block) =>
			/:deep\(\.cn-kpi-card\)\s*\{/.test(block),
		)
		expect(rule).toBeDefined()
		expect(rule).toMatch(/container-type:\s*normal/)
		expect(rule).toContain('.lp-title-widget__figures')
	})

	it('leaves tiles without the option alone', () => {
		const containment = blocks.filter((block) => /container-type/.test(block))
		for (const block of containment) {
			expect(block).toContain('.lp-title-widget--figure-lines-one-line')
		}
	})
})
