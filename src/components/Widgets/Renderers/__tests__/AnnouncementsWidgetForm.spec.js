/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Set up widget: Announcements picks its category from the categories the
 * stored announcements use (#3744).
 */

import { NcSelect } from '@nextcloud/vue'
import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import AnnouncementsWidgetForm from '../AnnouncementsWidgetForm.vue'
import { announcementsApi } from '../../../../services/announcementsApi.js'

vi.mock('../../../../services/announcementsApi.js', () => ({
	announcementsApi: { list: vi.fn() },
}))

function categorySelect(wrapper) {
	return wrapper
		.findAllComponents(NcSelect)
		.find((select) => select.props('inputLabel') === 'Category')
}

beforeEach(() => {
	announcementsApi.list.mockReset()
})

describe('AnnouncementsWidgetForm category', () => {
	it('offers All categories plus the used and followed categories', async () => {
		announcementsApi.list.mockResolvedValue({
			announcements: [
				{ category: 'HR' },
				{ category: 'IT' },
				{ category: '' },
				{ category: 'HR' },
			],
			followedCategories: ['Events'],
		})
		const wrapper = mount(AnnouncementsWidgetForm)
		await flushPromises()
		expect(
			categorySelect(wrapper)
				.props('options')
				.map((option) => option.value),
		).toEqual(['', 'Events', 'HR', 'IT'])
		expect(categorySelect(wrapper).props('modelValue')).toBe('')
	})

	it('keeps a stored category that announcements use', async () => {
		announcementsApi.list.mockResolvedValue({
			announcements: [{ category: 'HR' }],
			followedCategories: [],
		})
		const wrapper = mount(AnnouncementsWidgetForm, {
			props: { editingWidget: { content: { category: 'HR', limit: 5 } } },
		})
		await flushPromises()
		expect(categorySelect(wrapper).props('modelValue')).toBe('HR')
		expect(wrapper.emitted('update:content')).toBeUndefined()
	})

	it('falls back to all categories when the stored one matches no announcement', async () => {
		announcementsApi.list.mockResolvedValue({
			announcements: [{ category: 'HR' }],
			followedCategories: [],
		})
		const wrapper = mount(AnnouncementsWidgetForm, {
			props: {
				editingWidget: { content: { category: 'fdgtrefsda', limit: 5 } },
			},
		})
		await flushPromises()
		expect(categorySelect(wrapper).props('modelValue')).toBe('')
		expect(wrapper.emitted('update:content').at(-1)[0]).toMatchObject({
			category: '',
			limit: 5,
		})
	})

	it('keeps the stored category as its only choice when the list cannot be read', async () => {
		announcementsApi.list.mockRejectedValue(new Error('offline'))
		const wrapper = mount(AnnouncementsWidgetForm, {
			props: { editingWidget: { content: { category: 'HR' } } },
		})
		await flushPromises()
		expect(
			categorySelect(wrapper)
				.props('options')
				.map((option) => option.value),
		).toEqual(['', 'HR'])
		expect(categorySelect(wrapper).props('modelValue')).toBe('HR')
	})
})
