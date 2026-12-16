/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ActiveFiltersPanel: one chip per clause, the source widget named for a
 * widget click, a lock and no remove button for a pinned clause, absent while
 * empty, and "Reset filters" only when there is something to clear
 * (drill-down-cross-widget-filter tasks 5 and 6; REQ-CWF-006, REQ-CWF-007).
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import ActiveFiltersPanel from '../ActiveFiltersPanel.vue'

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

const CLICK = {
	dimension: 'gemeenteCode',
	operator: 'eq',
	value: 'GM0355',
	source: 'widgetClick',
	sourceWidgetId: 'w-gemeenten',
	pinned: false,
}
const BOOKMARK = {
	dimension: 'status',
	operator: 'in',
	value: ['open', 'paused'],
	source: 'urlBootstrap',
	sourceWidgetId: null,
	pinned: false,
}
const PINNED = {
	dimension: 'period.month',
	operator: 'between',
	value: ['2026-01', '2026-03'],
	source: 'userExplicit',
	sourceWidgetId: null,
	pinned: true,
}

/**
 * Mount the panel over clauses.
 *
 * @param {Array<object>} clauses The clauses.
 * @return {import('@vue/test-utils').VueWrapper}
 */
function panel(clauses) {
	return mount(ActiveFiltersPanel, {
		props: {
			clauses,
			labels: { gemeenteCode: 'Gemeente', 'period.month': 'Period' },
			widgetNames: { 'w-gemeenten': 'Inwoners per gemeente' },
		},
	})
}

