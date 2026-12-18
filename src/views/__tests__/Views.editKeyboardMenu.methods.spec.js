/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Enter or Space on a focused card opens the widget menu in edit mode
 * (REQ-WDG-015). The grid dispatches a `contextmenu` from the page editor's
 * cell wrapper, around launchpad's card; the listener on the editor's root
 * opens the menu for the card in that cell. Run against the real Views
 * method on a stand-in host and a small DOM.
 *
 * @spec openspec/specs/dashboards/spec.md
 */

import { beforeAll, describe, expect, it, vi } from 'vitest'

vi.mock('../../utils/logger.js', () => ({
	logger: { debug: vi.fn(), info: vi.fn(), warn: vi.fn(), error: vi.fn() },
}))

let Views

// The cards' function refs fill this map in the real component; the stand-in
// hosts share it so a card drawn by gridItem() is known to them.
const cards = new WeakMap()

beforeAll(async () => {
	Views = (await import('../Views.vue')).default
})

/**
 * One grid item as the page editor draws it: grid item > content > editor
 * cell > launchpad card. The card is remembered through the component's own
 * rememberCard(), as its function ref does on mount.
 *
 * @param {number} id The placement id on the card.
 * @return {{item: HTMLElement, cell: HTMLElement, card: HTMLElement}}
 */
function gridItem(id) {
	const item = document.createElement('div')
	item.className = 'grid-stack-item'
	const content = document.createElement('div')
	content.className = 'grid-stack-item-content'
	const cell = document.createElement('div')
	cell.className = 'cn-page-editor__cell'
	const card = document.createElement('div')
	card.className = 'launchpad-grid-item'
	card.setAttribute('data-placement-id', String(id))
	const inner = document.createElement('p')
	card.appendChild(inner)
	cell.appendChild(card)
	content.appendChild(cell)
	item.appendChild(content)
	document.body.appendChild(item)
	Views.methods.rememberCard.call({ cardPlacementIds: cards }, card, { id })
	return { item, cell, card, inner }
}

/**
 * @param {Array<object>} placements The shown placements.
 * @return {object}
 */
function host(placements) {
	return {
		shownPlacements: placements,
		cardPlacementIds: cards,
		onWidgetRightClick: vi.fn(),
	}
}

describe('Views: the keyboard opens the widget menu in edit mode', () => {
	it('opens the menu for the card in the cell the grid dispatched from', () => {
		const nieuws = { id: 42, widgetId: 'text' }
		const h = host([{ id: 7 }, nieuws])
		const { cell } = gridItem(42)
		const event = { target: cell }
		Views.methods.onEditCellContextMenu.call(h, event)
		expect(h.onWidgetRightClick).toHaveBeenCalledWith(event, nieuws)
	})

	it("leaves a right-click on the card itself to the card's own listener", () => {
		const h = host([{ id: 5 }])
		const { inner, card } = gridItem(5)
		Views.methods.onEditCellContextMenu.call(h, { target: inner })
		Views.methods.onEditCellContextMenu.call(h, { target: card })
		expect(h.onWidgetRightClick).not.toHaveBeenCalled()
	})

	it('does nothing outside a grid item, for an unknown placement, or without a target', () => {
		const h = host([{ id: 1 }])
		const loose = document.createElement('div')
		document.body.appendChild(loose)
		Views.methods.onEditCellContextMenu.call(h, { target: loose })
		Views.methods.onEditCellContextMenu.call(h, { target: gridItem(99).cell })
		Views.methods.onEditCellContextMenu.call(h, { target: null })
		Views.methods.onEditCellContextMenu.call(h, undefined)
		expect(h.onWidgetRightClick).not.toHaveBeenCalled()
	})

	it('does nothing when no placements are listed', () => {
		const h = {
			shownPlacements: undefined,
			cardPlacementIds: cards,
			onWidgetRightClick: vi.fn(),
		}
		Views.methods.onEditCellContextMenu.call(h, { target: gridItem(3).cell })
		expect(h.onWidgetRightClick).not.toHaveBeenCalled()
	})

	it('reads no id out of the DOM: a card its ref never remembered opens nothing', () => {
		const h = host([{ id: 8 }])
		const { cell } = gridItem(8)
		const stranger = { ...h, cardPlacementIds: new WeakMap() }
		Views.methods.onEditCellContextMenu.call(stranger, { target: cell })
		expect(stranger.onWidgetRightClick).not.toHaveBeenCalled()
	})

	it("is the editor's contextmenu listener in edit mode only", () => {
		const vm = {
			isEditMode: true,
			onEditPageChange: vi.fn(),
			onEditHistory: vi.fn(),
			onEditCellContextMenu: vi.fn(),
		}
		expect(Views.computed.gridListeners.call(vm).contextmenu).toBe(
			vm.onEditCellContextMenu,
		)
		expect(
			Views.computed.gridListeners.call({ ...vm, isEditMode: false }),
		).toEqual({})
	})
})
