/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-WTL-008: LaunchPad's own widget types declare the same translatable
 * paths in the frontend registry as in `lib/widget-text-paths.json`, which the
 * server reads to resolve, fold, count and guard the widget texts per
 * language. The nextcloud-vue types are declared in that library and checked
 * by its own registry test; this suite runs against a stub of it.
 *
 * @spec openspec/changes/widget-texts-per-language/specs/widget-texts-per-language/spec.md#requirement-launchpads-own-widgets-declare-their-translatable-fields-req-wtl-008
 */

import { getTranslatablePaths } from '@conduction/nextcloud-vue'
import { beforeEach, describe, expect, it } from 'vitest'
import textPaths from '../../../lib/widget-text-paths.json'

beforeEach(() => {
	globalThis.t = (_app, key) => key
})

describe('widget text paths (REQ-WTL-008)', () => {
	it('every type declares the paths the server knows', async () => {
		await import('../widgetRegistry.js')
		const own = [
			'title',
			'tabs',
			'livetile',
			'search',
			'section-heading',
			'iframe',
			'attention',
			'pie-chart',
			'graph',
		]
		const drift = Object.entries(textPaths.paths)
			.filter(([type]) => own.includes(type))
			.map(([type, paths]) => [
				type,
				getTranslatablePaths(type).filter((path) => path !== 'customTitle'),
				paths,
			])
			.filter(
				([, client, server]) =>
					JSON.stringify([...client].sort())
					!== JSON.stringify([...server].sort()),
			)
		expect(drift).toEqual([])
	})

	it('every type with chrome lists its menu action labels, on both sides (widget-menu-actions)', async () => {
		const { MENU_ACTION_TEXT_PATH } = await import('../widgetRegistry.js')
		expect(MENU_ACTION_TEXT_PATH).toBe('menuActions[].label')
		for (const type of ['search', 'attention', 'graph']) {
			expect(getTranslatablePaths(type)).toContain(MENU_ACTION_TEXT_PATH)
			expect(textPaths.paths[type]).toContain(MENU_ACTION_TEXT_PATH)
		}
		expect(getTranslatablePaths('title')).not.toContain(MENU_ACTION_TEXT_PATH)
		expect(textPaths.paths.title).not.toContain(MENU_ACTION_TEXT_PATH)
	})

	it('the title widget has no chrome, so no Appearance block and no chrome title (REQ-TTL-005)', async () => {
		await import('../widgetRegistry.js')
		expect(getTranslatablePaths('title')).not.toContain('customTitle')
		expect(getTranslatablePaths('search')).toContain('customTitle')
	})

	it('the chart declares the texts its LaunchPad host reads, on both sides', async () => {
		const { CHART_HOST_TEXT_PATHS } = await import('../widgetRegistry.js')
		expect(CHART_HOST_TEXT_PATHS).toEqual([
			'footnote',
			'barListTotal',
			'headerLink.label',
			'endpointSource.refusedLabel',
			'endpointSource.series[].name',
			'dataSource.bucket.name',
			'dataSource.bucket.sources[].name',
			'barListWeighted.label',
			'referenceLines[].label',
			'emptyAction.label',
		])
		const client = getTranslatablePaths('chart')
		for (const path of CHART_HOST_TEXT_PATHS) {
			expect(client).toContain(path)
			expect(textPaths.paths.chart).toContain(path)
		}
		expect(textPaths.paths.chart).toEqual(
			expect.arrayContaining([
				'props.categories[]',
				'props.labels[]',
				'props.series[].name',
			]),
		)
	})

	it('the meter and the object table declare the texts of the commercial board, on both sides', async () => {
		const { GAUGE_HOST_TEXT_PATHS, OBJECT_TABLE_HOST_TEXT_PATHS } =
			await import('../widgetRegistry.js')
		for (const [type, paths] of [
			['gauge', GAUGE_HOST_TEXT_PATHS],
			['object-table', OBJECT_TABLE_HOST_TEXT_PATHS],
		]) {
			for (const path of paths) {
				expect(getTranslatablePaths(type)).toContain(path)
				expect(textPaths.paths[type]).toContain(path)
			}
		}
	})

	it('the object list and the table declare the value a column rule names, on both sides', async () => {
		const { ROW_LIST_HOST_TEXT_PATHS } = await import('../widgetRegistry.js')
		expect(ROW_LIST_HOST_TEXT_PATHS).toEqual([
			'columns[].secondary',
			'columns[].valueWhen[].value',
			'columns[].widgetProps.due.todayLabel',
			'columns[].widgetProps.due.overdueLabel.one',
			'columns[].widgetProps.due.overdueLabel.other',
			'columns[].widgetProps.due.upcomingLabel.one',
			'columns[].widgetProps.due.upcomingLabel.other',
		])
		for (const type of ['object-list', 'table']) {
			const client = getTranslatablePaths(type)
			for (const path of ROW_LIST_HOST_TEXT_PATHS) {
				expect(client).toContain(path)
				expect(textPaths.paths[type]).toContain(path)
			}
		}
	})

	it('the people strip declares its presence line and header link, on both sides', async () => {
		const { PEOPLE_HOST_TEXT_PATHS } = await import('../widgetRegistry.js')
		expect(PEOPLE_HOST_TEXT_PATHS).toEqual([
			'presenceSummaryText',
			'headerLink.label',
			'headerLink.lead',
		])
		const client = getTranslatablePaths('people')
		for (const path of PEOPLE_HOST_TEXT_PATHS) {
			expect(client).toContain(path)
			expect(textPaths.paths.people).toContain(path)
		}
	})
})
