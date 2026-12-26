/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const template = readFileSync(
	resolve(__dirname, '../../../templates/index.php'),
	'utf8',
)
const manifest = JSON.parse(
	readFileSync(resolve(__dirname, '../../manifest.json'), 'utf8'),
)

// @spec openspec/specs/first-paint-shell/spec.md#requirement-the-page-takes-over-without-a-layout-shift-req-fps-003
describe('the first-paint shell sits in the look the mounted page sits in', () => {
	it('carries cn-look-board, as CnAppRoot does for the manifest look board', () => {
		expect(manifest.look).toBe('board')
		expect(template).toMatch(
			/<div id="launchpad-first-paint" class="lp-fp cn-look-board">/,
		)
	})

	it('draws its More button in the board look button metrics: 14px at 600, 14px sides, 1px edge, a 16px icon box', () => {
		const button = (template.match(/\.lp-fp__b\{[^}]*\}/) ?? [''])[0]
		expect(button).toContain('padding:0 14px')
		expect(button).toContain(
			'border:1px solid var(--cn-board-control-border,var(--color-border-dark))',
		)
		expect(button).toContain('font-size:14px')
		// The board look sets 600 on a button itself; the page's own --font-weight-element (500 on Nextcloud 35) is not it.
		expect(button).toContain('font-weight:600')
		expect(template).toContain('.lp-fp__bi{flex:none;width:16px;')
		expect(template).toMatch(
			/<span class="lp-fp__b" aria-hidden="true"><span class="lp-fp__bi">···<\/span>/,
		)
	})

	// @spec openspec/changes/archive/2026-12-12-first-paint-phone-notices-in-title/specs/first-paint-shell/spec.md
	it('draws the phone notices inside the title frame, not above the grid (board LpMobile)', () => {
		const grid = template.indexOf('<div class="<?php p($gridClass); ?>"')
		const offer = template.indexOf('<div class="lp-fp__ib"')
		const notice = template.indexOf('<p class="lp-fp__hn"')
		expect(grid).toBeGreaterThan(-1)
		// Both come after the grid opens, in the frame loop, for the title frame only.
		expect(template.indexOf('<div class="lp-fp__ib"', grid)).toBeGreaterThan(
			grid,
		)
		expect(notice).toBeGreaterThan(grid)
		expect(template).toMatch(
			/\$title === true && \(\$fp\['installOffer'\] \?\? false\) === true/,
		)
		// Without a title widget the offer stays above the grid, as the page draws it there.
		expect(offer).toBeLessThan(grid)
		expect(template).toMatch(
			/\(\$fp\['installOffer'\] \?\? false\) === true && \$header\['mode'\] !== 'title'/,
		)
		expect(template).toMatch(/\$title === true && \$hiddenSentence !== ''/)
		// The offer's words are InstallBanner's.
		expect(template).toContain("$l->t('Put Launchpad on your home screen')")
	})

	// @spec openspec/changes/archive/2026-12-12-first-paint-phone-notices-in-title/specs/first-paint-shell/spec.md
	it('on a phone the title frame keeps its content height and the frames under it move by --tg', () => {
		const phone = (template.match(/@media \(max-width:767\.98px\)\{[^@]*/) ?? [
			'',
		])[0]
		expect(phone).toContain('.lp-fp__f--tt,.lp-fp__f--tt>.lp-fp__d{height:auto}')
		expect(phone).toContain(
			'.lp-fp__f--bt{top:calc(var(--y)*68px + var(--tg,0px))}',
		)
		expect(phone).toContain(
			'.lp-fp__g{height:calc(var(--r)*68px + var(--tg,0px))}',
		)
		// The offer as InstallBanner draws it: the 40px glyph's room, a 44px actions row, 16px under the title.
		expect(template).toContain('padding:14px 16px 14px 68px')
		expect(template).toContain(
			'.lp-fp__ib i{display:block;height:44px;margin-top:10px}',
		)
		expect(template).toContain(
			'.lp-fp__f--tt .lp-fp__ib,.lp-fp__f--tt .lp-fp__hn{margin:16px 0 0}',
		)
		// The title's text as TitleWidget sets it on one column: 24px heading, a 14px line that wraps.
		expect(template).toContain('.lp-fp__tw h1{font-size:24px;line-height:1.2}')
		expect(template).toContain(
			'.lp-fp__f--tt .lp-fp__tw .lp-fp__tx{flex-wrap:wrap;font-size:14px;line-height:1.4}',
		)
	})
})
