/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { LAUNCHPAD_ICONS } from '../icons.js'

/**
 * Every icon a seeded or templated placement menu action names.
 *
 * @param {string} file Path under the repository root.
 * @return {string[]}
 */
function menuActionIcons(file) {
	const found = new Set()
	const walk = (node) => {
		if (Array.isArray(node)) {
			node.forEach(walk)
		} else if (node && typeof node === 'object') {
			for (const action of Array.isArray(node.menuActions) ? node.menuActions : []) {
				if (action && typeof action.icon === 'string' && action.icon !== '') {
					found.add(action.icon)
				}
			}
			Object.values(node).forEach(walk)
		}
	}
	walk(JSON.parse(readFileSync(resolve(__dirname, '../..', file), 'utf8')))
	return [...found].sort()
}

// @spec openspec/changes/widget-menu-actions/specs/widgets/spec.md#requirement-a-placement-adds-its-own-actions-to-its-reader-menu
describe('placement menu action icons', () => {
	it.each(['data/demo-seed/conduction-boards.json', 'data/templates/conduction.json'])(
		'every menu action icon in %s is registered, so CnIcon draws it',
		(file) => {
			const icons = menuActionIcons(file)
			expect(icons.length).toBeGreaterThan(0)
			expect(icons.filter((name) => !(name in LAUNCHPAD_ICONS))).toEqual([])
		},
	)
})
