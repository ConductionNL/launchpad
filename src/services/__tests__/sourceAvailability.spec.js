/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * sourceAvailability (admin-templates REQ-TMPL-022): which placements may
 * hide when their register/schema is absent, and the once-per-page probe
 * that tells "not here" (404) apart from "could not tell" (any other failure).
 */

import axios from '@nextcloud/axios'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import {
	hidesWhenUnavailable,
	isSourceAvailable,
	LIST_READ_FALLBACK_MS,
	listReadKey,
	observeListReads,
	probeFirstLoadSources,
	readsOnFirstScreen,
	resetSourceAvailability,
	sourceKey,
} from '../sourceAvailability.js'

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (path, params = {}) =>
		'/index.php' + path.replace(/\{(\w+)\}/g, (_m, k) => String(params[k])),
}))

beforeEach(() => {
	axios.get.mockReset()
	resetSourceAvailability()
})

describe('sourceKey', () => {
	it('reads an object-list source at the top of its content', () => {
		expect(sourceKey({ register: 'dossiq', schema: 'case' })).toBe('dossiq/case')
	})

	it('reads a stat widget source under `source`', () => {
		expect(sourceKey({ source: { register: 'pipelinq', schema: 'lead' } })).toBe('pipelinq/lead')
	})

	it('prefers a top-level register over `source`', () => {
		expect(sourceKey({ register: 'a', schema: 'b', source: { register: 'c', schema: 'd' } })).toBe('a/b')
	})

	it('is empty when either half or the content is missing', () => {
		expect(sourceKey({ register: 'a' })).toBe('')
		expect(sourceKey({ source: { schema: 'b' } })).toBe('')
		expect(sourceKey(null)).toBe('')
		expect(sourceKey(undefined)).toBe('')
	})
})

describe('hidesWhenUnavailable', () => {
	const content = { register: 'r', schema: 's', hideWhenUnavailable: true }

	it('is true for an object-list or stat that asks to hide and names a source', () => {
		expect(hidesWhenUnavailable({ widgetId: 'object-list', content })).toBe(true)
		expect(hidesWhenUnavailable({ widgetId: 'stat', content: { source: { register: 'r', schema: 's' }, hideWhenUnavailable: true } })).toBe(true)
	})

	it('is false for another widget type', () => {
		expect(hidesWhenUnavailable({ widgetId: 'news', content })).toBe(false)
	})

	it('is false unless the flag is exactly true', () => {
		expect(hidesWhenUnavailable({ widgetId: 'object-list', content: { ...content, hideWhenUnavailable: 'yes' } })).toBe(false)
		expect(hidesWhenUnavailable({ widgetId: 'object-list', content: { register: 'r', schema: 's' } })).toBe(false)
	})

	it('is false without content, a source, or a placement', () => {
		expect(hidesWhenUnavailable({ widgetId: 'object-list' })).toBe(false)
		expect(hidesWhenUnavailable({ widgetId: 'object-list', content: { hideWhenUnavailable: true } })).toBe(false)
		expect(hidesWhenUnavailable(null)).toBe(false)
	})
})

describe('isSourceAvailable', () => {
	it('asks OpenRegister for one object and answers true', async () => {
		axios.get.mockResolvedValue({ data: {} })

		await expect(isSourceAvailable('dossiq', 'case')).resolves.toBe(true)
		expect(axios.get).toHaveBeenCalledWith(
			'/index.php/apps/openregister/api/objects/dossiq/case',
			{ params: { _limit: 1 } },
		)
	})

	it('answers false only for a 404', async () => {
		axios.get.mockRejectedValue({ response: { status: 404 } })

		await expect(isSourceAvailable('gone', 'x')).resolves.toBe(false)
	})

	it.each([
		['a 403', { response: { status: 403 } }],
		['a 500', { response: { status: 500 } }],
		['no response', new Error('Network Error')],
		['nothing', undefined],
	])('answers null for %s', async (_label, error) => {
		axios.get.mockRejectedValue(error)

		await expect(isSourceAvailable('r', 's')).resolves.toBeNull()
	})

	it('asks once per source and shares the answer until reset', async () => {
		axios.get.mockResolvedValue({ data: {} })

		await Promise.all([isSourceAvailable('r', 's'), isSourceAvailable('r', 's')])
		await isSourceAvailable('r', 'other')
		expect(axios.get).toHaveBeenCalledTimes(2)

		resetSourceAvailability()
		await isSourceAvailable('r', 's')
		expect(axios.get).toHaveBeenCalledTimes(3)
	})
})

