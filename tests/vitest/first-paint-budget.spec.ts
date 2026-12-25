/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The first-paint measures' verdicts (first-paint-skeleton tasks 1 and 9):
 * the budget entry, the medians and the limits, without a browser.
 *
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-first-paint-is-measured-against-the-speed-rule-req-fps-007
 */

import type { FirstPaintSample } from '../e2e/support/firstPaintBudget.ts'

import * as fs from 'fs'
import * as path from 'path'
import { describe, expect, it } from 'vitest'
import {
	failures,
	FIRST_CONTENT_LIMIT_GITHUB_RUNNER_MS,
	FIRST_PAINT_RECORDER,
	firstContentLimitMs,
	firstPaintEntries,
	judgeWithOneRemeasure,
	largestPaintLines,
	medianOf,
	readLargestPaints,
	summarise,
	summaryLine,
} from '../e2e/support/firstPaintBudget.ts'

const ENTRY = {
	name: 'workspace-first-paint',
	page: 'Workspace',
	firstContentMs: 300,
	floorAllowanceMs: 150,
	layoutShift: 0,
}

/**
 * A sample with defaults.
 *
 * @param over The fields to set.
 * @return The sample.
 */
function sample(over: Partial<FirstPaintSample> = {}): FirstPaintSample {
	return {
		firstPaintMs: 280,
		firstContentMs: 290,
		firstContentSource: 'shell',
		layoutShift: 0,
		totalMs: 600,
		...over,
	}
}

describe('firstPaintEntries', () => {
	it('reads the shipped budget: workspace-first-paint on the Workspace page, 300 ms, floor + 600 (dashboard host allowance, WSP4), shift 0', () => {
		const file = path.resolve(__dirname, '../performance/budget.json')
		const entries = firstPaintEntries(JSON.parse(fs.readFileSync(file, 'utf8')))
		expect(entries).toEqual([{ ...ENTRY, floorAllowanceMs: 600 }])
	})

	it('is empty without a firstPaint list', () => {
		expect(firstPaintEntries({ pages: [{ name: 'Workspace' }] })).toEqual([])
	})

	it('refuses an entry for a page the budget does not list, or with a missing limit', () => {
		expect(() =>
			firstPaintEntries({ pages: [{ name: 'Other' }], firstPaint: [ENTRY] }),
		).toThrow(/must name a page/)
		const { layoutShift: _, ...noShift } = ENTRY
		expect(() =>
			firstPaintEntries({
				pages: [{ name: 'Workspace' }],
				firstPaint: [noShift],
			}),
		).toThrow(/layoutShift/)
		expect(() => firstPaintEntries({ pages: [], firstPaint: {} })).toThrow(
			/must be a list/,
		)
	})
})

describe('medianOf', () => {
	it('takes the middle of the known values', () => {
		expect(medianOf([3, null, 1, 2])).toBe(2)
		expect(medianOf([4, 1, 3, 2])).toBe(2.5)
		expect(medianOf([null])).toBeNull()
	})
})

describe('summarise and failures', () => {
	it('meets the rule with first content at 300, total at floor + 150 and no shift', () => {
		const result = summarise(ENTRY, '/index.php/apps/launchpad/', 450, 1, [
			sample({ firstContentMs: 300, totalMs: 600 }),
		])
		expect(result.limits).toEqual({
			firstContentMs: 300,
			totalMs: 600,
			layoutShift: 0,
		})
		expect(failures(result)).toEqual([])
	})

	it('names each measure over its limit', () => {
		const result = summarise(ENTRY, '/', 450, 1, [
			sample({ firstContentMs: 453, totalMs: 624, layoutShift: 0.002 }),
		])
		expect(failures(result)).toEqual([
			'first useful content 453 ms > 300 ms',
			'total 624 ms > floor 450 + allowance = 600 ms',
			'layout shift 0.002 > 0',
		])
	})

	it('scales the times with the run factor, never the layout shift', () => {
		const result = summarise(ENTRY, '/', 450, 3, [sample()])
		expect(result.limits).toEqual({
			firstContentMs: 900,
			totalMs: 900,
			layoutShift: 0,
		})
	})

	it('takes medians over the loads and says when nothing was painted or usable', () => {
		const result = summarise(ENTRY, '/', 450, 1, [
			sample({ firstContentMs: null, totalMs: null }),
			sample({ firstContentMs: null, totalMs: null }),
		])
		expect(result.runs).toBe(2)
		expect(failures(result)).toEqual([
			'first useful content was never painted (no shell frames and no grid frame)',
			'the page never became usable (a request or a loading indicator stayed up)',
		])
		expect(summaryLine(result)).toContain('first useful content n/a')
	})
})

