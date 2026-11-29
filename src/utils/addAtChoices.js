/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The size a card from Add widget takes on the grid, and the Add at… menu
 * of a card (drag-widget-onto-grid, REQ-WDG-051, REQ-WDG-052; board
 * LpWidgetSlepen): the four choices with their computed spots in the labels,
 * so a screen reader reads where each one goes.
 *
 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-add-at-places-a-widget-without-a-mouse-req-wdg-052
 */

import { t } from '@nextcloud/l10n'
import { defaultSizeFor } from '../composables/useGridManager.js'
import { bottomSpot, firstFreeSpot, topSpot } from './dropSpot.js'

/**
 * Whether a card can be dragged onto the grid or placed with Add at…: not a
 * card the role may not add, and not the App or link tile, whose form opens
 * inside the dialog (REQ-WDG-040).
 *
 * @param {object} card A picker card (`disabled`, `action: {event, arg}`).
 * @return {boolean}
 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
 */
export function placeableCard(card) {
	if (!card || card.disabled || !card.action) {
		return false
	}
	const { event, arg } = card.action
	return !(event === 'tileForm' || (event === 'addCustom' && arg === 'tile'))
}

/**
 * The size a card's widget takes: an app tile from the catalogue is one cell
 * (REQ-WDG-042), a found app is a tile, a Launchpad type and a Nextcloud
 * widget take their type's default size.
 *
 * @param {object} card A picker card.
 * @param {number} columns The grid's column count.
 * @return {{w: number, h: number}}
 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
 */
export function cardSize(card, columns) {
	const { event, arg } = card.action || {}
	if (event === 'addCatalogueApp') {
		return { w: 1, h: 1 }
	}
	if (event === 'addApp') {
		return defaultSizeFor('tile', columns)
	}
	if (event === 'addCustom') {
		return defaultSizeFor(String(arg), columns)
	}
	return defaultSizeFor('nc-widget', columns)
}

/**
 * The Add at… menu of a card: First free spot, Top, Bottom and Choose column
 * and row, each with the spot it puts the widget on (0-based) and how the
 * dashboard makes room.
 *
 * @param {object} input The card's title and size, the placements, the column count and a title lookup.
 * @param {string} input.title The widget's name.
 * @param {{w: number, h: number}} input.size Its size in cells.
 * @param {Array<object>} input.placements The dashboard's placements.
 * @param {number} input.columns The grid's column count.
 * @param {function(object): string} input.titleOf The name of a placed widget.
 * @return {{heading: string, choices: Array<{id: string, label: string, spot: object}>}}
 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-add-at-places-a-widget-without-a-mouse-req-wdg-052
 */
export function addAtChoices({ title, size, placements, columns, titleOf }) {
	const free = firstFreeSpot(size, placements, columns)
	const top = topSpot(size, columns)
	const bottom = bottomSpot(size, placements, columns)
	const after = (placements || []).find((p) => p.id === bottom.afterId)
	const bottomLabel = after
		? t('launchpad', 'Bottom, after {widget}', { widget: titleOf(after) })
		: t('launchpad', 'Bottom')
	return {
		heading: t('launchpad', 'Add {widget} at', { widget: title }),
		choices: [
			{
				id: 'free',
				label: t('launchpad', 'First free spot: column {column}, row {row}', { column: free.x + 1, row: free.y + 1 }),
				spot: { ...free, makeRoom: false },
			},
			{
				id: 'top',
				label: t('launchpad', 'Top, the dashboard shifts down'),
				spot: { ...top, makeRoom: 'all' },
			},
			{
				id: 'bottom',
				label: bottomLabel,
				spot: { x: bottom.x, y: bottom.y, w: bottom.w, h: bottom.h, makeRoom: false },
			},
			{
				id: 'choose',
				label: t('launchpad', 'Choose column and row…'),
				spot: { ...free, makeRoom: false },
			},
		],
	}
}