describe('ActiveFiltersPanel', () => {
	it('REQ-CWF-007: renders nothing while the bus is empty', () => {
		expect(panel([]).find('[data-testid="active-filters"]').exists()).toBe(false)
	})

	it('REQ-CWF-007: shows each clause with its label, value and source', () => {
		const wrapper = panel([CLICK, BOOKMARK, PINNED])
		const chips = wrapper.findAll('.active-filters__chip')

		expect(chips).toHaveLength(3)
		expect(chips[0].text()).toContain('Gemeente:')
		expect(chips[0].text()).toContain('GM0355')
		expect(chips[0].find('[data-testid="active-filter-source"]').text()).toBe(
			'(Inwoners per gemeente)',
		)
		// A restored clause names no source; its dimension stands in for a missing label.
		expect(chips[1].text()).toContain('status:')
		expect(chips[1].text()).toContain('open, paused')
		expect(chips[1].find('[data-testid="active-filter-source"]').exists()).toBe(
			false,
		)
		expect(chips[2].text()).toContain('2026-01 – 2026-03')
	})

	it('REQ-CWF-007: a pinned clause has a lock and no remove button', () => {
		const chips = panel([CLICK, PINNED]).findAll('.active-filters__chip')

		expect(chips[1].find('[data-testid="active-filter-lock"]').exists()).toBe(
			true,
		)
		expect(chips[1].find('[data-testid="active-filter-remove"]').exists()).toBe(
			false,
		)
		expect(chips[0].find('[data-testid="active-filter-lock"]').exists()).toBe(
			false,
		)
		expect(
			chips[0]
				.find('[data-testid="active-filter-remove"]')
				.attributes('aria-label'),
		).toBe('Remove filter: Gemeente')
	})

	it('REQ-CWF-007: remove names the clause dimension', async () => {
		const wrapper = panel([CLICK, BOOKMARK])

		await wrapper
			.findAll('[data-testid="active-filter-remove"]')[1]
			.trigger('click')

		expect(wrapper.emitted('remove')).toEqual([['status']])
	})

	it('REQ-CWF-006: Reset filters asks for a reset', async () => {
		const wrapper = panel([CLICK, PINNED])

		await wrapper.find('[data-testid="reset-filters"]').trigger('click')

		expect(wrapper.emitted('reset')).toHaveLength(1)
	})

	it('REQ-CWF-006: no Reset filters when only pinned clauses are left', () => {
		const wrapper = panel([PINNED])

		expect(wrapper.find('[data-testid="active-filters"]').exists()).toBe(true)
		expect(wrapper.find('[data-testid="reset-filters"]').exists()).toBe(false)
	})

	it('as a card it names the values, shows the path in its slot and stays while empty', () => {
		const named = mount(ActiveFiltersPanel, {
			props: {
				clauses: [CLICK],
				labels: { gemeenteCode: 'Gemeente' },
				valueNames: { gemeenteCode: { GM0355: 'Zeist' } },
				card: true,
			},
			slots: { default: '<span class="path">Utrecht › Zeist</span>' },
		})
		expect(named.classes()).toContain('active-filters--card')
		expect(named.find('.active-filters__value').text()).toBe('Zeist')
		expect(named.find('.path').exists()).toBe(true)

		const empty = mount(ActiveFiltersPanel, {
			props: { clauses: [], card: true },
		})
		expect(empty.find('[data-testid="active-filters-empty"]').exists()).toBe(
			true,
		)
		expect(empty.find('[data-testid="reset-filters"]').exists()).toBe(false)
	})

	describe('the Management look (board LpManagement)', () => {
		/**
		 * Mount the panel as a card in the Management look.
		 *
		 * @param {Array<object>} clauses The clauses.
		 * @param {object} [extra] More props.
		 * @return {import('@vue/test-utils').VueWrapper}
		 */
		function management(clauses, extra = {}) {
			return mount(ActiveFiltersPanel, {
				props: {
					clauses,
					card: true,
					look: 'management',
					labels: { gemeenteCode: 'Gemeente' },
					widgetNames: { 'w-gemeenten': 'Inwoners per gemeente' },
					followers: { gemeenteCode: 4 },
					address: 'cloud.example.nl/apps/launchpad/d/mi?f=abc',
					...extra,
				},
			})
		}

		it('REQ-CWF-007: reads Filter, names where it was chosen and how many widgets follow, clears with Clear all, shows the address', () => {
			const wrapper = management([CLICK])

			expect(
				wrapper
					.find('[data-testid="active-filters"]')
					.attributes('data-look'),
			).toBe('management')
			expect(wrapper.find('.active-filters__heading').text()).toBe('Filter')
			expect(
				wrapper.find('[data-testid="active-filters-source-line"]').text(),
			).toBe('Chosen in Inwoners per gemeente · 4 widgets follow the filter')
			expect(wrapper.find('[data-testid="reset-filters"]').text()).toBe(
				'Clear all',
			)
			expect(
				wrapper.find('[data-testid="active-filters-address"]').text(),
			).toBe(
				'cloud.example.nl/apps/launchpad/d/mi?f=abc · shareable, the filter is in the address',
			)
		})

		it('REQ-CWF-007: never claims a following widget or a source it does not know', () => {
			expect(
				management([CLICK], { followers: {} })
					.find('[data-testid="active-filters-source-line"]')
					.text(),
			).toBe('Chosen in Inwoners per gemeente')
			expect(
				management([BOOKMARK], { followers: { status: 1 } })
					.find('[data-testid="active-filters-source-line"]')
					.text(),
			).toBe('1 widget follows the filter')
			expect(
				management([BOOKMARK], { followers: {} })
					.find('[data-testid="active-filters-source-line"]')
					.exists(),
			).toBe(false)
		})

		it('REQ-CWF-007: shows no address while nothing is filtered, and the Drilldown look stays the default', () => {
			expect(
				management([])
					.find('[data-testid="active-filters-address"]')
					.exists(),
			).toBe(false)

			const drilldown = mount(ActiveFiltersPanel, {
				props: {
					clauses: [CLICK],
					card: true,
					widgetNames: { 'w-gemeenten': 'Inwoners per gemeente' },
					address: 'x',
				},
			})
			expect(
				drilldown
					.find('[data-testid="active-filters"]')
					.attributes('data-look'),
			).toBe('drilldown')
			expect(drilldown.find('.active-filters__heading').text()).toBe(
				'Active filters',
			)
			expect(
				drilldown
					.find('[data-testid="active-filters-source-line"]')
					.exists(),
			).toBe(false)
			expect(
				drilldown.find('[data-testid="active-filters-address"]').exists(),
			).toBe(false)
			expect(drilldown.find('[data-testid="reset-filters"]').text()).toBe(
				'Reset filters',
			)
		})
	})
})