describe('firstContentLimitMs', () => {
	it('keeps the entry limit outside GitHub Actions', () => {
		expect(firstContentLimitMs(ENTRY, {})).toBe(300)
		expect(firstContentLimitMs(ENTRY, { GITHUB_ACTIONS: '' })).toBe(300)
	})

	it('is 400 ms on a GitHub runner, and names it in the failure line', () => {
		expect(FIRST_CONTENT_LIMIT_GITHUB_RUNNER_MS).toBe(400)
		const limit = firstContentLimitMs(ENTRY, { GITHUB_ACTIONS: 'true' })
		expect(limit).toBe(400)
		const result = summarise({ ...ENTRY, firstContentMs: limit }, '/', 450, 1, [
			sample({ firstContentMs: 410 }),
		])
		expect(failures(result)).toEqual(['first useful content 410 ms > 400 ms'])
	})

	it('never lowers an entry that already allows more', () => {
		expect(
			firstContentLimitMs(
				{ ...ENTRY, firstContentMs: 500 },
				{ GITHUB_ACTIONS: 'true' },
			),
		).toBe(500)
	})
})

describe('judgeWithOneRemeasure (launchpad#4674)', () => {
	const LIMITED = { ...ENTRY, firstContentMs: 400 }
	const reading = (firstContentMs: number) =>
		summarise(LIMITED, '/', 450, 1, [sample({ firstContentMs })])
	const measuring = (values: number[]) => {
		let taken = 0
		return {
			measure: async () => reading(values[taken++]),
			taken: () => taken,
		}
	}

	it('measures only once when the first reading is within the limit', async () => {
		const run = measuring([390, 999])
		const verdict = await judgeWithOneRemeasure(run.measure)
		expect(run.taken()).toBe(1)
		expect(verdict.readings).toHaveLength(1)
		expect(verdict.over).toEqual([])
	})

	it('passes when the first reading is over and the re-measured one within', async () => {
		const run = measuring([408, 380])
		const verdict = await judgeWithOneRemeasure(run.measure)
		expect(run.taken()).toBe(2)
		expect(verdict.over).toEqual([])
		expect(verdict.result.firstContentMs).toBe(380)
	})

	it('fails only when both readings are over, naming both and the limit', async () => {
		const run = measuring([408, 412])
		const verdict = await judgeWithOneRemeasure(run.measure)
		expect(run.taken()).toBe(2)
		expect(verdict.over).toContain(
			'first reading: first useful content 408 ms > 400 ms',
		)
		expect(verdict.over).toContain(
			're-measured: first useful content 412 ms > 400 ms',
		)
		expect(verdict.over[0]).toContain(
			'first useful content 408 ms (limit 400 ms)',
		)
		expect(verdict.over[1]).toContain(
			'first useful content 412 ms (limit 400 ms)',
		)
	})
})

describe('FIRST_PAINT_RECORDER', () => {
	it('is a script that counts only shifts inside the launchpad region and watches the shell', () => {
		expect(() => new Function(FIRST_PAINT_RECORDER)).not.toThrow()
		expect(FIRST_PAINT_RECORDER).toContain(
			'#launchpad-first-paint, #workspace-vue',
		)
		expect(FIRST_PAINT_RECORDER).toContain('hadRecentInput')
		expect(FIRST_PAINT_RECORDER).toContain('[data-placement-id]')
	})

	it('records the shell as the first content in a document that carries it', async () => {
		document.body.innerHTML =
			'<div id="launchpad-first-paint"><header class="lp-fp__h"></header>'
			+ '<div data-placement-id="1"><div class="lp-fp__d"></div></div></div><div id="workspace-vue"></div>'
		delete (window as unknown as { __lpFirstPaint?: unknown }).__lpFirstPaint

		new Function(FIRST_PAINT_RECORDER)()
		document.dispatchEvent(new Event('DOMContentLoaded'))
		await new Promise((resolve) => setTimeout(resolve, 50))
		const store = (
			window as unknown as {
				__lpFirstPaint: { content: number | null; source: string | null }
			}
		).__lpFirstPaint
		expect(store.source).toBe('shell')
		expect(typeof store.content).toBe('number')
	})
})

describe('readLargestPaints', () => {
	it('names each recorded candidate by tag, class and nearest data-testid, oldest first', () => {
		document.body.innerHTML =
			'<section data-testid="today-first-widget"><h2 class="today-first__greeting extra">Good morning</h2></section>'
		const heading = document.querySelector('h2')
		;(window as unknown as { __cnPerfPaint?: unknown }).__cnPerfPaint = {
			lcp: [
				{ t: 340.4, el: heading },
				{ t: 1176.6, el: null },
			],
		}

		const paints = readLargestPaints()

		expect(paints.map((p) => [p.ms, p.element, p.textLength])).toEqual([
			[
				340,
				'h2.today-first__greeting in [data-testid=today-first-widget]',
				12,
			],
			[1177, 'removed', 0],
		])
		expect(largestPaintLines(paints)[0]).toBe(
			'largest paint candidate 340 ms: h2.today-first__greeting in [data-testid=today-first-widget] ('
				+ paints[0].box
				+ ', text 12)',
		)
	})

	it('is empty without the library recorder', () => {
		delete (window as unknown as { __cnPerfPaint?: unknown }).__cnPerfPaint
		expect(readLargestPaints()).toEqual([])
	})
})
