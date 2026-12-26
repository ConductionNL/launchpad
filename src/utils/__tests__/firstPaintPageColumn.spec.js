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

// @spec openspec/changes/first-paint-page-column/specs/first-paint-shell/spec.md#requirement-req-fps-012-the-shell-keeps-the-loaded-pages-column
describe('the first-paint shell keeps the loaded page column', () => {
	it('centres its region in --lp-first-paint-column-width with the 20px inset, full width by default', () => {
		const region = (template.match(/\.lp-fp__c\{[^}]*\}/) ?? [''])[0]
		expect(region).toContain(
			'padding:12px max(20px,calc((100% - var(--lp-first-paint-column-width,100%))/2 + 20px)) 0',
		)
	})

	it('keeps --lp-first-paint-item-margin around each card, 8px by default', () => {
		const frame = (template.match(/\.lp-fp__f\{[^}]*\}/) ?? [''])[0]
		expect(frame).toContain('padding:var(--lp-first-paint-item-margin,8px)')
	})
})
