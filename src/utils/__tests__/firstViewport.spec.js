/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The widgets on the first screen render in the first pass, with their
 * renderer chunks fetched as soon as the placements are known.
 *
 * @spec openspec/changes/archive/2026-11-27-first-viewport-widgets/specs/widgets/spec.md#requirement-the-widgets-on-the-first-screen-render-in-the-first-pass-req-wdg-047
 */

import { describe, expect, it, vi } from 'vitest'
import {
	GRID_ROW_PITCH,
	inFirstReach,
	inFirstViewport,
	preloadFirstLoadRenderers,
	preloadFirstViewportRenderers,
} from '../firstViewport.js'

describe('inFirstViewport', () => {
	it('is true for a placement whose top row starts on the first screen', () => {
		expect(inFirstViewport({ gridY: 0 }, 1000)).toBe(true)
		expect(inFirstViewport({ gridY: 14 }, 1000)).toBe(true)
		expect(
			inFirstViewport({ gridY: Math.ceil(1000 / GRID_ROW_PITCH) }, 1000),
		).toBe(false)
	})

	it('is false without a row', () => {
		expect(inFirstViewport({}, 1000)).toBe(false)
		expect(inFirstViewport(null, 1000)).toBe(false)
		expect(inFirstViewport({ gridY: 'x' }, 1000)).toBe(false)
	})

	it('reads the window height by default', () => {
		expect(inFirstViewport({ gridY: 0 })).toBe(window.innerHeight > 0)
	})
})

// @spec openspec/changes/archive/2026-12-16-widgets-within-reach-mount-at-once/tasks.md#task-1
describe('inFirstReach', () => {
	it('is true for a placement whose top row starts within two screen heights', () => {
		expect(inFirstReach({ gridY: 0 }, 1000)).toBe(true)
		expect(inFirstReach({ gridY: 20 }, 1000)).toBe(true)
		expect(
			inFirstReach({ gridY: Math.ceil(2000 / GRID_ROW_PITCH) - 1 }, 1000),
		).toBe(true)
		expect(inFirstReach({ gridY: Math.ceil(2000 / GRID_ROW_PITCH) }, 1000)).toBe(
			false,
		)
	})

	it('is false without a row', () => {
		expect(inFirstReach({}, 1000)).toBe(false)
		expect(inFirstReach(null, 1000)).toBe(false)
		expect(inFirstReach({ gridY: 'x' }, 1000)).toBe(false)
	})
})

describe('preloadFirstViewportRenderers', () => {
	// @spec openspec/changes/archive/2026-12-16-widgets-within-reach-mount-at-once/tasks.md#task-1
	it('also starts the renderer of a widget one screen below, within the observer reach', () => {
		const near = vi.fn(() => Promise.resolve({}))
		const far = vi.fn(() => Promise.resolve({}))
		const entries = {
			calendar: { renderer: { __cnLazy: { load: near } } },
			chart: { renderer: { __cnLazy: { load: far } } },
		}
		const placements = [
			{ widgetId: 'calendar', gridY: 20 },
			{ widgetId: 'chart', gridY: 40 },
		]
		expect(
			preloadFirstViewportRenderers(
				placements,
				(type) => entries[type] || null,
				1000,
			),
		).toBe(1)
		expect(near).toHaveBeenCalledTimes(1)
		expect(far).not.toHaveBeenCalled()
	})

	it('starts each first-screen renderer once and leaves the rest', () => {
		const tile = vi.fn()
		const files = vi.fn()
		const below = vi.fn()
		const entries = {
			tile: { renderer: { __cnLazy: { load: tile } } },
			files: { renderer: { __cnLazy: { load: files } } },
			chart: { renderer: { __cnLazy: { load: below } } },
			plain: { renderer: {} },
		}
		const started = preloadFirstViewportRenderers(
			[
				{ widgetId: 'tile', gridY: 0 },
				{ widgetId: 'tile', gridY: 2 },
				{ widgetId: 'files', gridY: 3 },
				{ widgetId: 'plain', gridY: 0 },
				{ widgetId: 'unknown', gridY: 0 },
				{ widgetId: 'chart', gridY: 40 },
			],
			(type) => entries[type] || null,
			1000,
		)
		expect(started).toBe(2)
		expect(tile).toHaveBeenCalledTimes(1)
		expect(files).toHaveBeenCalledTimes(1)
		expect(below).not.toHaveBeenCalled()
	})

	it('takes no placements', () => {
		expect(preloadFirstViewportRenderers(undefined, () => null, 1000)).toBe(0)
	})
})

describe('preloadFirstLoadRenderers', () => {
	it('starts the first-screen renderers of the dashboard the page carries', () => {
		const title = vi.fn()
		const entries = { title: { renderer: { __cnLazy: { load: title } } } }
		const firstLoad = {
			visible: [],
			active: { placements: [{ widgetId: 'title', gridY: 0 }] },
		}
		expect(
			preloadFirstLoadRenderers(
				firstLoad,
				(type) => entries[type] || null,
				1000,
			),
		).toBe(1)
		expect(title).toHaveBeenCalledTimes(1)
	})

	it('starts nothing without a carried dashboard', () => {
		expect(preloadFirstLoadRenderers(null, () => null, 1000)).toBe(0)
		expect(
			preloadFirstLoadRenderers(
				{ visible: [], active: null },
				() => null,
				1000,
			),
		).toBe(0)
		expect(
			preloadFirstLoadRenderers({ visible: [], active: {} }, () => null, 1000),
		).toBe(0)
	})
})
