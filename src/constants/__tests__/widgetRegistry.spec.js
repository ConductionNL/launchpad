/*!
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest unit test for `widgetRegistry.js`. LaunchPad's registry no longer
 * hardcodes per-type entries — it CONSUMES nc-vue's communal
 * `dashboardWidgetRegistry` and applies a thin overlay (renderer overrides for
 * the host-wrapped types, form overrides for types the communal registry leaves
 * form-less, displayName localisation). These tests assert that consumption +
 * overlay contract. Per-type `defaultContent` values are nc-vue's
 * responsibility and are tested there, not re-frozen here.
 */

import { loadLazyComponent } from '@conduction/nextcloud-vue'
import { beforeEach, describe, expect, it } from 'vitest'

beforeEach(() => {
	globalThis.t = (_app, key) => key
})

describe('widgetRegistry — consumes the communal catalog', () => {
	it('exposes the communal types with a renderer, form, and object defaultContent', async () => {
		const { widgetRegistry } = await import('../widgetRegistry.js')
		for (const type of [
			'label',
			'text',
			'image',
			'divider',
			'header',
			'links',
			'tile',
		]) {
			expect(widgetRegistry[type], `missing ${type}`).toBeDefined()
			expect(widgetRegistry[type].renderer, `${type} renderer`).toBeTruthy()
			expect(widgetRegistry[type].form, `${type} form`).toBeTruthy()
			expect(
				typeof widgetRegistry[type].defaultContent,
				`${type} defaultContent`,
			).toBe('object')
		}
	})

	it('gives Chart the form of Graph and Pie chart, with its period field (#3735)', async () => {
		const { getWidgetTypeEntry } = await import('../widgetRegistry.js')
		expect(getWidgetTypeEntry('chart').form).toBe(
			getWidgetTypeEntry('graph').form,
		)
		expect(getWidgetTypeEntry('pie-chart').form).toBe(
			getWidgetTypeEntry('graph').form,
		)
	})

	it('listWidgetTypes() surfaces the addable communal types', async () => {
		const { listWidgetTypes } = await import('../widgetRegistry.js')
		const types = listWidgetTypes()
		for (const type of [
			'label',
			'text',
			'image',
			'link',
			'divider',
			'header',
			'links',
			'container',
			'tile',
		]) {
			expect(types, `picker should offer ${type}`).toContain(type)
		}
	})

	it('includes the analytics widgets from the shared catalog (OpenBuild parity)', async () => {
		const { listWidgetTypes } = await import('../widgetRegistry.js')
		const types = listWidgetTypes()
		for (const type of [
			'stat',
			'delta',
			'gauge',
			'object-list',
			'chart',
			'stats-block',
			'table',
		]) {
			expect(types, `picker should offer ${type}`).toContain(type)
		}
	})

	it('getWidgetTypeEntry returns null for unknown type', async () => {
		const { getWidgetTypeEntry } = await import('../widgetRegistry.js')
		expect(getWidgetTypeEntry('does-not-exist')).toBeNull()
	})

	it('getDefaultContent returns a fresh copy', async () => {
		const { getDefaultContent } = await import('../widgetRegistry.js')
		const a = getDefaultContent('label')
		const b = getDefaultContent('label')
		expect(a).toEqual(b)
		expect(a).not.toBe(b)
	})

	it('resolves a RENDERER for nc-widget so proxied placements are not blank', async () => {
		// Regression: the shared bundle exports CnNcWidgetWidget but (as of
		// beta.155) omits its self-registration in the published browser dist,
		// so `nc-widget` placements fell onto WidgetRenderer's broken legacy
		// path and rendered blank. widgetRegistry.js registers the renderer.
		const { getWidgetTypeEntry } = await import('../widgetRegistry.js')
		const entry = getWidgetTypeEntry('nc-widget')
		expect(entry, 'nc-widget must resolve').toBeTruthy()
		expect(entry.renderer, 'nc-widget needs a renderer').toBeTruthy()
	})
})

describe('widgetRegistry — LaunchPad overlay', () => {
	it('overrides the renderer for host-wrapped types (link/container/chart/stats-block)', async () => {
		const { getWidgetTypeEntry } = await import('../widgetRegistry.js')
		// The launchpad hosts render an identifiable wrapper, distinct from the
		// communal stub renderer named `<type>-renderer`.
		for (const type of ['link', 'container', 'chart', 'stats-block']) {
			const entry = getWidgetTypeEntry(type)
			expect(entry, `missing ${type}`).toBeTruthy()
			expect(entry.renderer, `${type} renderer`).toBeTruthy()
			expect(
				entry.renderer.name,
				`${type} should use a LaunchPad host renderer`,
			).not.toBe(`${type}-renderer`)
		}
	})

	it('supplies a form for types the communal registry leaves form-less', async () => {
		const { getWidgetTypeEntry, listWidgetTypes } =
			await import('../widgetRegistry.js')
		const types = listWidgetTypes()
		for (const type of ['calendar', 'people', 'spend-analytics', 'nc-widget']) {
			expect(types, `picker should offer ${type}`).toContain(type)
			expect(
				getWidgetTypeEntry(type).form,
				`${type} form override`,
			).toBeTruthy()
		}
	})

	it('localises the displayName through the t() helper', async () => {
		let seen = null
		globalThis.t = (app, key) => {
			if (app === 'launchpad') {
				seen = key
			}
			return key
		}
		const { getWidgetTypeEntry } = await import('../widgetRegistry.js')
		const entry = getWidgetTypeEntry('text')
		expect(typeof entry.displayName).toBe('string')
		expect(seen, 'displayName should pass through the t() helper').not.toBeNull()
	})
})

