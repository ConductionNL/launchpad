// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>

/**
 * Whether a placement is a tile: a launcher tile (`tile`, `tile-{id}`, or an
 * inline tile with a `tileType`) or an app tile.
 *
 * @param {object} placement The placement.
 * @return {boolean}
 * @spec openspec/specs/widgets/spec.md
 */
export function isTilePlacement(placement) {
	const id = String(placement?.widgetId ?? '')
	return (
		id === 'tile'
		|| id === 'app-tile'
		|| id.startsWith('tile-')
		|| Boolean(placement?.tileType)
	)
}
