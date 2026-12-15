/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest unit tests for `AnalyticsRetentionSettings.vue`, the Retention card
 * of board LpAdminAnalytics (REQ-ANLT-009).
 */

import { showError, showSuccess } from '@nextcloud/dialogs'
import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import AnalyticsRetentionSettings from '../AnalyticsRetentionSettings.vue'
import { api } from '../../../services/api.js'
import { logger } from '../../../utils/logger.js'

vi.mock('@nextcloud/l10n', () => ({
	t: (_app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (_m, key) => vars[key] ?? `{${key}}`),
}))
vi.mock('@nextcloud/dialogs', () => ({ showSuccess: vi.fn(), showError: vi.fn() }))
vi.mock('../../../utils/logger.js', () => ({ logger: { error: vi.fn() } }))
vi.mock('../../../services/api.js', () => ({
	api: { getAnalyticsRetention: vi.fn(), updateAnalyticsRetention: vi.fn() },
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnSettingsSection: {
		name: 'CnSettingsSection',
		props: ['name'],
		template: '<section :data-name="name" v-bind="$attrs"><slot /></section>',
	},
	NcButton: {
		name: 'NcButton',
		emits: ['click'],
		template: '<button @click="$emit(\'click\')"><slot /></button>',
	},
	NcTextField: {
		name: 'NcTextField',
		props: ['modelValue', 'label'],
		emits: ['update:modelValue'],
		template:
			'<input :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)">',
	},
}))

async function mountCard() {
	const wrapper = mount(AnalyticsRetentionSettings)
	await flushPromises()
	return wrapper
}

beforeEach(() => {
	vi.clearAllMocks()
	api.getAnalyticsRetention.mockResolvedValue({
		data: { days: 90, min: 30, max: 3650 },
	})
	api.updateAnalyticsRetention.mockResolvedValue({
		data: { days: 30, min: 30, max: 3650 },
	})
})

describe('AnalyticsRetentionSettings', () => {
	it('shows the window in force and its bounds', async () => {
		const wrapper = await mountCard()
		expect(wrapper.find('input').element.value).toBe('90')
		expect(wrapper.text()).toContain('Between 30 and 3650 days.')
	})

	it('stores the entered window and shows what the server keeps', async () => {
		const wrapper = await mountCard()
		await wrapper.find('input').setValue('10')
		await wrapper
			.find('[data-testid="admin-analytics-retention-save"]')
			.trigger('click')
		await flushPromises()

		expect(api.updateAnalyticsRetention).toHaveBeenCalledWith(10)
		expect(wrapper.find('input').element.value).toBe('30')
		expect(showSuccess).toHaveBeenCalled()
	})

	it('refuses a value that is not a number', async () => {
		const wrapper = await mountCard()
		await wrapper.find('input').setValue('')
		await wrapper.vm.save()
		expect(api.updateAnalyticsRetention).not.toHaveBeenCalled()
		expect(showError).toHaveBeenCalledWith('Enter a number of days')
	})

	it('logs a failed load and a failed save', async () => {
		api.getAnalyticsRetention.mockRejectedValue(new Error('x'))
		api.updateAnalyticsRetention.mockRejectedValue(new Error('y'))
		const wrapper = await mountCard()
		expect(wrapper.vm.loading).toBe(false)
		await wrapper.vm.save()
		expect(logger.error).toHaveBeenCalledWith(
			'Failed to load the analytics retention',
			expect.any(Error),
		)
		expect(logger.error).toHaveBeenCalledWith(
			'Failed to save the analytics retention',
			expect.any(Error),
		)
		expect(wrapper.vm.saving).toBe(false)
	})

	it('reads an answer wrapped in data and ignores missing fields', async () => {
		const wrapper = await mountCard()
		wrapper.vm.apply({ data: { days: 400 } })
		expect(wrapper.vm.days).toBe(400)
		wrapper.vm.apply(null)
		expect(wrapper.vm.days).toBe(400)
	})
})
