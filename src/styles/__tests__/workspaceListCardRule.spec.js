/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A list card draws a hairline under its title (boards LpDepartment, LpIntranet,
 * LpManagement): the workspace stylesheet adds it to the header of the files,
 * calendar, news and status-report cards, and not to the people lists, which
 * draw it as their first item's border.
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const css = readFileSync(resolve(__dirname, '../workspace.css'), 'utf8').replace(
	/\/\*[\s\S]*?\*\//g,
	'',
)

describe('workspace.css and the list card rule', () => {
	it('rules the header of the list renderers that lack one, and not the people lists', () => {
		const rule = css
			.match(/[^{}]*\{[^}]*\}/g)
			?.find(
				(block) =>
					block.includes('.cn-calendar-widget')
					&& block.includes('border-bottom'),
			)
		expect(rule).toBeDefined()
		for (const renderer of [
			'.cn-files-widget',
			'.cn-calendar-widget',
			'.announcements-widget',
			'.status-report',
		]) {
			expect(rule).toContain(renderer)
		}
		expect(rule).not.toContain('.cn-people-widget')
		expect(rule).toMatch(/> \.cn-widget-wrapper__header\s*\{/)
		expect(rule).toMatch(/border-bottom:\s*1px solid/)
	})
})
