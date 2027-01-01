/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Spend analytics content form from the component library, as launchpad
 * registers it: an out-of-enum view mode is refused by validate(), which is
 * what keeps the Add/Save button disabled (REQ-SAW-003).
 */

import SpendAnalyticsWidgetForm from '@conduction/nextcloud-vue/dist/esm/components/CnSpendAnalyticsWidgetForm/CnSpendAnalyticsWidgetForm.vue.js'
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

describe('spend analytics content form', () => {
	it('accepts its default content', () => {
		const wrapper = mount(SpendAnalyticsWidgetForm)

		expect(wrapper.vm.validate()).toEqual([])
	})

	it('rejects a view mode outside the enum, so Add/Save stays disabled', async () => {
		const wrapper = mount(SpendAnalyticsWidgetForm)

		wrapper.vm.viewMode = 'forecast'
		await wrapper.vm.$nextTick()

		const errors = wrapper.vm.validate()
		expect(errors).not.toEqual([])
		expect(errors).toContain('Invalid view mode')
	})
})
