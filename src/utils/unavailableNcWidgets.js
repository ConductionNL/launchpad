/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A Nextcloud widget whose app is missing is left out outside edit mode, and
 * its row closes up (#3439, REQ-WDG-074). Mirrored for the first paint in
 * lib/Service/UnavailableNcWidgets.php.
 */

/**
 * Whether a placement is a Nextcloud widget the catalogue does not list.
 *
 * @param {object} placement The placement.
 * @param {Set<string>} ids The catalogue's widget ids.
 * @return {boolean}
 */
function isMissing(placement, ids) {
	const widgetId = placement?.content?.widgetId
	return placement?.widgetId === 'nc-widget' && typeof widgetId === 'string' && widgetId !== '' && !ids.has(widgetId)
}

/**
 * Widths that keep their proportions and add up to `span`: each scaled width
 * rounded down, the rest handed out to the largest remainders, left first.
 *
 * @param {number[]} widths The widths.
 * @param {number} span The total they should take.
 * @return {number[]}
 */
function shareOut(widths, span) {
	const total = widths.reduce((sum, w) => sum + w, 0)
	const exact = widths.map((w) => (w * span) / total)
	const out = exact.map(Math.floor)
	let left = span - out.reduce((sum, w) => sum + w, 0)
	const order = exact.map((e, i) => [e - Math.floor(e), i]).sort((a, b) => b[0] - a[0] || a[1] - b[1])
	for (const [, i] of order) {
		if (left <= 0) {
			break
		}
		out[i] += 1
		left -= 1
	}
	return out
}

/**
 * The placements without the Nextcloud widgets the reader's catalogue does
 * not list; the widgets left in such a row widen to fill it, when the row's
 * widgets sat side by side without a gap. An empty catalogue is unknown, so
 * nothing is left out. The placements given are not changed.
 *
 * @param {object[]} placements The placements.
 * @param {Array<{id: string}>} catalogue The widgets the page carries.
 * @return {object[]} The placements to show, or `placements` itself when none is left out.
 * @spec openspec/specs/widgets/spec.md#requirement-a-nextcloud-widget-whose-app-is-missing-is-left-out-outside-edit-mode-req-wdg-074
 */
export function withoutUnavailableNcWidgets(placements, catalogue) {
	const ids = new Set((catalogue || []).map((w) => w?.id).filter((id) => typeof id === 'string'))
	if (ids.size === 0) {
		return placements
	}
	const missing = new Set(placements.filter((p) => isMissing(p, ids)))
	if (missing.size === 0) {
		return placements
	}

	const moved = new Map()
	const rows = new Set([...missing].map((p) => `${p.gridY}:${p.gridHeight}`))
	for (const row of rows) {
		const band = placements.filter((p) => `${p.gridY}:${p.gridHeight}` === row).sort((a, b) => a.gridX - b.gridX)
		const sideBySide = band.every((p, i) => i === 0 || p.gridX === band[i - 1].gridX + band[i - 1].gridWidth)
		const rest = band.filter((p) => !missing.has(p))
		if (!sideBySide || rest.length === 0) {
			continue
		}
		const span = band.reduce((sum, p) => sum + p.gridWidth, 0)
		const widths = shareOut(rest.map((p) => p.gridWidth), span)
		let x = band[0].gridX
		rest.forEach((p, i) => {
			moved.set(p, { gridX: x, gridWidth: widths[i] })
			x += widths[i]
		})
	}

	return placements.filter((p) => !missing.has(p)).map((p) => (moved.has(p) ? { ...p, ...moved.get(p) } : p))
}
