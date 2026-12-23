/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/widget-subscriptions/specs/widget-subscriptions/spec.md
 */

import { afterEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))

import axios from '@nextcloud/axios'
import { clearTileCounts, resolveTileCount } from '../tileCount.js'
import {
	changeMatches,
	OBJECTS_CHANGED_EVENT,
	subscribeToSources,
} from '../widgetSubscriptions.js'

function change(detail) {
	window.dispatchEvent(new CustomEvent(OBJECTS_CHANGED_EVENT, { detail }))
}
function settle() {
	return new Promise((resolve) => setTimeout(resolve, 0))
}

afterEach(() => {
	clearTileCounts()
	vi.clearAllMocks()
})

describe('changeMatches', () => {
	const tasks = { register: 'tasks', schema: 'nc-task' }

	it('matches the same pair, and a part the change leaves out', () => {
		expect(changeMatches({ register: 'tasks', schema: 'nc-task' }, tasks)).toBe(
			true,
		)
		expect(changeMatches({ register: null, schema: 'nc-task' }, tasks)).toBe(
			true,
		)
		expect(changeMatches({ register: 'tasks', schema: null }, tasks)).toBe(true)
	})

	it('does not match another pair, or a source without a schema', () => {
		expect(changeMatches({ register: 'tasks', schema: 'ticket' }, tasks)).toBe(
			false,
		)
		expect(changeMatches({ register: 'crm', schema: 'nc-task' }, tasks)).toBe(
			false,
		)
		expect(changeMatches({}, { type: 'nc-widget', widgetId: 'mail' })).toBe(
			false,
		)
	})
})

describe('subscribeToSources', () => {
	it('calls the listener for a matching change only, until unsubscribed', async () => {
		const listener = vi.fn()
		const stop = subscribeToSources(
			() => [{ register: 'tasks', schema: 'nc-task' }],
			listener,
		)
		change({ register: 'crm', schema: 'lead', id: '1' })
		change({ register: 'tasks', schema: 'nc-task', id: '2' })
		await settle()
		expect(listener).toHaveBeenCalledTimes(1)
		expect(listener).toHaveBeenCalledWith({
			register: 'tasks',
			schema: 'nc-task',
			id: '2',
		})

		stop()
		change({ register: 'tasks', schema: 'nc-task', id: '3' })
		await settle()
		expect(listener).toHaveBeenCalledTimes(1)
	})

	it('folds a burst of changes into one more read after the running one', async () => {
		let release
		const listener = vi.fn(
			() =>
				new Promise((resolve) => {
					release = resolve
				}),
		)
		const stop = subscribeToSources(
			() => [{ register: 'tasks', schema: 'nc-task' }],
			listener,
		)
		for (const id of ['1', '2', '3']) {
			change({ register: 'tasks', schema: 'nc-task', id })
		}
		await settle()
		expect(listener).toHaveBeenCalledTimes(1)
		release()
		await settle()
		await settle()
		expect(listener).toHaveBeenCalledTimes(2)
		expect(listener).toHaveBeenLastCalledWith({
			register: 'tasks',
			schema: 'nc-task',
			id: '3',
		})
		release()
		stop()
	})

	it('forgets the cached count of the changed pair, so the reread asks the server', async () => {
		axios.get.mockResolvedValue({ data: { total: 3 } })
		const source = {
			type: 'register',
			register: 'tasks',
			schema: 'nc-task',
			filter: {},
		}
		const other = {
			type: 'register',
			register: 'crm',
			schema: 'lead',
			filter: {},
		}
		await resolveTileCount(source, 'noor')
		await resolveTileCount(other, 'noor')
		expect(axios.get).toHaveBeenCalledTimes(2)

		const stop = subscribeToSources(
			() => [source],
			() => {},
		)
		change({ register: 'tasks', schema: 'nc-task', id: '1' })
		await resolveTileCount(source, 'noor')
		await resolveTileCount(other, 'noor')
		expect(axios.get).toHaveBeenCalledTimes(3)
		stop()
	})
})
