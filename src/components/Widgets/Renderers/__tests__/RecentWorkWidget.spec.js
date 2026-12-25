/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * RecentWorkWidget: "Verder waar u was" (LpToday) lists the reader's own
 * recent work, one row per thing, named by the thing, with app and when.
 */

import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import RecentWorkWidget, {
	ACTIVITY_MAX,
	ACTIVITY_PAGE,
	readOwnActivity,
	recentWhen,
	recentWorkRows,
} from '../RecentWorkWidget.vue'

vi.mock('@nextcloud/l10n', () => ({
	getCanonicalLocale: () => 'en-GB',
	t: (_app, text) => text,
}))
vi.mock('@nextcloud/router', () => ({
	generateOcsUrl: (path) => '/ocs/v2.php' + path,
}))
const get = vi.fn()
vi.mock('@nextcloud/axios', () => ({ default: { get: (...args) => get(...args) } }))

const NOW = new Date(2026, 9, 5, 15, 0)

describe('recentWorkRows', () => {
	it('names a row by the thing, keeps its newest activity and says app and when', () => {
		const rows = recentWorkRows(
			[
				{
					app: 'files',
					object_type: 'files',
					object_id: 7,
					object_name: '/Vergunningen/Advies welstand.pdf',
					link: '/f/7',
					datetime: new Date(2026, 9, 5, 9, 0).toISOString(),
				},
				{
					app: 'files',
					object_type: 'files',
					object_id: 7,
					object_name: '/Vergunningen/Advies welstand.pdf',
					link: '/f/7',
					datetime: new Date(2026, 9, 4, 9, 0).toISOString(),
				},
				{
					app: 'dav',
					object_type: 'calendar',
					object_id: 3,
					object_name: 'Spreekuur',
					link: '/c/3',
					datetime: new Date(2026, 9, 2, 9, 0).toISOString(),
				},
				{
					app: 'files',
					object_type: 'files',
					object_id: 8,
					object_name: '',
					link: '/f/8',
					datetime: NOW.toISOString(),
				},
			],
			6,
			NOW,
			'en-GB',
		)

		expect(rows.map((row) => row.title)).toEqual([
			'Advies welstand.pdf',
			'Spreekuur',
		])
		expect(rows[0].meta).toBe('files · this morning')
		expect(rows[1].meta).toBe('calendar · Friday')
	})

	it('leaves out a record named only by its uuid, and other apps when apps are given', () => {
		const rows = recentWorkRows(
			[
				{
					app: 'openregister',
					object_type: 'object',
					object_id: 1,
					object_name: '83fc3a62-a06c-4da6-8112-70214b3cf607',
					link: '/o/1',
					datetime: NOW.toISOString(),
				},
				{
					app: 'openregister',
					object_type: 'object',
					object_id: 2,
					object_name: 'Klacht behandeling',
					link: '/o/2',
					datetime: NOW.toISOString(),
				},
				{
					app: 'files',
					object_type: 'files',
					object_id: 3,
					object_name: '/a.pdf',
					link: '/f/3',
					datetime: NOW.toISOString(),
				},
			],
			6,
			NOW,
			'en-GB',
			['files'],
		)
		expect(rows.map((row) => row.title)).toEqual(['a.pdf'])
		expect(
			recentWorkRows(
				[
					{
						app: 'openregister',
						object_type: 'object',
						object_id: 1,
						object_name: '83fc3a62-a06c-4da6-8112-70214b3cf607',
						link: '/o/1',
						datetime: NOW.toISOString(),
					},
				],
				6,
				NOW,
				'en-GB',
			),
		).toEqual([])
	})

	it('leaves out what the reader deleted', () => {
		const rows = recentWorkRows(
			[
				{
					app: 'files',
					type: 'file_deleted',
					subject: 'You deleted a.pdf',
					object_type: 'files',
					object_id: 1,
					object_name: '/a.pdf',
					link: '/f/1',
					datetime: NOW.toISOString(),
				},
				{
					app: 'files',
					type: 'file_changed',
					object_type: 'files',
					object_id: 2,
					object_name: '/b.pdf',
					link: '/f/2',
					datetime: NOW.toISOString(),
				},
			],
			6,
			NOW,
			'en-GB',
		)
		expect(rows.map((row) => row.title)).toEqual(['b.pdf'])
	})

	it('leaves out the older activity of a file the reader deleted later (REQ-WDG-032)', () => {
		const rows = recentWorkRows(
			[
				{
					app: 'files',
					type: 'file_deleted',
					subject: 'You deleted concept.docx',
					object_type: 'files',
					object_id: 7,
					object_name: '/concept.docx',
					link: '/f/7',
					datetime: NOW.toISOString(),
				},
				{
					app: 'files',
					type: 'file_changed',
					object_type: 'files',
					object_id: 7,
					object_name: '/concept.docx',
					link: '/f/7',
					datetime: NOW.toISOString(),
				},
				{
					app: 'files',
					type: 'file_created',
					object_type: 'files',
					object_id: 7,
					object_name: '/concept.docx',
					link: '/f/7',
					datetime: NOW.toISOString(),
				},
				{
					app: 'files',
					type: 'file_changed',
					object_type: 'files',
					object_id: 8,
					object_name: '/plan.pdf',
					link: '/f/8',
					datetime: NOW.toISOString(),
				},
			],
			6,
			NOW,
			'en-GB',
		)
		expect(rows.map((row) => row.title)).toEqual(['plan.pdf'])
	})

	it('shows a file saved again under a new id once', () => {
		const rows = recentWorkRows(
			[
				{
					app: 'files',
					object_type: 'files',
					object_id: 1,
					object_name: '/a/plan.pdf',
					link: '/f/1',
					datetime: NOW.toISOString(),
				},
				{
					app: 'files',
					object_type: 'files',
					object_id: 2,
					object_name: '/a/plan.pdf',
					link: '/f/2',
					datetime: NOW.toISOString(),
				},
			],
			6,
			NOW,
			'en-GB',
		)
		expect(rows).toHaveLength(1)
	})

	it('stops at the limit', () => {
		const many = Array.from({ length: 9 }, (_, i) => ({
			app: 'deck',
			object_type: 'card',
			object_id: i,
			object_name: 'Card ' + i,
			link: '/d/' + i,
			datetime: NOW.toISOString(),
		}))
		expect(recentWorkRows(many, 3, NOW, 'en-GB')).toHaveLength(3)
	})

	it('words today by the part of the day and older days by date', () => {
		expect(
			recentWhen(new Date(2026, 9, 5, 16, 0).toISOString(), NOW, 'en-GB'),
		).toBe('this afternoon')
		expect(
			recentWhen(new Date(2026, 8, 20, 16, 0).toISOString(), NOW, 'en-GB'),
		).toMatch(/^20 Sep/)
	})

	it('leaves out activity without a link', () => {
		const rows = recentWorkRows(
			[
				{
					app: 'files',
					object_type: 'files',
					object_id: 1,
					object_name: '/a.pdf',
					link: '',
					datetime: NOW.toISOString(),
				},
				{
					app: 'files',
					object_type: 'files',
					object_id: 2,
					object_name: '/b.pdf',
					datetime: NOW.toISOString(),
				},
				{
					app: 'files',
					object_type: 'files',
					object_id: 3,
					object_name: '/c.pdf',
					link: '/f/3',
					datetime: NOW.toISOString(),
				},
			],
			6,
			NOW,
			'en-GB',
		)
		expect(rows.map((row) => row.title)).toEqual(['c.pdf'])
		expect(rows[0].link).toBe('/f/3')
	})

	it('reads nothing from a missing list', () => {
		expect(recentWorkRows(null, 6, NOW, 'en-GB')).toEqual([])
	})
})