/**
 * `news` moved out of nc-vue into LaunchPad: the communal renderer could only
 * read an `itemsEndpoint` that no other app supplies, while the feeds it names
 * are fetched and cached here. These pin that the registry resolves LaunchPad's
 * own components, not the communal ones.
 */
describe('widgetRegistry — news is LaunchPad-owned', () => {
	it('resolves the news renderer and form to LaunchPad components', async () => {
		const { getWidgetTypeEntry } = await import('../widgetRegistry.js')
		const entry = getWidgetTypeEntry('news')
		expect(entry).toBeTruthy()
		expect((await loadLazyComponent(entry.renderer))?.name).toBe('NewsWidget')
		expect((await loadLazyComponent(entry.form))?.name).toBe('NewsWidgetForm')
	})

	it('keeps the content shape a pre-move placement was authored with', async () => {
		const { getDefaultContent } = await import('../widgetRegistry.js')
		expect(getDefaultContent('news')).toEqual({
			feedUrls: [],
			layout: 'list',
			itemLimit: 10,
			showThumbnails: true,
			showSummary: true,
			summaryMaxChars: 200,
			dateFormat: 'relative',
			metadataFilter: null,
		})
	})

	it('still offers news in the type picker', async () => {
		const { listWidgetTypes } = await import('../widgetRegistry.js')
		expect(listWidgetTypes()).toContain('news')
	})
})

describe('offeredForViewer (wiki-widget REQ-WIKI-004)', () => {
	it('offers a type without an app always, and a type with one only when it is enabled for the viewer', async () => {
		const { offeredForViewer, getWidgetTypeEntry } =
			await import('../widgetRegistry.js')
		expect(offeredForViewer({ displayName: 'Clock' }, {})).toBe(true)
		expect(offeredForViewer(getWidgetTypeEntry('wiki-pages'), {})).toBe(false)
		expect(
			offeredForViewer(getWidgetTypeEntry('wiki-pages'), {
				openregister: false,
			}),
		).toBe(false)
		expect(
			offeredForViewer(getWidgetTypeEntry('wiki-pages'), {
				openregister: true,
			}),
		).toBe(true)
	})
})

describe('section-heading (REQ-WDG-031)', () => {
	it('is offered to everyone as "Section heading" with the format-header-1 icon', async () => {
		const { getWidgetTypeEntry, listWidgetTypes, offeredForViewer } =
			await import('../widgetRegistry.js')
		expect(listWidgetTypes()).toContain('section-heading')
		const entry = getWidgetTypeEntry('section-heading')
		expect(entry.icon).toBe('FormatHeader1')
		expect((await loadLazyComponent(entry.renderer)).name).toBe(
			'SectionHeadingWidget',
		)
		expect((await loadLazyComponent(entry.form)).name).toBe(
			'SectionHeadingWidgetForm',
		)
		expect(offeredForViewer(entry, {})).toBe(true)
	})

	it('may take one grid row', async () => {
		const { getWidgetTypeEntry } = await import('../widgetRegistry.js')
		expect(getWidgetTypeEntry('section-heading').minHeight).toBe(1)
	})
})

describe('phone readiness (REQ-MRA-007)', () => {
	it('marks the assistant as not ready for a phone and leaves other types shown', async () => {
		const { getWidgetTypeEntry } = await import('../widgetRegistry.js')
		const { isPhoneReady } = await import('../../utils/phoneHiddenWidgets.js')
		expect(isPhoneReady(getWidgetTypeEntry('ai-assistant'))).toBe(false)
		expect(isPhoneReady(getWidgetTypeEntry('clock'))).toBe(true)
	})
})

// app-link-tile-widget REQ-APPTILE-001, -006.
describe('the App or link tile', () => {
	it('offers the tile as "App or link tile" and no longer the app tile', async () => {
		const { getWidgetTypeEntry, listWidgetTypes, getDefaultContent } =
			await import('../widgetRegistry.js')
		expect(listWidgetTypes()).toContain('tile')
		expect(listWidgetTypes()).not.toContain('app-tile')
		expect(getWidgetTypeEntry('tile').displayName).toBe('App or link tile')
		expect(getDefaultContent('tile')).toMatchObject({
			mode: 'link',
			textColour: 'white',
		})
	})

	it('still renders a retired app tile through the tile host', async () => {
		const { getWidgetTypeEntry } = await import('../widgetRegistry.js')
		expect(getWidgetTypeEntry('app-tile').renderer).toBe(
			getWidgetTypeEntry('tile').renderer,
		)
	})
})
