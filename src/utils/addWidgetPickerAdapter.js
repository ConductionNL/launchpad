/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The adapter between nextcloud-vue's `CnWidgetPicker` and launchpad's
 * workspace (adopt-shared-widget-gallery D1): launchpad's cards as the shared
 * picker reads them, and each picker event as the workspace events the old
 * Add widget window emitted.
 */

/** The add paths after which the old window closed, unless a drop kept it open. */
const CLOSING_EVENTS = Object.freeze(['add', 'addApp', 'addCatalogueApp'])

/**
 * Whether a card opens the App or link tile's form instead of being placed
 * (REQ-WDG-040, REQ-WDG-045).
 *
 * @param {object} card A launchpad card.
 * @return {boolean}
 * @spec openspec/specs/widgets/spec.md#requirement-launchpads-own-parts-of-the-window-enter-through-slots-req-wdg-072
 */
export function opensTileForm(card) {
	const { event, arg } = card?.action || {}
	return event === 'tileForm' || (event === 'addCustom' && arg === 'tile')
}

/**
 * A launchpad card as `CnWidgetPicker` reads it: `type` is the card's own key
 * (unique across sources), the type icon's name or the image as `iconUrl`, and
 * launchpad's miniature kept for the picker's `#miniature` slot.
 *
 * @param {object} card A card from `pickerCards()`.
 * @return {object} The shared card; launchpad's fields stay on it.
 * @spec openspec/specs/widgets/spec.md#requirement-add-widget-is-the-shared-widget-picker-req-wdg-071
 */
export function sharedPickerCard(card) {
	const icon = card.icon || {}
	return {
		...card,
		type: card.key,
		icon: icon.kind === 'type' ? icon.name || '' : '',
		iconUrl: icon.url || '',
		launchpadMiniature: card.miniature || null,
		miniature: card.miniature ? 'launchpad' : '',
		opensForm: opensTileForm(card),
	}
}

/**
 * The workspace events of an `add` picker event.
 *
 * @param {object} event The picker event.
 * @return {Array<Array>} The workspace events, in order.
 */
function addEvents(event) {
	const { card } = event
	if (!card || card.disabled || opensTileForm(card) || !card.action) {
		return []
	}
	const { event: name, arg } = card.action
	const events = []
	if (event.spot) {
		events.push(['spot', event.spot])
	}
	events.push(arg === undefined ? [name] : [name, arg])
	if (!event.keepOpen && CLOSING_EVENTS.includes(name)) {
		events.push(['close'])
	}
	return events
}

/**
 * The workspace events of a `drag-start` picker event.
 *
 * @param {object} event The picker event.
 * @return {Array<Array>} The workspace events.
 */
function dragStartEvents(event) {
	const { card } = event
	const payload = { card, title: card?.title || '', size: event.size }
	return event.keyboard
		? [['chooseSpot', { ...payload, start: event.start || null }]]
		: [['dragCard', payload]]
}

/**
 * The workspace events of a `drag-end` picker event.
 *
 * @param {object} event The picker event.
 * @return {Array<Array>} The workspace events.
 */
function dragEndEvents(event) {
	return event.keyboard ? [['dragEnd'], ['trayOpen']] : [['dragEnd']]
}

const PICKER_HANDLERS = {
	add: addEvents,
	'drag-start': dragStartEvents,
	'drag-end': dragEndEvents,
	'card-form': () => [['tileForm']],
}

/**
 * The workspace events one picker event stands for, as `[name, ...args]`.
 *
 * - `add` → `spot` (when the picker gave one), then the card's own add path
 *   (`addCustom`, `add`, `addApp`, `addCatalogueApp`), then `close` for a
 *   closing add path unless `keepOpen`;
 * - `drag-start` → `dragCard`, or `chooseSpot` for a keyboard placement;
 * - `drag-end` → `dragEnd`, and `trayOpen` after a keyboard placement, so the
 *   workspace drops its outline;
 * - `card-form` → `tileForm`.
 *
 * @param {object} event The picker event: `{type, card, spot, keepOpen, size, keyboard, start}`.
 * @return {Array<Array>} The workspace events, in order.
 * @spec openspec/changes/archive/2026-12-10-adopt-shared-widget-gallery/design.md
 */
export function toPickerEvents(event) {
	const handle = PICKER_HANDLERS[event.type]
	return handle ? handle(event) : []
}
