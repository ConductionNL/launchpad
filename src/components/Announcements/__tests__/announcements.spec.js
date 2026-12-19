/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest for engagement-announcements: the Announcements widget (list,
 * category filter, like and comment counts, comments, follow), the notice
 * banner and its region (dismiss, non-dismissible, end time), and the editor
 * modal (one dialog with a live preview, reach and "Preview as", one
 * primary action that schedules or publishes).
 */

import { flushPromises, mount } from '@vue/test-utils'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import AnnouncementDialog, {
	confirmBeforeIso,
	confirmBeforeProblem,
	endTimeProblem,
	groupChoices,
	previewNoteText,
	toIso,
	visibleUntilText,
} from '../../../dialogs/AnnouncementDialog.vue'
import AnnouncementModal from '../../../modals/AnnouncementModal.vue'
import AnnouncementsWidget, {
	firstSentence,
	publishedDayLabel,
	readConfirmationState,
} from '../../Widgets/Renderers/AnnouncementsWidget.vue'
import AnnouncementsWidgetForm from '../../Widgets/Renderers/AnnouncementsWidgetForm.vue'
import AnnouncementCard, { confirmBeforeLabel } from '../AnnouncementCard.vue'
import NoticeBanner from '../NoticeBanner.vue'
import NoticeBannerRegion, { TICK_MS } from '../NoticeBannerRegion.vue'
import { announcementsApi } from '../../../services/announcementsApi.js'
import { logger } from '../../../utils/logger.js'

vi.mock('@nextcloud/l10n', async (importOriginal) => ({
	...(await importOriginal()),
	t: (_app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (_m, key) => vars[key] ?? `{${key}}`),
	translate: (_app, text) => text,
	n: (_app, one, many, count, vars = {}) =>
		(count === 1 ? one : many).replace(
			/\{(\w+)\}/g,
			(_m, key) => vars[key] ?? `{${key}}`,
		),
}))
vi.mock('../../../services/announcementsApi.js', () => ({
	announcementsApi: {
		list: vi.fn(),
		like: vi.fn(),
		unlike: vi.fn(),
		comments: vi.fn(),
		comment: vi.fn(),
		follow: vi.fn(),
		unfollow: vi.fn(),
		create: vi.fn(),
		update: vi.fn(),
		publish: vi.fn(),
		reach: vi.fn(),
		reachFor: vi.fn(),
		people: vi.fn(async () => []),
		groups: vi.fn(),
		confirmRead: vi.fn(),
		readState: vi.fn(),
		markSeen: vi.fn(),
		receipts: vi.fn(),
		dismissedNotices: vi.fn(),
		saveDismissedNotices: vi.fn(),
	},
}))
vi.mock('../../../utils/logger.js', () => ({ logger: { error: vi.fn() } }))

function field(name) {
	return {
		name,
		props: ['modelValue', 'label', 'inputLabel', 'options'],
		emits: ['update:modelValue'],
		template: `<input class="${name}" :value="modelValue" @input="$emit('update:modelValue', $event.target.value)">`,
	}
}
const stubs = {
	NcButton: {
		props: ['disabled', 'type'],
		emits: ['click'],
		template:
			'<button :type="type || \'button\'" :disabled="disabled" @click="$emit(\'click\')"><slot name="icon" /><slot /></button>',
	},
	NcSelect: field('nc-select'),
	NcTextField: field('nc-text-field'),
	NcTextArea: field('nc-text-area'),
	NcCheckboxRadioSwitch: {
		props: ['modelValue'],
		emits: ['update:modelValue'],
		template: '<label><slot /></label>',
	},
	NcModal: {
		emits: ['close'],
		template: '<div class="nc-modal-stub"><slot /></div>',
	},
	CnDialog: {
		name: 'CnDialog',
		props: ['name', 'kicker'],
		emits: ['closing'],
		template:
			'<div class="cn-dialog-stub"><slot /><slot name="actions" /><slot name="footer" /></div>',
	},
	AcknowledgementReportModal: {
		name: 'AcknowledgementReportModal',
		props: ['open', 'announcementUuid', 'title'],
		template: '<div class="report-stub" />',
	},
}
function mountWith(component, props = {}) {
	return mount(component, { props, global: { stubs } })
}

const NEWS = [
	{
		uuid: 'a',
		kind: 'news',
		title: 'Nieuwe werkplekken op de 3e verdieping',
		category: 'Facilitair',
		allowComments: true,
		publishAt: '2026-11-14T08:00:00Z',
		authorName: 'Iris Brouwer',
	},
	{
		uuid: 'b',
		kind: 'news',
		title: 'Inloopspreekuur privacy',
		category: 'Privacy',
		allowComments: false,
		publishAt: '2026-11-13T08:00:00Z',
	},
	{
		uuid: 'n',
		kind: 'notice',
		title: 'Onderhoud zaaksysteem',
		level: 'warning',
		dismissible: false,
		expiresAt: '2099-01-01T00:00:00Z',
	},
]

beforeEach(() => {
	vi.clearAllMocks()
	announcementsApi.readState.mockResolvedValue({ confirmed: [], receipts: [] })
	announcementsApi.markSeen.mockResolvedValue([])
	announcementsApi.list.mockResolvedValue({
		announcements: NEWS,
		reactions: { a: { likes: 0, comments: 0, liked: false } },
		followedCategories: [],
		canAuthor: false,
	})
})

afterEach(() => {
	vi.useRealTimers()
})

