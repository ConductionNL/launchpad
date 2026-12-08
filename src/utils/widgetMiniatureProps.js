/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { SAMPLE_PROPS, sampleContentOf } from '../constants/widgetSamples.js'

/**
 * The props of the shared `CnWidgetMiniature` for one Add widget card
 * (REQ-WDG-073): the card's own type, the type's registry entry with
 * launchpad's sample content in it (null for a type that is not safe to
 * draw, so the card shows its icon), the sample props the renderer needs
 * besides its content, and another app's dashboard widget frame.
 *
 * @param {object} card A shared picker card (`sharedPickerCard()`), with launchpad's miniature on `launchpadMiniature`.
 * @param {(type: string) => object|null} entryOf Looks up a type's registry entry.
 * @return {{card: object, entry: object|null, content: object|null, sampleProps: object|null, ncWidget: object|null}} The props.
 * @spec openspec/changes/adopt-shared-widget-gallery/specs/widgets/spec.md#requirement-add-widget-is-the-shared-widget-picker-req-wdg-071
 */
export function miniatureProps(card, entryOf) {
	const miniature = (card && card.launchpadMiniature) || {}
	const type = miniature.type || ''
	const registered = type ? entryOf(type) : null
	return {
		card: { type, miniature: type, icon: (card && card.icon) || '' },
		entry: registered ? { ...registered, sampleContent: sampleContentOf(type, registered) } : null,
		content: miniature.content || null,
		sampleProps: SAMPLE_PROPS[type] || null,
		ncWidget: miniature.ncWidget || null,
	}
}
