/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * #3856: the edit bar's Columns converts the layout instead of dropping
 * 12-column placements into a smaller grid (holes, widgets wider than the
 * grid). The same two layouts GridStack's `grid.column(n, layout)` offers:
 *
 *  - 'moveScale' when one count divides the other (12 <-> 6): every x and
 *    width scales by the same factor, so the layout keeps its shape.
 *  - 'compact' otherwise (12 <-> 8, 8 <-> 6): widths stay as they are, at
 *    most the grid's width, and the widgets are packed in reading order
 *    from the top left, so the order holds and no hole is left.
 *
 * Only a placement's position and size change (gridX, gridY, gridWidth);
 * a widget inside a container keeps its place on the container's own grid.
 *
 * @spec openspec/specs/dashboards/spec.md#requirement-the-edit-bar-holds-a-draft-req-edit-001
 */

/**
 * A number, else a fallback.
 *
 * @param {unknown} value The value.
 * @param {number} fallback The fallback.
 * @return {number}
 */
function num(value, fallback) {
	const n = Number(value)
	return Number.isFinite(n) ? n : fallback
}

/**
 * The placements in reading order: top to bottom, then left to right.
 *
 * @param {Array<object>} placements The placements.
 * @return {Array<object>}
 */
function readingOrder(placements) {
	return [...placements].sort(
		(a, b) =>
			num(a.gridY, 0) - num(b.gridY, 0) || num(a.gridX, 0) - num(b.gridX, 0),
	)
}

/**
 * Scale every x and width by to/from (12 <-> 6).
 *
 * @param {Array<object>} placements The placements.
 * @param {number} from The current column count.
 * @param {number} to The new column count.
 * @return {Array<object>}
 */
function moveScale(placements, from, to) {
	const ratio = to / from
	const scaled = new Map(
		placements.map((p) => {
			const w = Math.min(
				to,
				Math.max(1, Math.round(num(p.gridWidth, 1) * ratio)),
			)
			const x = Math.min(
				to - w,
				Math.max(0, Math.round(num(p.gridX, 0) * ratio)),
			)
			return [p, { ...p, gridX: x, gridWidth: w }]
		}),
	)
	// Rounding an odd width can make two neighbours meet; the later one in
	// reading order moves down until it is clear, keeping its column.
	const settled = []
	const overlaps = (a, b) =>
		a.gridX < b.gridX + b.gridWidth
		&& b.gridX < a.gridX + a.gridWidth
		&& num(a.gridY, 0) < num(b.gridY, 0) + num(b.gridHeight, 1)
		&& num(b.gridY, 0) < num(a.gridY, 0) + num(a.gridHeight, 1)
	for (const p of readingOrder(placements)) {
		const item = scaled.get(p)
		while (settled.some((other) => overlaps(item, other))) {
			item.gridY = num(item.gridY, 0) + 1
		}
		settled.push(item)
	}
	return placements.map((p) => scaled.get(p))
}

/**
 * Pack the placements in reading order at the first free spot from the top
 * left, widths capped at the grid's width (12 <-> 8).
 *
 * @param {Array<object>} placements The placements.
 * @param {number} to The new column count.
 * @return {Array<object>}
 */
function compact(placements, to) {
	const rows = []
	const free = (x, y, w, h) => {
		for (let r = y; r < y + h; r++) {
			for (let c = x; c < x + w; c++) {
				if (rows[r]?.[c]) {
					return false
				}
			}
		}
		return true
	}
	const take = (x, y, w, h) => {
		for (let r = y; r < y + h; r++) {
			rows[r] = rows[r] ?? []
			for (let c = x; c < x + w; c++) {
				rows[r][c] = true
			}
		}
	}
	const placed = new Map()
	for (const p of readingOrder(placements)) {
		const w = Math.min(to, Math.max(1, num(p.gridWidth, 1)))
		const h = Math.max(1, num(p.gridHeight, 1))
		let spot = null
		for (let y = 0; spot === null; y++) {
			for (let x = 0; x + w <= to; x++) {
				if (free(x, y, w, h)) {
					spot = { x, y }
					break
				}
			}
		}
		take(spot.x, spot.y, w, h)
		placed.set(p, { ...p, gridX: spot.x, gridY: spot.y, gridWidth: w })
	}
	// Keep the caller's order of the list itself.
	return placements.map((p) => placed.get(p))
}

/**
 * The placements converted from one column count to another.
 *
 * @param {Array<object>} placements The dashboard's top-level placements.
 * @param {number} from The current column count.
 * @param {number} to The new column count.
 * @return {Array<object>} New placement objects; the input is not changed.
 * @spec openspec/specs/dashboards/spec.md#requirement-the-edit-bar-holds-a-draft-req-edit-001
 */
export function convertPlacementsToColumns(placements, from, to) {
	const list = Array.isArray(placements) ? placements : []
	const source = num(from, 12)
	const target = num(to, 12)
	if (source === target || source <= 0 || target <= 0) {
		return list.map((p) => ({ ...p }))
	}
	if (source % target === 0 || target % source === 0) {
		return moveScale(list, source, target)
	}
	return compact(list, target)
}

/**
 * The geometry of each placement, by id, to go back to later.
 *
 * @param {Array<object>} placements The placements.
 * @return {object} `{ [id]: {gridX, gridY, gridWidth, gridHeight} }`.
 * @spec openspec/specs/dashboards/spec.md#requirement-the-edit-bar-holds-a-draft-req-edit-001
 */
export function layoutSnapshot(placements) {
	const snapshot = {}
	for (const p of Array.isArray(placements) ? placements : []) {
		snapshot[String(p.id)] = {
			gridX: p.gridX,
			gridY: p.gridY,
			gridWidth: p.gridWidth,
			gridHeight: p.gridHeight,
		}
	}
	return snapshot
}

/**
 * The placements on a column count, the way they were there before: each
 * placement in the snapshot gets that geometry back; one added since is
 * converted and placed below them.
 *
 * @param {Array<object>} placements The current placements.
 * @param {object} snapshot A `layoutSnapshot` taken on that column count.
 * @param {number} from The current column count.
 * @param {number} to The column count of the snapshot.
 * @return {Array<object>}
 * @spec openspec/specs/dashboards/spec.md#requirement-the-edit-bar-holds-a-draft-req-edit-001
 */
export function restoreLayout(placements, snapshot, from, to) {
	const list = Array.isArray(placements) ? placements : []
	const known = list.filter((p) => snapshot[String(p.id)])
	const added = list.filter((p) => !snapshot[String(p.id)])
	const restored = new Map(
		known.map((p) => [p, { ...p, ...snapshot[String(p.id)] }]),
	)
	if (added.length > 0) {
		const bottom = Math.max(
			0,
			...[...restored.values()].map(
				(p) => num(p.gridY, 0) + num(p.gridHeight, 1),
			),
		)
		const moved = convertPlacementsToColumns(added, from, to)
		const top = Math.min(...moved.map((p) => num(p.gridY, 0)))
		added.forEach((p, i) =>
			restored.set(p, {
				...moved[i],
				gridY: bottom + num(moved[i].gridY, 0) - top,
			}),
		)
	}
	return list.map((p) => restored.get(p))
}
