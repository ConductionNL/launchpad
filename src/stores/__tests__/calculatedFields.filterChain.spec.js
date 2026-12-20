// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>

/**
 * A filter that reaches two source widgets re-evaluates the calculated field
 * reading both once both have reported their refreshed data, and the order of
 * evaluation does not depend on which widget answers first or where the
 * widgets sit on the dashboard (REQ-CALC-003, scenario 'Filter chain with
 * multiple affected fields').
 *
 * @spec openspec/changes/widget-calculated-fields/specs/calculated-fields/spec.md#requirement-req-calc-003-client-side-evaluator-reactive-to-filter-changes
 */

import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it } from 'vitest'
import { useCalculatedFieldsStore } from '../calculatedFields.js'
import { parse } from '../../utils/calculatedFields/parser.js'

const EXPRESSION = 'widget:w1.revenue / widget:w2.cost'

/**
 * The three widgets of the scenario: two sources and the calculated one.
 *
 * @return {object[]}
 */
function widgets() {
	return [
		{ id: 'w1' },
		{ id: 'w2' },
		{
			id: 'w3',
			calculatedFields: [
				{
					name: 'ratio',
					expression: EXPRESSION,
					compiledExpression: parse(EXPRESSION, {
						calculatedNames: ['ratio'],
					}),
				},
			],
		},
	]
}

/**
 * A store holding the dashboard before the filter change: revenue 100, cost 50.
 *
 * @param {object[]} list The widgets in dashboard order.
 * @return {object}
 */
function dashboard(list = widgets()) {
	const store = useCalculatedFieldsStore()
	store.setWidgets(list)
	store.setWidgetData('w1', { revenue: 100 })
	store.setWidgetData('w2', { cost: 50 })
	return store
}

describe('calculated fields: a filter chain over two source widgets', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
	})

	it('recomputes the calculated field from both refreshed widgets once both have reported', () => {
		const store = dashboard()
		expect(store.valuesOf('w3').ratio).toBe(2)

		store.setFilters([{ field: 'year', operator: 'eq', value: 2026 }])
		store.setWidgetData('w1', { revenue: 30 })
		store.setWidgetData('w2', { cost: 10 })

		expect(store.filterRevision).toBe(1)
		expect(store.valuesOf('w3').ratio).toBe(3)
		expect(store.errorsOf('w3')).toEqual({})
	})

	it('ends on the same value whichever source widget answers first', () => {
		const store = dashboard()
		store.setFilters([{ field: 'year', operator: 'eq', value: 2026 }])
		store.setWidgetData('w2', { cost: 10 })
		store.setWidgetData('w1', { revenue: 30 })

		expect(store.valuesOf('w3').ratio).toBe(3)
	})

	it('evaluates in the same order whatever the widget order on the dashboard', () => {
		const forward = dashboard(widgets())
		const forwardValues = JSON.parse(JSON.stringify(forward.values))

		setActivePinia(createPinia())
		const reversed = dashboard(widgets().reverse())

		expect(reversed.values).toEqual(forwardValues)
		expect(reversed.valuesOf('w3').ratio).toBe(2)
	})
})
