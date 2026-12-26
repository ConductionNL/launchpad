/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The transition scheduler of the kiosk screen (dashboard-kiosk-mode
 * REQ-KIOSK-010): fade 400 ms, scroll 500 ms, build staggered 60 ms with
 * 250 ms per widget under a 3 s cap, and instant under reduced motion.
 *
 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-4
 */

import { describe, expect, it } from 'vitest'
import {
	BUILD_STAGGER_MS,
	BUILD_WIDGET_MS,
	MAX_TRANSITION_MS,
	prefersReducedMotion,
	transitionPlan,
} from '../kioskTransition.js'

describe('transitionPlan', () => {
	it('fades over 400 ms and scrolls over 500 ms', () => {
		expect(transitionPlan('fade', 6, 4)).toMatchObject({
			kind: 'fade',
			durationMs: 400,
		})
		expect(transitionPlan('scroll', 6, 4)).toMatchObject({
			kind: 'scroll',
			durationMs: 500,
		})
	})

	it('instant, an unknown name and reduced motion switch in one frame', () => {
		for (const plan of [
			transitionPlan('instant', 6, 4),
			transitionPlan('wipe', 6, 4),
			transitionPlan(undefined, 6, 4),
			transitionPlan('fade', 6, 4, true),
			transitionPlan('scroll', 6, 4, true),
			transitionPlan('build', 6, 4, true),
		]) {
			expect(plan).toEqual({
				kind: 'instant',
				durationMs: 0,
				widgetMs: 0,
				outDelays: [],
				inDelays: [],
			})
		}
	})

	it('builds six widgets out 60 ms apart in grid order, then four in, under 3 s', () => {
		const plan = transitionPlan('build', 6, 4)
		expect(plan.kind).toBe('build')
		expect(plan.widgetMs).toBe(BUILD_WIDGET_MS)
		expect(plan.outDelays).toEqual([0, 60, 120, 180, 240, 300])
		// The last outgoing widget is gone at 300 + 250 ms; the next start then.
		expect(plan.inDelays).toEqual([550, 610, 670, 730])
		expect(plan.durationMs).toBe(730 + 250)
		expect(plan.durationMs).toBeLessThan(MAX_TRANSITION_MS)
	})

	it('shrinks the stagger so a build of many widgets still takes at most 3 s', () => {
		const plan = transitionPlan('build', 40, 40)
		expect(plan.durationMs).toBeLessThanOrEqual(MAX_TRANSITION_MS)
		expect(plan.durationMs).toBeGreaterThan(MAX_TRANSITION_MS - 5)
		const gap = plan.outDelays[1] - plan.outDelays[0]
		expect(gap).toBeLessThan(BUILD_STAGGER_MS)
		expect(gap).toBeGreaterThan(0)
		expect(plan.inDelays[0]).toBeGreaterThan(plan.outDelays.at(-1))
	})

	it('builds a single widget or an empty side without a stagger', () => {
		expect(transitionPlan('build', 1, 1)).toMatchObject({
			durationMs: 500,
			outDelays: [0],
			inDelays: [250],
		})
		expect(transitionPlan('build', 0, 2)).toMatchObject({
			durationMs: 310,
			outDelays: [],
			inDelays: [0, 60],
		})
		expect(transitionPlan('build', 0, 0)).toMatchObject({
			kind: 'build',
			durationMs: 0,
		})
	})
})

describe('prefersReducedMotion', () => {
	it('asks the window, and says no when it cannot', () => {
		expect(
			prefersReducedMotion({
				matchMedia: (q) => ({
					matches: q === '(prefers-reduced-motion: reduce)',
				}),
			}),
		).toBe(true)
		expect(
			prefersReducedMotion({ matchMedia: () => ({ matches: false }) }),
		).toBe(false)
		expect(prefersReducedMotion({})).toBe(false)
		expect(
			prefersReducedMotion({
				matchMedia: () => {
					throw new Error('no')
				},
			}),
		).toBe(false)
		expect(prefersReducedMotion(undefined)).toBe(false)
	})
})
