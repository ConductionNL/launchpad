/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const setNcWidgetSource = vi.fn()
const getAvailableWidgets = vi.fn()
const getWidgetItems = vi.fn()

vi.mock('@conduction/nextcloud-vue', () => ({
	setNcWidgetSource: (...args) => setNcWidgetSource(...args),
}))

vi.mock('../../services/api.js', () => ({
	api: {
		getAvailableWidgets: (...args) => getAvailableWidgets(...args),
		getWidgetItems: (...args) => getWidgetItems(...args),
	},
}))

const { configureNcWidgetSource } = await import('../ncWidgetSource.js')

describe('configureNcWidgetSource', () => {
	beforeEach(() => {
		vi.clearAllMocks()
	})

	it('hands the library a list and an items source', () => {
		configureNcWidgetSource()

		expect(setNcWidgetSource).toHaveBeenCalledTimes(1)
		const config = setNcWidgetSource.mock.calls[0][0]
		expect(typeof config.list).toBe('function')
		expect(typeof config.items).toBe('function')
	})

	it("lists widgets through Launchpad's own route", async () => {
		getAvailableWidgets.mockResolvedValue({ data: [{ id: 'weather_status' }] })
		configureNcWidgetSource()

		const list = await setNcWidgetSource.mock.calls[0][0].list()

		expect(getAvailableWidgets).toHaveBeenCalledTimes(1)
		expect(list).toEqual([{ id: 'weather_status' }])
	})

	it("reads items through Launchpad's own route with ids and limit", async () => {
		getWidgetItems.mockResolvedValue({ data: { notes: { items: [] } } })
		configureNcWidgetSource()

		const items = await setNcWidgetSource.mock.calls[0][0].items({
			ids: ['notes'],
			limit: 5,
			version: 1,
		})

		expect(getWidgetItems).toHaveBeenCalledWith(['notes'], 5)
		expect(items).toEqual({ notes: { items: [] } })
	})
})
