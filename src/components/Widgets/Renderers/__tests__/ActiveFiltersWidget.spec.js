/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ActiveFiltersWidget: the page's filter session as a card on the grid, the
 * chips with value names and the drill-down path in one row (REQ-CWF-007,
 * board LpDemoDrilldown).
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import ActiveFiltersWidget from '../ActiveFiltersWidget.vue'

vi.mock('@nextcloud/l10n', () => ({
	t: (_app, text, vars = {}) =>
		text.replace(/{(\w+)}/g, (_match, key) => vars[key] ?? `{${key}}`),
	n: (_app, one, many, count) =>
		(count === 1 ? one : many).replace('%n', String(count)),
}))

vi.mock('@nextcloud/vue', () => ({
	NcButton: {
		name: 'NcButton',
		emits: ['click'],
		template:
			'<button data-testid="reset-filters" @click="$emit(\'click\')"><slot /></button>',
	},
}))

function clause(dimension, value) {
	return {
		dimension,
		operator: 'eq',
		value,
		source: 'widgetClick',
		sourceWidgetId: 'w',
		pinned: false,
	}
}

describe('ActiveFiltersWidget', () => {
	it('shows the session as a card and hands remove, reset and pop to the page', async () => {
		const panel = {
			clauses: [
				clause('provincieCode', 'PV26'),
				clause('gemeenteCode', 'GM0355'),
			],
			labels: { provincieCode: 'Provincie', gemeenteCode: 'Gemeente' },
			widgetNames: {},
			valueNames: {
				provincieCode: { PV26: 'Utrecht' },
				gemeenteCode: { GM0355: 'Zeist' },
			},
			hierarchies: [
				{
					id: 'nl-administrative',
					levels: [
						{ dimension: 'provincieCode', label: 'Province' },
						{ dimension: 'gemeenteCode', label: 'Municipality' },
					],
				},
			],
			remove: vi.fn(),
			reset: vi.fn(),
			pop: vi.fn(),
		}
		const wrapper = mount(ActiveFiltersWidget, {
			global: { provide: { launchpadFilterPanel: panel } },
		})

		expect(wrapper.find('.active-filters--card').exists()).toBe(true)
		expect(
			wrapper.findAll('.active-filters__value').map((v) => v.text()),
		).toEqual(['Utrecht', 'Zeist'])
		expect(wrapper.find('.filter-breadcrumb--inline').exists()).toBe(true)

		await wrapper.find('[data-testid="active-filter-remove"]').trigger('click')
		expect(panel.remove).toHaveBeenCalledWith('provincieCode')
		await wrapper.find('[data-testid="reset-filters"]').trigger('click')
		expect(panel.reset).toHaveBeenCalled()
		await wrapper.find('.filter-breadcrumb__link').trigger('click')
		expect(panel.pop).toHaveBeenCalledWith('provincieCode')
	})

	it('renders nothing outside a dashboard page', () => {
		expect(mount(ActiveFiltersWidget).html()).toBe('<!--v-if-->')
	})

	it('REQ-CWF-007: content.display management draws the Management look with the followers and the address', () => {
		const panel = {
			clauses: [clause('caseType', 'omgevingsvergunning')],
			labels: { caseType: 'Case type' },
			widgetNames: { w: 'Open cases per case type' },
			valueNames: {},
			hierarchies: [],
			followers: { caseType: 2 },
			remove: vi.fn(),
			reset: vi.fn(),
			pop: vi.fn(),
		}
		const wrapper = mount(ActiveFiltersWidget, {
			props: { content: { display: 'management' } },
			global: { provide: { launchpadFilterPanel: panel } },
		})

		expect(wrapper.find('.active-filters--management').exists()).toBe(true)
		expect(
			wrapper.find('[data-testid="active-filters-source-line"]').text(),
		).toBe('Chosen in Open cases per case type · 2 widgets follow the filter')
		const address = wrapper.find('[data-testid="active-filters-address"]').text()
		expect(address).not.toMatch(/^[a-z]+:\/\//)
		expect(address).toMatch(/[?&]f=[\w-]+/)
		expect(wrapper.find('.filter-breadcrumb--inline').exists()).toBe(false)
	})

	it('REQ-CWF-007: an unknown display draws the Drilldown look', () => {
		const panel = {
			clauses: [],
			labels: {},
			widgetNames: {},
			valueNames: {},
			hierarchies: [],
			remove: vi.fn(),
			reset: vi.fn(),
			pop: vi.fn(),
		}
		const wrapper = mount(ActiveFiltersWidget, {
			props: { content: { display: 'cards' } },
			global: { provide: { launchpadFilterPanel: panel } },
		})

		expect(wrapper.find('.active-filters').attributes('data-look')).toBe(
			'drilldown',
		)
	})
})