describe('recentWhen', () => {
	it.each([
		[new Date(2026, 9, 5, 0, 0), 'this morning'],
		[new Date(2026, 9, 5, 11, 59), 'this morning'],
		[new Date(2026, 9, 5, 12, 0), 'this afternoon'],
		[new Date(2026, 9, 5, 17, 59), 'this afternoon'],
		[new Date(2026, 9, 5, 18, 0), 'this evening'],
	])('words %s today as %s', (when, words) => {
		const late = new Date(2026, 9, 5, 23, 0)
		expect(recentWhen(when.toISOString(), late, 'en-GB')).toBe(words)
	})

	it('names the weekday within the last week', () => {
		expect(
			recentWhen(new Date(2026, 9, 4, 10, 0).toISOString(), NOW, 'en-GB'),
		).toBe('Sunday')
		expect(
			recentWhen(new Date(2026, 8, 30, 10, 0).toISOString(), NOW, 'en-GB'),
		).toBe('Wednesday')
	})

	it('writes the day and month before that', () => {
		expect(
			recentWhen(new Date(2026, 8, 28, 10, 0).toISOString(), NOW, 'en-GB'),
		).toMatch(/^28 Sep/)
	})

	it('says nothing for a date it cannot read', () => {
		expect(recentWhen('not a date', NOW, 'en-GB')).toBe('')
		expect(recentWhen(undefined, NOW, 'en-GB')).toBe('')
	})
})

