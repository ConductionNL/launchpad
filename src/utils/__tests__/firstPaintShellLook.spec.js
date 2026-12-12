/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const template = readFileSync(resolve(__dirname, '../../../templates/index.php'), 'utf8')
const manifest = JSON.parse(readFileSync(resolve(__dirname, '../../manifest.json'), 'utf8'))

// @spec openspec/specs/first-paint-shell/spec.md#requirement-the-page-takes-over-without-a-layout-shift-req-fps-003
describe('the first-paint shell sits in the look the mounted page sits in', () => {
	it('carries cn-look-board, as CnAppRoot does for the manifest look board', () => {
		expect(manifest.look).toBe('board')
		expect(template).toMatch(/<div id="launchpad-first-paint" class="lp-fp cn-look-board">/)
	})

	it('draws its More button in the board look button metrics: 14px at 600, 14px sides, 1px edge, a 16px icon box', () => {
		const button = (template.match(/\.lp-fp__b\{[^}]*\}/) ?? [''])[0]
		expect(button).toContain('padding:0 14px')
		expect(button).toContain('border:1px solid var(--cn-board-control-border,var(--color-border-dark))')
		expect(button).toContain('font-size:14px')
		// The board look sets 600 on a button itself; the page's own --font-weight-element (500 on Nextcloud 35) is not it.
		expect(button).toContain('font-weight:600')
		expect(template).toContain('.lp-fp__bi{flex:none;width:16px;')
		expect(template).toMatch(/<span class="lp-fp__b" aria-hidden="true"><span class="lp-fp__bi">···<\/span>/)
	})
})