describe('probeFirstLoadSources', () => {
	const list = (register, schema, extra = {}) => ({ widgetId: 'object-list', content: { register, schema, hideWhenUnavailable: true, ...extra } })

	it('asks once per hideable source of the carried dashboard, at boot', async () => {
		axios.get.mockResolvedValue({ data: {} })
		const asked = probeFirstLoadSources({
			active: {
				placements: [
					list('dossiq', 'case'),
					list('dossiq', 'case', { _limit: 4 }),
					{ widgetId: 'stat', content: { source: { register: 'pipelinq', schema: 'ticket' }, hideWhenUnavailable: true } },
					{ widgetId: 'object-list', content: { register: 'x', schema: 'y' } },
					{ widgetId: 'news', content: {} },
				],
			},
		})
		expect(asked).toBe(2)
		expect(axios.get).toHaveBeenCalledTimes(2)
		expect(axios.get.mock.calls.map(([url]) => url)).toEqual([
			'/index.php/apps/openregister/api/objects/dossiq/case',
			'/index.php/apps/openregister/api/objects/pipelinq/ticket',
		])
		// Each leaves at once, outside nextcloud-vue's timer-flushed read batch.
		expect(axios.get.mock.calls.every(([, config]) => config.cnObjectReadBatch === false && config.params._limit === 1)).toBe(true)
	})

	it('shares its answer with the view, which asks no second time', async () => {
		axios.get.mockRejectedValue({ response: { status: 404 } })
		probeFirstLoadSources({ active: { placements: [list('gone', 'x')] } })
		await expect(isSourceAvailable('gone', 'x')).resolves.toBe(false)
		expect(axios.get).toHaveBeenCalledTimes(1)
	})

	it('asks nothing for a source the page answered as not here', async () => {
		axios.get.mockResolvedValue({ data: {} })
		const asked = probeFirstLoadSources({
			active: { placements: [list('decidiq', 'decision'), list('dossiq', 'case')] },
			sourceAnswers: { 'decidiq/decision': false },
		})
		expect(asked).toBe(1)
		expect(axios.get.mock.calls.map(([url]) => url)).toEqual([
			'/index.php/apps/openregister/api/objects/dossiq/case',
		])
		await expect(isSourceAvailable('decidiq', 'decision')).resolves.toBe(false)
		await expect(isSourceAvailable('dossiq', 'case')).resolves.toBe(true)
		expect(axios.get).toHaveBeenCalledTimes(1)
	})

	it('still asks a source the page answered with anything but false', () => {
		axios.get.mockResolvedValue({ data: {} })
		probeFirstLoadSources({
			active: { placements: [list('dossiq', 'case')] },
			sourceAnswers: { 'dossiq/case': true },
		})
		expect(axios.get).toHaveBeenCalledTimes(1)
	})

	it('asks nothing without a carried dashboard', () => {
		expect(probeFirstLoadSources(null)).toBe(0)
		expect(probeFirstLoadSources({ active: null })).toBe(0)
		expect(probeFirstLoadSources({ active: { placements: 'no' } })).toBe(0)
		expect(axios.get).not.toHaveBeenCalled()
	})

	it('leaves the view\'s own question in the read batch', async () => {
		axios.get.mockResolvedValue({ data: {} })
		await isSourceAvailable('dossiq', 'case')
		expect(axios.get.mock.calls[0][1]).toEqual({ params: { _limit: 1 } })
	})
})

