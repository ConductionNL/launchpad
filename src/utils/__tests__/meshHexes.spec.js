import { describe, expect, it } from 'vitest'
import { cellNoise, keepShare, meshHexCentres, meshHexPath } from '../meshHexes.js'

const AREA = { width: 720, height: 300 }

describe('meshHexes', () => {
	it('is deterministic: the same cells are omitted on every call', () => {
		expect(meshHexPath(AREA)).toBe(meshHexPath(AREA))
		expect(cellNoise(3, 4, 7)).toBe(cellNoise(3, 4, 7))
	})

	it('keeps every cell at the dense end and none at the sparse end', () => {
		expect(keepShare(1)).toBe(1)
		expect(keepShare(0)).toBe(0)
		expect(keepShare(0.35)).toBeGreaterThan(0)
		expect(keepShare(0.35)).toBeLessThan(1)
	})

	it('thins out towards the start edge without a straight cut-off', () => {
		const centres = meshHexCentres(AREA)
		const count = (from, to) =>
			centres.filter(({ x }) => x >= from && x < to).length
		expect(count(500, 720)).toBeGreaterThan(count(250, 470))
		expect(count(250, 470)).toBeGreaterThan(count(0, 220))
		const xs = centres.map(({ x }) => x)
		// Scattered: some hexagon survives far out, past the dense third.
		expect(Math.min(...xs)).toBeLessThan(200)
	})

	it('draws each kept hexagon as one closed outline', () => {
		const path = meshHexPath(AREA)
		expect(path.match(/Z/g)).toHaveLength(meshHexCentres(AREA).length)
	})

	it('can put the dense side at the start instead', () => {
		const centres = meshHexCentres({ ...AREA, denseAtEnd: false })
		expect(centres.filter(({ x }) => x < 220).length).toBeGreaterThan(
			centres.filter(({ x }) => x > 500).length,
		)
	})
})
