/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Profiling aid, not a gate: a sampled CPU profile of one warm Workspace load,
 * the same load the page budget (ADR-124) measures. Prints the main-thread
 * cost per script and per function, and a 100 ms timeline, as `PROFILE` lines
 * in the job log, and attaches the raw .cpuprofile. Never fails on timing.
 */

import { measureLoad } from '@conduction/nextcloud-vue/testing/performance'
import { seedFirstVisitOverlaysSeen } from '@conduction/nextcloud-vue/testing/playwright'
import { test } from '@playwright/test'

interface ProfileNode {
	id: number
	callFrame: { functionName: string, url: string, lineNumber: number, columnNumber: number }
}

interface CpuProfile {
	nodes: ProfileNode[]
	startTime: number
	endTime: number
	samples: number[]
	timeDeltas: number[]
}

/**
 * A short label for a call frame: script file, line:column and name.
 *
 * @param frame The call frame.
 * @return The label.
 */
function label(frame: ProfileNode['callFrame']): string {
	const file = frame.url ? frame.url.replace(/^.*\//, '').replace(/\?.*$/, '') : ''
	return `${file}:${frame.lineNumber + 1}:${frame.columnNumber + 1} ${frame.functionName || '(anonymous)'}`
}

/**
 * Top entries of a cost map, largest first.
 *
 * @param map Label to microseconds.
 * @param count How many.
 * @return [label, ms] pairs.
 */
function top(map: Map<string, number>, count: number): Array<[string, number]> {
	return [...map.entries()].sort((a, b) => b[1] - a[1]).slice(0, count).map(([k, v]) => [k, Math.round(v / 100) / 10])
}

test('workspace mount profile (diagnostic)', async ({ page }, testInfo) => {
	test.setTimeout(240_000)
	const path = '/index.php/apps/launchpad/'
	await seedFirstVisitOverlaysSeen(page as unknown as Parameters<typeof seedFirstVisitOverlaysSeen>[0], 'launchpad').catch(() => {})
	for (let i = 0; i < 3; i++) {
		const warm = await measureLoad(page, path, { timeoutMs: 30_000 })
		console.log(`PROFILE warm-up ${i + 1}: usable ${warm.usableMs} ms, first content ${warm.firstContentMs} ms`)
	}

	const cdp = await page.context().newCDPSession(page)
	// Who requests the lazily loaded core chunks (e.g. /dist/7883-7883.js at DOMContentLoaded): print each one's initiator stack.
	await cdp.send('Network.enable')
	cdp.on('Network.requestWillBeSent', (event: { request: { url: string }, initiator: { type: string, url?: string, lineNumber?: number, stack?: { callFrames: Array<{ functionName: string, url: string, lineNumber: number, columnNumber: number }>, parent?: unknown } } }) => {
		const url = event.request.url
		if (!/\/dist\/\d+-\d+\.js|\.chunk\.mjs|launchpad-\d+\.js/.test(url)) {
			return
		}
		const frames = (event.initiator.stack?.callFrames ?? []).slice(0, 12)
			.map((f) => `${f.functionName || '(anon)'}@${f.url.split('/').slice(-1)[0].split('?')[0]}:${f.lineNumber + 1}:${f.columnNumber + 1}`)
		console.log(`PROFILE initiator ${url.split('?')[0].slice(-70)} <- ${event.initiator.type} ${(event.initiator.url ?? '').split('?')[0].slice(-60)} ${frames.join(' < ')}`)
	})
	await cdp.send('Profiler.enable')
	await cdp.send('Profiler.setSamplingInterval', { interval: 250 })
	await cdp.send('Profiler.start')
	const load = await measureLoad(page, path, { timeoutMs: 30_000 })
	const pageNowMs = await page.evaluate(() => performance.now())
	const { profile } = await cdp.send('Profiler.stop') as unknown as { profile: CpuProfile }

	const byId = new Map(profile.nodes.map((n) => [n.id, n]))
	const byFunction = new Map<string, number>()
	const byScript = new Map<string, number>()
	const buckets = new Map<number, Map<string, number>>()
	// Sample times on the page clock: the profile ended (about) when pageNowMs was read.
	let t = profile.startTime
	const offsetUs = pageNowMs * 1000 - profile.endTime
	for (let i = 0; i < profile.samples.length; i++) {
		t += profile.timeDeltas[i]
		const delta = profile.timeDeltas[i + 1] ?? 0
		const node = byId.get(profile.samples[i])
		if (!node || node.callFrame.functionName === '(idle)') {
			continue
		}
		const fn = label(node.callFrame)
		const script = node.callFrame.url ? node.callFrame.url.replace(/^https?:\/\/[^/]+/, '').replace(/\?.*$/, '') : `(${node.callFrame.functionName})`
		byFunction.set(fn, (byFunction.get(fn) ?? 0) + delta)
		byScript.set(script, (byScript.get(script) ?? 0) + delta)
		const bucket = Math.floor((t + offsetUs) / 100_000) * 100
		const inBucket = buckets.get(bucket) ?? new Map<string, number>()
		inBucket.set(script, (inBucket.get(script) ?? 0) + delta)
		buckets.set(bucket, inBucket)
	}

	console.log(`PROFILE load: usable ${load.usableMs} ms, first content ${load.firstContentMs} ms, fcp ${load.fcpMs} ms`)
	for (const [k, v] of top(byScript, 25)) {
		console.log(`PROFILE script ${String(v).padStart(7)} ms  ${k}`)
	}
	for (const [k, v] of top(byFunction, 60)) {
		console.log(`PROFILE fn ${String(v).padStart(7)} ms  ${k}`)
	}
	for (const bucket of [...buckets.keys()].sort((a, b) => a - b)) {
		const inBucket = buckets.get(bucket)!
		const busy = Math.round([...inBucket.values()].reduce((a, b) => a + b, 0) / 1000)
		const lead = top(inBucket, 3).map(([k, v]) => `${k.replace(/^.*\//, '')} ${v}`).join(', ')
		console.log(`PROFILE t=${String(bucket).padStart(5)} busy ${String(busy).padStart(3)} ms  ${lead}`)
	}

	const timing = await page.evaluate(() => {
		const nav = performance.getEntriesByType('navigation')[0] as PerformanceNavigationTiming | undefined
		return {
			nav: nav ? { responseStart: Math.round(nav.responseStart), responseEnd: Math.round(nav.responseEnd), domInteractive: Math.round(nav.domInteractive), domContentLoaded: Math.round(nav.domContentLoadedEventEnd), load: Math.round(nav.loadEventEnd) } : null,
			resources: performance.getEntriesByType('resource').map((r) => {
				const res = r as PerformanceResourceTiming
				return { name: res.name.replace(/^https?:\/\/[^/]+/, ''), type: res.initiatorType, start: Math.round(res.startTime), end: Math.round(res.responseEnd), bytes: res.transferSize, body: res.decodedBodySize }
			}),
		}
	})
	console.log(`PROFILE nav ${JSON.stringify(timing.nav)}`)
	for (const r of timing.resources) {
		if (r.type === 'script' || r.type === 'fetch' || r.type === 'xmlhttprequest' || r.type === 'link') {
			console.log(`PROFILE res ${String(r.start).padStart(5)}-${String(r.end).padStart(5)} ${r.type.padEnd(14)} ${String(r.body).padStart(8)} ${r.name.slice(0, 140)}`)
		}
	}

	await testInfo.attach('workspace.cpuprofile', { body: JSON.stringify(profile), contentType: 'application/json' })
	await testInfo.attach('workspace-timing.json', { body: JSON.stringify({ load: { ...load, requests: undefined }, timing }, null, 2), contentType: 'application/json' })
})
