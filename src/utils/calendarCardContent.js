/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/** `showTitle` round-trips through the DB as an integer (0/1) or a string. */
const TITLE_OFF = [false, 0, '0', '']

/**
 * Whether a placement's card shows its title. 0, '0', '' and false are off;
 * an absent flag (older placements) is on.
 *
 * @param {object} placement The placement.
 * @return {boolean}
 * @spec openspec/specs/widgets/spec.md
 */
export function placementShowsTitle(placement) {
	return !TITLE_OFF.includes(placement?.showTitle)
}

/**
 * The content a calendar renders with: the card decides whether the calendar
 * draws its own "Calendar" title, only when the card has none (#3441). A
 * `showTitle` the calendar stored itself no longer counts. Applied when the
 * card renders, so it holds for new and existing placements and for the
 * published version alike.
 *
 * @param {object} placement The placement.
 * @param {object} content Its content.
 * @return {object} The content; for a calendar with `showTitle` set by the card.
 * @spec openspec/specs/calendar-widget/spec.md#requirement-req-cal-008-render-modes
 */
export function calendarCardContent(placement, content) {
	if (placement?.widgetId !== 'calendar') {
		return content
	}
	return { ...content, showTitle: !placementShowsTitle(placement) }
}