describe('a first-screen list answers its source question with its own read (REQ-TMPL-022d)', () => {
	const onScreen = (register, schema, extra = {}) => ({ widgetId: 'object-list', gridY: 0, content: { register, schema, hideWhenUnavailable: true, ...extra } })
	const fakeClient = () => {
		const client = { interceptors: { request: { use: (fn) => { client.onRequest = fn } }, response: { use: (ok, fail) => { client.onOk = ok; client.onFail = fail } } } }
		return client
	}
	const read = (url) => ({ method: 'get', url, params: { _limit: 4 } })

	it('asks no question for a list on the first screen; its read answers', async () => {
		const client = fakeClient()
		observeListReads(client)
		const asked = probeFirstLoadSources({ active: { placements: [onScreen('pipelinq', 'ticket'), onScreen('decidiq', 'decision')] } })
		expect(asked).toBe(0)
		expect(axios.get).not.toHaveBeenCalled()

		client.onRequest(read('/index.php/apps/openregister/api/v1/objects/pipelinq/ticket'))
		client.onOk({ status: 200, config: read('/index.php/apps/openregister/api/v1/objects/pipelinq/ticket') })
		await expect(isSourceAvailable('pipelinq', 'ticket')).resolves.toBe(true)

		const refused = { response: { status: 404 }, config: read('/index.php/apps/openregister/api/objects/decidiq/decision') }
		await expect(client.onFail(refused)).rejects.toBe(refused)
		await expect(isSourceAvailable('decidiq', 'decision')).resolves.toBe(false)
		expect(axios.get).not.toHaveBeenCalled()
	})

	it('takes any other failure of the read as "could not tell"', async () => {
		const client = fakeClient()
		observeListReads(client)
		probeFirstLoadSources({ active: { placements: [onScreen('dossiq', 'case')] } })
		await client.onFail({ response: { status: 500 }, config: read('/index.php/apps/openregister/api/v1/objects/dossiq/case') }).catch(() => {})
		await expect(isSourceAvailable('dossiq', 'case')).resolves.toBeNull()
	})

	it('asks the question itself when no read started in time', async () => {
		vi.useFakeTimers()
		try {
			axios.get.mockResolvedValue({ data: {} })
			observeListReads(fakeClient())
			probeFirstLoadSources({ active: { placements: [onScreen('dossiq', 'case')] } })
			expect(axios.get).not.toHaveBeenCalled()
			vi.advanceTimersByTime(LIST_READ_FALLBACK_MS)
			expect(axios.get).toHaveBeenCalledTimes(1)
			expect(axios.get.mock.calls[0][1]).toEqual({ params: { _limit: 1 }, cnObjectReadBatch: false })
			await vi.runAllTimersAsync()
			await expect(isSourceAvailable('dossiq', 'case')).resolves.toBe(true)
		} finally {
			vi.useRealTimers()
		}
	})

	it('waits for a read that started, however long it takes', async () => {
		vi.useFakeTimers()
		try {
			const client = fakeClient()
			observeListReads(client)
			probeFirstLoadSources({ active: { placements: [onScreen('dossiq', 'case')] } })
			client.onRequest(read('/index.php/apps/openregister/api/v1/objects/dossiq/case'))
			vi.advanceTimersByTime(LIST_READ_FALLBACK_MS * 3)
			expect(axios.get).not.toHaveBeenCalled()
			client.onOk({ status: 200, config: read('/index.php/apps/openregister/api/v1/objects/dossiq/case') })
			await expect(isSourceAvailable('dossiq', 'case')).resolves.toBe(true)
		} finally {
			vi.useRealTimers()
		}
	})

	it('still asks for a list below the first screen, a number, or a list with a context token', () => {
		axios.get.mockResolvedValue({ data: {} })
		observeListReads(fakeClient())
		const asked = probeFirstLoadSources({
			active: {
				placements: [
					{ ...onScreen('below', 'x'), gridY: 400 },
					{ widgetId: 'stat', gridY: 0, content: { source: { register: 'stat', schema: 'x' }, hideWhenUnavailable: true } },
					onScreen('ctx', 'x', { filter: { assignee: '@user.uid' } }),
				],
			},
		})
		expect(asked).toBe(3)
		expect(axios.get).toHaveBeenCalledTimes(3)
	})

	it('knows a list read from the other OpenRegister reads', () => {
		expect(listReadKey(read('/index.php/apps/openregister/api/objects/dossiq/case'))).toBe('dossiq/case')
		expect(listReadKey(read('/index.php/apps/openregister/api/v1/objects/dossiq/case?x=1'))).toBe('dossiq/case')
		expect(listReadKey(read('/index.php/apps/openregister/api/v1/objects/dossiq/reads'))).toBe('')
		expect(listReadKey(read('/index.php/apps/openregister/api/v1/objects/dossiq/case/abc'))).toBe('')
		expect(listReadKey({ method: 'post', url: '/index.php/apps/openregister/api/v1/objects/dossiq/case' })).toBe('')
		expect(listReadKey(undefined)).toBe('')
		expect(readsOnFirstScreen(onScreen('dossiq', 'case'))).toBe(true)
	})
})
