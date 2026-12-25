/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ActiveFiltersWidgetForm: the active-filters card's one setting, its look:
 * Drilldown by default, Management on choice (REQ-CWF-007, boards
 * LpDemoDrilldown and LpManagement).
 */

import { NcCheckboxRadioSwitch } from '@nextcloud/vue'
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import ActiveFiltersWidgetForm from '../ActiveFiltersWidgetForm.vue'

describe('ActiveFiltersWidgetForm', () => {
	it('REQ-CWF-007: offers Drilldown and Management, Drilldown chosen, and emits no display for it', () => {
		const wrapper = mount(ActiveFiltersWidgetForm)
		const radios = wrapper.findAllComponents(NcCheckboxRadioSwitch)

		expect(radios.map((radio) => radio.props('value'))).toEqual([
			'drilldown',
			'management',
		])
		expect(radios[0].props('modelValue')).toBe('drilldown')
		expect(wrapper.emitted('update:content').at(-1)).toEqual([{}])
		expect(wrapper.vm.validate()).toEqual([])
	})

	it('REQ-CWF-007: choosing Management emits it and keeps the other content keys', async () => {
		const wrapper = mount(ActiveFiltersWidgetForm, {
			props: { editingWidget: { content: { showActions: false } } },
		})

		wrapper
			.findAllComponents(NcCheckboxRadioSwitch)[1]
			.vm.$emit('update:modelValue', 'management')
		await wrapper.vm.$nextTick()
		expect(wrapper.emitted('update:content').at(-1)).toEqual([
			{ showActions: false, display: 'management' },
		])

		wrapper.vm.setDisplay('nonsense')
		expect(wrapper.emitted('update:content').at(-1)).toEqual([
			{ showActions: false },
		])
	})

	it('REQ-CWF-007: an edited Management card opens on Management', () => {
		const wrapper = mount(ActiveFiltersWidgetForm, {
			props: { editingWidget: { content: { display: 'management' } } },
		})

		expect(
			wrapper.findAllComponents(NcCheckboxRadioSwitch)[1].props('modelValue'),
		).toBe('management')
	})
})
