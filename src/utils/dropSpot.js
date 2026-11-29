/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Where a widget dragged out of Add widget, or placed with Add at…, lands on
 * the dashboard grid (drag-widget-onto-grid, REQ-WDG-051, REQ-WDG-052; board
 * LpWidgetSlepen). Pure functions over the grid's placements, so the drop
 * outline, the Add at… labels and the drop itself agree on one spot.
 *
 * Coordinates are grid cells, 0-based (`x` column, `y` row) as the
 * placements store them; the labels a person reads are 1-based.
 *
 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
 */

/** The dashboard grid's row height in pixels (CnDashboardGrid :cellHeight="60"). */
export const ROW_HEIGHT = 60

/**
 * A placement as a rectangle of cells.
 *
 * @param {object} placement A placement (`gridX`, `gridY`, `gridWidth`, `gridHeight`).
 * @return {{id: (string|number), x: number, y: number, w: number, h: number}}
 */
function rectOf(placement) {
	return {
		id: placement.id,
		x: Number(placement.gridX) || 0,
		y: Number(placement.gridY) || 0,
		w: Math.max(1, Number(placement.gridWidth) || 1),
		h: Math.max(1, Number(placement.gridHeight) || 1),
	}
}

/**
 * Whether two rectangles share a cell.
 *
 * @param {{x: number, y: number, w: number, h: number}} a One rectangle.
 * @param {{x: number, y: number, w: number, h: number}} b The other.
 * @return {boolean}
 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
 */
export function intersects(a, b) {
	return a.x < b.x + b.w && b.x < a.x + a.w && a.y < b.y + b.h && b.y < a.y + a.h
}

/**
 * The placements that take part in the grid's layout (visible, top level).
 *
 * @param {Array<object>} placements The dashboard's placements.
 * @return {Array<object>} The rectangles.
 */
function laidOut(placements) {
	return (placements || [])
		.filter((p) => p && p.isVisible !== 0 && p.isVisible !== false && !p.parentId && !p.parentPlacementId)
		.map(rectOf)
}

/**
 * The cell under the pointer for a widget of `size`, kept inside the
 * columns: the widget's top-left corner goes to the cell the pointer is in.
 *
 * @param {{clientX: number, clientY: number}} pointer The pointer.
 * @param {{left: number, top: number, width: number}} gridBox The grid's bounding box.
 * @param {number} columns The grid's column count.
 * @param {{w: number, h: number}} size The widget's size in cells.
 * @return {{x: number, y: number}} The cell, 0-based.
 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
 */
export function cellAt(pointer, gridBox, columns, size) {
	const cols = Math.max(1, Math.round(Number(columns)) || 12)
	const columnWidth = gridBox.width / cols
	const w = Math.min(Math.max(1, size.w), cols)
	const rawX = Math.floor((pointer.clientX - gridBox.left) / columnWidth)
	const rawY = Math.floor((pointer.clientY - gridBox.top) / ROW_HEIGHT)
	return {
		x: Math.min(Math.max(0, rawX), cols - w),
		y: Math.max(0, rawY),
	}
}

/**
 * Whether a widget at `spot` would take cells another widget holds.
 *
 * @param {{x: number, y: number, w: number, h: number}} spot The spot.
 * @param {Array<object>} placements The dashboard's placements.
 * @return {boolean}
 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
 */
export function isTaken(spot, placements) {
	return laidOut(placements).some((rect) => intersects(rect, spot))
}

/**
 * The first free spot for `size`, row by row from the top-left, as a reader
 * scans the dashboard (REQ-WDG-052 "First free spot").
 *
 * @param {{w: number, h: number}} size The widget's size in cells.
 * @param {Array<object>} placements The dashboard's placements.
 * @param {number} columns The grid's column count.
 * @return {{x: number, y: number, w: number, h: number}} The spot.
 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-add-at-places-a-widget-without-a-mouse-req-wdg-052
 */
