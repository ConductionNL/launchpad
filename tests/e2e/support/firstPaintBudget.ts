/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The first-paint measures of the performance suite (first-paint-skeleton
 * task 1 and task 9, REQ-FPS-007): first paint, first useful content, total,
 * the layout shift between the shell and the mounted page, against the
 * Nextcloud floor measured in the same run.
 *
 * The page side is FIRST_PAINT_RECORDER, an init script; everything else here
 * is plain data in, verdict out, so it is unit tested without a browser
 * (tests/vitest/first-paint-budget.spec.ts).
 *
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-first-paint-is-measured-against-the-speed-rule-req-fps-007
 */

/** One `firstPaint` entry of tests/performance/budget.json. */
export interface FirstPaintEntry {
	/** The entry's name, e.g. `workspace-first-paint`. */
	name: string
	/** The `pages` entry whose path is measured. */
	page: string
	/** First useful content target in ms, warm (scaled by the run factor). */
	firstContentMs: number
	/** What the total may add to the Nextcloud floor in ms (scaled by the run factor). */
	floorAllowanceMs: number
	/** Largest layout shift allowed inside the page from first paint to total (not scaled). */
	layoutShift: number
}

/** What the recorder hands back for one load. */
export interface FirstPaintSample {
	/** `first-paint` (or `first-contentful-paint` when the browser gives no first-paint entry). */
	firstPaintMs: number | null
	/** The shell's header and every first-screen frame painted, or the mounted grid's first frame without a shell. */
	firstContentMs: number | null
	/** `shell` when the server's shell drew the first content, `grid` when the mounted page did. */
	firstContentSource: 'shell' | 'grid' | null
	/** Layout shift inside the launchpad region (shell or mounted page); Nextcloud's own header is not counted. */
	layoutShift: number
	/** The library's usable time: ready, nothing busy on screen, every request settled. */
	totalMs: number | null
}

/** The medians of a run and the limits they are judged against. */
export interface FirstPaintResult {
	name: string
	path: string
	runs: number
	firstPaintMs: number | null
	firstContentMs: number | null
	totalMs: number | null
	layoutShift: number | null
	floorMs: number
	limits: { firstContentMs: number; totalMs: number; layoutShift: number }
	samples: FirstPaintSample[]
}

/**
 * The first useful content limit on a GitHub-hosted runner, in ms (Ruben,
 * 24 Dec 2026). Plain Nextcloud alone, with launchpad's bundles blocked, paints
 * first content at about 334 ms there, so the reference 300 ms of the budget
 * entry cannot pass whatever launchpad does. Local and other runs keep the
 * entry's own limit.
 */
export const FIRST_CONTENT_LIMIT_GITHUB_RUNNER_MS = 400

/**
 * The first useful content limit in force for a run, before the run factor:
 * the budget entry's own, or FIRST_CONTENT_LIMIT_GITHUB_RUNNER_MS when the run
 * is on GitHub Actions (`GITHUB_ACTIONS` set) and the entry asks for less.
 *
 * @param entry The budget entry.
 * @param env The environment of the run (process.env).
 * @return The limit in ms.
 */
export function firstContentLimitMs(
	entry: FirstPaintEntry,
	env: Record<string, string | undefined>,
): number {
	const onGitHubRunner = String(env.GITHUB_ACTIONS ?? '').trim() !== ''
	return onGitHubRunner
		? Math.max(entry.firstContentMs, FIRST_CONTENT_LIMIT_GITHUB_RUNNER_MS)
		: entry.firstContentMs
}

/** The page whose content counts for the layout shift: the shell and the mounted page. */
export const FIRST_PAINT_REGION = '#launchpad-first-paint, #workspace-vue'

/**
 * Init script: records paints, the first useful content and the layout shifts
 * inside the launchpad region, on `window.__lpFirstPaint`.
 *
 * First useful content is the animation frame after the shell's header and
 * every frame in the first screen are in the document (they come with the
 * HTML, so this is the first paint that shows them); without a shell, the
 * frame after the mounted grid's first widget, as task 1 measured "before".
 */
