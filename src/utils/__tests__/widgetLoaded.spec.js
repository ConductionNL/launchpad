/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Which renderers the card waits for (first-paint-skeleton REQ-FPS-004).
 *
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-each-widget-fills-its-own-frame-when-its-data-arrives-req-fps-004
 */

import { describe, expect, it, vi } from 'vitest'
import { rendererEmitsLoaded, settleWhenRendered } from '../widgetLoaded.js'

describe('rendererEmitsLoaded', () => {
	it('is true for a renderer that declares loaded, as a list or an object', () => {
		expect(rendererEmitsLoaded({ emits: ['status', 'loaded'] })).toBe(true)
		expect(rendererEmitsLoaded({ emits: { loaded: null } })).toBe(true)
		expect(rendererEmitsLoaded({ options: { emits: ['loaded'] } })).toBe(true)
	})

	it('is false for a renderer without it, or without a renderer', () => {
		expect(rendererEmitsLoaded({ emits: ['status'] })).toBe(false)
		expect(rendererEmitsLoaded({ emits: { status: null } })).toBe(false)
		expect(rendererEmitsLoaded({})).toBe(false)
		expect(rendererEmitsLoaded(null)).toBe(false)
		expect(rendererEmitsLoaded(undefined)).toBe(false)
	})
	it('follows mixins and extends, where the library renderers declare it (widgetLoaded mixin)', () => {
		const widgetLoaded = { emits: ['loaded'] }
		expect(
			rendererEmitsLoaded({
				name: 'CnStatWidget',
				mixins: [widgetLoaded, { emits: ['link'] }],
			}),
		).toBe(true)
		expect(
			rendererEmitsLoaded({
				name: 'Deep',
				mixins: [{ mixins: [widgetLoaded] }],
			}),
		).toBe(true)
		expect(
			rendererEmitsLoaded({
				name: 'Child',
				extends: { mixins: [widgetLoaded] },
			}),
		).toBe(true)
		expect(
			rendererEmitsLoaded({ name: 'Plain', mixins: [{ emits: ['data'] }] }),
		).toBe(false)
	})

	it('stops on a mixin cycle', () => {
		const a = { mixins: [] }
		a.mixins.push(a)
		expect(rendererEmitsLoaded(a)).toBe(false)
	})
})

/**
 * A renderer loaded on demand, as nextcloud-vue's lazyComponent shapes it.
 *
 * @param {object|null} real What its chunk gives (null: the chunk failed).
 * @param {boolean} [resolvedAlready] Whether the chunk is there already.
 * @return {{component: object, load: Function}}
 */
function lazyRenderer(real, resolvedAlready = false) {
	const resolved = { value: resolvedAlready ? real : null }
	const load = vi.fn(() => {
		resolved.value = real
		return Promise.resolve(real)
	})
	return { component: { name: 'LazyX', __cnLazy: { resolved, load } }, load }
}

describe('settleWhenRendered (REQ-FPS-004)', () => {
	const now = (cb) => cb()

	it('settles a plain renderer after its render, and waits for one that declares loaded', async () => {
		const settle = vi.fn()
		await settleWhenRendered({ name: 'Plain' }, settle, now)
		expect(settle).toHaveBeenCalledTimes(1)

		const waits = vi.fn()
		await settleWhenRendered({ name: 'Fetching', emits: ['loaded'] }, waits, now)
		expect(waits).not.toHaveBeenCalled()
	})

	it('keeps a lazy renderer waiting until its chunk is there, then settles after the real render', async () => {
		const settle = vi.fn()
		const ticks = []
		const { component, load } = lazyRenderer({ name: 'Tile' })
		const done = settleWhenRendered(component, settle, (cb) => ticks.push(cb))
		expect(load).toHaveBeenCalledTimes(1)
		expect(settle).not.toHaveBeenCalled()
		await done
		expect(settle).not.toHaveBeenCalled()
		ticks.forEach((cb) => cb())
		expect(settle).toHaveBeenCalledTimes(1)
	})

	it('settles a lazy renderer whose chunk came with the first screen after this render, without loading again', async () => {
		const settle = vi.fn()
		const { component, load } = lazyRenderer({ name: 'Tile' }, true)
		await settleWhenRendered(component, settle, now)
		expect(load).not.toHaveBeenCalled()
		expect(settle).toHaveBeenCalledTimes(1)
	})

	it('waits for a lazy renderer that declares loaded, already there or not', async () => {
		const settle = vi.fn()
		await settleWhenRendered(
			lazyRenderer({ emits: ['loaded'] }).component,
			settle,
			now,
		)
		await settleWhenRendered(
			lazyRenderer({ emits: ['loaded'] }, true).component,
			settle,
			now,
		)
		expect(settle).not.toHaveBeenCalled()
	})

	it('counts a chunk that fails to load as settled', async () => {
		const settle = vi.fn()
		await settleWhenRendered(lazyRenderer(null).component, settle, now)
		expect(settle).toHaveBeenCalledTimes(1)

		const rejected = vi.fn()
		const component = {
			__cnLazy: {
				resolved: { value: null },
				load: () => Promise.reject(new Error('404')),
			},
		}
		await settleWhenRendered(component, rejected, now)
		expect(rejected).toHaveBeenCalledTimes(1)
	})
})
