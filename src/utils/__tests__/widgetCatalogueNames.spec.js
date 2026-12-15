/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest unit tests for `widgetCatalogueNames.js`: merging LaunchPad's widget
 * types with the Nextcloud dashboard widgets into one named list.
 */

import { describe, expect, it, vi } from 'vitest'
import {
	catalogueNames,
	disambiguate,
	loadWidgetCatalogueNames,
	nameFromId,
} from '../widgetCatalogueNames.js'

vi.mock('../../constants/widgetRegistry.js', () => ({
	listWidgetTypes: () => ['text', 'news'],
	getWidgetTypeEntry: (type) => (type === 'text' ? { displayName: 'Text' } : null),
}))
const getAvailableWidgets = vi.hoisted(() => vi.fn())
vi.mock('../../services/api.js', () => ({ api: { getAvailableWidgets } }))

describe('catalogueNames', () => {
	it('puts the registry types first and adds the Nextcloud widgets once each', () => {
		const registry = {
			listWidgetTypes: () => ['text', 'news'],
			getWidgetTypeEntry: (type) =>
				type === 'text' ? { displayName: 'Text' } : {},
		}
		expect(
			catalogueNames(registry, [
				{ id: 'news', title: 'NC news' },
				{ id: 'activity', title: 'Activity' },
				{ id: 'bare' },
				null,
			]),
		).toEqual([
			{ id: 'text', name: 'Text' },
			{ id: 'news', name: 'News' },
			{ id: 'activity', name: 'Activity' },
			{ id: 'bare', name: 'Bare' },
		])
	})

	it('copes with neither source', () => {
		expect(catalogueNames(null, null)).toEqual([])
	})
})

describe('loadWidgetCatalogueNames', () => {
	it('reads both sources', async () => {
		getAvailableWidgets.mockResolvedValue({
			data: [{ id: 'activity', title: 'Activity' }],
		})
		expect(await loadWidgetCatalogueNames()).toEqual([
			{ id: 'text', name: 'Text' },
			{ id: 'news', name: 'News' },
			{ id: 'activity', name: 'Activity' },
		])
	})

	it('leaves out a source that fails', async () => {
		getAvailableWidgets.mockRejectedValue(new Error('x'))
		expect(await loadWidgetCatalogueNames()).toHaveLength(2)
	})
})

describe('nameFromId and disambiguate', () => {
	it('reads an id as words', () => {
		expect(nameFromId('stats-block')).toBe('Stats block')
		expect(nameFromId('user_status')).toBe('User status')
		expect(nameFromId('--')).toBe('--')
	})

	it('adds the id to names that repeat', () => {
		expect(
			disambiguate([
				{ id: 'news', name: 'News' },
				{ id: 'nc-news', name: 'News' },
				{ id: 'text', name: 'Text' },
			]),
		).toEqual([
			{ id: 'news', name: 'News (news)' },
			{ id: 'nc-news', name: 'News (nc-news)' },
			{ id: 'text', name: 'Text' },
		])
	})
})