describe('RecentWorkWidget', () => {
	it("asks the Activity app for the reader's own activity and lists it", async () => {
		get.mockResolvedValue({
			data: {
				ocs: {
					data: [
						{
							app: 'files',
							object_type: 'files',
							object_id: 1,
							object_name: '/a.pdf',
							link: '/f/1',
							datetime: new Date().toISOString(),
						},
					],
				},
			},
		})
		const wrapper = mount(RecentWorkWidget, { props: { content: {} } })
		await flushPromises()
		await flushPromises()

		expect(get.mock.calls[0][0]).toBe(
			'/ocs/v2.php/apps/activity/api/v2/activity/self',
		)
		expect(wrapper.findAll('[data-testid="recent-work-row"]')).toHaveLength(1)
	})

	it('says it needs the Activity app when that cannot answer', async () => {
		get.mockRejectedValue({ response: { status: 404 } })
		const wrapper = mount(RecentWorkWidget, { props: { content: {} } })
		await flushPromises()
		await flushPromises()

		expect(
			wrapper.find('[data-testid="recent-work-unavailable"]').exists(),
		).toBe(true)
	})

	it('says there is nothing when the reader has no activity', async () => {
		get.mockResolvedValue({ data: { ocs: { data: [] } } })
		const wrapper = mount(RecentWorkWidget, { props: { content: {} } })
		await flushPromises()
		await flushPromises()

		expect(wrapper.find('[data-testid="recent-work-empty"]').text()).toBe(
			'Nothing you worked on recently.',
		)
		expect(
			wrapper.find('[data-testid="recent-work-unavailable"]').exists(),
		).toBe(false)
	})

	it('treats 304 as no activity yet, not as a missing app', async () => {
		get.mockRejectedValue({ response: { status: 304 } })
		const wrapper = mount(RecentWorkWidget, { props: { content: {} } })
		await flushPromises()
		await flushPromises()

		expect(wrapper.find('[data-testid="recent-work-empty"]').exists()).toBe(true)
	})

	it('applies the limit and the apps of its content', async () => {
		get.mockResolvedValue({
			data: {
				ocs: {
					data: [
						{
							app: 'files',
							object_type: 'files',
							object_id: 1,
							object_name: '/a.pdf',
							link: '/f/1',
							datetime: new Date().toISOString(),
						},
						{
							app: 'deck',
							object_type: 'card',
							object_id: 2,
							object_name: 'Card',
							link: '/d/2',
							datetime: new Date().toISOString(),
						},
						{
							app: 'files',
							object_type: 'files',
							object_id: 3,
							object_name: '/b.pdf',
							link: '/f/3',
							datetime: new Date().toISOString(),
						},
					],
				},
			},
		})
		const wrapper = mount(RecentWorkWidget, {
			props: { content: { limit: 1, apps: ['files'] } },
		})
		await flushPromises()
		await flushPromises()

		const rows = wrapper.findAll('[data-testid="recent-work-row"]')
		expect(rows).toHaveLength(1)
		expect(rows[0].text()).toContain('a.pdf')
	})
})