describe('AnnouncementsWidget', () => {
	it('lists the news, not the notices, and filters by category', async () => {
		const wrapper = mountWith(AnnouncementsWidget)
		await flushPromises()

		expect(
			wrapper
				.findAll('[data-test="announcement-card"]')
				.map((card) => card.find('h4').text()),
		).toEqual([
			'Nieuwe werkplekken op de 3e verdieping',
			'Inloopspreekuur privacy',
		])
		wrapper.vm.category = 'Privacy'
		await flushPromises()
		expect(wrapper.findAll('[data-test="announcement-card"]')).toHaveLength(1)
		expect(wrapper.find('[data-test="announcements-new"]').exists()).toBe(false)
	})

	it('hides the toolbar with showFilter false and keeps the card with its read row', async () => {
		announcementsApi.list.mockResolvedValue({
			announcements: NEWS,
			reactions: {},
			followedCategories: [],
			canAuthor: true,
		})
		const wrapper = mountWith(AnnouncementsWidget, {
			content: { category: 'Privacy', limit: 1, showFilter: false },
		})
		await flushPromises()

		expect(wrapper.find('[data-test="announcements-category"]').exists()).toBe(
			false,
		)
		expect(wrapper.find('[data-test="announcements-manage"]').exists()).toBe(
			false,
		)
		expect(wrapper.findAll('[data-test="announcement-card"]')).toHaveLength(1)
		expect(
			wrapper.find('[data-test="announcement-confirm-read"]').exists(),
		).toBe(true)
	})

	it('shows the toolbar by default', async () => {
		announcementsApi.list.mockResolvedValue({
			announcements: NEWS,
			reactions: {},
			followedCategories: [],
			canAuthor: true,
		})
		const wrapper = mountWith(AnnouncementsWidget)
		await flushPromises()

		expect(wrapper.find('[data-test="announcements-category"]').exists()).toBe(
			true,
		)
	})

	it('shows no like, comment or follow button on the items (REQ-ANN-010)', async () => {
		const wrapper = mountWith(AnnouncementsWidget, {
			content: { category: 'Privacy' },
		})
		await flushPromises()

		expect(wrapper.find('[data-test="announcement-like"]').exists()).toBe(false)
		expect(wrapper.find('[data-test="announcement-comments"]').exists()).toBe(
			false,
		)
		expect(wrapper.find('[data-test="announcements-follow"]').exists()).toBe(
			false,
		)
		expect(
			wrapper.find('[data-test="announcement-confirm-read"]').exists(),
		).toBe(true)
		expect(wrapper.find('[data-test="announcement-close"]').exists()).toBe(true)
		expect(wrapper.find('[data-test="announcement-open"]').exists()).toBe(true)
	})

	it('Open opens the view, where likes, comments and follow live (REQ-ANN-011)', async () => {
		announcementsApi.like.mockResolvedValue({ likes: 1, liked: true })
		announcementsApi.comments.mockResolvedValue([])
		announcementsApi.comment.mockResolvedValue({
			id: '9',
			displayName: 'Pieter',
			message: 'Komen er ook sta-bureaus?',
		})
		announcementsApi.follow.mockResolvedValue(['Facilitair'])
		const wrapper = mountWith(AnnouncementsWidget)
		await flushPromises()

		await wrapper.find('[data-test="announcement-open"]').trigger('click')
		await flushPromises()
		const modal = () => wrapper.findComponent(AnnouncementModal)
		expect(modal().props('announcement').uuid).toBe('a')
		expect(announcementsApi.comments).toHaveBeenCalledWith('a')

		await modal().find('[data-test="announcement-like"]').trigger('click')
		await flushPromises()
		expect(announcementsApi.like).toHaveBeenCalledWith('a')
		expect(wrapper.vm.reactionsOf('a').likes).toBe(1)

		modal().vm.draftComment = 'Komen er ook sta-bureaus?'
		await modal().vm.sendComment()
		await flushPromises()
		expect(announcementsApi.comment).toHaveBeenCalledWith(
			'a',
			'Komen er ook sta-bureaus?',
		)
		expect(
			modal().find('[data-test="announcement-comment-list"]').text(),
		).toContain('Komen er ook sta-bureaus?')
		expect(wrapper.vm.reactionsOf('a').comments).toBe(1)

		await modal().find('[data-test="announcements-follow"]').trigger('click')
		await flushPromises()
		expect(announcementsApi.follow).toHaveBeenCalledWith('Facilitair')
		expect(modal().find('[data-test="announcements-follow"]').text()).toBe(
			'Unfollow Facilitair',
		)

		modal().vm.$emit('close')
		await flushPromises()
		expect(wrapper.vm.openItem).toBeNull()
	})

	it('records the items on screen as seen once, after render', async () => {
		announcementsApi.readState.mockResolvedValue({
			seen: ['b'],
			confirmed: [],
			closed: [],
		})
		const wrapper = mountWith(AnnouncementsWidget)
		await flushPromises()

		expect(announcementsApi.markSeen).toHaveBeenCalledTimes(1)
		expect(announcementsApi.markSeen).toHaveBeenCalledWith(['a'])
		wrapper.vm.markSeen()
		expect(announcementsApi.markSeen).toHaveBeenCalledTimes(1)
	})

	it('shows the load error and offers managers Manage, no form (REQ-ANN-010)', async () => {
		announcementsApi.list.mockRejectedValueOnce(new Error('x'))
		const failed = mountWith(AnnouncementsWidget)
		await flushPromises()
		expect(failed.find('[role="alert"]').text()).toBe(
			'Announcements could not be loaded',
		)

		announcementsApi.list.mockResolvedValue({
			announcements: [],
			canAuthor: true,
		})
		const author = mountWith(AnnouncementsWidget)
		await flushPromises()
		expect(author.text()).toContain('No announcements')
		expect(author.find('[data-test="announcements-new"]').exists()).toBe(false)
		expect(author.find('[data-test="announcements-manage"]').exists()).toBe(true)
		expect(author.find('[data-test="announcement-editor"]').exists()).toBe(false)
		expect(author.vm.manageUrl).toMatch(
			/\/settings\/admin\/launchpad#announcements$/,
		)
		expect(author.vm.manageUrlOf('abc')).toMatch(/#announcements\/abc$/)
	})
})

describe('AnnouncementsWidgetForm', () => {
	it('emits the category and a clamped limit', async () => {
		const wrapper = mountWith(AnnouncementsWidgetForm, {
			editingWidget: { content: { category: 'Privacy', limit: 99 } },
		})
		expect(wrapper.vm.limit).toBe(50)
		wrapper.vm.setLimit('0')
		wrapper.vm.set('category', ' Facilitair ')
		expect(wrapper.emitted('update:content')).toEqual([
			[{ category: 'Privacy', limit: 1, display: 'full' }],
			[{ category: 'Facilitair', limit: 1, display: 'full' }],
		])
	})

	it('emits the display, normal or compact (REQ-ANN-010)', () => {
		const wrapper = mountWith(AnnouncementsWidgetForm, {
			editingWidget: { content: { display: 'compact' } },
		})
		expect(wrapper.vm.display).toBe('compact')
		wrapper.vm.setDisplay('full')
		wrapper.vm.setDisplay('poster')
		expect(
			wrapper.emitted('update:content').map(([content]) => content.display),
		).toEqual(['full', 'full'])
		expect(wrapper.findAll('label').map((label) => label.text())).toEqual([
			'Normal',
			'Compact',
		])
	})
})

describe('AnnouncementsWidget compact display (REQ-ANN-010)', () => {
	it('lists title and "category · day" rows without filter, read row or Manage', async () => {
		announcementsApi.list.mockResolvedValue({
			announcements: NEWS,
			reactions: {},
			followedCategories: [],
			canAuthor: true,
		})
		const wrapper = mountWith(AnnouncementsWidget, {
			content: { display: 'compact' },
		})
		await flushPromises()

		const rows = wrapper.findAll('[data-test="announcement-row"]')
		expect(
			rows.map((row) => row.find('.announcements-widget__row-title').text()),
		).toEqual([
			'Nieuwe werkplekken op de 3e verdieping',
			'Inloopspreekuur privacy',
		])
		expect(rows[0].find('.announcements-widget__row-meta').text()).toMatch(
			/^Facilitair · /,
		)
		expect(wrapper.find('[data-test="announcements-category"]').exists()).toBe(
			false,
		)
		expect(wrapper.find('[data-test="announcements-manage"]').exists()).toBe(
			false,
		)
		expect(
			wrapper.find('[data-test="announcement-confirm-read"]').exists(),
		).toBe(false)
		expect(wrapper.find('[data-test="announcement-close"]').exists()).toBe(false)
		expect(wrapper.find('[data-test="announcement-card"]').exists()).toBe(false)
	})

	it("a row opens the announcement's view (REQ-ANN-011)", async () => {
		announcementsApi.comments.mockResolvedValue([])
		const wrapper = mountWith(AnnouncementsWidget, {
			content: { display: 'compact' },
		})
		await flushPromises()

		await wrapper.findAll('[data-test="announcement-row"]')[1].trigger('click')
		await flushPromises()
		expect(
			wrapper.findComponent(AnnouncementModal).props('announcement').uuid,
		).toBe('b')
	})

	it('marks each row with a bar under itemLayout marked, none by default (REQ-ANN-013)', async () => {
		announcementsApi.list.mockResolvedValue({
			announcements: NEWS,
			reactions: {},
			followedCategories: [],
			canAuthor: true,
		})
		const marked = mountWith(AnnouncementsWidget, {
			content: { display: 'compact', itemLayout: 'marked' },
		})
		await flushPromises()
		expect(
			marked.find('[data-test="announcements-compact"]').classes(),
		).toContain('announcements-widget__compact--marked')
		expect(marked.findAll('[data-test="announcement-row-mark"]')).toHaveLength(2)

		const plain = mountWith(AnnouncementsWidget, {
			content: { display: 'compact' },
		})
		await flushPromises()
		expect(
			plain.find('[data-test="announcements-compact"]').classes(),
		).not.toContain('announcements-widget__compact--marked')
		expect(plain.findAll('[data-test="announcement-row-mark"]')).toHaveLength(0)
	})

	it('names the publication day: today, the weekday within a week, else the date', () => {
		const now = new Date(2026, 10, 30, 10, 0)
		expect(
			publishedDayLabel(
				new Date(2026, 10, 30, 7, 0).toISOString(),
				now,
				'nl-NL',
			),
		).toBe('today')
		expect(
			publishedDayLabel(
				new Date(2026, 10, 27, 7, 0).toISOString(),
				now,
				'nl-NL',
			),
		).toBe('vrijdag')
		expect(
			publishedDayLabel(
				new Date(2026, 10, 25, 7, 0).toISOString(),
				now,
				'en-GB',
			),
		).toBe('Wednesday')
		expect(
			publishedDayLabel(
				new Date(2026, 10, 2, 7, 0).toISOString(),
				now,
				'nl-NL',
			),
		).toBe('2 november')
		expect(publishedDayLabel('', now, 'nl-NL')).toBe('')
	})

	it('names yesterday with its time only under yesterdayWithTime', () => {
		const now = new Date(2026, 10, 30, 10, 0)
		const yesterday = new Date(2026, 10, 29, 17, 20).toISOString()
		expect(publishedDayLabel(yesterday, now, 'nl-NL', true)).toBe(
			'gisteren 17:20',
		)
		expect(publishedDayLabel(yesterday, now, 'nl-NL')).toBe('zondag')
		expect(
			publishedDayLabel(
				new Date(2026, 10, 27, 7, 0).toISOString(),
				now,
				'nl-NL',
				true,
			),
		).toBe('vrijdag')
	})

	it("writes the day in the reader's language when the locale is Dutch (en with nl_NL)", () => {
		const now = new Date(2026, 10, 30, 10, 0)
		const yesterday = new Date(2026, 10, 29, 17, 20).toISOString()
		expect(publishedDayLabel(yesterday, now, 'en-NL', true)).toBe(
			'yesterday 17:20',
		)
		expect(
			publishedDayLabel(
				new Date(2026, 10, 25, 7, 0).toISOString(),
				now,
				'en-NL',
			),
		).toBe('Wednesday')
	})
})

describe('AnnouncementsWidget cards display', () => {
	it('shows one card per item with category, title and lede, no filter or read row', async () => {
		announcementsApi.list.mockResolvedValue({
			announcements: NEWS,
			reactions: {},
			followedCategories: [],
			canAuthor: true,
		})
		const wrapper = mountWith(AnnouncementsWidget, {
			content: { display: 'cards', columns: 2 },
		})
		await flushPromises()

		const cards = wrapper.findAll('[data-test="announcement-tile"]')
		expect(
			cards.map((card) =>
				card.find('.announcements-widget__card-title').text(),
			),
		).toEqual([
			'Nieuwe werkplekken op de 3e verdieping',
			'Inloopspreekuur privacy',
		])
		expect(cards[0].find('.announcements-widget__card-chip').text()).toBe(
			'Facilitair',
		)
		expect(
			wrapper.find('[data-test="announcements-cards"]').attributes('style'),
		).toContain('--announcements-card-columns: 2')
		expect(wrapper.find('[data-test="announcements-category"]').exists()).toBe(
			false,
		)
		expect(
			wrapper.find('[data-test="announcement-confirm-read"]').exists(),
		).toBe(false)
	})

	it("a card opens the announcement's view; columns fall back to 3", async () => {
		announcementsApi.comments.mockResolvedValue([])
		const wrapper = mountWith(AnnouncementsWidget, {
			content: { display: 'cards', columns: 9 },
		})
		await flushPromises()
		expect(wrapper.vm.cardColumns).toBe(3)

		// The title is the card's one control; its ::after spans the card,
		// so in a browser a click anywhere on the card lands on it.
		await wrapper
			.findAll('[data-test="announcement-tile"]')[1]
			.find('.announcements-widget__card-title')
			.trigger('click')
		await flushPromises()
		expect(
			wrapper.findComponent(AnnouncementModal).props('announcement').uuid,
		).toBe('b')
	})

	it('cards keep their picture band by default and drop it with content.cardMedia false', async () => {
		const withMedia = mountWith(AnnouncementsWidget, {
			content: { display: 'cards' },
		})
		await flushPromises()
		expect(withMedia.find('.announcements-widget__card-media').exists()).toBe(
			true,
		)
		expect(withMedia.find('[data-test="announcement-card-meta"]').exists()).toBe(
			false,
		)

		const plain = mountWith(AnnouncementsWidget, {
			content: { display: 'cards', cardMedia: false },
		})
		await flushPromises()
		const card = plain.findAll('[data-test="announcement-tile"]')[0]
		expect(card.find('.announcements-widget__card-media').exists()).toBe(false)
		expect(
			card
				.find(
					'.announcements-widget__card-body .announcements-widget__card-chip--inline',
				)
				.text(),
		).toBe('Facilitair')
		expect(card.find('[data-test="announcement-card-meta"]').exists()).toBe(true)
	})

	it('content.cardMetaAuthor adds the author after the day; default shows the day only', async () => {
		const plain = mountWith(AnnouncementsWidget, {
			content: { display: 'cards', cardMedia: false },
		})
		await flushPromises()
		const dayOnly = plain
			.findAll('[data-test="announcement-card-meta"]')[0]
			.text()
		expect(dayOnly).not.toContain('Iris Brouwer')

		const byline = mountWith(AnnouncementsWidget, {
			content: { display: 'cards', cardMedia: false, cardMetaAuthor: true },
		})
		await flushPromises()
		const metas = byline
			.findAll('[data-test="announcement-card-meta"]')
			.map((meta) => meta.text())
		expect(metas[0]).toBe(dayOnly + ' · Iris Brouwer')
		expect(metas[1]).not.toContain('·')

		const banded = mountWith(AnnouncementsWidget, {
			content: { display: 'cards', cardMetaAuthor: true },
		})
		await flushPromises()
		expect(banded.find('.announcements-widget__card-media').exists()).toBe(true)
		expect(
			banded.findAll('[data-test="announcement-card-meta"]')[0].text(),
		).toBe(dayOnly + ' · Iris Brouwer')
	})

	it('content.cardCategory "meta" puts the category first on the meta line instead of a chip; default keeps the chip', async () => {
		const chip = mountWith(AnnouncementsWidget, {
			content: { display: 'cards', cardMedia: false },
		})
		await flushPromises()
		const first = chip.findAll('[data-test="announcement-tile"]')[0]
		const category = first
			.find('.announcements-widget__card-chip--inline')
			.text()
		const day = first.find('[data-test="announcement-card-meta"]').text()
		expect(category).not.toBe('')
		expect(day).not.toContain(category)

		const meta = mountWith(AnnouncementsWidget, {
			content: { display: 'cards', cardMedia: false, cardCategory: 'meta' },
		})
		await flushPromises()
		const card = meta.findAll('[data-test="announcement-tile"]')[0]
		expect(card.find('.announcements-widget__card-chip').exists()).toBe(false)
		expect(card.find('[data-test="announcement-card-meta"]').text()).toBe(
			category + ' · ' + day,
		)

		const banded = mountWith(AnnouncementsWidget, {
			content: { display: 'cards', cardCategory: 'meta' },
		})
		await flushPromises()
		const bandedCard = banded.findAll('[data-test="announcement-tile"]')[0]
		expect(bandedCard.find('.announcements-widget__card-chip').exists()).toBe(
			false,
		)
		expect(bandedCard.find('[data-test="announcement-card-meta"]').text()).toBe(
			category + ' · ' + day,
		)
	})

	it('content.excludeCategories hides those categories before the limit; default shows all', async () => {
		const all = mountWith(AnnouncementsWidget, { content: { display: 'cards' } })
		await flushPromises()
		const titles = all
			.findAll('[data-test="announcement-tile"]')
			.map((card) => card.find('.announcements-widget__card-title').text())

		const wrapper = mountWith(AnnouncementsWidget, {
			content: {
				display: 'cards',
				limit: 1,
				excludeCategories: ['Facilitair'],
			},
		})
		await flushPromises()
		const cards = wrapper.findAll('[data-test="announcement-tile"]')
		expect(cards).toHaveLength(1)
		expect(cards[0].find('.announcements-widget__card-title').text()).toBe(
			'Inloopspreekuur privacy',
		)
		expect(titles).toEqual([
			'Nieuwe werkplekken op de 3e verdieping',
			'Inloopspreekuur privacy',
		])
	})

	it('firstSentence keeps the text up to the first sentence end', () => {
		expect(
			firstSentence(
				'Een opgave gaat naar de Minister van Financiën. De stappen zijn aangepast.',
			),
		).toBe('Een opgave gaat naar de Minister van Financiën.')
		expect(firstSentence('Klaar? Dan verder.')).toBe('Klaar?')
		expect(firstSentence('  Eén zin zonder punt  ')).toBe('Eén zin zonder punt')
		expect(firstSentence('Versie 2.3 is uit.')).toBe('Versie 2.3 is uit.')
		expect(firstSentence(undefined)).toBe('')
	})

	it('content.ledeFirstSentence shows only the first sentence of a card lede; default the whole body', async () => {
		const body = 'Extra afspraken voor starters. Wie wil meedraaien meldt zich.'
		announcementsApi.list.mockResolvedValue({
			announcements: [{ ...NEWS[0], body }],
			reactions: {},
			followedCategories: [],
			canAuthor: false,
		})
		const whole = mountWith(AnnouncementsWidget, {
			content: { display: 'cards' },
		})
		const short = mountWith(AnnouncementsWidget, {
			content: { display: 'cards', ledeFirstSentence: true },
		})
		await flushPromises()
		const ledes = (wrapper) =>
			wrapper
				.findAll('.announcements-widget__card-lede')
				.map((lede) => lede.text())
		expect(ledes(whole)).toEqual([body])
		expect(ledes(short)).toEqual(['Extra afspraken voor starters.'])
	})

	it('a card is a framed article whose title is its one button', async () => {
		const wrapper = mountWith(AnnouncementsWidget, {
			content: { display: 'cards' },
		})
		await flushPromises()
		const card = wrapper.findAll('[data-test="announcement-tile"]')[0]
		expect(card.element.tagName).toBe('ARTICLE')
		expect(card.findAll('button')).toHaveLength(1)
		await card.find('button.announcements-widget__card-title').trigger('click')
		await flushPromises()
		expect(
			wrapper.findComponent(AnnouncementModal).props('announcement'),
		).toBeTruthy()
	})
})

describe('NoticeBanner', () => {
	it('shows the level by icon and text, and the check and the x on every notice', () => {
		const warning = mountWith(NoticeBanner, {
			notice: {
				uuid: 'n',
				title: 'Onderhoud',
				level: 'warning',
				dismissible: false,
			},
		})
		expect(warning.attributes('role')).toBe('alert')
		expect(warning.find('.notice-banner__level').text()).toBe('Warning')
		warning.find('[data-test="notice-confirm"]').trigger('click')
		warning.find('[data-test="notice-dismiss"]').trigger('click')
		expect(warning.emitted('confirm')).toEqual([
			['n', 'check'],
			['n', 'x'],
		])

		const info = mountWith(NoticeBanner, {
			notice: { uuid: 'i', title: 'Let op', level: 'info' },
		})
		expect(info.find('.notice-banner__level').text()).toBe('Information')
		const infoCheck = info.find('[data-test="notice-confirm"]')
		expect(infoCheck.attributes('aria-label')).toBeUndefined()
		expect(infoCheck.attributes('title')).toBe('Mark as read')

		const preview = mountWith(NoticeBanner, {
			notice: { uuid: 'i', title: 'Let op', dismissible: true },
			preview: true,
		})
		expect(preview.find('[data-test="notice-dismiss"]').exists()).toBe(false)
		expect(preview.find('[data-test="notice-confirm"]').exists()).toBe(false)
	})
})

describe('NoticeBanner check (review item 41)', () => {
	it('labels the check Read as the board draws it and has no confirmed state of its own', () => {
		const open = mountWith(NoticeBanner, {
			notice: { uuid: 'n', title: 'Onderhoud', level: 'warning' },
		})
		const check = open.find('[data-test="notice-confirm"]')
		expect(check.text()).toBe('Read')
		expect(check.attributes('aria-pressed')).toBeUndefined()
		expect(open.classes()).not.toContain('notice-banner--read')
	})
})

describe('NoticeBanner look (board LpIntranet)', () => {
	const style = readFileSync(resolve(__dirname, '../NoticeBanner.vue'), 'utf8')
		.split('<style scoped>')[1]
		.replace(/\/\*[\s\S]*?\*\//g, '')
	const rule = (selector) =>
		[
			...style.matchAll(
				new RegExp(
					`(^|\\n)${selector.replace(/[.-]/g, '\\$&')} \\{([^}]*)\\}`,
					'g',
				),
			),
		]
			.map((m) => m[2])
			.join('')

	it("sets the bar on a 1.2 line, the x outline at 60% and the check in the warning bar's colour", () => {
		expect(rule('.notice-banner')).toMatch(/line-height:\s*1\.2;/)
		expect(rule('.notice-banner__dismiss')).toMatch(
			/border:\s*1px solid color-mix\(in srgb, currentColor 60%, transparent\);/,
		)
		expect(rule('.notice-banner__dismiss')).not.toMatch(/opacity/)
		expect(rule('.notice-banner--warning .notice-banner__confirm')).toMatch(
			/color:\s*var\(--color-primary-element-hover\);/,
		)
	})

	// @spec openspec/specs/announcements/spec.md#REQ-ANN-005
	// Each text on the banner reads the token its fill is paired with. The
	// tokens as La Frankendesk resolves them (thematiq set frankendesk on the
	// La Suite bridge, light and dark) must give every pair WCAG AA, 4.5:1.
	const declared = (selector, property) => {
		const match = rule(selector).match(
			new RegExp(`(^|[;\\s])${property}:\\s*var\\((--[a-z-]+)\\);`),
		)
		return match ? match[2] : null
	}
	const luminance = (hex) => {
		const channels = [1, 3, 5]
			.map((i) => parseInt(hex.slice(i, i + 2), 16) / 255)
			.map((c) => (c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4))
		return 0.2126 * channels[0] + 0.7152 * channels[1] + 0.0722 * channels[2]
	}
	const contrast = (a, b) => {
		const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x)
		return (hi + 0.05) / (lo + 0.05)
	}
	const FRANKENDESK = {
		light: {
			'--color-main-background': '#ffffff',
			'--color-primary-element': '#5e5cd0',
			'--color-primary-element-text': '#eef1fa',
			'--color-primary-element-hover': '#4844ad',
			'--color-primary-element-light': '#eef1fa',
			'--color-primary-element-light-text': '#4844ad',
		},
		dark: {
			'--color-main-background': '#24242e',
			'--color-primary-element': '#5e5cd0',
			'--color-primary-element-text': '#eef1fa',
			'--color-primary-element-hover': '#4844ad',
			'--color-primary-element-light': '#33316b',
			'--color-primary-element-light-text': '#d0cefa',
		},
	}
	const pairs = () => {
		const bar = {
			fill: declared('.notice-banner', 'background'),
			text: declared('.notice-banner', 'color'),
		}
		const warning = {
			fill: declared('.notice-banner--warning', 'background'),
			text: declared('.notice-banner--warning', 'color'),
		}
		const check = {
			fill: declared('.notice-banner__confirm', 'background'),
			text: declared('.notice-banner__confirm', 'color'),
		}
		return {
			'info bar': [bar.text, bar.fill],
			'info check': [check.text, check.fill],
			'warning bar': [warning.text, warning.fill],
			'warning body': [
				declared('.notice-banner--warning .notice-banner__body', 'color'),
				warning.fill,
			],
			'warning check': [
				declared('.notice-banner--warning .notice-banner__confirm', 'color'),
				declared(
					'.notice-banner--warning .notice-banner__confirm',
					'background',
				),
			],
		}
	}

	it('pairs every banner text with its own fill token', () => {
		expect(pairs()).toEqual({
			'info bar': [
				'--color-primary-element-light-text',
				'--color-primary-element-light',
			],
			'info check': [
				'--color-primary-element-light-text',
				'--color-main-background',
			],
			'warning bar': [
				'--color-primary-element-text',
				'--color-primary-element-hover',
			],
			'warning body': [
				'--color-primary-element-text',
				'--color-primary-element-hover',
			],
			'warning check': [
				'--color-primary-element-hover',
				'--color-primary-element-text',
			],
		})
	})

	it.each(['light', 'dark'])(
		'reads every banner text at AA in La Frankendesk %s',
		(scheme) => {
			const tokens = FRANKENDESK[scheme]
			for (const [name, [text, fill]] of Object.entries(pairs())) {
				expect({
					name,
					ratio: contrast(tokens[text], tokens[fill]) >= 4.5,
				}).toEqual({ name, ratio: true })
			}
		},
	)
})

describe('NoticeBannerRegion', () => {
	const notices = () => [
		{
			uuid: 'w',
			kind: 'notice',
			title: 'Onderhoud zaaksysteem',
			level: 'warning',
			dismissible: false,
			expiresAt: '2026-11-14T12:00:00Z',
		},
		{
			uuid: 'd',
			kind: 'notice',
			title: 'Nieuwe printer',
			level: 'info',
			dismissible: true,
			expiresAt: '2026-11-20T00:00:00Z',
		},
		{
			uuid: 'x',
			kind: 'notice',
			title: 'Al weggeklikt',
			level: 'info',
			dismissible: true,
			expiresAt: '2026-11-20T00:00:00Z',
		},
		{
			uuid: 'c',
			kind: 'notice',
			title: 'Eerder gesloten',
			level: 'info',
			dismissible: false,
			expiresAt: '2026-11-20T00:00:00Z',
		},
		NEWS[0],
	]

	it('hides confirmed and closed notices, records the unseen rest as seen, and drops one at its end time', async () => {
		vi.useFakeTimers({ toFake: ['setInterval', 'clearInterval', 'Date'] })
		vi.setSystemTime(new Date('2026-11-13T18:00:00Z'))
		announcementsApi.list.mockResolvedValue({ announcements: notices() })
		announcementsApi.dismissedNotices.mockResolvedValue(['x', 'gone'])
		announcementsApi.readState.mockResolvedValue({
			seen: ['w'],
			confirmed: ['p', 'c'],
			closed: ['c'],
			receipts: [],
		})
		const wrapper = mountWith(NoticeBannerRegion)
		await flushPromises()

		expect(
			wrapper
				.findAll('[data-test="notice-banner"]')
				.map((b) => b.find('.notice-banner__title').text()),
		).toEqual(['Onderhoud zaaksysteem', 'Nieuwe printer'])
		expect(announcementsApi.markSeen).toHaveBeenCalledTimes(1)
		// 'w' is seen already: only 'd' is recorded.
		expect(announcementsApi.markSeen).toHaveBeenCalledWith(['d'])
		wrapper.vm.markSeen()
		expect(announcementsApi.markSeen).toHaveBeenCalledTimes(1)

		vi.setSystemTime(new Date('2026-11-14T12:01:00Z'))
		vi.advanceTimersByTime(TICK_MS)
		await flushPromises()
		expect(wrapper.findAll('[data-test="notice-banner"]')).toHaveLength(1)
		wrapper.unmount()
	})

	it('the check and the x both confirm the notice and hide its banner at once', async () => {
		announcementsApi.list.mockResolvedValue({
			announcements: [
				{
					uuid: 'd',
					kind: 'notice',
					title: 'Nieuwe printer',
					level: 'info',
				},
				{ uuid: 'e', kind: 'notice', title: 'Brandoefening', level: 'info' },
			],
		})
		announcementsApi.dismissedNotices.mockResolvedValue([])
		announcementsApi.confirmRead.mockResolvedValue({ confirmed: true })
		const wrapper = mountWith(NoticeBannerRegion)
		await flushPromises()

		await wrapper.find('[data-test="notice-confirm"]').trigger('click')
		await flushPromises()
		expect(announcementsApi.confirmRead).toHaveBeenCalledWith('d', 'check')
		expect(
			wrapper
				.findAll('[data-test="notice-banner"]')
				.map((b) => b.find('.notice-banner__title').text()),
		).toEqual(['Brandoefening'])

		await wrapper.find('[data-test="notice-dismiss"]').trigger('click')
		await flushPromises()
		expect(announcementsApi.confirmRead).toHaveBeenCalledWith('e', 'x')
		expect(wrapper.findAll('[data-test="notice-banner"]')).toHaveLength(0)
		expect(announcementsApi.saveDismissedNotices).not.toHaveBeenCalled()
		wrapper.unmount()
	})

	it('asks for the notices, the dismissed ones and the read state at the same time', async () => {
		let release
		announcementsApi.list.mockReturnValue(
			new Promise((resolve) => {
				release = resolve
			}),
		)
		announcementsApi.dismissedNotices.mockResolvedValue([])
		const wrapper = mountWith(NoticeBannerRegion)
		await flushPromises()

		expect(announcementsApi.dismissedNotices).toHaveBeenCalled()
		expect(announcementsApi.readState).toHaveBeenCalled()
		release({ announcements: [] })
		await flushPromises()
		expect(announcementsApi.markSeen).not.toHaveBeenCalled()
		wrapper.unmount()
	})

	it('still shows the notices when the dismissed list or the read state cannot be read', async () => {
		announcementsApi.list.mockResolvedValue({
			announcements: [
				{
					uuid: 'd',
					kind: 'notice',
					title: 'Nieuwe printer',
					level: 'info',
				},
			],
		})
		announcementsApi.dismissedNotices.mockRejectedValue(
			new Error('preferences down'),
		)
		announcementsApi.readState.mockRejectedValue(new Error('state down'))
		announcementsApi.markSeen.mockRejectedValue(new Error('seen down'))
		const wrapper = mountWith(NoticeBannerRegion)
		await flushPromises()

		expect(wrapper.vm.dismissed).toEqual([])
		expect(wrapper.findAll('[data-test="notice-banner"]')).toHaveLength(1)
		expect(logger.error).toHaveBeenCalledWith(
			'Failed to load dismissed notices:',
			expect.any(Error),
		)
		expect(logger.error).toHaveBeenCalledWith(
			'Failed to load the read state of the notices:',
			expect.any(Error),
		)
		expect(logger.error).toHaveBeenCalledWith(
			'Failed to record the notices as seen:',
			expect.any(Error),
		)
		wrapper.unmount()
	})

	it('shows no region when the notices cannot be loaded', async () => {
		announcementsApi.list.mockRejectedValue(new Error('server down'))
		announcementsApi.dismissedNotices.mockResolvedValue(['d'])
		const wrapper = mountWith(NoticeBannerRegion)
		await flushPromises()

		expect(wrapper.find('[data-test="notice-region"]').exists()).toBe(false)
		expect(wrapper.vm.notices).toEqual([])
		expect(logger.error).toHaveBeenCalledWith(
			'Failed to load notices:',
			expect.any(Error),
		)
		wrapper.unmount()
	})

	it('hides a closed notice even when saving the confirmation fails', async () => {
		announcementsApi.list.mockResolvedValue({
			announcements: [
				{
					uuid: 'd',
					kind: 'notice',
					title: 'Nieuwe printer',
					level: 'info',
				},
			],
		})
		announcementsApi.dismissedNotices.mockResolvedValue([])
		announcementsApi.confirmRead.mockRejectedValue(new Error('save failed'))
		const wrapper = mountWith(NoticeBannerRegion)
		await flushPromises()

		await wrapper.vm.confirm('d', 'x')
		await flushPromises()
		expect(wrapper.find('[data-test="notice-region"]').exists()).toBe(false)
		expect(logger.error).toHaveBeenCalledWith(
			'Failed to confirm the notice:',
			expect.any(Error),
		)
		wrapper.unmount()
	})

	it('ignores a confirmation for an unknown notice', async () => {
		announcementsApi.list.mockResolvedValue({ announcements: [] })
		announcementsApi.dismissedNotices.mockResolvedValue([])
		const wrapper = mountWith(NoticeBannerRegion)
		await flushPromises()

		await wrapper.vm.confirm('nope', 'x')
		expect(announcementsApi.confirmRead).not.toHaveBeenCalled()
		wrapper.unmount()
	})
})

describe('AnnouncementDialog', () => {
	beforeEach(() => {
		announcementsApi.groups.mockResolvedValue([
			{ id: 'burgerzaken', displayName: 'Burgerzaken' },
		])
		announcementsApi.reach.mockResolvedValue(4)
	})

	it('refuses a notice without an end time before any call', async () => {
		const wrapper = mountWith(AnnouncementDialog)
		Object.assign(wrapper.vm.form, {
			kind: 'notice',
			title: 'Onderhoud zaaksysteem zaterdag 08:00 tot 12:00',
			expiresAt: '',
		})
		await wrapper.vm.submit()

		// #3464: the problem marks "Show until" itself, not a line at the foot.
		expect(wrapper.find('[data-test="editor-expires-error"]').text()).toBe(
			'Choose until when the announcement shows',
		)
		expect(wrapper.find('[data-test="editor-error"]').exists()).toBe(false)
		expect(announcementsApi.create).not.toHaveBeenCalled()
	})

	// @spec openspec/changes/archive/2026-11-24-announcement-show-until/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
	it('requires "Show until" for news too, and explains it', async () => {
		const wrapper = mountWith(AnnouncementDialog)
		const input = wrapper.find('[data-test="editor-expires-at"]')
		expect(input.attributes('required')).toBeDefined()
		expect(wrapper.text()).toContain('Show until')
		expect(wrapper.find('[data-test="editor-show-until-hint"]').text()).toBe(
			'After this time the announcement disappears from every dashboard.',
		)

		wrapper.vm.form.title = 'Inloopspreekuur privacy'
		wrapper.vm.form.expiresAt = ''
		await wrapper.vm.$nextTick()
		const publish = wrapper.find('[data-test="editor-publish"]')
		expect(publish.attributes('disabled')).toBeDefined()
		// A disabled Publish says why, next to it (Ruben, 19 Dec 2026).
		expect(wrapper.find('[data-test="editor-publish-reason"]').text()).toBe(
			'Choose until when the announcement shows',
		)
		expect(publish.attributes('aria-describedby')).toBe(
			'announcement-editor-publish-reason',
		)
		await wrapper.vm.submit()
		expect(wrapper.find('[data-test="editor-expires-error"]').text()).toBe(
			'Choose until when the announcement shows',
		)
		expect(announcementsApi.create).not.toHaveBeenCalled()
	})

	// @spec openspec/changes/announcement-form-explains-itself/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
	it('starts "Show until" 30 days ahead, so title and text are enough to publish', async () => {
		const before = Date.now()
		const wrapper = mountWith(AnnouncementDialog)
		const end = new Date(wrapper.vm.form.expiresAt).getTime()
		const days = (end - before) / (24 * 60 * 60 * 1000)
		expect(days).toBeGreaterThan(29.9)
		expect(days).toBeLessThan(30.1)

		await wrapper.vm.$nextTick()
		expect(wrapper.find('[data-test="editor-publish-reason"]').text()).toBe(
			'Title is required',
		)
		wrapper.vm.form.title = 'Inloopspreekuur privacy'
		await wrapper.vm.$nextTick()
		expect(wrapper.find('[data-test="editor-publish-reason"]').exists()).toBe(
			false,
		)
		const publish = wrapper.find('[data-test="editor-publish"]')
		expect(publish.attributes('disabled')).toBeUndefined()
		expect(publish.attributes('aria-describedby')).toBeUndefined()
	})

	it('labels "Confirm before" optional', async () => {
		const wrapper = mountWith(AnnouncementDialog)
		wrapper.vm.form.requiresConfirmation = true
		await wrapper.vm.$nextTick()
		expect(wrapper.text()).toContain('Confirm before (optional)')
	})

	it('refuses an end time before the publish time', async () => {
		const wrapper = mountWith(AnnouncementDialog)
		Object.assign(wrapper.vm.form, {
			title: 'Inloopspreekuur privacy',
			publishAt: '2099-11-02T08:00',
			expiresAt: '2099-11-01T17:00',
		})
		await wrapper.vm.submit()
		expect(wrapper.find('[data-test="editor-expires-error"]').text()).toBe(
			'The end time must be after the publish time',
		)
		expect(announcementsApi.create).not.toHaveBeenCalled()
	})

	// @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
	it('shows the form and "This is how it looks" side by side, the kind as two choice cards', async () => {
		const wrapper = mountWith(AnnouncementDialog)
		await flushPromises()

		const columns = wrapper.find('.announcement-editor__columns')
		expect(columns.find('[data-test="announcement-editor-form"]').exists()).toBe(
			true,
		)
		expect(columns.find('[data-test="editor-preview-pane"]').text()).toContain(
			'This is how it looks',
		)
		expect(
			wrapper
				.findAll('[data-test="editor-kind"] input[type="radio"]')
				.map((radio) => radio.element.value),
		).toEqual(['news', 'notice'])
		expect(wrapper.find('[data-test="editor-kind-notice"]').text()).toContain(
			'Maintenance notice',
		)
		expect(wrapper.find('[data-test="editor-kind-notice"]').text()).toContain(
			'Shown at the top of every dashboard until the end time.',
		)
		expect(wrapper.find('[data-test="editor-kind-news"]').classes()).toContain(
			'announcement-editor__kind--chosen',
		)

		await wrapper.find('[data-test="editor-kind-notice"] input').setValue(true)
		expect(wrapper.vm.form.kind).toBe('notice')
		expect(wrapper.find('[data-test="notice-banner"]').exists()).toBe(true)
		expect(wrapper.find('[data-test="announcement-card"]').exists()).toBe(false)
		expect(wrapper.text()).not.toContain('Allow comments and following')
	})

	// @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
	it('Write a news item: the preview shows the title at once, without saving', async () => {
		const wrapper = mountWith(AnnouncementDialog)
		await flushPromises()
		await wrapper
			.find('[data-test="editor-title"]')
			.setValue('Nieuwe werkplekken op de 3e verdieping')
		await wrapper.find('[data-test="editor-body"]').setValue('Vanaf maandag')

		const card = wrapper.find(
			'[data-test="editor-preview-pane"] [data-test="announcement-card"]',
		)
		expect(card.find('h4').text()).toBe('Nieuwe werkplekken op de 3e verdieping')
		expect(card.text()).toContain('Vanaf maandag')
		expect(wrapper.text()).toContain('Allow comments and following')
		expect(announcementsApi.create).not.toHaveBeenCalled()
		expect(announcementsApi.update).not.toHaveBeenCalled()
	})

	// @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
	it('offers the groups and counts the reach again when the target group changes', async () => {
		announcementsApi.reach.mockResolvedValueOnce(120).mockResolvedValueOnce(42)
		const wrapper = mountWith(AnnouncementDialog)
		await flushPromises()
		expect(wrapper.vm.groupOptions).toEqual([
			{ id: 'burgerzaken', displayName: 'Burgerzaken' },
		])
		expect(wrapper.find('[data-test="editor-reach"]').text()).toBe(
			'Reaches 120 people',
		)

		wrapper.vm.form.targetGroups = ['burgerzaken']
		await flushPromises()
		expect(announcementsApi.reach).toHaveBeenLastCalledWith(['burgerzaken'])
		expect(wrapper.find('[data-test="editor-reach"]').text()).toBe(
			'Reaches 42 people',
		)
	})

	it('keeps the preview working when the groups or reach cannot be loaded', async () => {
		announcementsApi.groups.mockRejectedValueOnce(new Error('x'))
		announcementsApi.reach.mockRejectedValueOnce(new Error('y'))
		const wrapper = mountWith(AnnouncementDialog)
		await flushPromises()
		expect(wrapper.vm.groups).toEqual([])
		expect(wrapper.find('[data-test="editor-reach"]').text()).toBe(
			'Reaches 0 people',
		)
		expect(logger.error).toHaveBeenCalledTimes(2)
	})

	// @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
	it('says only the author sees the preview until the publication time', async () => {
		const wrapper = mountWith(AnnouncementDialog)
		expect(wrapper.find('[data-test="editor-preview-note"]').text()).toBe(
			'Only you see this preview until you publish the announcement.',
		)
		wrapper.vm.form.publishAt = '2099-11-02T08:00'
		await wrapper.vm.$nextTick()
		expect(wrapper.find('[data-test="editor-preview-note"]').text()).toMatch(
			/^Only you see this preview until .*November/,
		)
	})

	it('names the end time in the preview and reads Schedule for a future publish time', async () => {
		const wrapper = mountWith(AnnouncementDialog)
		Object.assign(wrapper.vm.form, {
			title: 'Inloopspreekuur privacy',
			publishAt: '2099-11-02T08:00',
			expiresAt: '2099-11-06T17:00',
		})
		await wrapper.vm.$nextTick()
		const until = wrapper.find('[data-test="editor-visible-until"]').text()
		expect(until.startsWith('Visible until ')).toBe(true)
		expect(until).toMatch(/6/)
		expect(until).toMatch(/November/)
		expect(wrapper.find('[data-test="editor-publish"]').text()).toBe('Schedule')
		expect(wrapper.find('[data-test="editor-cancel"]').text()).toBe('Cancel')
	})

	it('reads Publish when the publish time is empty or past', async () => {
		const wrapper = mountWith(AnnouncementDialog)
		Object.assign(wrapper.vm.form, {
			title: 'Inloopspreekuur privacy',
			expiresAt: '2099-11-06T17:00',
		})
		await wrapper.vm.$nextTick()
		expect(wrapper.find('[data-test="editor-publish"]').text()).toBe('Publish')
		wrapper.vm.form.publishAt = '2020-01-01T08:00'
		await wrapper.vm.$nextTick()
		expect(wrapper.find('[data-test="editor-publish"]').text()).toBe('Publish')
	})

	it('Cancel closes without saving', async () => {
		const wrapper = mountWith(AnnouncementDialog)
		await wrapper.find('[data-test="editor-cancel"]').trigger('click')
		expect(wrapper.emitted('close')).toHaveLength(1)
		expect(announcementsApi.create).not.toHaveBeenCalled()
	})

	it('"Preview as" searches people by name and checks the picked one (#3467)', async () => {
		const search = announcementsApi.people
		search.mockResolvedValue([
			{ id: 'sanne', displayName: 'Sanne de Vries' },
			{ displayName: 'no id' },
		])
		announcementsApi.reachFor.mockResolvedValue({ reach: 3, reachesUser: true })
		const wrapper = mountWith(AnnouncementDialog)
		await flushPromises()
		const select = wrapper
			.findAllComponents({ name: 'nc-select' })
			.find((c) => c.props('inputLabel') === 'Preview as')

		// The people the announcement reaches, listed before anything is
		// typed: an empty audience is the whole instance (19 Dec 2026).
		expect(search).toHaveBeenCalledWith([], '')
		await wrapper.vm.searchPreviewAs('san')
		expect(search).toHaveBeenCalledWith([], 'san')
		expect(wrapper.vm.previewAsOptions).toEqual([
			{ id: 'sanne', displayName: 'Sanne de Vries' },
		])

		select.vm.$emit('update:modelValue', {
			id: 'sanne',
			displayName: 'Sanne de Vries',
		})
		await wrapper.vm.checkPreviewAs()
		await flushPromises()
		expect(announcementsApi.reachFor).toHaveBeenCalledWith(
			expect.any(Array),
			'sanne',
		)
		expect(wrapper.find('[data-test="editor-preview-as-answer"]').text()).toBe(
			'Sanne de Vries sees this announcement',
		)

		select.vm.$emit('update:modelValue', null)
		await flushPromises()
		expect(wrapper.vm.previewAs).toBe('')
		expect(wrapper.find('[data-test="editor-preview-as-answer"]').exists()).toBe(
			false,
		)
		search.mockReset()
	})

	// @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
	it('saves and schedules a notice in one step, and checks "Preview as" before', async () => {
		announcementsApi.create.mockResolvedValue({ uuid: 'u1' })
		announcementsApi.reachFor.mockResolvedValue({
			reach: 42,
			reachesUser: false,
		})
		announcementsApi.publish.mockResolvedValue({
			uuid: 'u1',
			status: 'published',
		})
		const wrapper = mountWith(AnnouncementDialog)
		Object.assign(wrapper.vm.form, {
			kind: 'notice',
			title: 'Onderhoud zaaksysteem zaterdag 08:00 tot 12:00',
			targetGroups: ['Burgerzaken'],
			level: 'warning',
			dismissible: false,
			publishAt: '2099-11-13T08:00',
			expiresAt: '2099-11-14T12:00',
		})
		await flushPromises()

		wrapper.vm.previewAs = 'sanne'
		await wrapper.vm.checkPreviewAs()
		await flushPromises()
		expect(announcementsApi.reachFor).toHaveBeenCalledWith(
			['Burgerzaken'],
			'sanne',
		)
		expect(wrapper.find('[data-test="editor-preview-as-answer"]').text()).toBe(
			'sanne does not see this announcement',
		)

		expect(wrapper.find('[data-test="editor-publish"]').text()).toBe('Schedule')
		await wrapper.find('[data-test="editor-publish"]').trigger('click')
		await flushPromises()
		expect(announcementsApi.create).toHaveBeenCalledWith(
			expect.objectContaining({
				kind: 'notice',
				level: 'warning',
				dismissible: false,
				allowComments: false,
				targetGroups: ['Burgerzaken'],
				category: null,
				publishAt: toIso('2099-11-13T08:00'),
			}),
		)
		expect(announcementsApi.publish).toHaveBeenCalledWith('u1')
		expect(wrapper.emitted('published')).toEqual([
			[{ uuid: 'u1', status: 'published' }],
		])
	})

	it('shows the server refusal and updates the same announcement on a second try', async () => {
		announcementsApi.create.mockResolvedValue({ uuid: 'u2' })
		announcementsApi.update.mockResolvedValue({ uuid: 'u2' })
		announcementsApi.publish.mockRejectedValueOnce({
			response: { data: { message: 'The end time has already passed' } },
		})
		const wrapper = mountWith(AnnouncementDialog)
		wrapper.vm.form.title = 'Nieuwe werkplekken op de 3e verdieping'
		wrapper.vm.form.expiresAt = '2099-11-06T17:00'
		await wrapper.vm.submit()
		await flushPromises()
		expect(wrapper.find('[data-test="editor-error"]').text()).toBe(
			'The end time has already passed',
		)
		expect(wrapper.emitted('published')).toBeUndefined()

		announcementsApi.publish.mockResolvedValueOnce({
			uuid: 'u2',
			status: 'published',
		})
		await wrapper.vm.submit()
		await flushPromises()
		expect(announcementsApi.create).toHaveBeenCalledTimes(1)
		expect(announcementsApi.update).toHaveBeenCalledWith(
			'u2',
			expect.objectContaining({
				kind: 'news',
				allowComments: true,
				level: null,
			}),
		)
		expect(wrapper.emitted('published')).toHaveLength(1)
	})

	it('does nothing without a title', async () => {
		const wrapper = mountWith(AnnouncementDialog)
		wrapper.vm.form.expiresAt = '2099-11-06T17:00'
		await wrapper.vm.submit()
		expect(announcementsApi.create).not.toHaveBeenCalled()
		expect(
			wrapper.find('[data-test="editor-publish"]').attributes('disabled'),
		).toBeDefined()
	})

	// @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-the-announcement-form-as-lpaankondiging-draws-it-req-ann-006
	it('keeps chosen groups the list does not hold, and names the preview audience', () => {
		expect(groupChoices([{ id: 'a', displayName: 'A' }], ['a', 'gone'])).toEqual(
			[
				{ id: 'a', displayName: 'A' },
				{ id: 'gone', displayName: 'gone' },
			],
		)
		expect(previewNoteText('', 'nl-NL')).toBe(
			'Only you see this preview until you publish the announcement.',
		)
		expect(previewNoteText('2026-10-30T09:00', 'nl-NL')).toBe(
			'Only you see this preview until 30 oktober 09:00.',
		)
	})

	it('checks the end time against the publish time or now', () => {
		const now = new Date('2026-10-29T12:00')
		expect(endTimeProblem('', '', now)).toBe(
			'Choose until when the announcement shows',
		)
		expect(endTimeProblem('', '2026-10-29T11:00', now)).toBe(
			'The end time must be after the publish time',
		)
		expect(endTimeProblem('', '2026-10-30T17:00', now)).toBe('')
		expect(endTimeProblem('2026-10-30T17:00', '2026-10-30T17:00', now)).toBe(
			'The end time must be after the publish time',
		)
		expect(visibleUntilText('', 'nl-NL')).toBe('')
		expect(visibleUntilText('2026-10-30T17:00', 'nl-NL')).toBe(
			'30 oktober 17:00',
		)
	})

	it('turns a datetime-local value into ISO, and empty into null', () => {
		expect(toIso('')).toBeNull()
		expect(toIso('nonsense')).toBeNull()
		expect(toIso('2026-11-14T12:00')).toBe(
			new Date('2026-11-14T12:00').toISOString(),
		)
	})
})

describe('Read confirmation (REQ-ANN-007)', () => {
	const ASKING = {
		uuid: 'r',
		kind: 'news',
		title: 'New procedure',
		requiresConfirmation: true,
		confirmBefore: '2026-10-30T22:59:00Z',
		publishAt: '2026-10-26T08:00:00Z',
	}

	// @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-an-announcement-asks-for-a-read-confirmation-req-ann-007
	it('the card shows the check, the x and the date to confirm before; Manage only for a manager', async () => {
		const wrapper = mountWith(AnnouncementCard, {
			announcement: ASKING,
			manageUrl: '/settings/admin/launchpad#announcements/r',
		})
		expect(
			wrapper.find('[data-test="announcement-confirm-before"]').text(),
		).toMatch(/^Confirm before .*30/)
		await wrapper
			.find('[data-test="announcement-confirm-read"]')
			.trigger('click')
		await wrapper.find('[data-test="announcement-close"]').trigger('click')
		await wrapper.find('[data-test="announcement-open"]').trigger('click')
		expect(wrapper.emitted('confirm')).toEqual([
			['r', 'check'],
			['r', 'x'],
		])
		expect(wrapper.emitted('open')).toEqual([['r']])
		expect(wrapper.find('[data-test="announcement-manage"]').exists()).toBe(true)
		expect(
			wrapper
				.find('[data-test="announcement-confirm-read"]')
				.attributes('aria-label'),
		).toBe('Mark as read')

		await wrapper.setProps({ confirmed: true, manageUrl: '' })
		expect(
			wrapper
				.find('[data-test="announcement-confirm-read"]')
				.attributes('aria-label'),
		).toBe('Read')
		expect(wrapper.find('[data-test="announcement-manage"]').exists()).toBe(
			false,
		)

		const plain = mountWith(AnnouncementCard, { announcement: NEWS[0] })
		expect(
			plain.find('[data-test="announcement-confirm-before"]').exists(),
		).toBe(false)
		expect(plain.find('[data-test="announcement-confirm-read"]').exists()).toBe(
			true,
		)
		expect(confirmBeforeLabel(null)).toBe('')
		expect(confirmBeforeLabel('not a date')).toBe('')
	})

	it('marks the editor preview card so it takes the LpEditAnnouncement layout, and only there', () => {
		const preview = mountWith(AnnouncementCard, {
			announcement: NEWS[0],
			preview: true,
		})
		expect(preview.find('[data-test="announcement-card"]').classes()).toContain(
			'announcement-card--preview',
		)
		const widget = mountWith(AnnouncementCard, { announcement: NEWS[0] })
		expect(
			widget.find('[data-test="announcement-card"]').classes(),
		).not.toContain('announcement-card--preview')
	})

	// @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-an-announcement-asks-for-a-read-confirmation-req-ann-007
	it('in the widget the check marks the item read and keeps it, the x confirms and hides it', async () => {
		announcementsApi.list.mockResolvedValue({
			announcements: [ASKING, NEWS[0]],
			reactions: {},
			followedCategories: [],
			canAuthor: true,
		})
		announcementsApi.readState.mockResolvedValue({
			seen: [],
			confirmed: [],
			closed: [],
		})
		announcementsApi.confirmRead.mockResolvedValue({
			uuid: 'r',
			confirmed: true,
		})
		const wrapper = mountWith(AnnouncementsWidget)
		await flushPromises()
		expect(
			wrapper.find('[data-test="announcement-manage"]').attributes('href'),
		).toMatch(/#announcements\/r$/)

		await wrapper
			.find('[data-test="announcement-confirm-read"]')
			.trigger('click')
		await flushPromises()
		expect(announcementsApi.confirmRead).toHaveBeenCalledWith('r', 'check')
		expect(wrapper.findAll('[data-test="announcement-card"]')).toHaveLength(2)
		expect(
			wrapper.findAllComponents(AnnouncementCard)[0].props('confirmed'),
		).toBe(true)

		wrapper.vm.open('a')
		await wrapper.findAll('[data-test="announcement-close"]')[1].trigger('click')
		await flushPromises()
		expect(announcementsApi.confirmRead).toHaveBeenCalledWith('a', 'x')
		expect(wrapper.findAll('[data-test="announcement-card"]')).toHaveLength(1)
		expect(wrapper.vm.openItem).toBeNull()
	})

	// @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-an-announcement-asks-for-a-read-confirmation-req-ann-007
	it('a failed confirmation says so and takes the mark back', async () => {
		announcementsApi.list.mockResolvedValue({
			announcements: [ASKING],
			reactions: {},
			followedCategories: [],
			canAuthor: false,
		})
		announcementsApi.readState.mockRejectedValue(new Error('offline'))
		announcementsApi.confirmRead.mockRejectedValue(new Error('offline'))
		const wrapper = mountWith(AnnouncementsWidget)
		await flushPromises()
		// Without the read state the list still shows, nothing confirmed.
		expect(
			wrapper.find('[data-test="announcement-confirm-read"]').exists(),
		).toBe(true)
		expect(announcementsApi.list).toHaveBeenCalledTimes(1)

		await wrapper.vm.confirm('r', 'x')
		expect(wrapper.vm.error).toBe('Your read confirmation could not be saved')
		expect(wrapper.vm.readState.confirmed).toEqual([])
		expect(wrapper.vm.readState.closed).toEqual([])
		expect(readConfirmationState({ confirmed: ['a', 5], closed: 'x' })).toEqual({
			seen: [],
			confirmed: ['a'],
			closed: [],
		})
	})

	// @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-an-announcement-has-its-own-view-req-ann-011
	it('the view shows the full text and the read row, and the social part only when allowed', async () => {
		const modal = mountWith(AnnouncementModal, {
			announcement: { ...ASKING, body: 'Lange tekst', allowComments: false },
			manageUrl: '/x',
		})
		await flushPromises()
		expect(modal.findComponent({ name: 'CnDialog' }).props('name')).toBe(
			ASKING.title,
		)
		expect(modal.findComponent({ name: 'CnDialog' }).props('kicker')).toBe(
			new Date(ASKING.publishAt).toLocaleDateString(),
		)
		expect(modal.find('[data-test="announcement-modal-body"]').text()).toBe(
			'Lange tekst',
		)
		expect(modal.find('[data-test="announcement-modal-social"]').exists()).toBe(
			false,
		)
		expect(modal.find('[data-test="announcement-modal-manage"]').exists()).toBe(
			true,
		)
		expect(announcementsApi.comments).not.toHaveBeenCalled()
		await modal.find('[data-test="announcement-modal-check"]').trigger('click')
		await modal.find('[data-test="announcement-modal-x"]').trigger('click')
		expect(modal.emitted('confirm')).toEqual([
			['r', 'check'],
			['r', 'x'],
		])

		announcementsApi.comments.mockRejectedValue(new Error('down'))
		announcementsApi.unlike.mockRejectedValue(new Error('down'))
		const social = mountWith(AnnouncementModal, {
			announcement: { ...ASKING, allowComments: true, category: 'Privacy' },
			followed: ['Privacy'],
			reactions: { likes: 2, comments: 0, liked: true },
		})
		await flushPromises()
		expect(social.find('[data-test="announcements-follow"]').text()).toBe(
			'Unfollow Privacy',
		)
		expect(logger.error).toHaveBeenCalledWith(
			'Failed to load comments:',
			expect.any(Error),
		)
		await social.vm.toggleLike()
		expect(logger.error).toHaveBeenCalledWith(
			'Failed to change the like:',
			expect.any(Error),
		)
		await social.vm.sendComment()
		expect(announcementsApi.comment).not.toHaveBeenCalled()
		expect(
			mountWith(AnnouncementModal, { announcement: null })
				.find('[data-test="announcement-modal"]')
				.exists(),
		).toBe(false)
	})

	// @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-an-announcement-asks-for-a-read-confirmation-req-ann-007
	it('the form asks for it with a date, and the preview shows the check and "Confirm before"', async () => {
		announcementsApi.groups.mockResolvedValue([])
		announcementsApi.reach.mockResolvedValue(4)
		const wrapper = mountWith(AnnouncementDialog)
		await flushPromises()
		expect(wrapper.text()).toContain('Ask for read confirmation')
		expect(wrapper.find('[data-test="editor-confirm-before"]').exists()).toBe(
			false,
		)
		expect(wrapper.vm.payload.requiresConfirmation).toBe(false)
		expect(wrapper.vm.payload.confirmBefore).toBeNull()

		Object.assign(wrapper.vm.form, {
			title: 'New procedure',
			requiresConfirmation: true,
		})
		await flushPromises()
		await wrapper
			.find('[data-test="editor-confirm-before"]')
			.setValue('2099-10-30')

		const preview = wrapper.find('[data-test="editor-preview-pane"]')
		expect(
			preview
				.find('[data-test="announcement-confirm-read"]')
				.attributes('aria-label'),
		).toBe('Mark as read')
		expect(
			preview
				.find('[data-test="announcement-confirm-read"]')
				.attributes('disabled'),
		).toBeDefined()
		expect(
			preview.find('[data-test="announcement-confirm-before"]').text(),
		).toMatch(/^Confirm before .*30/)
		expect(wrapper.vm.payload.requiresConfirmation).toBe(true)
		expect(wrapper.vm.payload.confirmBefore).toBe(toIso('2099-10-30T23:59'))

		wrapper.vm.form.kind = 'notice'
		expect(wrapper.vm.payload.requiresConfirmation).toBe(false)
		expect(wrapper.vm.payload.confirmBefore).toBeNull()
	})

	// @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-an-announcement-asks-for-a-read-confirmation-req-ann-007
	it('refuses a confirm-before date that is not after the publish time, before any call', async () => {
		announcementsApi.groups.mockResolvedValue([])
		announcementsApi.reach.mockResolvedValue(4)
		const wrapper = mountWith(AnnouncementDialog)
		Object.assign(wrapper.vm.form, {
			title: 'New procedure',
			publishAt: '2099-11-02T08:00',
			expiresAt: '2099-11-30T17:00',
			requiresConfirmation: true,
			confirmBefore: '2099-11-01',
		})
		await wrapper.vm.submit()

		expect(wrapper.find('[data-test="editor-error"]').text()).toBe(
			'The confirm-before date must be after the publish time',
		)
		expect(announcementsApi.create).not.toHaveBeenCalled()

		const now = new Date('2099-11-01T12:00:00Z')
		expect(confirmBeforeProblem('', null, now)).toBe('')
		expect(confirmBeforeProblem('', '2099-11-02T00:00:00Z', now)).toBe('')
		expect(confirmBeforeProblem('', '2099-11-01T10:00:00Z', now)).toBe(
			'The confirm-before date must be after the publish time',
		)
		expect(confirmBeforeIso('')).toBeNull()
	})

	// @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-an-announcement-asks-for-a-read-confirmation-req-ann-007
	it('sends the question and its deadline with the announcement', async () => {
		announcementsApi.groups.mockResolvedValue([])
		announcementsApi.reach.mockResolvedValue(4)
		announcementsApi.create.mockResolvedValue({ uuid: 'new' })
		announcementsApi.publish.mockResolvedValue({
			uuid: 'new',
			status: 'published',
		})
		const wrapper = mountWith(AnnouncementDialog)
		Object.assign(wrapper.vm.form, {
			title: 'New procedure',
			expiresAt: '2099-11-30T17:00',
			requiresConfirmation: true,
			confirmBefore: '2099-11-20',
		})
		await wrapper.vm.submit()

		expect(announcementsApi.create).toHaveBeenCalledWith(
			expect.objectContaining({
				requiresConfirmation: true,
				confirmBefore: toIso('2099-11-20T23:59'),
			}),
		)
		expect(wrapper.emitted('published')).toHaveLength(1)
	})
})

describe('NoticeBannerRegion seen once', () => {
	it('sends nothing when every notice on screen was seen before', async () => {
		announcementsApi.list.mockResolvedValue({
			announcements: [
				{
					uuid: 'w',
					kind: 'notice',
					title: 'Onderhoud',
					level: 'warning',
					dismissible: false,
				},
			],
		})
		announcementsApi.dismissedNotices.mockResolvedValue([])
		announcementsApi.readState.mockResolvedValue({
			seen: ['w'],
			confirmed: [],
			closed: [],
			receipts: [],
		})
		mountWith(NoticeBannerRegion)
		await flushPromises()
		expect(announcementsApi.markSeen).not.toHaveBeenCalled()
	})
})

describe('NoticeBannerRegion confirm failure', () => {
	it('brings the banner back when the server refuses the check', async () => {
		announcementsApi.list.mockResolvedValue({
			announcements: [
				{
					uuid: 'd',
					kind: 'notice',
					title: 'Nieuwe printer',
					level: 'info',
				},
			],
		})
		announcementsApi.dismissedNotices.mockResolvedValue([])
		announcementsApi.readState.mockResolvedValue({
			seen: [],
			confirmed: [],
			closed: [],
		})
		announcementsApi.confirmRead.mockRejectedValue(new Error('500'))
		const wrapper = mountWith(NoticeBannerRegion)
		await flushPromises()

		await wrapper.find('[data-test="notice-confirm"]').trigger('click')
		await flushPromises()
		expect(announcementsApi.confirmRead).toHaveBeenCalledWith('d', 'check')
		expect(wrapper.findAll('[data-test="notice-banner"]')).toHaveLength(1)
		wrapper.unmount()
	})
})
