/**
 * The hexagon mesh behind a hero band: a regular pointy-top grid in which
 * hexagons are *left out* towards the start edge, so the grid thins out into
 * nothing instead of stopping at a hard edge. Every hexagon that is drawn is
 * a full outline (same stroke, same opacity); only the density changes.
 *
 * Deterministic: a hash of the cell and the seed decides whether a cell is
 * kept, so every render omits the same hexagons.
 *
 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md#requirement-req-tfw-006-the-hero-moves-a-little-and-never-under-reduced-motion
 */

const SQRT3 = Math.sqrt(3)

/**
 * A stable pseudo-random number in [0, 1) for a grid cell.
 *
 * @param {number} row The grid row.
 * @param {number} col The grid column.
 * @param {number} seed The seed of the pattern.
 * @return {number}
 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md
 */
export function cellNoise(row, col, seed = 0) {
	let h =
		(Math.imul(row + 1013, 374761393)
			^ Math.imul(col + 7919, 668265263)
			^ Math.imul(seed + 1, 2246822519))
		>>> 0
	h = Math.imul(h ^ (h >>> 13), 1274126177) >>> 0
	h = (h ^ (h >>> 16)) >>> 0
	return h / 4294967296
}

/**
 * The share of cells kept at a position along the band.
 *
 * @param {number} t Position from the sparse end (0) to the dense end (1).
 * @param {number} denseFrom From this position on every cell is kept.
 * @param {number} exponent How steeply the density falls towards the sparse end.
 * @return {number} A number in [0, 1].
 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md
 */
export function keepShare(t, denseFrom = 0.7, exponent = 1.6) {
	if (t >= denseFrom) {
		return 1
	}
	if (t <= 0) {
		return 0
	}
	return (t / denseFrom) ** exponent
}

/**
 * The centres of the hexagons to draw.
 *
 * @param {object} options The grid.
 * @param {number} options.width Width of the area.
 * @param {number} options.height Height of the area.
 * @param {number} [options.radius] Corner radius of a hexagon.
 * @param {number} [options.originX] X of the first column's centre.
 * @param {number} [options.originY] Y of the first row's centre.
 * @param {number} [options.denseFrom] Position (0..1) from which the grid is full.
 * @param {number} [options.exponent] Steepness of the falloff.
 * @param {number} [options.seed] Seed of the omission pattern.
 * @param {boolean} [options.denseAtEnd] Dense side is the right (true) or the left.
 * @return {Array<{x: number, y: number}>}
 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md
 */
export function meshHexCentres({
	width,
	height,
	radius = 32,
	originX = 20,
	originY = 6,
	denseFrom = 0.7,
	exponent = 1.6,
	seed = 7,
	denseAtEnd = true,
}) {
	const grid = {
		radius,
		colWidth: radius * SQRT3,
		rowHeight: radius * 1.5,
		originX,
		originY,
	}
	const density = { width, denseFrom, exponent, seed, denseAtEnd }
	const centres = []
	const rows = Math.ceil((height + radius) / grid.rowHeight) + 1
	const cols = Math.ceil(width / grid.colWidth) + 1
	for (let row = -1; row <= rows; row++) {
		for (let col = -1; col <= cols; col++) {
			const point = cellCentre(row, col, grid)
			if (
				insideArea(point, { width, height }, grid)
				&& kept(point, row, col, density)
			) {
				centres.push({ x: round(point.x), y: round(point.y) })
			}
		}
	}
	return centres
}

/**
 * The centre of one grid cell; odd rows shift half a column.
 *
 * @param {number} row The row.
 * @param {number} col The column.
 * @param {{colWidth: number, rowHeight: number, originX: number, originY: number}} grid The grid.
 * @return {{x: number, y: number}}
 */
function cellCentre(row, col, grid) {
	const shift = Math.abs(row) % 2 === 1 ? grid.colWidth / 2 : 0
	return {
		x: grid.originX + col * grid.colWidth + shift,
		y: grid.originY + row * grid.rowHeight,
	}
}

/**
 * Whether a centre lies inside the area plus half a hexagon around it.
 *
 * @param {{x: number, y: number}} point The centre.
 * @param {{width: number, height: number}} area The area.
 * @param {{colWidth: number, radius: number}} grid The grid.
 * @return {boolean}
 */
function insideArea(point, area, grid) {
	const half = grid.colWidth / 2
	return (
		point.x >= -half
		&& point.x <= area.width + half
		&& point.y >= -grid.radius
		&& point.y <= area.height + grid.radius
	)
}

/**
 * Whether the noise keeps the hexagon at this point: denser towards one end.
 *
 * @param {{x: number}} point The centre.
 * @param {number} row The row.
 * @param {number} col The column.
 * @param {{width: number, denseFrom: number, exponent: number, seed: number, denseAtEnd: boolean}} density The density options.
 * @return {boolean}
 */
function kept(point, row, col, density) {
	const along = Math.min(1, Math.max(0, point.x / density.width))
	const t = density.denseAtEnd ? along : 1 - along
	return (
		cellNoise(row, col, density.seed)
		< keepShare(t, density.denseFrom, density.exponent)
	)
}

/**
 * One SVG path (`d`) holding every kept hexagon as a closed outline.
 *
 * @param {object} options See meshHexCentres.
 * @return {string}
 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md
 */
export function meshHexPath(options) {
	const radius = options.radius ?? 32
	const half = (radius * SQRT3) / 2
	return meshHexCentres(options)
		.map(({ x, y }) => {
			const pts = [
				[x, y - radius],
				[x + half, y - radius / 2],
				[x + half, y + radius / 2],
				[x, y + radius],
				[x - half, y + radius / 2],
				[x - half, y - radius / 2],
			]
			return (
				'M'
				+ pts.map(([px, py]) => `${round(px)},${round(py)}`).join('L')
				+ 'Z'
			)
		})
		.join('')
}

/**
 * @param {number} value A coordinate.
 * @return {number} The coordinate to two decimals.
 */
function round(value) {
	return Math.round(value * 100) / 100
}
