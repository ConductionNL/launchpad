/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What "Remove widget?" says about a widget, a tile and a container (board
 * LpWidgetVerwijderen, REQ-WDG-015).
 */

import { describe, expect, it } from 'vitest'
import { containerRows, removalKind, removeConfirmation } from '../removeConfirmation.js'

const isTile = (p) => p?.widgetId === 'tile' || Boolean(p?.tileType)

describe('removalKind', () => {
	it('names a tile, a container and every other widget', () => {
		expect(removalKind({ widgetId: 'tile' }, isTile)).toBe('tile')
		expect(removalKind({ widgetId: 'container' }, isTile)).toBe('container')
		expect(removalKind({ widgetId: 'weather' }, isTile)).toBe('widget')
		expect(removalKind(null, isTile)).toBe('widget')
	})
})

describe('containerRows', () => {
	it('groups the tiles by row, top to bottom, left to right, numbered from 1', () => {
		const content = {
			placements: [
				{ gridX: 4, gridY: 2, content: { title: 'Declaraties' } },
				{ gridX: 0, gridY: 0, content: { title: 'Zaaksysteem' } },
				{ gridX: 2, gridY: 0, customTitle: 'Outlook web' },
				{ gridX: 0, gridY: 2, content: { title: 'Raadsinformatie' } },
				null,
			],
		}
		expect(containerRows(content)).toEqual([
			{ row: 1, titles: ['Zaaksysteem', 'Outlook web'] },
			{ row: 2, titles: ['Raadsinformatie', 'Declaraties'] },
		])
	})

	it('is empty for a content without tiles', () => {
		expect(containerRows(null)).toEqual([])
		expect(containerRows({ placements: 'x' })).toEqual([])
	})
})

describe('removeConfirmation', () => {
	it('counts the tiles a container takes with it', () => {
		const result = removeConfirmation(
			{ widgetId: 'container', customTitle: 'Werkapps', content: { placements: [{ gridY: 0, content: { title: 'A' } }, { gridY: 1, content: { title: 'B' } }] } },
			{ isTile },
		)
		expect(result).toEqual({
			kind: 'container',
			title: 'Werkapps',
			rows: [{ row: 1, titles: ['A'] }, { row: 2, titles: ['B'] }],
			count: 2,
		})
	})

	it('has no rows for a widget', () => {
		const result = removeConfirmation({ widgetId: 'weather', customTitle: 'Weer Utrecht' }, { isTile })
		expect(result.kind).toBe('widget')
		expect(result.title).toBe('Weer Utrecht')
		expect(result.rows).toEqual([])
		expect(result.count).toBe(0)
	})
})