export const FIRST_PAINT_RECORDER = `(() => {
	if (window.__lpFirstPaint) return
	const store = window.__lpFirstPaint = { content: null, source: null, shift: 0 }
	const region = ${JSON.stringify(FIRST_PAINT_REGION)}
	const inRegion = (node) => {
		const el = node && (node.nodeType === 1 ? node : node.parentElement)
		return Boolean(el && el.closest && el.closest(region))
	}
	try {
		new PerformanceObserver((list) => {
			for (const e of list.getEntries()) {
				if (e.hadRecentInput) continue
				if ((e.sources || []).some((s) => inRegion(s.node))) store.shift += e.value
			}
		}).observe({ type: 'layout-shift', buffered: true })
	} catch (e) {}
	const onScreen = (el) => {
		const box = el.getBoundingClientRect()
		return box.top < window.innerHeight && box.bottom >= 0
	}
	const shellReady = () => {
		const shell = document.getElementById('launchpad-first-paint')
		if (!shell) return false
		const header = shell.querySelector('.lp-fp__h, .lp-fp__tx')
		const frames = Array.from(shell.querySelectorAll('[data-placement-id]')).filter(onScreen)
		return Boolean(header) && frames.length > 0 && frames.every((f) => f.querySelector('.lp-fp__d'))
	}
	const gridReady = () => Boolean(document.querySelector('#workspace-vue .grid-stack-item-content'))
	const check = () => {
		if (store.content !== null || store.pending) return
		const source = shellReady() ? 'shell' : (gridReady() ? 'grid' : null)
		if (!source) return
		store.pending = true
		requestAnimationFrame((t) => { store.content = t; store.source = source; observer.disconnect() })
	}
	const observer = new MutationObserver(check)
	observer.observe(document, { childList: true, subtree: true })
	document.addEventListener('DOMContentLoaded', check)
})()`

/**
 * The `firstPaint` entries of a budget file, checked.
 *
 * @param budget The parsed budget.json.
 * @return The entries; an empty list when the budget declares none.
 * @throws {Error} When an entry is malformed or names a page that is not in `pages`.
 */
export function firstPaintEntries(budget: {
	pages?: Array<{ name: string }>
	firstPaint?: unknown
}): FirstPaintEntry[] {
	if (budget.firstPaint === undefined) {
		return []
	}
	if (!Array.isArray(budget.firstPaint)) {
		throw new Error('budget.json: "firstPaint" must be a list')
	}
	const pages = new Set((budget.pages ?? []).map((p) => p.name))
	return budget.firstPaint.map((raw, i) => {
		const entry = raw as Partial<FirstPaintEntry>
		const where = `budget.json: firstPaint[${i}]`
		if (typeof entry?.name !== 'string' || entry.name === '') {
			throw new Error(`${where} needs a "name"`)
		}
		if (typeof entry.page !== 'string' || !pages.has(entry.page)) {
			throw new Error(`${where} ("${entry.name}") must name a page in "pages"`)
		}
		for (const key of [
			'firstContentMs',
			'floorAllowanceMs',
			'layoutShift',
		] as const) {
			if (
				typeof entry[key] !== 'number'
				|| !Number.isFinite(entry[key])
				|| (entry[key] as number) < 0
			) {
				throw new Error(
					`${where} ("${entry.name}") needs a non-negative number "${key}"`,
				)
			}
		}
		return entry as FirstPaintEntry
	})
}

/**
 * Median of the numbers in a list, ignoring nulls.
 *
 * @param values The values.
 * @return The median, or null for an empty list.
 */
export function medianOf(values: Array<number | null>): number | null {
	const known = values
		.filter((v): v is number => typeof v === 'number' && Number.isFinite(v))
		.sort((a, b) => a - b)
	if (known.length === 0) {
		return null
	}
	const mid = Math.floor(known.length / 2)
	return known.length % 2 ? known[mid] : (known[mid - 1] + known[mid]) / 2
}

/**
 * The medians of a run with their limits. Time limits scale with the run
 * factor (PERF_PAGE_BUDGET_MS / 300, as the library's page budget); the
 * layout shift does not.
 *
 * @param entry The budget entry.
 * @param path The measured path.
 * @param floorMs The Nextcloud floor of this run.
 * @param factor The run factor.
 * @param samples One sample per load.
 * @return The result.
 */
export function summarise(
	entry: FirstPaintEntry,
	path: string,
	floorMs: number,
	factor: number,
	samples: FirstPaintSample[],
): FirstPaintResult {
	const round = (v: number | null) => (v === null ? null : Math.round(v))
	const shift = medianOf(samples.map((s) => s.layoutShift))
	return {
		name: entry.name,
		path,
		runs: samples.length,
		firstPaintMs: round(medianOf(samples.map((s) => s.firstPaintMs))),
		firstContentMs: round(medianOf(samples.map((s) => s.firstContentMs))),
		totalMs: round(medianOf(samples.map((s) => s.totalMs))),
		layoutShift: shift === null ? null : Math.round(shift * 10000) / 10000,
		floorMs,
		limits: {
			firstContentMs: Math.round(entry.firstContentMs * factor),
			totalMs: floorMs + Math.round(entry.floorAllowanceMs * factor),
			layoutShift: entry.layoutShift,
		},
		samples,
	}
}

/**
 * What is over its limit, one line each; empty when the run meets the rule.
 *
 * @param result The summarised run.
 * @return The failures.
 */
