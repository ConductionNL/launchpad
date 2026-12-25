/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The order in which a dashboard's cards enter (board block "Beweging"):
 * reading order, row then column. The page's heading widgets are there at
 * once; the hero animates its own rows.
 */

/** Widget types that do not enter: the page title and the hero. */
export const STILL_ON_ENTRY = ['title', 'today-first']

/** The last stagger step; cards further down enter with it. */
export const MAX_ENTRY_STEP = 11

/**
 * Each entering placement's stagger step, by placement id.
 *
 * @param {Array<object>|null|undefined} placements The placements on the grid.
 * @return {Map<string, number>} The step per placement id; a still placement has none.
 * @spec openspec/changes/conduction-dashboard-seed/specs/dashboard-motion/spec.md#requirement-req-mot-001-cards-enter-once-in-reading-order
 */
export function entranceSteps(placements) {
	const entering = (Array.isArray(placements) ? placements : [])
		.filter(
			(placement) =>
				placement
				&& placement.id !== undefined
				&& placement.id !== null
				&& !STILL_ON_ENTRY.includes(placement.widgetId),
		)
		.slice()
		.sort(
			(a, b) =>
				(Number(a.gridY) || 0) - (Number(b.gridY) || 0)
				|| (Number(a.gridX) || 0) - (Number(b.gridX) || 0),
		)
	return new Map(
		entering.map((placement, index) => [
			String(placement.id),
			Math.min(index, MAX_ENTRY_STEP),
		]),
	)
}
