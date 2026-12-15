/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The public share, the screen and the embed render the title widget at its
 * grid position with the shown dashboard's name (dashboard-title-widget
 * REQ-TTL-007).
 *
 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-every-route-renders-the-title-widget-the-same-req-ttl-007
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import PublicDashboardGrid from '../PublicDashboardGrid.vue'

vi.mock('@nextcloud/l10n', async (importOriginal) => ({
	...(await importOriginal()),
	translate: (_app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (_m, key) => vars[key] ?? ''),
	t: (_app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (_m, key) => vars[key] ?? ''),
	getCanonicalLocale: () => 'nl',
}))

const PLACEMENTS = [
	{
		id: 1,
		widgetId: 'label',
		gridX: 0,
		gridY: 0,
		gridWidth: 6,
		gridHeight: 2,
		content: { label: 'Kantine' },
	},
	{
		id: 2,
		widgetId: 'title',
		gridX: 6,
		gridY: 0,
		gridWidth: 6,
		gridHeight: 2,
		content: { subline: 'description' },
	},
]

describe('PublicDashboardGrid title widget', () => {
	for (const props of [
		{},
		{ screen: true },
		{ embedContext: { scope: { mode: 'read' }, filters: {} } },
	]) {
		it(`renders the title in its cell with the dashboard's name (${Object.keys(props)[0] ?? 'share'})`, () => {
			const wrapper = mount(PublicDashboardGrid, {
				props: {
					placements: PLACEMENTS,
					dashboard: { name: 'Vandaag', description: 'De dag' },
					...props,
				},
			})
			const cell = wrapper.find('[data-placement-id="2"]')
			expect(cell.find('h1').text()).toBe('Vandaag')
			expect(cell.find('[data-testid="title-widget-subline"]').text()).toBe(
				'De dag',
			)
			expect(cell.attributes('style')).toContain('1 / 7 / span 2 / span 6')
			expect(wrapper.findAll('h1')).toHaveLength(1)
		})
	}
})
