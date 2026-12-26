/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest for announcement-single-display (REQ-ANN-014): the announcements
 * widget's `single` display draws one announcement as board LpIntranet's
 * card, a manager sees the confirmed count, a reader does not, and the form
 * keeps the display and the named announcement.
 *
 * @spec openspec/specs/announcements/spec.md
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { featureNote } from '../../../Announcements/AnnouncementFeatureCard.vue'
import AnnouncementsWidget from '../AnnouncementsWidget.vue'
import AnnouncementsWidgetForm from '../AnnouncementsWidgetForm.vue'
import { announcementsApi } from '../../../../services/announcementsApi.js'

vi.mock('@nextcloud/l10n', async (importOriginal) => ({
	...(await importOriginal()),
	t: (_app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (_m, key) => vars[key] ?? `{${key}}`),
	translate: (_app, text) => text,
	getCanonicalLocale: () => 'en-GB',
}))
vi.mock('../../../../services/announcementsApi.js', () => ({
	announcementsApi: {
		list: vi.fn(),
		readState: vi.fn(),
		markSeen: vi.fn(),
		confirmRead: vi.fn(),
		receiptCounts: vi.fn(),
	},
}))
vi.mock('../../../../utils/logger.js', () => ({ logger: { error: vi.fn() } }))

const WOO = '5d0c3a91-7e2b-4f60-9a1d-2b8e6c4f0a11'
const NEWS = [
	{
		uuid: 'newer',
		kind: 'news',
		title: 'Canteen closed',
		body: 'Friday.',
		category: 'Facilities',
		publishAt: '2026-12-11T07:00:00Z',
	},
	{
		uuid: WOO,
		kind: 'news',
		title: 'New way of working for Woo requests from 1 November',
		body: 'From 1 November you register every Woo request in dossiq.',
		category: 'Announcement',
		authorName: 'Team informatie',
		requiresConfirmation: 1,
		confirmBefore: '2026-10-09T12:00:00Z',
		publishAt: '2026-12-10T08:30:00Z',
	},
	{
		uuid: 'notice',
		kind: 'notice',
		title: 'Maintenance',
		category: 'Announcement',
	},
]

const stubs = {
	NcButton: {
		props: ['disabled', 'href', 'variant'],
		emits: ['click'],
		template:
			'<a v-if="href" :href="href" class="nc-button"><slot name="icon" /><slot /></a><button v-else type="button" class="nc-button" :data-variant="variant" :disabled="disabled" @click="$emit(\'click\')"><slot name="icon" /><slot /></button>',
	},
	NcSelect: true,
	NcCheckboxRadioSwitch: true,
	NcTextField: true,
	AnnouncementModal: true,
}

function mountWidget(content) {
	return mount(AnnouncementsWidget, { props: { content }, global: { stubs } })
}

