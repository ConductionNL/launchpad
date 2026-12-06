/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Add at… menu and a card's size on the grid (REQ-WDG-051, REQ-WDG-052).
 *
 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-add-at-places-a-widget-without-a-mouse-req-wdg-052
 */

import { describe, expect, it, vi } from 'vitest'
import { addAtChoices, cardSize, placeableCard } from '../addAtChoices.js'

vi.mock('@nextcloud/l10n', () => ({
	t: (_app, text, vars = {}) => text.replace(/\{(\w+)\}/g, (_m, k) => String(vars[k] ?? `{${k}}`)),
}))

const p = (id, gridX, gridY, gridWidth, gridHeight, customTitle) => ({ id, gridX, gridY, gridWidth, gridHeight, customTitle })
const WERKPLEK = [p(1, 0, 0, 12, 2, 'Welkom'), p(2, 0, 2, 6, 4, 'Mijn zaken'), p(3, 6, 6, 6, 3, 'Nieuws')]

describe('addAtChoices', () => {
	const menu = addAtChoices({
		title: 'Calendar',
		size: { w: 4, h: 3 },
		placements: WERKPLEK,
		columns: 12,
		titleOf: (placement) => placement.customTitle,
	})

	it('heads the menu with the widget and lists the four choices in order, spots in the labels', () => {
		expect(menu.heading).toBe('Add Calendar at')
		expect(menu.choices.map((c) => c.label)).toEqual([
			'First free spot: column 7, row 3',
			'Top, the dashboard shifts down',
			'Bottom, after Nieuws',
			'Choose column and row…',
		])
	})

	it('gives each choice its spot and how the dashboard makes room', () => {
		expect(menu.choices[0].spot).toEqual({ x: 6, y: 2, w: 4, h: 3, makeRoom: false })
		expect(menu.choices[1].spot).toEqual({ x: 0, y: 0, w: 4, h: 3, makeRoom: 'all' })
		expect(menu.choices[2].spot).toEqual({ x: 0, y: 9, w: 4, h: 3, makeRoom: false })
		// Choose column and row starts the outline at the first free spot.
		expect(menu.choices[3].spot).toEqual(menu.choices[0].spot)
	})

	it('says plain Bottom on an empty dashboard', () => {
		const empty = addAtChoices({ title: 'Calendar', size: { w: 4, h: 3 }, placements: [], columns: 12, titleOf: () => '' })
		expect(empty.choices[2].label).toBe('Bottom')
	})
})

describe('placeableCard and cardSize', () => {
	it('places Nextcloud widgets, Launchpad types and apps, not the tile form or refused cards', () => {
		expect(placeableCard({ action: { event: 'add', arg: 'calendar' } })).toBe(true)
		expect(placeableCard({ action: { event: 'addCustom', arg: 'text' } })).toBe(true)
		expect(placeableCard({ action: { event: 'addCustom', arg: 'tile' } })).toBe(false)
		expect(placeableCard({ action: { event: 'tileForm', arg: 'x' } })).toBe(false)
		expect(placeableCard({ disabled: true, action: { event: 'add', arg: 'calendar' } })).toBe(false)
		expect(placeableCard(null)).toBe(false)
	})

	it('sizes a catalogue app as one cell and the rest by their type', () => {
		expect(cardSize({ action: { event: 'addCatalogueApp' } }, 12)).toEqual({ w: 1, h: 1 })
		expect(cardSize({ action: { event: 'addCustom', arg: 'divider' } }, 12)).toEqual({ w: 12, h: 1 })
		const nc = cardSize({ action: { event: 'add', arg: 'calendar' } }, 12)
		expect(nc.w).toBeGreaterThan(0)
		expect(nc.h).toBeGreaterThan(0)
	})
})
