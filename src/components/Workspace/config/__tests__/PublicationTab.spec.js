/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Publication tab of the dashboard settings (REQ-SCHEDUI-001, board
 * LpPublication): the card Published, the card Draft with what changed since,
 * the scheduled state, publishing, taking offline, scheduling and cancelling
 * through the store, and a refusal explained (DashboardService::ERR_*
 * messages). Only the HTTP client, toasts and l10n are mocked.
 */

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import PublicationTab, {
	scheduleRefusal,
	toIso,
	toLocalInput,
} from '../PublicationTab.vue'
import { api } from '../../../../services/api.js'

vi.mock('../../../../services/api.js', () => ({
	api: {
		scheduleDashboard: vi.fn(),
		publishDashboard: vi.fn(),
		unpublishDashboard: vi.fn(),
		cancelSchedule: vi.fn(),
		listVersions: vi.fn(),
	},
}))
vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showSuccess: vi.fn() }))
vi.mock('@nextcloud/l10n', () => ({
	getCanonicalLocale: () => 'en-GB',
	t: (_app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (_m, k) => vars[k] ?? `{${k}}`),
	n: (_app, one, many, count, vars = {}) =>
		(count === 1 ? one : many).replace(
			/\{(\w+)\}/g,
			(_m, k) => vars[k] ?? `{${k}}`,
		),
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	NcButton: {
		name: 'NcButton',
		props: ['disabled', 'variant'],
		emits: ['click'],
		template:
			'<button :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
	},
}))

const PUBLISHED = {
	versionNumber: 14,
	createdAt: '2026-10-02 14:40:00',
	createdBy: 'femke',
	createdByName: 'Femke de Wit',
	publishedAt: '2026-10-02 15:00:00',
}
const DRAFT = {
	versionNumber: 17,
	createdAt: '2026-10-05 08:12:00',
	createdBy: 'pieter',
	createdByName: 'Pieter Jansen',
}

/**
 * @param {object} fields Fields over a dashboard with a published version and a draft.
 * @return {object} The dashboard.
 */
function dashboard(fields = {}) {
	return {
		uuid: 'd',
		publishedVersion: PUBLISHED,
		draftVersion: DRAFT,
		scheduledVersion: null,
		hasDraft: true,
		canPublish: true,
		hasReaders: true,
		...fields,
	}
}

/**
 * @param {number} status HTTP status.
 * @param {string} message The server's message.
 * @return {Error} An axios-like error.
 */
function refusal(status, message) {
	return Object.assign(new Error('refused'), {
		response: { status, data: { message } },
	})
}

/**
 * @param {object} value The dashboard.
 * @param {object} [props] More props.
 * @return {Promise<object>} The wrapper, after the version list was read.
 */
async function mountTab(value, props = {}) {
	const wrapper = mount(PublicationTab, { props: { dashboard: value, ...props } })
	await flushPromises()
	return wrapper
}

beforeEach(() => {
	setActivePinia(createPinia())
	vi.clearAllMocks()
	api.listVersions.mockResolvedValue({
		data: {
			versions: [
				{ versionNumber: 17, note: 'Widget News moved' },
				{ versionNumber: 16, note: 'pre-restore' },
				{ versionNumber: 15, note: 'Widget Birthdays removed' },
				{
					versionNumber: 14,
					note: 'Columns 8 to 12',
					publishedAt: '2026-10-02 15:00:00',
				},
			],
		},
	})
})