export function failures(result: FirstPaintResult): string[] {
	const out: string[] = []
	if (result.firstContentMs === null) {
		out.push(
			'first useful content was never painted (no shell frames and no grid frame)',
		)
	} else if (result.firstContentMs > result.limits.firstContentMs) {
		out.push(
			`first useful content ${result.firstContentMs} ms > ${result.limits.firstContentMs} ms`,
		)
	}
	if (result.totalMs === null) {
		out.push(
			'the page never became usable (a request or a loading indicator stayed up)',
		)
	} else if (result.totalMs > result.limits.totalMs) {
		out.push(
			`total ${result.totalMs} ms > floor ${result.floorMs} + allowance = ${result.limits.totalMs} ms`,
		)
	}
	if (
		result.layoutShift !== null
		&& result.layoutShift > result.limits.layoutShift
	) {
		out.push(`layout shift ${result.layoutShift} > ${result.limits.layoutShift}`)
	}
	return out
}

/**
 * One summary line for the test annotation and the PR table.
 *
 * @param result The summarised run.
 * @return The line.
 */
export function summaryLine(result: FirstPaintResult): string {
	const ms = (v: number | null) => (v === null ? 'n/a' : `${v} ms`)
	return (
		`${result.name} (${result.path}, median of ${result.runs}): first paint ${ms(result.firstPaintMs)}; `
		+ `first useful content ${ms(result.firstContentMs)} (limit ${result.limits.firstContentMs} ms); `
		+ `total ${ms(result.totalMs)} (floor ${result.floorMs} ms, limit ${result.limits.totalMs} ms); `
		+ `layout shift ${result.layoutShift ?? 'n/a'} (limit ${result.limits.layoutShift})`
	)
}

/** The verdict of the first-paint rule over one or two readings (REQ-FPS-007). */
export interface FirstPaintVerdict {
	/** The readings taken: one when the first is within its limits, else two. */
	readings: FirstPaintResult[]
	/** The reading that counts: the first, or the re-measured one. */
	result: FirstPaintResult
	/** Empty when the rule is met; else what is over, both readings named first. */
	over: string[]
}

/**
 * Judges the first-paint rule, measuring once more before failing (Ruben,
 * 24 Dec 2026, launchpad#4674; the ADR-124 page budget does the same). A
 * reading within its limits is the only one taken. A reading over a limit is
 * measured again with the same warm-ups and loads, and the rule fails only
 * when both readings are over; the failure names both readings and the
 * limits that applied.
 *
 * @param measure Takes one reading: the warm-ups and the median of the loads.
 * @return The verdict.
 */
export async function judgeWithOneRemeasure(
	measure: () => Promise<FirstPaintResult>,
): Promise<FirstPaintVerdict> {
	const first = await measure()
	if (failures(first).length === 0) {
		return { readings: [first], result: first, over: [] }
	}
	const second = await measure()
	const over = failures(second)
	if (over.length === 0) {
		return { readings: [first, second], result: second, over: [] }
	}
	return {
		readings: [first, second],
		result: second,
		over: [
			`over its limit on both readings: first ${summaryLine(first)}`,
			`re-measured ${summaryLine(second)}`,
			...failures(first).map((line) => `first reading: ${line}`),
			...over.map((line) => `re-measured: ${line}`),
		],
	}
}

/** One largest-contentful-paint candidate of a measured load, described. */
export interface LargestPaint {
	/** When the browser painted it, in ms from navigation start. */
	ms: number
	/** The element: tag, the nearest data-testid and its first class. */
	element: string
	/** Its painted box, `width x height` in CSS px. */
	box: string
	/** The length of its text, 0 for an image or an empty box. */
	textLength: number
}

/**
 * In the page: every largest-contentful-paint candidate the library's paint
 * recorder (`window.__cnPerfPaint`) kept for the loaded document, oldest
 * first, so a red first useful content names the element it waited on.
 * Self-contained, because Playwright runs its source in the page.
 *
 * @return The candidates, empty without the recorder.
 */
export function readLargestPaints(): LargestPaint[] {
	const store = (
		window as unknown as {
			__cnPerfPaint?: { lcp: Array<{ t: number; el: Element | null }> }
		}
	).__cnPerfPaint
	const describe = (el: Element | null): string => {
		if (!el) {
			return 'removed'
		}
		const owner = el.closest('[data-testid]')
		const testId = owner ? owner.getAttribute('data-testid') : 'none'
		const firstClass = (el.getAttribute('class') ?? '').split(' ')[0]
		return `${el.tagName.toLowerCase()}${firstClass ? '.' + firstClass : ''} in [data-testid=${testId}]`
	}
	return (store?.lcp ?? []).map((entry) => {
		const box = entry.el ? entry.el.getBoundingClientRect() : null
		return {
			ms: Math.round(entry.t),
			element: describe(entry.el),
			box: box ? `${Math.round(box.width)}x${Math.round(box.height)}` : 'n/a',
			textLength: (entry.el?.textContent ?? '').trim().length,
		}
	})
}

/**
 * One line per candidate, for the log of a red run.
 *
 * @param paints The candidates of one load.
 * @return The lines, prefixed so they are easy to find in a CI log.
 */
export function largestPaintLines(paints: LargestPaint[]): string[] {
	return paints.map(
		(p) =>
			`largest paint candidate ${p.ms} ms: ${p.element} (${p.box}, text ${p.textLength})`,
	)
}
