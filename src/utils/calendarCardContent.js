/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * Whether a placement's card shows its title. `showTitle` round-trips through
 * the DB as an integer (0/1) or a string, so 0, '0', '' and false are off; an
 * absent flag (older placements) is on.
 *
 * @param {object} placement The placement.
 * @return {boolean}
 * @spec openspec/specs/widgets/spec.md
 */
export function placementShowsTitle(placement) {
	const flag = placement?.showTitle
	if (flag === undefined || flag === null) {
		return true
	}
	return flag !== false && flag !== 0 && flag !== '0' && flag !== ''
}

/**
 * The content a calendar renders with: under a card title it draws no
 * "Calendar" title of its own (#3441). Applied when the card renders, so it
 * holds for new and existing placements and for the published version alike.
 *
 * @param {object} placement The placement.
 * @param {object} content Its content.
 * @return {object} The content, with `showTitle: false` for a titled calendar card.
 * @spec openspec/specs/calendar-widget/spec.md#requirement-req-cal-008-render-modes
 */
export function calendarCardContent(placement, content) {
	if (placement?.widgetId !== 'calendar' || !placementShowsTitle(placement)) {
		return content
	}
	return { ...content, showTitle: false }
}
