/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The one page JSON dry run (hydra shared-page-editor-kit 2.4, WIDGET-KIT
 * "never break a stored page"): every seeded dashboard reads cleanly as
 * cnPage v1 and writes back unchanged, and a broken one is reported.
 */

import { readdirSync, readFileSync } from 'node:fs'
import { join } from 'node:path'
import { describe, expect, it } from 'vitest'
import { asStored, dryRunCnPages, findDashboards } from '../cnPageMigration.js'

const seeds = join(__dirname, '..', '..', '..', 'data', 'demo-seed')
const seedFiles = readdirSync(seeds)
	.filter((name) => name.endsWith('.json'))
	.sort()

describe('cnPage dry run', () => {
	it.each(seedFiles)(
		'%s: every dashboard reads cleanly and writes back unchanged',
		(name) => {
			const dashboards = findDashboards(
				JSON.parse(readFileSync(join(seeds, name), 'utf8')),
			)
			const report = dryRunCnPages(dashboards)
			expect(report.problems).toEqual([])
			expect(report.lossy).toEqual([])
			expect(report.ok).toBe(dashboards.length)
		},
	)

	it('covers the seeded dashboards (not an empty pass)', () => {
		const total = seedFiles.reduce(
			(sum, name) =>
				sum
				+ findDashboards(JSON.parse(readFileSync(join(seeds, name), 'utf8')))
					.length,
			0,
		)
		expect(total).toBeGreaterThan(20)
	})

	it('reads a seed tile shorthand as the stored tile placement', () => {
		expect(asStored({ tile: 'sendent', gridX: 0 })).toEqual({
			widgetId: 'tile',
			tile: 'sendent',
			gridX: 0,
		})
		expect(asStored({ widgetId: 'text', tile: 'x' })).toEqual({
			widgetId: 'text',
			tile: 'x',
		})
	})

	it('reports a dashboard that would not fit and writes nothing', () => {
		const report = dryRunCnPages([
			{
				uuid: 'd1',
				gridColumns: 6,
				widgets: [
					{
						widgetId: 'text',
						gridX: 4,
						gridWidth: 4,
						gridY: 0,
						gridHeight: 2,
					},
				],
			},
		])
		expect(report.ok).toBe(0)
		expect(report.problems).toEqual([
			{ id: 'd1', problems: ['widget widget-1 does not fit in 6 columns'] },
		])
	})
})