describe('announcements widget, display single (REQ-ANN-014)', () => {
	beforeEach(() => {
		vi.clearAllMocks()
		announcementsApi.readState.mockResolvedValue({
			seen: [],
			confirmed: [],
			closed: [],
		})
		announcementsApi.markSeen.mockResolvedValue({})
		announcementsApi.confirmRead.mockResolvedValue({})
		announcementsApi.receiptCounts.mockResolvedValue({
			[WOO]: { seen: 150, confirmed: 128, audience: 164 },
		})
	})

	it('shows the named announcement as the board card with its count for a manager', async () => {
		announcementsApi.list.mockResolvedValue({
			announcements: NEWS,
			reactions: {},
			followedCategories: [],
			canAuthor: true,
		})
		const wrapper = mountWidget({
			display: 'single',
			announcement: WOO,
			frame: 'announcement',
		})
		await flushPromises()

		const card = wrapper.find('[data-test="announcement-feature"]')
		expect(card.exists()).toBe(true)
		expect(wrapper.findAll('[data-test="announcement-feature"]')).toHaveLength(1)
		expect(card.find('h3').text()).toBe(
			'New way of working for Woo requests from 1 November',
		)
		expect(card.text()).toContain('Announcement')
		expect(
			card.find('[data-test="announcement-feature-required"]').text(),
		).toContain('Required')
		expect(card.find('[data-test="announcement-feature-meta"]').text()).toMatch(
			/^Team informatie · /,
		)
		expect(
			card.find('[data-test="announcement-feature-note"]').text(),
		).toContain(
			'128 of 164 colleagues confirmed · check and x both count as read',
		)
		expect(
			card
				.find('[data-test="announcement-confirm-read"]')
				.attributes('data-variant'),
		).toBe('primary')
		expect(
			card.find('[data-test="announcement-confirm-read"]').text(),
		).toContain('I have read this')
		expect(card.find('[data-test="announcement-close"]').exists()).toBe(true)
		expect(card.find('[data-test="announcement-open"]').text()).toContain(
			'Open announcement',
		)
		expect(
			card.find('[data-test="announcement-manage"]').attributes('href'),
		).toContain(WOO)
		expect(wrapper.find('[data-test="announcements-category"]').exists()).toBe(
			false,
		)
		expect(announcementsApi.receiptCounts).toHaveBeenCalledWith([WOO])
		expect(announcementsApi.markSeen).toHaveBeenCalledWith([WOO])
	})

	it('shows a reader no count and no Manage, and asks for no counts', async () => {
		announcementsApi.list.mockResolvedValue({
			announcements: NEWS,
			reactions: {},
			followedCategories: [],
			canAuthor: false,
		})
		const wrapper = mountWidget({ display: 'single', announcement: WOO })
		await flushPromises()

		const note = wrapper.find('[data-test="announcement-feature-note"]').text()
		expect(note).toContain('Confirm before')
		expect(note).not.toContain('colleagues confirmed')
		expect(wrapper.find('[data-test="announcement-manage"]').exists()).toBe(
			false,
		)
		expect(announcementsApi.receiptCounts).not.toHaveBeenCalled()
	})

	it('without a named announcement shows the first one the placement lists', async () => {
		announcementsApi.list.mockResolvedValue({
			announcements: NEWS,
			reactions: {},
			followedCategories: [],
			canAuthor: false,
		})
		const wrapper = mountWidget({ display: 'single', category: 'Announcement' })
		await flushPromises()

		expect(wrapper.findAll('[data-test="announcement-feature"]')).toHaveLength(1)
		expect(wrapper.find('h3').text()).toContain('Woo requests')
	})

	it('shows "No announcements" once the reader closed it', async () => {
		announcementsApi.list.mockResolvedValue({
			announcements: NEWS,
			reactions: {},
			followedCategories: [],
			canAuthor: false,
		})
		announcementsApi.readState.mockResolvedValue({
			seen: [WOO],
			confirmed: [WOO],
			closed: [WOO],
		})
		const wrapper = mountWidget({ display: 'single', announcement: WOO })
		await flushPromises()

		expect(wrapper.find('[data-test="announcement-feature"]').exists()).toBe(
			false,
		)
		expect(wrapper.text()).toContain('No announcements')
	})

	it('the check confirms, says Read and counts the manager at once', async () => {
		announcementsApi.list.mockResolvedValue({
			announcements: NEWS,
			reactions: {},
			followedCategories: [],
			canAuthor: true,
		})
		const wrapper = mountWidget({ display: 'single', announcement: WOO })
		await flushPromises()

		await wrapper
			.find('[data-test="announcement-confirm-read"]')
			.trigger('click')
		await flushPromises()

		expect(announcementsApi.confirmRead).toHaveBeenCalledWith(WOO, 'check')
		expect(
			wrapper.find('[data-test="announcement-confirm-read"]').text(),
		).toContain('Read')
		expect(
			wrapper.find('[data-test="announcement-feature-note"]').text(),
		).toContain('129 of 164 colleagues confirmed')
	})

	it('the x confirms and hides the card', async () => {
		announcementsApi.list.mockResolvedValue({
			announcements: NEWS,
			reactions: {},
			followedCategories: [],
			canAuthor: true,
		})
		const wrapper = mountWidget({ display: 'single', announcement: WOO })
		await flushPromises()

		await wrapper.find('[data-test="announcement-close"]').trigger('click')
		await flushPromises()

		expect(announcementsApi.confirmRead).toHaveBeenCalledWith(WOO, 'x')
		expect(wrapper.find('[data-test="announcement-feature"]').exists()).toBe(
			false,
		)
	})
})

