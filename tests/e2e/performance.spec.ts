/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The page budget (hydra ADR-124): every main page in
 * tests/performance/budget.json is usable within PERF_PAGE_BUDGET_MS, warm.
 *
 * And the first-paint rule (first-paint-skeleton, REQ-FPS-007): every
 * `firstPaint` entry of the same file is measured warm, PERF_FIRST_PAINT_RUNS
 * times (default 10), for first paint, first useful content, total and the
 * layout shift inside the page, against the Nextcloud floor of the same run.
 * A timing budget for the reference stack and the nightly; the numbers are
 * attached to the test as JSON.
 *
 * The Workspace floor is the Workspace page itself with launchpad's own
 * bundles blocked (Ruben, 13 Dec 2026; support/launchpadFreeFloor.ts), so the
 * budget measures what launchpad adds, not core Nextcloud's own scripts.
 *
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-first-paint-is-measured-against-the-speed-rule-req-fps-007
 */

import type {
	FirstPaintResult,
	FirstPaintSample,
} from './support/firstPaintBudget.ts'

import {
	definePerformanceSpec,
	measureFloor,
	measureLoad,
} from '@conduction/nextcloud-vue/testing/performance'
import { seedFirstVisitOverlaysSeen } from '@conduction/nextcloud-vue/testing/playwright'
import { test } from '@playwright/test'
import {
	FIRST_PAINT_RECORDER,
	firstContentLimitMs,
	firstPaintEntries,
	judgeWithOneRemeasure,
	largestPaintLines,
	readLargestPaints,
	summarise,
	summaryLine,
} from './support/firstPaintBudget.ts'
import { installLaunchpadFreeFloor } from './support/launchpadFreeFloor.ts'

const budget = definePerformanceSpec(test)

// Before definePerformanceSpec's own floor and page loads in every test of this file.
test.beforeEach(async ({ page }) => {
	await installLaunchpadFreeFloor(page)
})

/**
 * A positive integer from the environment.
 *
 * @param name The variable.
 * @param fallback The value when unset or not a positive integer.
 * @return The value.
 */
function envInt(name: string, fallback: number): number {
	const value = Number.parseInt(String(process.env[name] ?? '').trim(), 10)
	return Number.isFinite(value) && value > 0 ? value : fallback
}

test.describe('first paint (first-paint-skeleton REQ-FPS-007)', () => {
	for (const entry of firstPaintEntries(budget)) {
		const target = budget.pages.find((p) => p.name === entry.page)!

		test(`${entry.name} meets the first-paint rule`, async ({
			page,
		}, testInfo) => {
			const runs = envInt('PERF_FIRST_PAINT_RUNS', 10)
			const factor = envInt('PERF_PAGE_BUDGET_MS', 300) / 300
			const timeoutMs = 30_000
			// Room for two readings: the rule measures once more before it fails.
			test.setTimeout(timeoutMs * (4 * runs + 12))
			// The library types its seed target narrower than Playwright 1.5x's Page (addInitScript returns a Disposable).
			await seedFirstVisitOverlaysSeen(
				page as unknown as Parameters<typeof seedFirstVisitOverlaysSeen>[0],
				budget.app,
			).catch(() => {})
			await page.addInitScript(FIRST_PAINT_RECORDER)

			const floor = await measureFloor(page, {
				runs: 3,
				timeoutMs,
				cacheDir: testInfo.project.outputDir,
				floorPath: target.floor,
			})
			if (floor.failure || floor.medianMs === null) {
				throw new Error(
					`The Nextcloud floor page (${floor.path}) ${floor.failure ?? 'was not measured'}; set PERF_FLOOR_PATH or PERF_FLOOR_MS.`,
				)
			}
			const floorMs = floor.medianMs

			// One reading: the warm-ups and the median of the loads (REQ-FPS-007).
			let largest: string[] = []
			const measureOnce = async (): Promise<FirstPaintResult> => {
				// Two warm-up loads, as task 1 and task 9 measured.
				for (let i = 0; i < 2; i++) {
					await measureLoad(page, target.path, {
						ready: target.ready,
						timeoutMs,
					})
				}
				const samples: FirstPaintSample[] = []
				for (let i = 0; i < runs; i++) {
					const load = await measureLoad(page, target.path, {
						ready: target.ready,
						timeoutMs,
					})
					const paints = await page.evaluate(() => {
						const store = (
							window as unknown as {
								__lpFirstPaint?: {
									content: number | null
									source: 'shell' | 'grid' | null
									shift: number
								}
							}
						).__lpFirstPaint
						const fcp = performance.getEntriesByName(
							'first-contentful-paint',
						)[0]
						const paint =
							performance.getEntriesByName('first-paint')[0] ?? fcp
						// The recorder's frame runs before that frame is painted: the
						// content is on screen at the first contentful paint at the earliest.
						const content = store?.content ?? null
						return {
							firstPaintMs: paint ? paint.startTime : null,
							firstContentMs:
								content === null
									? null
									: Math.max(content, fcp ? fcp.startTime : 0),
							firstContentSource: store?.source ?? null,
							layoutShift: store?.shift ?? 0,
						}
					})
					samples.push({ ...paints, totalMs: load.usableMs })
				}
				// The last load is still on the page: name what its largest paints were.
				largest = largestPaintLines(await page.evaluate(readLargestPaints))

				// 400 ms on a GitHub runner, the entry's own 300 ms elsewhere (REQ-FPS-007).
				return summarise(
					{
						...entry,
						firstContentMs: firstContentLimitMs(entry, process.env),
					},
					target.path,
					floorMs,
					factor,
					samples,
				)
			}

			// Over a limit, the page is measured once more before the test fails.
			const verdict = await judgeWithOneRemeasure(measureOnce)
			const result = verdict.result
			testInfo.annotations.push({
				type: 'performance',
				description: verdict.readings.map(summaryLine).join(' | '),
			})
			await testInfo.attach(`first-paint-${entry.name}.json`, {
				body: JSON.stringify(
					{ ...result, readings: verdict.readings, floor, largest },
					null,
					2,
				),
				contentType: 'application/json',
			})
			if (verdict.over.length > 0) {
				throw new Error([...verdict.over, ...largest].join('\n'))
			}
		})
	}
})