export function firstFreeSpot(size, placements, columns) {
	const cols = Math.max(1, Math.round(Number(columns)) || 12)
	const w = Math.min(Math.max(1, size.w), cols)
	const h = Math.max(1, size.h)
	const rects = laidOut(placements)
	const bottom = rects.reduce((max, r) => Math.max(max, r.y + r.h), 0)
	for (let y = 0; y <= bottom; y++) {
		for (let x = 0; x + w <= cols; x++) {
			const spot = { x, y, w, h }
			if (!rects.some((rect) => intersects(rect, spot))) {
				return spot
			}
		}
	}
	return { x: 0, y: bottom, w, h }
}

/**
 * The bottom spot: the first column, under the lowest widget, and the
 * widget it comes after (the one whose bottom edge is lowest, rightmost on
 * a tie) for the "Bottom, after <last widget>" label.
 *
 * @param {{w: number, h: number}} size The widget's size in cells.
 * @param {Array<object>} placements The dashboard's placements.
 * @param {number} columns The grid's column count.
 * @return {{x: number, y: number, w: number, h: number, afterId: (string|number|null)}} The spot.
 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-add-at-places-a-widget-without-a-mouse-req-wdg-052
 */
export function bottomSpot(size, placements, columns) {
	const cols = Math.max(1, Math.round(Number(columns)) || 12)
	let last = null
	for (const rect of laidOut(placements)) {
		if (last === null || rect.y + rect.h > last.y + last.h || (rect.y + rect.h === last.y + last.h && rect.x > last.x)) {
			last = rect
		}
	}
	return {
		x: 0,
		y: last === null ? 0 : last.y + last.h,
		w: Math.min(Math.max(1, size.w), cols),
		h: Math.max(1, size.h),
		afterId: last === null ? null : last.id,
	}
}

/**
 * The top spot: the first column of the first row; the dashboard shifts down.
 *
 * @param {{w: number, h: number}} size The widget's size in cells.
 * @param {number} columns The grid's column count.
 * @return {{x: number, y: number, w: number, h: number}} The spot.
 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-add-at-places-a-widget-without-a-mouse-req-wdg-052
 */
export function topSpot(size, columns) {
	const cols = Math.max(1, Math.round(Number(columns)) || 12)
	return { x: 0, y: 0, w: Math.min(Math.max(1, size.w), cols), h: Math.max(1, size.h) }
}

/**
 * Make room for a widget at `spot`: every widget that would share a cell
 * with it, and every widget those push into, moves down just far enough,
 * the way the grid moves widgets when one is moved in edit mode
 * (grid-layout). Widgets not in the way keep their place.
 *
 * @param {{x: number, y: number, w: number, h: number}} spot The spot.
 * @param {Array<object>} placements The dashboard's placements.
 * @return {Array<{id: (string|number), gridY: number}>} The widgets that move, with their new row.
 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-a-widget-can-be-dragged-from-add-widget-onto-the-grid-req-wdg-051
 */
export function pushedBy(spot, placements) {
	const rects = laidOut(placements).sort((a, b) => a.y - b.y || a.x - b.x)
	const settled = [{ ...spot, id: null }]
	const moved = []
	for (const rect of rects) {
		let y = rect.y
		let blocker = settled.find((s) => intersects(s, { ...rect, y }))
		while (blocker) {
			y = blocker.y + blocker.h
			blocker = settled.find((s) => intersects(s, { ...rect, y }))
		}
		settled.push({ ...rect, y })
		if (y !== rect.y) {
			moved.push({ id: rect.id, gridY: y })
		}
	}
	return moved
}

/**
 * The top spot's room: the whole dashboard moves down by the new widget's
 * height ("Top, the dashboard shifts down", REQ-WDG-052), so the order of
 * every row stays as it was.
 *
 * @param {{h: number}} spot The top spot.
 * @param {Array<object>} placements The dashboard's placements.
 * @return {Array<{id: (string|number), gridY: number}>} Every laid-out widget with its new row.
 * @spec openspec/changes/drag-widget-onto-grid/specs/widgets/spec.md#requirement-add-at-places-a-widget-without-a-mouse-req-wdg-052
 */
export function shiftedDownBy(spot, placements) {
	return laidOut(placements).map((rect) => ({ id: rect.id, gridY: rect.y + Math.max(1, spot.h) }))
}
