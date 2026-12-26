/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import BlockedSiteNotice from '../BlockedSiteNotice.vue'

describe('BlockedSiteNotice (REQ-ASET-023)', () => {
	it.each([
		['blocked-none', 'Your organisation allows no websites in widgets'],
		[
			'blocked-list',
			'feeds.example.net is not on the list of allowed websites for fetching',
		],
		[
			'blocked-private',
			'feeds.example.net is a private or local address, which Launchpad never fetches',
		],
	])('says why for %s, with the Security line', (reason, sentence) => {
		const wrapper = mount(BlockedSiteNotice, {
			props: { reason, url: 'feeds.example.net' },
		})

		expect(wrapper.find('.blocked-site-notice__sentence').text()).toBe(sentence)
		expect(wrapper.find('.blocked-site-notice__line').text()).toBe(
			'An administrator changes this under Security',
		)
		expect(wrapper.find('.blocked-site-notice__icon').exists()).toBe(true)
	})

	it('reads the reason from a server answer and names the embed purpose', () => {
		const wrapper = mount(BlockedSiteNotice, {
			props: {
				reason: { reason: 'host_not_allowed' },
				url: 'https://status.example.net/board',
				purpose: 'embed',
			},
		})

		expect(wrapper.find('.blocked-site-notice__sentence').text()).toBe(
			'status.example.net is not on the list of allowed websites for embedding',
		)
	})

	it('renders nothing for another failure', () => {
		const wrapper = mount(BlockedSiteNotice, {
			props: { reason: 'unreachable', url: 'example.net' },
		})

		expect(wrapper.find('[data-testid="blocked-site-notice"]').exists()).toBe(
			false,
		)
	})
})
