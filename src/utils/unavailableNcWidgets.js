/*!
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
	return (
		placement?.widgetId === 'nc-widget'
		&& typeof widgetId === 'string'
		&& widgetId !== ''
		&& !ids.has(widgetId)
	)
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
	const order = exact
		.map((e, i) => [e - Math.floor(e), i])
		.sort((a, b) => b[0] - a[0] || a[1] - b[1])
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
 * A grid value as the first paint reads it (`(int) ($value ?? $fallback)`).
 *
 * @param {number|string|null|undefined} value The stored value.
 * @param {number} fallback The value when none is stored.
 * @return {number}
 */
function gridInt(value, fallback) {
	return value === undefined || value === null
		? fallback
		: Math.trunc(Number(value)) || 0
}

/**
 * The row a placement sits in: its top and height.
 *
 * @param {object} placement The placement.
 * @return {string}
 */
function rowOf(placement) {
	return `${gridInt(placement.gridY, 0)}:${gridInt(placement.gridHeight, 1)}`
}

/**
 * The new column and width of each widget left in one row; none when the
 * row's widgets did not sit side by side or none is left.
 *
 * @param {object[]} row The placements in the row.
 * @param {Set<object>} missing The placements left out.
 * @return {Map<object, {gridX: number, gridWidth: number}>}
 */
function closeUp(row, missing) {
	const band = row
		.map((p) => ({ p, x: gridInt(p.gridX, 0), w: gridInt(p.gridWidth, 1) }))
		.sort((a, b) => a.x - b.x)
	const sideBySide = band.every(
		(c, i) => i === 0 || c.x === band[i - 1].x + band[i - 1].w,
	)
	const rest = band.filter((c) => !missing.has(c.p))
	if (!sideBySide || rest.length === 0) {
		return new Map()
	}
	const widths = shareOut(
		rest.map((c) => c.w),
		band.reduce((sum, c) => sum + c.w, 0),
	)
	let x = band[0].x
	return new Map(
		rest.map((c, i) => {
			const cell = { gridX: x, gridWidth: widths[i] }
			x += widths[i]
			return [c.p, cell]
		}),
	)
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
	const ids = new Set(
		(catalogue || []).map((w) => w?.id).filter((id) => typeof id === 'string'),
	)
	const missing = new Set(
		ids.size === 0 ? [] : placements.filter((p) => isMissing(p, ids)),
	)
	return withoutClosingUp(placements, missing)
}

/**
 * The placements without those left out; the widgets left in such a row
 * widen to fill it, when the row's widgets sat side by side without a gap.
 * Shared by the missing Nextcloud widgets and the widgets hidden because
 * their source is unavailable (`content.hideWhenUnavailable`), so neither
 * leaves an empty cell beside its neighbours. The placements given are not
 * changed.
 *
 * @param {object[]} placements The placements.
 * @param {Set<object>} leftOut The placements to leave out.
 * @return {object[]} The placements to show, or `placements` itself when none is left out.
 * @spec openspec/specs/widgets/spec.md#requirement-a-nextcloud-widget-whose-app-is-missing-is-left-out-outside-edit-mode-req-wdg-074
 */
export function withoutClosingUp(placements, leftOut) {
	if (leftOut.size === 0) {
		return placements
	}
	const moved = new Map()
	for (const row of new Set([...leftOut].map(rowOf))) {
		closeUp(
			placements.filter((p) => rowOf(p) === row),
			leftOut,
		).forEach((cell, p) => moved.set(p, cell))
	}
	return placements
		.filter((p) => !leftOut.has(p))
		.map((p) => (moved.has(p) ? { ...p, ...moved.get(p) } : p))
}
