/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * How the kiosk screen passes from one dashboard to the next
 * (dashboard-kiosk-mode REQ-KIOSK-010): instant, a 400 ms cross-fade, a
 * 500 ms slide to the left, or build, where the widgets fade out one by one
 * in grid order and the next dashboard's widgets fade in the same way. A
 * build never takes longer than 3 s: the stagger shrinks on a dashboard with
 * many widgets. Reduced motion makes every transition instant.
 *
 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-4
 */

/** The transitions a playlist can name. */
export const TRANSITIONS = ['instant', 'fade', 'scroll', 'build']

/** Whole-page cross-fade, in ms. */
export const FADE_MS = 400

/** Slide out to the left and in from the right, in ms. */
export const SCROLL_MS = 500

/** One widget's fade in a build, in ms. */
export const BUILD_WIDGET_MS = 250

/** The pause between two widgets in a build, in ms. */
export const BUILD_STAGGER_MS = 60

/** The longest a transition may take, in ms. */
export const MAX_TRANSITION_MS = 3000

/**
 * Whether the screen's user agent asks for reduced motion.
 *
 * @param {Window} [win] The window to ask.
 * @return {boolean}
 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-4
 */
export function prefersReducedMotion(win = globalThis.window) {
	try {
		return (
			win?.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches === true
		)
	} catch {
		return false
	}
}

/**
 * The delays of a staggered phase: one per widget, `stagger` apart.
 *
 * @param {number} count   Widgets in the phase.
 * @param {number} stagger ms between two widgets.
 * @param {number} offset  ms before the first one starts.
 * @return {number[]} Each widget's start, in ms.
 */
function delays(count, stagger, offset = 0) {
	return Array.from({ length: Math.max(0, count) }, (_, i) =>
		Math.round(offset + i * stagger),
	)
}

/**
 * The plan of a build: the leaving widgets fade out one by one, then the
 * coming ones fade in, at the full stagger or less so it fits 3 s.
 *
 * @param {number} out Widgets that leave.
 * @param {number} inn Widgets that come.
 * @return {{kind: string, durationMs: number, widgetMs: number, outDelays: number[], inDelays: number[]}} The plan.
 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-4
 */
function buildPlan(out, inn) {
	const phases = Number(out > 0) + Number(inn > 0)
	if (phases === 0) {
		return {
			kind: 'build',
			durationMs: 0,
			widgetMs: 0,
			outDelays: [],
			inDelays: [],
		}
	}
	const gaps = Math.max(0, out - 1) + Math.max(0, inn - 1)
	const room = MAX_TRANSITION_MS - phases * BUILD_WIDGET_MS
	const stagger = gaps === 0 ? 0 : Math.min(BUILD_STAGGER_MS, room / gaps)
	const outPhase = phaseLength(out, stagger)
	return {
		kind: 'build',
		durationMs: Math.round(outPhase + phaseLength(inn, stagger)),
		widgetMs: BUILD_WIDGET_MS,
		outDelays: delays(out, stagger),
		inDelays: delays(inn, stagger, outPhase),
	}
}

/**
 * How long one phase of a build takes.
 *
 * @param {number} count   Widgets in the phase.
 * @param {number} stagger ms between two widgets.
 * @return {number} ms from its first start to its last end.
 */
function phaseLength(count, stagger) {
	return count > 0 ? (count - 1) * stagger + BUILD_WIDGET_MS : 0
}

/** The fixed-length transitions, in ms. */
const FIXED_MS = { fade: FADE_MS, scroll: SCROLL_MS }

/**
 * The plan of one switch.
 *
 * `kind` is the transition that runs (instant under reduced motion or for an
 * unknown name), `durationMs` how long the switch takes in total, and for a
 * build `outDelays` / `inDelays` when each outgoing and incoming widget
 * starts its 250 ms fade, in grid order.
 *
 * @param {string}  transition   The playlist's transition.
 * @param {number}  outCount     Widgets on the dashboard that leaves.
 * @param {number}  inCount      Widgets on the dashboard that comes.
 * @param {boolean} reducedMotion Whether the screen asks for reduced motion.
 * @return {{kind: string, durationMs: number, widgetMs: number, outDelays: number[], inDelays: number[]}} The plan.
 * @spec openspec/changes/kiosk-playlist-transitions/tasks.md#task-4
 */
export function transitionPlan(
	transition,
	outCount = 0,
	inCount = 0,
	reducedMotion = false,
) {
	const none = {
		kind: 'instant',
		durationMs: 0,
		widgetMs: 0,
		outDelays: [],
		inDelays: [],
	}
	if (
		reducedMotion
		|| !TRANSITIONS.includes(transition)
		|| transition === 'instant'
	) {
		return none
	}
	if (transition in FIXED_MS) {
		return { ...none, kind: transition, durationMs: FIXED_MS[transition] }
	}
	return buildPlan(Math.max(0, outCount), Math.max(0, inCount))
}