describe('PublicationTab', () => {
	it('the card Published names the live version, who and since when, with View and Take offline', async () => {
		const wrapper = await mountTab(dashboard(), { canView: true })
		const card = wrapper.find('[data-testid="publication-published"]')
		expect(card.find('[data-testid="publication-status"]').text()).toBe('Live')
		expect(card.text()).toMatch(/Version of Friday 2 October, \d\d:40/)
		expect(card.text()).toMatch(
			/By Femke de Wit · live since Friday 2 October, \d\d:00/,
		)
		await card.find('[data-testid="publication-view"]').trigger('click')
		expect(wrapper.emitted('viewVersion')[0]).toEqual([14])
		expect(card.find('[data-testid="publication-unpublish"]').exists()).toBe(
			true,
		)
	})

	it('the card Draft counts the versions since the published one and lists their notes', async () => {
		const wrapper = await mountTab(dashboard())
		expect(api.listVersions).toHaveBeenCalledWith('d')
		const card = wrapper.find('[data-testid="publication-draft"]')
		expect(card.find('[data-testid="publication-draft-meta"]').text()).toBe(
			'By Pieter Jansen · 3 changes since the published version',
		)
		expect(
			card
				.findAll('[data-testid="publication-changes"] li')
				.map((li) => li.text()),
		).toEqual(['Widget News moved', 'Widget Birthdays removed'])
		expect(card.find('[data-testid="publication-publish"]').exists()).toBe(true)
	})

	it('with nothing published the card says so and the draft only names its author', async () => {
		api.listVersions.mockResolvedValue({
			data: { versions: [{ versionNumber: 1, note: null }] },
		})
		const wrapper = await mountTab(
			dashboard({
				publishedVersion: null,
				draftVersion: { ...DRAFT, versionNumber: 1 },
			}),
		)
		expect(wrapper.find('[data-testid="publication-status"]').text()).toBe(
			'Nothing',
		)
		expect(wrapper.find('[data-testid="publication-nothing"]').text()).toBe(
			'This dashboard has never been published. Only you and administrators see it.',
		)
		expect(wrapper.find('[data-testid="publication-draft-meta"]').text()).toBe(
			'By Pieter Jansen',
		)
		expect(wrapper.find('[data-testid="publication-unpublish"]').exists()).toBe(
			false,
		)
	})

	it('a dashboard taken offline says it is offline', async () => {
		const wrapper = await mountTab(dashboard({ publishedVersion: null }))
		expect(wrapper.find('[data-testid="publication-nothing"]').text()).toBe(
			'This dashboard is offline. Only you and administrators see it.',
		)
	})

	it('taken offline on a dashboard nobody else reads: offline, and the version that was live can be published again (#3490)', async () => {
		api.listVersions.mockResolvedValue({
			data: {
				versions: [
					{
						versionNumber: 1,
						note: null,
						publishedAt: '2026-12-09 10:00:00',
					},
				],
			},
		})
		const wrapper = await mountTab(
			dashboard({
				publishedVersion: null,
				hasDraft: false,
				hasReaders: false,
				draftVersion: { ...DRAFT, versionNumber: 1 },
			}),
		)
		expect(wrapper.find('[data-testid="publication-nothing"]').text()).toBe(
			'This dashboard is offline. Only you and administrators see it.',
		)
		expect(wrapper.find('[data-testid="publication-no-draft"]').exists()).toBe(
			false,
		)
		expect(wrapper.find('[data-testid="publication-draft-meta"]').text()).toBe(
			'By Pieter Jansen',
		)
		expect(
			wrapper
				.find(
					'[data-testid="publication-draft"] [data-testid="publication-publish"]',
				)
				.exists(),
		).toBe(true)
		expect(
			wrapper.find('[data-testid="publication-schedule-hint"]').text(),
		).toBe(
			'The draft goes live by itself at the moment you choose. Until then only you and administrators see it.',
		)
	})

	it('never published on a dashboard nobody else reads: nothing to publish yet (#3490)', async () => {
		api.listVersions.mockResolvedValue({
			data: {
				versions: [{ versionNumber: 1, note: null, publishedAt: null }],
			},
		})
		const wrapper = await mountTab(
			dashboard({
				publishedVersion: null,
				hasDraft: false,
				hasReaders: false,
				draftVersion: { ...DRAFT, versionNumber: 1 },
			}),
		)
		expect(wrapper.find('[data-testid="publication-nothing"]').text()).toBe(
			'This dashboard has never been published. Only you and administrators see it.',
		)
		expect(wrapper.find('[data-testid="publication-no-draft"]').text()).toBe(
			'Nobody else sees this dashboard, so what you save next goes live at once.',
		)
	})

	it('a dashboard nobody else reads says a Save goes live at once, published or not (#4198)', async () => {
		const live = await mountTab(
			dashboard({ hasDraft: false, draftVersion: null, hasReaders: false }),
		)
		expect(live.find('.publication-tab__hint').text()).toBe(
			'Nobody else sees this dashboard, so what you save goes live at once. Once colleagues can see it, your changes go into a draft until you publish them.',
		)
		expect(live.find('[data-testid="publication-no-draft"]').text()).toBe(
			'Nobody else sees this dashboard, so what you save next goes live at once.',
		)

		const never = await mountTab(
			dashboard({
				publishedVersion: null,
				hasDraft: false,
				draftVersion: null,
				hasReaders: false,
			}),
		)
		expect(never.find('[data-testid="publication-no-draft"]').text()).toBe(
			'Nobody else sees this dashboard, so what you save next goes live at once.',
		)
		expect(never.text()).not.toContain('becomes a draft')
	})

	it('a dashboard with readers keeps the draft texts (#4198)', async () => {
		const live = await mountTab(
			dashboard({ hasDraft: false, draftVersion: null }),
		)
		expect(live.find('.publication-tab__hint').text()).toBe(
			'Colleagues only see the published version. Everything you change after that goes into a draft until you publish it.',
		)
		expect(live.find('[data-testid="publication-no-draft"]').text()).toBe(
			'The published version is the newest. What you save next becomes a draft.',
		)
	})

	it('without a draft the card Draft says the published version is the newest', async () => {
		const wrapper = await mountTab(
			dashboard({ hasDraft: false, draftVersion: null }),
		)
		expect(wrapper.find('[data-testid="publication-no-draft"]').exists()).toBe(
			true,
		)
		expect(
			wrapper
				.find(
					'[data-testid="publication-draft"] [data-testid="publication-publish"]',
				)
				.exists(),
		).toBe(false)
	})

	it('never published or offline without a draft: no published version is named, in the card or the schedule hint (#3490)', async () => {
		const never = await mountTab(
			dashboard({
				publishedVersion: null,
				hasDraft: false,
				draftVersion: null,
			}),
		)
		expect(never.find('[data-testid="publication-no-draft"]').text()).toBe(
			'Nothing to publish yet. What you save next becomes a draft you can publish.',
		)
		expect(never.find('[data-testid="publication-schedule-hint"]').text()).toBe(
			'Choose when this dashboard goes live or offline by itself.',
		)

		const live = await mountTab(
			dashboard({ hasDraft: false, draftVersion: null }),
		)
		expect(live.find('[data-testid="publication-no-draft"]').text()).toBe(
			'The published version is the newest. What you save next becomes a draft.',
		)
		expect(live.find('[data-testid="publication-schedule-hint"]').text()).toBe(
			'Choose when this dashboard goes live or offline by itself.',
		)

		const firstDraft = await mountTab(
			dashboard({
				publishedVersion: null,
				draftVersion: { ...DRAFT, versionNumber: 1 },
			}),
		)
		expect(
			firstDraft.find('[data-testid="publication-schedule-hint"]').text(),
		).toBe(
			'The draft goes live by itself at the moment you choose. Until then only you and administrators see it.',
		)

		const both = await mountTab(dashboard())
		expect(both.find('[data-testid="publication-schedule-hint"]').text()).toBe(
			'The draft goes live by itself at the moment you choose. Until then colleagues see the published version.',
		)
	})

	it('a scheduled draft leads with its moment, Publish now, Change schedule and Cancel schedule', async () => {
		api.cancelSchedule.mockResolvedValue({ data: { dashboard: { uuid: 'd' } } })
		const scheduled = dashboard({
			scheduledVersion: {
				versionNumber: 17,
				publishAt: '2099-10-12 06:00:00',
			},
		})
		const wrapper = await mountTab(scheduled)
		const block = wrapper.find('[data-testid="publication-scheduled"]')
		expect(block.text()).toMatch(/Goes live on .*12 October/)
		expect(block.text()).toMatch(
			/The draft of today, \d\d:12 \(Pieter Jansen\) then replaces the version of Friday 2 October\.|The draft of .* \(Pieter Jansen\) then replaces the version of Friday 2 October\./,
		)
		expect(wrapper.find('[data-testid="publication-status"]').text()).toMatch(
			/^Live until .*12 October/,
		)
		expect(wrapper.find('[data-testid="publication-draft"]').exists()).toBe(
			false,
		)
		expect(wrapper.find('[data-testid="publication-schedule"]').exists()).toBe(
			false,
		)

		await block.find('[data-testid="schedule-change"]').trigger('click')
		expect(wrapper.find('[data-testid="publication-schedule"]').exists()).toBe(
			true,
		)
		expect(wrapper.find('[data-testid="schedule-go-live"]').element.value).toBe(
			toLocalInput('2099-10-12 06:00:00'),
		)

		const again = await mountTab(scheduled)
		await again.find('[data-testid="schedule-cancel"]').trigger('click')
		await flushPromises()
		expect(api.cancelSchedule).toHaveBeenCalledWith('d')
	})

	it('publishes and takes offline by uuid, reading the versions again', async () => {
		api.publishDashboard.mockResolvedValue({
			data: { dashboard: { uuid: 'd' } },
		})
		api.unpublishDashboard.mockResolvedValue({
			data: { dashboard: { uuid: 'd' } },
		})
		const wrapper = await mountTab(dashboard())

		await wrapper
			.find(
				'[data-testid="publication-draft"] [data-testid="publication-publish"]',
			)
			.trigger('click')
		await flushPromises()
		expect(api.publishDashboard).toHaveBeenCalledWith('d')
		expect(api.listVersions).toHaveBeenCalledTimes(2)

		await wrapper.find('[data-testid="publication-unpublish"]').trigger('click')
		await flushPromises()
		expect(api.unpublishDashboard).toHaveBeenCalledWith('d')
	})

	it('schedules go-live and take-down through the store and clears the fields', async () => {
		api.scheduleDashboard.mockResolvedValue({
			data: { dashboard: { uuid: 'd' } },
		})
		const wrapper = await mountTab(dashboard())
		const save = wrapper.find('[data-testid="schedule-save"]')
		expect(save.attributes('disabled')).toBeDefined()

		await wrapper
			.find('[data-testid="schedule-go-live"]')
			.setValue('2099-10-01T09:00')
		await wrapper
			.find('[data-testid="schedule-take-down"]')
			.setValue('2099-10-02T17:00')
		expect(save.attributes('disabled')).toBeUndefined()
		await save.trigger('click')
		await flushPromises()

		expect(api.scheduleDashboard).toHaveBeenCalledWith(
			'd',
			new Date('2099-10-01T09:00').toISOString(),
			new Date('2099-10-02T17:00').toISOString(),
		)
		expect(wrapper.find('[data-testid="schedule-error"]').exists()).toBe(false)
		expect(wrapper.find('[data-testid="schedule-go-live"]').element.value).toBe(
			'',
		)
	})

	it('a past time is explained in the tab and the fields stay', async () => {
		api.scheduleDashboard.mockRejectedValue(
			refusal(400, 'publishAt must be a future timestamp'),
		)
		const wrapper = await mountTab(dashboard())
		await wrapper
			.find('[data-testid="schedule-go-live"]')
			.setValue('2020-01-01T00:00')
		await wrapper.find('[data-testid="schedule-save"]').trigger('click')
		await flushPromises()

		expect(wrapper.find('[data-testid="schedule-error"]').text()).toBe(
			'Choose a time in the future.',
		)
		expect(wrapper.find('[data-testid="schedule-go-live"]').element.value).toBe(
			'2020-01-01T00:00',
		)
	})

	it('a server that only sends the old status still shows what is live and offers Publish now', async () => {
		const published = await mountTab({
			uuid: 'd',
			publicationStatus: 'published',
			publishedAt: '2026-10-02 15:00:00',
		})
		expect(published.find('[data-testid="publication-status"]').text()).toBe(
			'Live',
		)
		const draft = await mountTab({
			uuid: 'd',
			publicationStatus: 'draft',
			updatedAt: '2026-10-05 08:00:00',
		})
		expect(
			draft
				.find(
					'[data-testid="publication-draft"] [data-testid="publication-publish"]',
				)
				.exists(),
		).toBe(true)
	})

	it('reads no versions without a dashboard and keeps working when the list fails', async () => {
		await mountTab(null)
		expect(api.listVersions).not.toHaveBeenCalled()
		api.listVersions.mockRejectedValue(new Error('down'))
		const wrapper = await mountTab(dashboard())
		expect(wrapper.find('[data-testid="publication-draft-meta"]').text()).toBe(
			'By Pieter Jansen',
		)
	})

	it('explains an end before the start, and any other refusal', () => {
		expect(scheduleRefusal('unpublishAt must be after publishAt')).toBe(
			'The dashboard has to go live before it comes down.',
		)
		expect(scheduleRefusal('')).toBe('The dashboard could not be scheduled.')
	})

	it('turns a local time into ISO and a server stamp into a local input value', () => {
		expect(toIso('')).toBeNull()
		expect(toIso('not a date')).toBeNull()
		expect(toIso('2026-10-01T09:00')).toBe(
			new Date('2026-10-01T09:00').toISOString(),
		)
		expect(toLocalInput(null)).toBe('')
		expect(toLocalInput('2026-10-01T09:30:00Z')).toMatch(/^2026-10-01T\d\d:30$/)
	})
})