describe('readOwnActivity', () => {
	const URL = '/ocs/v2.php/apps/activity/api/v2/activity/self'
	const entries = (from, count) =>
		Array.from({ length: count }, (_, i) => ({ activity_id: from - i }))
	const pageOf = (page, last) => ({
		data: { ocs: { data: page } },
		headers: last === undefined ? {} : { 'x-activity-last-given': String(last) },
	})

	it('reads one page of 50 when that fills the widget', async () => {
		const http = {
			get: vi.fn().mockResolvedValue(pageOf(entries(500, ACTIVITY_PAGE), 451)),
		}
		const read = await readOwnActivity({
			http,
			url: URL,
			enough: (list) => list.length >= 6,
		})

		expect(read).toHaveLength(ACTIVITY_PAGE)
		expect(http.get).toHaveBeenCalledTimes(1)
		expect(http.get).toHaveBeenCalledWith(URL, {
			params: { format: 'json', limit: 50 },
		})
	})

	it('reads the next page after the last given id while the rows fall short', async () => {
		const http = {
			get: vi
				.fn()
				.mockResolvedValueOnce(pageOf(entries(500, ACTIVITY_PAGE), 451))
				.mockResolvedValueOnce(pageOf(entries(450, 10), 441)),
		}
		const read = await readOwnActivity({ http, url: URL, enough: () => false })

		expect(read).toHaveLength(ACTIVITY_PAGE + 10)
		expect(http.get).toHaveBeenNthCalledWith(2, URL, {
			params: { format: 'json', limit: 50, since: 451 },
		})
	})

	it('falls back to the last entry id without the header', async () => {
		const http = {
			get: vi
				.fn()
				.mockResolvedValueOnce(pageOf(entries(500, ACTIVITY_PAGE)))
				.mockResolvedValueOnce(pageOf([])),
		}
		await readOwnActivity({ http, url: URL, enough: () => false })

		expect(http.get.mock.calls[1][1].params.since).toBe(451)
	})

	it('stops at 200 entries, the single read it replaced', async () => {
		let next = 10000
		const http = {
			get: vi.fn().mockImplementation(() => {
				const page = entries(next, ACTIVITY_PAGE)
				next -= ACTIVITY_PAGE
				return Promise.resolve(pageOf(page, next + 1))
			}),
		}
		const read = await readOwnActivity({ http, url: URL, enough: () => false })

		expect(read).toHaveLength(ACTIVITY_MAX)
		expect(http.get).toHaveBeenCalledTimes(ACTIVITY_MAX / ACTIVITY_PAGE)
	})

	it('keeps what it read when a later page fails, and throws on the first', async () => {
		const later = {
			get: vi
				.fn()
				.mockResolvedValueOnce(pageOf(entries(500, ACTIVITY_PAGE), 451))
				.mockRejectedValueOnce({ response: { status: 304 } }),
		}
		await expect(
			readOwnActivity({ http: later, url: URL, enough: () => false }),
		).resolves.toHaveLength(ACTIVITY_PAGE)

		const first = {
			get: vi.fn().mockRejectedValue({ response: { status: 404 } }),
		}
		await expect(
			readOwnActivity({ http: first, url: URL, enough: () => false }),
		).rejects.toEqual({
			response: { status: 404 },
		})
	})
})
