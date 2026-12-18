/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

import { mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import ImageHost from '../ImageHost.vue'
import { imageSites } from '../../../../utils/loadInitialState.js'

vi.mock('../../../../utils/loadInitialState.js', () => ({ imageSites: vi.fn() }))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnImageWidget: {
		name: 'CnImageWidget',
		props: ['content'],
		template: '<img class="cn-image" :src="content.url">',
	},
}))

beforeEach(() => {
	imageSites.mockReset()
})

describe('ImageHost (REQ-IMG-006, REQ-ASET-023)', () => {
	it('shows the sentence for an image the mode refuses', () => {
		imageSites.mockReturnValue({ mode: 'none', hosts: [] })
		const wrapper = mount(ImageHost, {
			props: { content: { url: 'https://example.com/banner.png' } },
		})

		expect(wrapper.find('[data-testid="blocked-site-notice"]').text()).toContain(
			'Your organisation allows no websites in widgets',
		)
		expect(wrapper.find('.cn-image').exists()).toBe(false)
	})

	it('renders the image when the list holds its host', () => {
		imageSites.mockReturnValue({ mode: 'list', hosts: ['example.com'] })
		const wrapper = mount(ImageHost, {
			props: { content: { url: 'https://example.com/banner.png' } },
		})

		expect(wrapper.find('.cn-image').attributes('src')).toBe(
			'https://example.com/banner.png',
		)
	})

	it('renders the image when the page does not say what images may load', () => {
		imageSites.mockReturnValue(null)
		const wrapper = mount(ImageHost, {
			props: { content: { url: 'https://example.net/photo.png' } },
		})

		expect(wrapper.find('.cn-image').exists()).toBe(true)
	})
})
