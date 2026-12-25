/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The discussion widget shows the open dashboard's conversation on shared
 * and group dashboards, says that a discussion needs a shared dashboard on
 * any other, and renders and requests nothing without OpenRegister and Talk
 * (dashboard-discussion-widget, REQ-LEAF-002 to -004).
 *
 * @spec openspec/changes/dashboard-discussion-widget/specs/dashboard-talk-leaf/spec.md#requirement-req-leaf-002-the-discussion-is-a-widget-on-shared-dashboards
 */

import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import DiscussionWidget from '../DiscussionWidget.vue'

const listShares = vi.hoisted(() => vi.fn())
vi.mock('../../../../services/api.js', () => ({ api: { listShares } }))

const TabStub = {
	name: 'CnIntegrationTab',
	props: ['integrationId', 'register', 'schema', 'objectId'],
	template: '<div class="tab-stub" />',
}

/**
 * Mount the widget with the page's discussion context.
 *
 * @param {object|null} context `{dashboard, sharedWithMe, currentUserId}`, or null for no page.
 * @return {import('@vue/test-utils').VueWrapper}
 */
function mountWidget(context) {
	return mount(DiscussionWidget, {
		props: { content: {} },
		global: {
			stubs: { CnIntegrationTab: TabStub },
			provide:
				context === null ? {} : { dashboardDiscussionContext: ref(context) },
		},
	})
}

/**
 * The widget's state attribute, or null when it renders nothing.
 *
 * @param {import('@vue/test-utils').VueWrapper} wrapper The mount.
 * @return {string|null}
 */
function stateOf(wrapper) {
	const section = wrapper.find('[data-testid="dashboard-discussion"]')
	return section.exists() ? section.attributes('data-state') : null
}

beforeEach(() => {
	window.OC = {
		...(window.OC || {}),
		appswebroots: { openregister: '/apps/openregister', spreed: '/apps/spreed' },
	}
	listShares.mockReset()
})

afterEach(() => {
	delete window.OC.appswebroots
})

describe('DiscussionWidget', () => {
	it('mounts the talk leaf on a group dashboard, keyed by the dashboard uuid', () => {
		const tab = mountWidget({
			dashboard: { id: 1, uuid: 'g-1', type: 'group_shared' },
		}).findComponent(TabStub)
		expect(tab.props()).toEqual({
			integrationId: 'talk',
			register: 'launchpad',
			schema: 'dashboard',
			objectId: 'g-1',
		})
	})

	it("mounts on my dashboard once its shares are read, and asks nothing for someone else's", async () => {
		listShares.mockResolvedValue({
			data: [{ shareType: 'user', shareWith: 'bob' }],
		})
		const mine = mountWidget({
			dashboard: { id: 7, uuid: 'u-7', type: 'user', userId: 'alice' },
			currentUserId: 'alice',
		})
		expect(mine.findComponent(TabStub).exists()).toBe(false)
		await flushPromises()
		expect(stateOf(mine)).toBe('shown')
		expect(listShares).toHaveBeenCalledWith(7)

		listShares.mockClear()
		const theirs = mountWidget({
			dashboard: { id: 8, uuid: 'u-8', type: 'user', userId: 'carol' },
			currentUserId: 'alice',
			sharedWithMe: [{ id: 8 }],
		})
		expect(listShares).not.toHaveBeenCalled()
		expect(stateOf(theirs)).toBe('shown')
	})

	/** @spec openspec/changes/archive/2026-11-24-sharing-tab-embed-and-conversation/specs/dashboard-talk-leaf/spec.md#requirement-the-conversation-is-switched-on-from-the-sharing-tab-req-leaf-006 */
	it('says the conversation is switched off, and mounts no leaf, when its Sharing switch is off', () => {
		const wrapper = mountWidget({
			dashboard: {
				id: 1,
				uuid: 'g-1',
				type: 'group_shared',
				conversationEnabled: 0,
			},
		})
		expect(stateOf(wrapper)).toBe('switched-off')
		expect(wrapper.findComponent(TabStub).exists()).toBe(false)
	})

	it('says a discussion needs a shared dashboard on my unshared dashboard, and mounts no leaf', async () => {
		listShares.mockResolvedValue({ data: [] })
		const wrapper = mountWidget({
			dashboard: { id: 7, uuid: 'u-7', type: 'user', userId: 'alice' },
			currentUserId: 'alice',
		})
		await flushPromises()
		expect(stateOf(wrapper)).toBe('needs-share')
		expect(wrapper.find('[data-testid="discussion-needs-share"]').exists()).toBe(
			true,
		)
		expect(wrapper.findComponent(TabStub).exists()).toBe(false)
	})

	it('requests nothing on an admin template', () => {
		const wrapper = mountWidget({
			dashboard: { id: 3, uuid: 't-3', type: 'admin_template' },
			currentUserId: 'alice',
		})
		expect(listShares).not.toHaveBeenCalled()
		expect(stateOf(wrapper)).toBe('needs-share')
		expect(wrapper.findComponent(TabStub).exists()).toBe(false)
	})

	it('renders and requests nothing without Talk', async () => {
		window.OC.appswebroots = { openregister: '/apps/openregister' }
		const wrapper = mountWidget({
			dashboard: { id: 7, uuid: 'u-7', type: 'user', userId: 'alice' },
			currentUserId: 'alice',
		})
		await flushPromises()
		expect(listShares).not.toHaveBeenCalled()
		expect(
			stateOf(
				mountWidget({
					dashboard: { id: 1, uuid: 'g-1', type: 'group_shared' },
				}),
			),
		).toBe(null)
		expect(wrapper.html()).toBe('<!--v-if-->')
	})

	it('renders and requests nothing without OpenRegister', async () => {
		window.OC.appswebroots = { spreed: '/apps/spreed' }
		const wrapper = mountWidget({
			dashboard: { id: 1, uuid: 'g-1', type: 'group_shared' },
		})
		await flushPromises()
		expect(stateOf(wrapper)).toBe(null)
		expect(listShares).not.toHaveBeenCalled()
	})

	it('renders nothing outside the page (a public dashboard has no discussion context)', () => {
		expect(stateOf(mountWidget(null))).toBe(null)
		expect(listShares).not.toHaveBeenCalled()
	})

	it('follows the page to another dashboard', async () => {
		const context = ref({
			dashboard: { id: 1, uuid: 'g-1', type: 'group_shared' },
		})
		const wrapper = mount(DiscussionWidget, {
			props: { content: {} },
			global: {
				stubs: { CnIntegrationTab: TabStub },
				provide: { dashboardDiscussionContext: context },
			},
		})
		expect(wrapper.findComponent(TabStub).props('objectId')).toBe('g-1')
		context.value = {
			dashboard: { id: 2, uuid: 'g-2', type: 'group_shared' },
		}
		await flushPromises()
		expect(wrapper.findComponent(TabStub).props('objectId')).toBe('g-2')
	})
})

describe('DiscussionWidget preview', () => {
	it('draws its sample conversation for the miniature and requests nothing', () => {
		const wrapper = mount(DiscussionWidget, {
			props: {
				preview: true,
				content: {
					sampleMessages: [
						{ author: 'Anna', text: 'Agenda for Thursday' },
					],
				},
			},
			global: { stubs: { CnIntegrationTab: TabStub } },
		})
		expect(wrapper.text()).toContain('Agenda for Thursday')
		expect(wrapper.findComponent(TabStub).exists()).toBe(false)
		expect(listShares).not.toHaveBeenCalled()
	})
})
