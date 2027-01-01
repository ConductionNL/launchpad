/*!
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Characterisation tests pinning the initial form state of
 * `NewsWidgetForm.vue` and `LiveTileWidgetForm.vue`, so those functions can
 * be split into named steps without changing behaviour.
 */

import { mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import LiveTileWidgetForm from '../LiveTileWidgetForm.vue'
import NewsWidgetForm from '../NewsWidgetForm.vue'

vi.mock('@nextcloud/axios', () => ({
	default: { get: vi.fn(), post: vi.fn(), delete: vi.fn() },
}))
vi.mock('@nextcloud/router', async (importOriginal) => ({
	...(await importOriginal()),
	generateUrl: (path, params = {}) =>
		Object.entries(params).reduce(
			(acc, [key, value]) => acc.replace(`{${key}}`, value),
			path,
		),
}))
vi.mock('../../../../services/liveTileClient.js', () => ({
	fetchConnectorAvailability: vi.fn(() => Promise.resolve(false)),
	validateLiveTileSource: vi.fn(() =>
		Promise.resolve({ valid: true, errors: [] }),
	),
}))

beforeEach(() => {
	globalThis.t = (_app, key) => key
	vi.clearAllMocks()
})

const NEWS_KEYS = [
	'feedUrls',
	'layout',
	'itemLimit',
	'showThumbnails',
	'showSummary',
	'summaryMaxChars',
	'dateFormat',
	'metadataFilterEnabled',
	'metadataFieldKey',
	'metadataValue',
]

function newsState(props) {
	const vm = mount(NewsWidgetForm, { props }).vm
	return Object.fromEntries(NEWS_KEYS.map((key) => [key, vm.$data[key]]))
}

describe('NewsWidgetForm initial state', () => {
	it('falls back to defaults for malformed values', () => {
		expect(
			newsState({
				value: {
					feedUrls: 'x',
					layout: 'masonry',
					itemLimit: '5',
					showThumbnails: 'yes',
					showSummary: undefined,
					summaryMaxChars: null,
					dateFormat: 'ABSOLUTE',
					metadataFilter: { fieldKey: 3, value: null },
				},
			}),
		).toEqual({
			feedUrls: [],
			layout: 'list',
			itemLimit: 10,
			showThumbnails: false,
			showSummary: true,
			summaryMaxChars: 200,
			dateFormat: 'relative',
			metadataFilterEnabled: true,
			metadataFieldKey: '',
			metadataValue: '',
		})
	})

	it('reads the value prop when not editing and copies feed URLs', () => {
		const feedUrls = ['https://a.example/rss']
		const state = newsState({
			value: {
				feedUrls,
				layout: 'grid',
				itemLimit: 0,
				showSummary: false,
				metadataFilter: null,
			},
		})
		expect(state).toMatchObject({
			feedUrls,
			layout: 'grid',
			itemLimit: 0,
			showThumbnails: true,
			showSummary: false,
			metadataFilterEnabled: false,
			metadataFieldKey: '',
			metadataValue: '',
		})
	})

	it('prefers the editing widget content over the value prop', () => {
		const state = newsState({
			editingWidget: {
				content: {
					layout: 'carousel',
					metadataFilter: { fieldKey: 'k', value: 'v' },
				},
			},
			value: { layout: 'grid' },
		})
		expect(state).toMatchObject({
			layout: 'carousel',
			metadataFilterEnabled: true,
			metadataFieldKey: 'k',
			metadataValue: 'v',
		})
	})

	it('treats a string metadata filter as no filter', () => {
		expect(newsState({ value: { metadataFilter: 'x' } })).toMatchObject({
			metadataFilterEnabled: false,
			metadataFieldKey: '',
		})
	})
})

const LIVE_KEYS = [
	'label',
	'sourceMode',
	'url',
	'sourceId',
	'valueExpr',
	'refresh',
	'formatPrefix',
	'formatSuffix',
	'formatThousands',
	'badge',
	'linkUrl',
	'linkTarget',
	'connectorAvailable',
	'urlAllowListError',
	'MIN_REFRESH_SECONDS',
]

function liveState(props) {
	const vm = mount(LiveTileWidgetForm, { props }).vm
	return Object.fromEntries(LIVE_KEYS.map((key) => [key, vm.$data[key]]))
}

describe('LiveTileWidgetForm initial state', () => {
	it('keeps falsy-but-set values and defaults null ones', () => {
		const state = liveState({
			value: {
				label: '',
				sourceMode: null,
				url: 'https://x.example',
				sourceId: 0,
				valueExpr: undefined,
				refresh: 0,
				format: { prefix: '€', thousands: 1 },
				badge: { enabled: true },
				linkUrl: null,
				linkTarget: 'new-tab',
			},
		})
		const defaults = liveState({ value: {} })
		expect(state).toEqual({
			...defaults,
			label: '',
			url: 'https://x.example',
			sourceId: 0,
			refresh: 0,
			formatPrefix: '€',
			formatThousands: true,
			badge: { ...defaults.badge, enabled: true },
			linkTarget: 'new-tab',
		})
		expect(defaults.connectorAvailable).toBe(false)
		expect(defaults.urlAllowListError).toBe('')
		expect(defaults.MIN_REFRESH_SECONDS).toBe(30)
		expect(defaults.formatThousands).toBe(false)
	})

	it('prefers the editing widget content and survives null format and badge', () => {
		const state = liveState({
			editingWidget: { content: { label: 'Edit', format: null, badge: null } },
			value: { label: 'Value' },
		})
		const defaults = liveState({ value: {} })
		expect(state).toEqual({ ...defaults, label: 'Edit' })
	})
})

describe('form validation order', () => {
	it('lists news errors per row in order, then the filter error', () => {
		const vm = mount(NewsWidgetForm, {
			props: {
				value: {
					feedUrls: ['ftp://x', '', 'https://ok', 5],
					metadataFilter: { fieldKey: ' ' },
				},
			},
		}).vm
		expect(vm.validate()).toEqual([
			'Feed URL must start with http:// or https://',
			'Empty feed URL: remove it or fill it in',
			'Empty feed URL: remove it or fill it in',
			'Metadata field key is required when filter is enabled',
		])
	})

	it('lists live-tile connector errors before the expression error and skips source checks in another mode', () => {
		const vm = mount(LiveTileWidgetForm, {
			props: { value: { sourceMode: 'connector', sourceId: 3 } },
		}).vm
		vm.sourceMode = 'connector'
		vm.connectorAvailable = false
		expect(vm.validate()).toEqual([
			'Integriq is not available.',
			'Source id is required',
			'Value expression is required',
		])
		vm.sourceMode = 'other'
		expect(vm.validate()).toEqual(['Value expression is required'])
		vm.sourceMode = 'url'
		vm.url = ''
		vm.valueExpr = '$.x'
		expect(vm.validate().length).toBeGreaterThan(0)
	})
})
