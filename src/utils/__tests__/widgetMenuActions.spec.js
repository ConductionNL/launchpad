/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * #3858: one list of a widget's edit-mode actions for both menus.
 */

import { describe, expect, it } from 'vitest'
import {
	WIDGET_MENU_ACTIONS,
	widgetMenuActions,
	widgetMenuLabel,
} from '../widgetMenuActions.js'

describe('widgetMenuActions', () => {
	it("names every action once, as board LpEdit's ⋮ menu does", () => {
		expect(WIDGET_MENU_ACTIONS.map(widgetMenuLabel)).toEqual([
			'Edit widget',
			'Move',
			'Who sees this widget?',
			'Read confirmation…',
			'Duplicate',
			'Create embed token',
			'Remove widget',
		])
		expect(widgetMenuLabel('unknown')).toBe('')
	})

	it('offers Edit, Duplicate and Delete by default and the rest on request', () => {
		expect(widgetMenuActions()).toEqual(['edit', 'duplicate', 'remove'])
		expect(
			widgetMenuActions({
				showMove: true,
				showWhoSees: true,
				showReadConfirmation: true,
				showEmbed: true,
			}),
		).toEqual(WIDGET_MENU_ACTIONS)
	})

	it('leaves out what the widget does not allow, keeping the order', () => {
		expect(
			widgetMenuActions({
				showMove: true,
				hideDuplicate: true,
				removeLocked: true,
				hideEdit: true,
			}),
		).toEqual(['move'])
	})
})
