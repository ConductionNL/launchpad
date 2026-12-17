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
	const colWidth = radius * SQRT3
	const rowHeight = radius * 1.5
	const centres = []
	const rows = Math.ceil((height + radius) / rowHeight) + 1
	const cols = Math.ceil(width / colWidth) + 1
	for (let row = -1; row <= rows; row++) {
		for (let col = -1; col <= cols; col++) {
			const x =
				originX
				+ col * colWidth
				+ (Math.abs(row) % 2 === 1 ? colWidth / 2 : 0)
			const y = originY + row * rowHeight
			if (
				x < -colWidth / 2
				|| x > width + colWidth / 2
				|| y < -radius
				|| y > height + radius
			) {
				continue
			}
			const along = Math.min(1, Math.max(0, x / width))
			const t = denseAtEnd ? along : 1 - along
			if (cellNoise(row, col, seed) < keepShare(t, denseFrom, exponent)) {
				centres.push({ x: round(x), y: round(y) })
			}
		}
	}
	return centres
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