describe('announcements widget, small single card (REQ-ANN-016)', () => {
	beforeEach(() => {
		vi.clearAllMocks()
		announcementsApi.readState.mockResolvedValue({
			seen: [],
			confirmed: [],
			closed: [],
		})
		announcementsApi.markSeen.mockResolvedValue({})
		announcementsApi.receiptCounts.mockResolvedValue({
			[WOO]: { seen: 150, confirmed: 128, audience: 164 },
		})
	})

	it("draws LpToday's small card: no Required chip, Read and Open, the deadline without the note", async () => {
		announcementsApi.list.mockResolvedValue({
			announcements: NEWS,
			reactions: {},
			followedCategories: [],
			canAuthor: false,
		})
		const wrapper = mountWidget({
			display: 'single',
			category: 'Announcement',
			cardSize: 'small',
			frame: 'announcement',
		})
		await flushPromises()

		const card = wrapper.find('[data-test="announcement-feature"]')
		expect(card.classes()).toContain('announcement-feature--small')
		expect(
			card.find('[data-test="announcement-feature-required"]').exists(),
		).toBe(false)
		expect(card.find('[data-test="announcement-confirm-read"]').text()).toBe(
			'Read',
		)
		expect(card.find('[data-test="announcement-open"]').text()).toBe('Open')
		const note = card.find('[data-test="announcement-feature-note"]').text()
		expect(note).toContain('Confirm before')
		expect(note).not.toContain('both count as read')
	})
})

describe('featureNote', () => {
	it('joins the deadline and the count, and leaves out what is missing', () => {
		expect(
			featureNote('Confirm before 9 October', {
				confirmed: 128,
				audience: 164,
			}),
		).toBe('Confirm before 9 October · 128 of 164 colleagues confirmed')
		expect(featureNote('Confirm before 9 October', null)).toBe(
			'Confirm before 9 October',
		)
		expect(featureNote('', { confirmed: 3, audience: 0 })).toBe('')
		expect(featureNote('Confirm before 9 October', null, true)).toBe(
			'Confirm before 9 October · check and x both count as read',
		)
	})
})

describe('announcements widget form keeps the single display', () => {
	it('keeps display single and the named announcement on a change', async () => {
		announcementsApi.list.mockResolvedValue({
			announcements: NEWS,
			followedCategories: [],
		})
		const wrapper = mount(AnnouncementsWidgetForm, {
			props: {
				editingWidget: {
					content: {
						display: 'single',
						announcement: WOO,
						category: '',
						limit: 1,
					},
				},
			},
			global: { stubs },
		})
		await flushPromises()

		wrapper.vm.setLimit('2')
		const emitted = wrapper.emitted('update:content').at(-1)[0]
		expect(emitted.display).toBe('single')
		expect(emitted.announcement).toBe(WOO)
	})

	it('drops the announcement when the display is not single', async () => {
		announcementsApi.list.mockResolvedValue({
			announcements: NEWS,
			followedCategories: [],
		})
		const wrapper = mount(AnnouncementsWidgetForm, {
			props: {
				editingWidget: { content: { display: 'single', announcement: WOO } },
			},
			global: { stubs },
		})
		await flushPromises()

		wrapper.vm.setDisplay('compact')
		const emitted = wrapper.emitted('update:content').at(-1)[0]
		expect(emitted.display).toBe('compact')
		expect(emitted.announcement).toBeUndefined()
	})
})
