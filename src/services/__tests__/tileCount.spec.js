// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>

/**
 * The live count of an app tile (icon-only-app-tiles REQ-ICT-002).
 */

import axios from '@nextcloud/axios'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import {
	clearTileCounts,
	COUNT_TTL_MS,
	countLabel,
	registerQuery,
	registerTotal,
	resolveTileCount,
	resolveToken,
	sourceType,
	widgetItemsCount,
} from '../tileCount.js'

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (path, params) =>
		path.replace(/\{(\w+)\}/g, (_, key) => params[key]),
}))

const CASES = {
	type: 'register',
	register: 'dossiq',
	schema: 'case',
	filter: { assignee: '@me', isFinalStatus: false },
}

beforeEach(() => {
	axios.get.mockReset()
	clearTileCounts()
})

describe('sourceType', () => {
	it('knows register and nc-widget sources, a typeless register source too', () => {
		expect(sourceType(CASES)).toBe('register')
		expect(sourceType({ register: 'r', schema: 's' })).toBe('register')
		expect(sourceType({ type: 'nc-widget', widgetId: 'spreed' })).toBe(
			'nc-widget',
		)
		expect(sourceType({ type: 'nc-widget' })).toBeNull()
		expect(sourceType({ type: 'register', register: 'r' })).toBeNull()
		expect(sourceType({ type: 'sql' })).toBeNull()
		expect(sourceType(null)).toBeNull()
	})
})

describe('Open cases on the Zaaksysteem tile (scenario)', () => {
	it('asks OpenRegister with @me as the viewer and shows the total', async () => {
		axios.get.mockResolvedValue({ data: { total: 14, results: [{}] } })
		expect(await resolveTileCount(CASES, 'pieter')).toBe(14)
		expect(axios.get).toHaveBeenCalledWith(
			'/apps/openregister/api/objects/dossiq/case',
			{
				params: { _limit: 1, assignee: 'pieter', isFinalStatus: false },
			},
		)
		expect(countLabel(14)).toBe('14')
	})

	it('shows no pill when the register is missing', async () => {
		axios.get.mockRejectedValue({ response: { status: 404 } })
		expect(await resolveTileCount(CASES, 'pieter')).toBeNull()
		expect(countLabel(null)).toBe('')
	})
})

describe('nc-widget sources', () => {
	it('counts the items the dashboard widget returns', async () => {
		axios.get.mockResolvedValue({
			data: { spreed: { items: [{}, {}, {}] } },
		})
		expect(
			await resolveTileCount(
				{ type: 'nc-widget', widgetId: 'spreed' },
				'pieter',
			),
		).toBe(3)
		expect(axios.get).toHaveBeenCalledWith('/apps/launchpad/api/widgets/items', {
			params: { 'widgets[]': 'spreed' },
		})
	})

	it('asks for more items than the default 7 when the source names a limit, at most 30', async () => {
		axios.get.mockResolvedValue({
			data: { 'mail-unread': { items: new Array(12).fill({}) } },
		})
		expect(
			await resolveTileCount(
				{ type: 'nc-widget', widgetId: 'mail-unread', limit: 50 },
				'pieter',
			),
		).toBe(12)
		expect(axios.get).toHaveBeenCalledWith('/apps/launchpad/api/widgets/items', {
			params: { 'widgets[]': 'mail-unread', limit: 30 },
		})
	})

	it('reads no count for a widget the answer does not hold', () => {
		expect(widgetItemsCount({ ocs: { data: {} } }, 'spreed')).toBeNull()
		expect(widgetItemsCount({}, 'spreed')).toBeNull()
		expect(widgetItemsCount({ spreed: { items: [{}, {}] } }, 'spreed')).toBe(2)
		expect(
			widgetItemsCount(
				{ ocs: { data: { spreed: { items: [{}] } } } },
				'spreed',
			),
		).toBe(1)
	})
})

describe('throttling', () => {
	it('asks each source at most once a minute', async () => {
		axios.get.mockResolvedValue({ data: { total: 2 } })
		await resolveTileCount(CASES, 'pieter', 1000)
		await resolveTileCount(CASES, 'pieter', 1000 + COUNT_TTL_MS - 1)
		expect(axios.get).toHaveBeenCalledTimes(1)
		await resolveTileCount(CASES, 'pieter', 1000 + COUNT_TTL_MS)
		expect(axios.get).toHaveBeenCalledTimes(2)
	})

	it('asks nothing for no source', async () => {
		expect(await resolveTileCount(undefined, 'pieter')).toBeNull()
		expect(axios.get).not.toHaveBeenCalled()
	})
})

describe('labels and parsing', () => {
	it('shows no pill on 0, 99+ above 99', () => {
		expect(countLabel(0)).toBe('')
		expect(countLabel(-1)).toBe('')
		expect(countLabel(99)).toBe('99')
		expect(countLabel(100)).toBe('99+')
		expect(countLabel(3.7)).toBe('3')
	})

	it('reads the total, else the results', () => {
		expect(registerTotal({ total: 0 })).toBe(0)
		expect(registerTotal({ results: [{}, {}] })).toBe(2)
		expect(registerTotal({})).toBeNull()
		expect(registerQuery(undefined, 'x')).toEqual({ _limit: 1 })
	})
})

describe('resolveToken', () => {
	const NOW = new Date(2026, 11, 1, 10, 30)

	it('resolves @me, @today and @today±Nd, also inside an operator map', () => {
		expect(resolveToken('@me', 'esmee', NOW)).toBe('esmee')
		expect(resolveToken('@today', 'esmee', NOW)).toBe('2026-12-01')
		expect(resolveToken('@today+7d', 'esmee', NOW)).toBe('2026-12-08')
		expect(resolveToken('@today-1d', 'esmee', NOW)).toBe('2026-11-30')
		expect(resolveToken({ lte: '@today+31d' }, 'esmee', NOW)).toEqual({
			lte: '2027-01-01',
		})
	})

	it('leaves other values alone', () => {
		expect(resolveToken(['new', '@other'], 'esmee', NOW)).toEqual([
			'new',
			'@other',
		])
		expect(resolveToken(false, 'esmee', NOW)).toBe(false)
		expect(registerQuery({ 'deadline[lte]': '@today+7d' }, 'x', NOW)).toEqual({
			_limit: 1,
			'deadline[lte]': '2026-12-08',
		})
	})
})
