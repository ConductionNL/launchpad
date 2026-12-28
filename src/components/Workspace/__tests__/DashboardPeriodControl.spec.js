/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The period control offers This month, Quarter and Year with This month
 * first, shows the chosen period, and reports a pick as `update:period`
 * (REQ-DPD-002).
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { h } from 'vue'
import DashboardPeriodControl from '../DashboardPeriodControl.vue'

vi.mock('@nextcloud/l10n', () => ({ t: (_app, text) => text }))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnSegmentedControl: {
		name: 'CnSegmentedControl',
		props: ['modelValue', 'options', 'ariaLabel', 'size'],
		emits: ['update:modelValue'],
		render() {
			return h('div', { class: 'segmented' })
		},
	},
}))

describe('DashboardPeriodControl', () => {
	it('REQ-DPD-002: offers This month first, then Quarter and Year', () => {
		const control = mount(DashboardPeriodControl).findComponent({
			name: 'CnSegmentedControl',
		})

		expect(control.props('options')).toEqual([
			{ value: 'month', label: 'This month' },
			{ value: 'quarter', label: 'Quarter' },
			{ value: 'year', label: 'Year' },
		])
		expect(control.props('ariaLabel')).toBe('Period')
	})

	it('REQ-DPD-002: starts on the month and shows the chosen period', () => {
		const fresh = mount(DashboardPeriodControl).findComponent({
			name: 'CnSegmentedControl',
		})
		const chosen = mount(DashboardPeriodControl, {
			props: { period: 'year' },
		}).findComponent({ name: 'CnSegmentedControl' })

		expect(fresh.props('modelValue')).toBe('month')
		expect(chosen.props('modelValue')).toBe('year')
	})

	it('REQ-DPD-002: reports a pick as update:period', async () => {
		const wrapper = mount(DashboardPeriodControl)

		await wrapper
			.findComponent({ name: 'CnSegmentedControl' })
			.vm.$emit('update:modelValue', 'quarter')

		expect(wrapper.emitted('update:period')).toEqual([['quarter']])
	})
})
