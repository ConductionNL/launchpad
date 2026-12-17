/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * fieldsOf / fetchFieldNames: every field of a sampled source (#3736).
 */

import { describe, expect, it, vi } from 'vitest'

const get = vi.fn()
vi.mock('@nextcloud/axios', () => ({ default: { get: (...args) => get(...args) } }))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (path, params) =>
		path
			.replace('{register}', params.register)
			.replace('{schema}', params.schema),
}))

import { fetchDateFields, fetchFieldNames, fieldsOf } from '../periodDateFields.js'

describe('fieldsOf', () => {
	it('lists every field of every record once, sorted, metadata left out', () => {
		expect(fieldsOf([{ b: 1, '@self': {} }, { a: null, b: 2 }, null])).toEqual([
			'a',
			'b',
		])
		expect(fieldsOf(undefined)).toEqual([])
	})
})

describe('fetchFieldNames', () => {
	it('reads one sample for both the field names and the date fields', async () => {
		get.mockResolvedValue({
			data: { results: [{ title: 'x', due: '2026-12-01' }] },
		})

		expect(await fetchFieldNames('reg', 'sch')).toEqual(['due', 'title'])
		expect(await fetchDateFields('reg', 'sch')).toEqual(['due'])
		expect(get).toHaveBeenCalledTimes(1)
	})

	it('answers empty without a register or schema, and does not keep a failed read', async () => {
		expect(await fetchFieldNames('', 'sch')).toEqual([])
		get.mockRejectedValueOnce(new Error('nope')).mockResolvedValueOnce({
			data: { results: [{ a: 1 }] },
		})
		expect(await fetchFieldNames('r2', 's2')).toEqual([])
		expect(await fetchFieldNames('r2', 's2')).toEqual(['a'])
	})

	it('does not keep an empty sample, so a later form asks again (#3736)', async () => {
		get.mockResolvedValueOnce({ data: { results: [] } }).mockResolvedValueOnce({
			data: { results: [{ status: 'open' }] },
		})
		expect(await fetchFieldNames('r3', 's3')).toEqual([])
		expect(await fetchFieldNames('r3', 's3')).toEqual(['status'])
	})
})
