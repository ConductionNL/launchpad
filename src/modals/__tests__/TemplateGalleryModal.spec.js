/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * TemplateGalleryModal (organisation-default-is-a-normal-dashboard task 4):
 * lists what GET /api/templates/gallery offers and emits `use` once with the
 * chosen template; an empty gallery and a failed load each say so. Only
 * HTTP, the router and l10n are mocked.
 */

import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import TemplateGalleryModal from '../TemplateGalleryModal.vue'

vi.mock('@nextcloud/axios', () => ({
	default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (path) => `/index.php${path}`,
	generateRemoteUrl: (service) => `/remote.php/${service}`,
	generateOcsUrl: (path) => `/ocs/v2.php${path}`,
}))
vi.mock('@nextcloud/l10n', () => ({
	t: (_app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (_m, k) => vars[k] ?? `{${k}}`),
	n: (_app, one, many, count) =>
		(count === 1 ? one : many).replace('%n', String(count)),
}))
vi.mock(
	'@conduction/nextcloud-vue',
	() => import('./helpers/scheduledExportStubs.js'),
)

const templates = [
	{
		uuid: 'tpl-sales',
		name: 'Sales',
		description: 'Leads and quotes',
		category: 'Teams',
		previewImage: null,
		widgetCount: 3,
	},
	{
		uuid: 'tpl-service',
		name: 'Service',
		description: null,
		category: null,
		previewImage: null,
		widgetCount: 1,
	},
]

describe('TemplateGalleryModal', () => {
	beforeEach(() => {
		vi.clearAllMocks()
	})

	it('lists the offered templates and emits use once with the chosen one', async () => {
		axios.get.mockResolvedValue({ data: { status: 'success', templates } })
		const wrapper = mount(TemplateGalleryModal, { props: { open: true } })
		await flushPromises()

		expect(axios.get).toHaveBeenCalledWith(
			'/index.php/apps/launchpad/api/templates/gallery',
		)
		const items = wrapper.findAll('[data-testid="template-gallery-item"]')
		expect(items.map((i) => i.find('h3').text())).toEqual(['Sales', 'Service'])
		expect(items[0].text()).toContain('3 widgets')
		expect(items[1].text()).toContain('1 widget')

		await items[0].find('[data-testid="template-gallery-use"]').trigger('click')
		await items[1].find('[data-testid="template-gallery-use"]').trigger('click')
		expect(wrapper.emitted('use')).toEqual([
			[{ uuid: 'tpl-sales', name: 'Sales' }],
		])
	})

	it('says so when the gallery offers nothing', async () => {
		axios.get.mockResolvedValue({ data: { status: 'success', templates: [] } })
		const wrapper = mount(TemplateGalleryModal, { props: { open: true } })
		await flushPromises()
		expect(wrapper.find('[data-testid="template-gallery-empty"]').text()).toBe(
			'There are no templates for you yet.',
		)
	})

	it('says so when the gallery cannot be loaded', async () => {
		axios.get.mockRejectedValue(new Error('500'))
		const wrapper = mount(TemplateGalleryModal, { props: { open: true } })
		await flushPromises()
		expect(wrapper.find('[data-testid="template-gallery-error"]').text()).toBe(
			'The templates could not be loaded.',
		)
		expect(wrapper.emitted('use')).toBeUndefined()
	})
})
