/**
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest unit tests for `widgetBridge.pollForCallback` covering REQ-LWB-005
 * and REQ-LWB-006: synchronous resolution when the callback is already
 * registered, mid-poll registration upgrade, full timeout, and abort
 * cancellation.
 *
 * Tests run on the singleton instance — each test resets the
 * `widgetCallbacks` map to keep them deterministic in arbitrary order.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { widgetBridge } from '../widgetBridge.js'

beforeEach(() => {
	vi.useFakeTimers()
	widgetBridge.widgetCallbacks.clear()
})

afterEach(() => {
	vi.useRealTimers()
	widgetBridge.widgetCallbacks.clear()
})

describe('WidgetBridge.pollForCallback', () => {
	it('REQ-LWB-005: resolves true when callback registers mid-poll', async () => {
		const promise = widgetBridge.pollForCallback('notes', {
			intervalMs: 200,
			maxRetries: 15,
		})

		// First synchronous check has already run and returned false; advance
		// 600 ms then register, then run another tick so the next interval
		// fires and detects the registration.
		await vi.advanceTimersByTimeAsync(600)
		widgetBridge.widgetCallbacks.set('notes', () => {})
		await vi.advanceTimersByTimeAsync(200)

		await expect(promise).resolves.toBe(true)
	})

	it('REQ-LWB-005: resolves false after timeout when nothing registers', async () => {
		const promise = widgetBridge.pollForCallback('fictional_widget', {
			intervalMs: 200,
			maxRetries: 15,
		})

		// 15 ticks * 200 ms = 3 s.
		await vi.advanceTimersByTimeAsync(3000)

		await expect(promise).resolves.toBe(false)
	})

	it('REQ-LWB-005: aborts immediately when the signal fires', async () => {
		const controller = new AbortController()
		const promise = widgetBridge.pollForCallback('notes', {
			signal: controller.signal,
		})

		controller.abort()

		await expect(promise).resolves.toBe(false)
	})

	it('REQ-LWB-005: aborts before scheduling when signal is already aborted', async () => {
		const controller = new AbortController()
		controller.abort()

		await expect(
			widgetBridge.pollForCallback('notes', { signal: controller.signal }),
		).resolves.toBe(false)
	})

	it('REQ-LWB-006: synchronously resolves true when callback already registered', async () => {
		widgetBridge.widgetCallbacks.set('notes', () => {})

		// No timer advancement needed — first check is synchronous.
		await expect(widgetBridge.pollForCallback('notes')).resolves.toBe(true)
	})

	it('REQ-LWB-006: pollForCallback uses hasWidgetCallback as single source of truth', async () => {
		const spy = vi.spyOn(widgetBridge, 'hasWidgetCallback')
		widgetBridge.widgetCallbacks.set('notes', () => {})

		await widgetBridge.pollForCallback('notes')

		expect(spy).toHaveBeenCalledWith('notes')
		spy.mockRestore()
	})
})

describe('WidgetBridge OCA.Dashboard exposure (CnNcWidgetWidget contract)', () => {
	it('exposes the captured callback on OCA.Dashboard.callbacks + widgets + getWidget', () => {
		const cb = () => {}
		window.OCA.Dashboard.register('deals', cb)
		expect(window.OCA.Dashboard.callbacks.deals).toBe(cb)
		expect(window.OCA.Dashboard.widgets.deals.callback).toBe(cb)
		expect(window.OCA.Dashboard.getWidget('deals').callback).toBe(cb)
	})

	it('setWidgetMetadata merges title/icon without clobbering the callback', () => {
		const cb = () => {}
		window.OCA.Dashboard.register('leads', cb)
		widgetBridge.setWidgetMetadata([
			{ id: 'leads', title: 'My Leads', iconUrl: '/x.svg' },
		])
		const meta = window.OCA.Dashboard.getWidget('leads')
		expect(meta.title).toBe('My Leads')
		expect(meta.iconUrl).toBe('/x.svg')
		expect(meta.callback).toBe(cb)
	})

	it('setWidgetMetadata passes on the items API versions a widget serves', () => {
		widgetBridge.setWidgetMetadata([
			{
				id: 'recommendations',
				title: 'Recommended files',
				itemApiVersions: [1],
			},
			{ id: 'tasks', title: 'Tasks', itemApiVersions: [] },
			{ id: 'notes', title: 'Notes' },
		])
		expect(
			window.OCA.Dashboard.getWidget('recommendations').itemApiVersions,
		).toEqual([1])
		expect(window.OCA.Dashboard.getWidget('tasks').itemApiVersions).toEqual([])
		expect('itemApiVersions' in window.OCA.Dashboard.getWidget('notes')).toBe(
			false,
		)
	})

	it('setWidgetMetadata passes on a widget\'s buttons, such as its "more" link', () => {
		const more = {
			type: 'more',
			text: 'More favorites',
			link: '/apps/files/favorites',
		}
		widgetBridge.setWidgetMetadata([
			{ id: 'favorites', title: 'Favorite files', buttons: [more] },
			{ id: 'notes', title: 'Notes' },
		])
		expect(window.OCA.Dashboard.getWidget('favorites').buttons).toEqual([more])
		expect('buttons' in window.OCA.Dashboard.getWidget('notes')).toBe(false)
	})

	it('setWidgetMetadata tolerates non-array input', () => {
		expect(() => widgetBridge.setWidgetMetadata(null)).not.toThrow()
	})
})

describe('WidgetBridge mounting clears the container without HTML injection', () => {
	it('removes the previous content before calling a dashboard widget callback', () => {
		const container = document.createElement('div')
		container.appendChild(document.createElement('span'))
		const seen = []
		widgetBridge.widgetCallbacks.set('notes', (el) =>
			seen.push(el.childNodes.length),
		)

		widgetBridge.mountWidget('notes', container, {})

		expect(seen).toEqual([0])
	})

	it('removes the previous content before calling a status widget callback', () => {
		const container = document.createElement('div')
		container.appendChild(document.createElement('span'))
		const seen = []
		widgetBridge.statusCallbacks.set('weather', (el) =>
			seen.push(el.childNodes.length),
		)

		widgetBridge.mountStatusWidget('weather', container)

		expect(seen).toEqual([0])
		widgetBridge.statusCallbacks.delete('weather')
	})
})

describe('WidgetBridge absent widgets (absent-widget-asks-no-items)', () => {
	afterEach(() => {
		widgetBridge.setWidgetMetadata([], { complete: false })
		delete window.OCA.Dashboard.widgets['mail-unread']
		delete window.OCA.Dashboard.widgets.notes
	})

	it('answers an id outside a complete catalogue as serving no items API', () => {
		widgetBridge.setWidgetMetadata(
			[
				{
					id: 'recommendations',
					title: 'Recommended files',
					itemApiVersions: [1],
				},
			],
			{ complete: true },
		)
		expect(window.OCA.Dashboard.getWidget('mail-unread')).toEqual({
			id: 'mail-unread',
			itemApiVersions: [],
			registered: false,
		})
		expect(window.OCA.Dashboard.getWidget('recommendations')).toMatchObject({
			id: 'recommendations',
			itemApiVersions: [1],
		})
	})

	it('answers null for an unknown id when a role allow-list narrows the catalogue', () => {
		widgetBridge.setWidgetMetadata([{ id: 'recommendations' }], {
			complete: false,
		})
		expect(window.OCA.Dashboard.getWidget('mail-unread')).toBeNull()
	})

	it('answers null for an unknown id when the catalogue is empty', () => {
		widgetBridge.setWidgetMetadata([], { complete: true })
		expect(window.OCA.Dashboard.getWidget('mail-unread')).toBeNull()
	})

	it('keeps a widget registered by callback over the absent answer', () => {
		widgetBridge.setWidgetMetadata([{ id: 'recommendations' }], {
			complete: true,
		})
		const callback = () => {}
		window.OCA.Dashboard.register('notes', callback)
		expect(window.OCA.Dashboard.getWidget('notes')).toMatchObject({
			id: 'notes',
			callback,
		})
	})
})
