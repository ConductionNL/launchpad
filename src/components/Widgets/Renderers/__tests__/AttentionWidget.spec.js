/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * AttentionWidget: what the employee is told in each state
 * (openspec/specs/attention-feed REQ-ATT-004, REQ-ATT-005). The feed's rules
 * are attentionFeed.spec.js; here the feed is given and the screen is read.
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', () => ({
	translate: (_app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (_m, k) => vars[k] ?? `{${k}}`),
	translatePlural: (_app, one, many, count) =>
		(count === 1 ? one : many).replace('%n', String(count)),
}))
vi.mock('../../../../utils/logger.js', () => ({ logger: { error: vi.fn() } }))

const loadAttentionFeed = vi.fn()
const expandToRecords = vi.fn((items) =>
	items.map((i) => ({ ...i, key: i.key + '/r', title: 'Record of ' + i.title })),
)
vi.mock('../../../../services/attentionFeed.js', async (importOriginal) => {
	const actual = await importOriginal()
	return {
		loadAttentionFeed: (...args) => loadAttentionFeed(...args),
		expandToRecords: (...args) => expandToRecords(...args),
		// The date rules are pure: the real ones.
		whenDate: actual.whenDate,
		orderByWhen: actual.orderByWhen,
	}
})

import AttentionWidget from '../AttentionWidget.vue'

function item(appId, appName, severity, count, overrides = {}) {
	return {
		key: `${appId}/x`,
		id: 'x',
		appId,
		appName,
		title: `${appName} title`,
		severity,
		count,
		attention: true,
		failed: false,
		reason: `${count} things need you.`,
		actionLabel: `Open ${appName}`,
		href: `/index.php/apps/${appId}/list?assignee=@me`,
		...overrides,
	}
}

const CLEAR = 'Nothing needs your attention right now.'

async function mountWith(feed, content = {}) {
	loadAttentionFeed.mockResolvedValue(feed)
	const wrapper = mount(AttentionWidget, { props: { content } })
	await flushPromises()
	return wrapper
}

beforeEach(() => {
	loadAttentionFeed.mockReset()
})

describe('AttentionWidget', () => {
	it('shows one line per item that needs attention', async () => {
		const wrapper = await mountWith({
			items: [
				item('pipelinq', 'Pipelinq', 'error', 5),
				item('dossiq', 'Dossiq', 'error', 3),
				item('decidiq', 'Decidiq', 'warning', 2),
			],
			failedApps: [],
			sourceCount: 3,
		})

		const lines = wrapper.findAll('.attention-widget__item')
		expect(
			lines.map((line) => line.find('.attention-widget__app').text()),
		).toEqual(['Pipelinq', 'Dossiq', 'Decidiq'])
		const dossiq = wrapper.find('[data-testid="attention-item-dossiq-x"]')
		expect(dossiq.text()).toContain('Dossiq title')
		expect(dossiq.text()).toContain('3 things need you.')
		expect(dossiq.find('a').text()).toBe('Open Dossiq')
		expect(dossiq.find('a').attributes('href')).toBe(
			'/index.php/apps/dossiq/list?assignee=@me',
		)
		expect(dossiq.classes()).toContain('attention-widget__item--error')
		expect(
			wrapper.find('[data-testid="attention-item-decidiq-x"]').classes(),
		).toContain('attention-widget__item--warning')
		expect(wrapper.text()).not.toContain(CLEAR)
		expect(wrapper.find('[data-testid="attention-failed"]').exists()).toBe(false)
	})

	it('says the severity in words, not by colour alone', async () => {
		const wrapper = await mountWith({
			items: [
				item('a', 'A', 'error', 1),
				item('b', 'B', 'warning', 1),
				item('c', 'C', 'info', 1),
			],
			failedApps: [],
			sourceCount: 3,
		})

		expect(
			wrapper.findAll('.attention-widget__sr').map((el) => el.text()),
		).toEqual(['Urgent:', 'Soon:', 'For your information:'])
	})

	it('leaves out a source that does not need attention', async () => {
		// The feed only hands over what needs attention; the widget shows
		// exactly that and does not invent a line for the rest.
		const wrapper = await mountWith({
			items: [item('dossiq', 'Dossiq', 'error', 3)],
			failedApps: [],
			sourceCount: 2,
		})

		expect(wrapper.findAll('.attention-widget__item')).toHaveLength(1)
		expect(wrapper.text()).not.toContain('Learniq')
	})

	it('says nothing needs attention only when every source was checked', async () => {
		const wrapper = await mountWith({
			items: [],
			failedApps: [],
			sourceCount: 2,
		})

		expect(wrapper.find('[data-testid="attention-clear"]').text()).toBe(CLEAR)
		expect(wrapper.find('[data-testid="attention-none"]').exists()).toBe(false)
		expect(wrapper.find('[data-testid="attention-failed"]').exists()).toBe(false)
	})

	it('a failed source is named and never reads as nothing to do', async () => {
		const wrapper = await mountWith({
			items: [],
			failedApps: ['Dossiq'],
			sourceCount: 2,
		})

		expect(wrapper.find('[data-testid="attention-failed"]').text()).toBe(
			'Could not check: Dossiq',
		)
		expect(wrapper.find('[data-testid="attention-clear"]').exists()).toBe(false)
		expect(wrapper.find('[data-testid="attention-none"]').exists()).toBe(false)
		expect(wrapper.text()).not.toContain(CLEAR)
	})

	it('a failed source does not hide the others', async () => {
		const wrapper = await mountWith({
			items: [item('pipelinq', 'Pipelinq', 'error', 5)],
			failedApps: ['Dossiq', 'Learniq'],
			sourceCount: 3,
		})

		expect(
			wrapper.find('[data-testid="attention-item-pipelinq-x"]').exists(),
		).toBe(true)
		expect(wrapper.find('[data-testid="attention-failed"]').text()).toBe(
			'Could not check: Dossiq, Learniq',
		)
		expect(wrapper.text()).not.toContain(CLEAR)
	})

	it('says so when no app declares anything', async () => {
		const wrapper = await mountWith({
			items: [],
			failedApps: [],
			sourceCount: 0,
		})

		expect(wrapper.find('[data-testid="attention-none"]').text()).toBe(
			'None of your apps reports attention items yet.',
		)
		expect(wrapper.find('[data-testid="attention-clear"]').exists()).toBe(false)
	})

	it('says the list could not be loaded when the sources endpoint fails', async () => {
		loadAttentionFeed.mockRejectedValue(new Error('500'))
		const wrapper = mount(AttentionWidget)
		await flushPromises()

		expect(wrapper.find('[data-testid="attention-error"]').text()).toBe(
			'This list could not be loaded. Reload the page to try again.',
		)
		expect(wrapper.text()).not.toContain(CLEAR)
		expect(wrapper.find('[data-testid="attention-none"]').exists()).toBe(false)
	})

	it('shows its loading state until the feed answers', async () => {
		let resolve
		loadAttentionFeed.mockReturnValue(
			new Promise((r) => {
				resolve = r
			}),
		)
		const wrapper = mount(AttentionWidget)
		await wrapper.vm.$nextTick()

		expect(wrapper.find('[data-testid="attention-loading"]').exists()).toBe(true)
		expect(wrapper.text()).not.toContain(CLEAR)

		resolve({ items: [], failedApps: [], sourceCount: 1 })
		await flushPromises()
		expect(wrapper.find('[data-testid="attention-loading"]').exists()).toBe(
			false,
		)
		expect(wrapper.find('[data-testid="attention-clear"]').exists()).toBe(true)
	})

	it('waits in the rows it loads into, not a line of text (skeletons-follow-the-loaded-layout)', async () => {
		loadAttentionFeed.mockReturnValue(new Promise(() => {}))
		const list = mount(AttentionWidget, {
			props: { content: { layout: 'list', limit: 4 } },
		})
		await list.vm.$nextTick()
		const loading = list.find('[data-testid="attention-loading"]')
		expect(loading.find('.cn-widget-placeholder').attributes('data-shape')).toBe(
			'dated',
		)
		expect(loading.findAll('.cn-widget-placeholder__row')).toHaveLength(4)
		expect(loading.find('.attention-widget__sr').text()).toBe(
			'Checking your apps…',
		)

		const columns = mount(AttentionWidget, {
			props: { content: { layout: 'columns' } },
		})
		await columns.vm.$nextTick()
		expect(
			columns
				.find('[data-testid="attention-loading"] .cn-widget-placeholder')
				.attributes('data-shape'),
		).toBe('rows')
	})

	it('shows at most the configured number of lines and counts the rest', async () => {
		const items = Array.from({ length: 7 }, (_v, i) =>
			item(`app${i}`, `App ${i}`, 'info', 1),
		)

		const five = await mountWith({ items, failedApps: [], sourceCount: 7 })
		expect(five.findAll('.attention-widget__item')).toHaveLength(5)
		expect(five.find('[data-testid="attention-more"]').text()).toBe(
			'And 2 more.',
		)

		const two = await mountWith(
			{ items, failedApps: [], sourceCount: 7 },
			{ limit: 2 },
		)
		expect(two.findAll('.attention-widget__item')).toHaveLength(2)
		expect(two.find('[data-testid="attention-more"]').text()).toBe('And 5 more.')

		const capped = await mountWith(
			{ items, failedApps: [], sourceCount: 7 },
			{ limit: 500 },
		)
		expect(capped.findAll('.attention-widget__item')).toHaveLength(7)
		expect(capped.find('[data-testid="attention-more"]').exists()).toBe(false)

		const nonsense = await mountWith(
			{ items, failedApps: [], sourceCount: 7 },
			{ limit: 'many' },
		)
		expect(nonsense.findAll('.attention-widget__item')).toHaveLength(5)
	})
})

describe('AttentionWidget columns layout (LpToday "Vandaag eerst")', () => {
	const feed = {
		items: [
			item('dossiq', 'dossiq', 'error', 1),
			item('pipelinq', 'pipelinq', 'warning', 1),
			item('decidiq', 'decidiq', 'warning', 1),
			item('learniq', 'learniq', 'info', 1),
		],
		failedApps: [],
		sourceCount: 4,
	}

	it('draws its own heading with how many things it shows, in one row of three', async () => {
		const wrapper = await mountWith(feed, {
			title: 'Vandaag eerst',
			layout: 'columns',
			limit: 3,
		})
		expect(wrapper.find('.attention-widget').classes()).toContain(
			'attention-widget--columns',
		)
		expect(wrapper.find('.attention-widget').attributes('style')).toContain(
			'--attention-columns: 3',
		)
		expect(wrapper.find('.attention-widget__heading').text()).toBe(
			'Vandaag eerst',
		)
		expect(wrapper.find('[data-testid="attention-summary"]').text()).toBe(
			'3 things from all your apps that need attention today',
		)
		expect(wrapper.findAll('.attention-widget__item')).toHaveLength(3)
	})

	it('draws no filter field in the columns layout, as the board does', async () => {
		const wrapper = await mountWith(feed, { layout: 'columns', limit: 3 })
		expect(wrapper.findComponent({ name: 'WidgetRowFilter' }).exists()).toBe(
			false,
		)
	})

	it('takes 1 to 4 columns and falls back to 3', async () => {
		const two = await mountWith(feed, { layout: 'columns', columns: 2 })
		expect(two.find('.attention-widget').attributes('style')).toContain(
			'--attention-columns: 2',
		)
		const wrong = await mountWith(feed, { layout: 'columns', columns: 9 })
		expect(wrong.find('.attention-widget').attributes('style')).toContain(
			'--attention-columns: 3',
		)
	})

	it('draws no heading without a title, and no count without items', async () => {
		const plain = await mountWith(feed)
		expect(plain.find('.attention-widget__head').exists()).toBe(false)
		expect(plain.find('.attention-widget').classes()).not.toContain(
			'attention-widget--columns',
		)
		const empty = await mountWith(
			{ items: [], failedApps: [], sourceCount: 2 },
			{ title: 'Vandaag eerst', layout: 'columns' },
		)
		expect(empty.find('.attention-widget__heading').text()).toBe('Vandaag eerst')
		expect(empty.find('[data-testid="attention-summary"]').exists()).toBe(false)
	})
})

describe('AttentionWidget one card per record (LpToday)', () => {
	it('asks for records and draws a card per record with itemCards', async () => {
		const wrapper = await mountWith(
			{
				items: [item('dossiq', 'dossiq', 'error', 2)],
				failedApps: [],
				sourceCount: 1,
			},
			{ layout: 'columns', limit: 3, itemCards: true },
		)
		expect(loadAttentionFeed).toHaveBeenCalledWith({ perSource: 3 })
		expect(wrapper.find('.attention-widget__title').text()).toContain(
			'Record of dossiq title',
		)
	})

	it('counts only, one card per source, without itemCards', async () => {
		const wrapper = await mountWith(
			{
				items: [item('dossiq', 'dossiq', 'error', 2)],
				failedApps: [],
				sourceCount: 1,
			},
			{ limit: 3 },
		)
		expect(loadAttentionFeed).toHaveBeenCalledWith({ perSource: 1 })
		expect(wrapper.findAll('.attention-widget__item')).toHaveLength(1)
		expect(wrapper.find('.attention-widget__title').text()).toContain(
			'dossiq title',
		)
	})

	// @spec openspec/changes/archive/2026-11-24-start-page-board-sync/specs/attention-feed/spec.md#requirement-vandaag-eerst-can-draw-one-card-per-record-req-att-007
	it('stops at the limit in total across sources, in ranking order', async () => {
		expandToRecords.mockImplementationOnce((items) =>
			items.flatMap((i) => [
				{ ...i, key: i.key + '/1', title: i.appName + ' record 1' },
				{ ...i, key: i.key + '/2', title: i.appName + ' record 2' },
			]),
		)
		const wrapper = await mountWith(
			{
				items: [
					item('dossiq', 'dossiq', 'error', 2),
					item('decidiq', 'decidiq', 'warning', 2),
				],
				failedApps: [],
				sourceCount: 2,
			},
			{ layout: 'columns', limit: 3, itemCards: true },
		)
		const titles = wrapper
			.findAll('.attention-widget__title')
			.map((n) => n.text())
		expect(titles).toEqual([
			'Urgent: dossiq record 1',
			'Urgent: dossiq record 2',
			'Soon: decidiq record 1',
		])
	})

	describe('layout list (attention-list-layout)', () => {
		const feed = (items) => ({ items, failedApps: [], sourceCount: 1 })
		const withRecord = (deadline, overrides = {}) =>
			item('dossiq', 'Dossiq', 'warning', 1, {
				record: { id: 'r', deadline },
				...overrides,
			})

		async function mountList(items, content = {}) {
			loadAttentionFeed.mockResolvedValue(feed(items))
			const wrapper = mount(AttentionWidget, {
				props: {
					content: { layout: 'list', whenField: 'deadline', ...content },
				},
			})
			await wrapper.setData({ now: '2026-12-01T08:00:00', locale: 'nl-NL' })
			await flushPromises()
			return wrapper
		}

		it('draws plain rows only with plainRows true (REQ-ATT-PLAIN-001)', async () => {
			const plain = await mountList([withRecord('2026-12-01T11:00:00')], {
				plainRows: true,
			})
			expect(plain.find('.attention-widget').classes()).toContain(
				'attention-widget--plain-rows',
			)
			const linked = await mountList([withRecord('2026-12-01T11:00:00')])
			expect(linked.find('.attention-widget').classes()).not.toContain(
				'attention-widget--plain-rows',
			)
		})

		it('centres its rows only with rowAlign center (REQ-ATT-ROW-ALIGN-001)', async () => {
			const centred = await mountList([withRecord('2026-12-01T11:00:00')], {
				rowAlign: 'center',
			})
			expect(centred.find('.attention-widget').classes()).toContain(
				'attention-widget--rows-centred',
			)
			const top = await mountList([withRecord('2026-12-01T11:00:00')])
			expect(top.find('.attention-widget').classes()).not.toContain(
				'attention-widget--rows-centred',
			)
		})

		it('ignores plainRows outside the list layout', async () => {
			loadAttentionFeed.mockResolvedValue(
				feed([withRecord('2026-12-01T11:00:00')]),
			)
			const wrapper = mount(AttentionWidget, {
				props: { content: { layout: 'columns', plainRows: true } },
			})
			await flushPromises()
			expect(wrapper.find('.attention-widget').classes()).not.toContain(
				'attention-widget--plain-rows',
			)
		})

		it('draws each item as one link row with a when column and no app chip or button', async () => {
			const wrapper = await mountList([withRecord('2026-12-01T11:00:00')])
			const row = wrapper.find('.attention-widget__row')
			expect(row.attributes('href')).toBe(
				'/index.php/apps/dossiq/list?assignee=@me',
			)
			expect(row.find('[data-testid="attention-when"]').text()).toBe('11:00')
			expect(wrapper.find('.attention-widget__app').exists()).toBe(false)
			expect(wrapper.find('.attention-widget__action').exists()).toBe(false)
			expect(wrapper.find('.attention-widget').classes()).toContain(
				'attention-widget--list',
			)
		})

		it('reads an afternoon time in 24 hours in English too, as the calendar widget does', async () => {
			loadAttentionFeed.mockResolvedValue(
				feed([withRecord('2026-12-01T15:30:00')]),
			)
			const wrapper = mount(AttentionWidget, {
				props: { content: { layout: 'list', whenField: 'deadline' } },
			})
			await wrapper.setData({ now: '2026-12-01T08:00:00', locale: 'en' })
			await flushPromises()
			expect(wrapper.find('[data-testid="attention-when"]').text()).toBe(
				'15:30',
			)
		})

		it('says today for a date without a time today, and day and month for another day', async () => {
			const wrapper = await mountList([
				withRecord('2026-12-01', { key: 'a', id: 'a' }),
				withRecord('2026-12-03', { key: 'b', id: 'b' }),
			])
			const whens = wrapper
				.findAll('[data-testid="attention-when"]')
				.map((w) => w.text())
			expect(whens[0]).toBe('today')
			expect(whens[1]).toMatch(/^3 dec/)
		})

		it('leaves the when column empty without a record or a field', async () => {
			const wrapper = await mountList([item('dossiq', 'Dossiq', 'error', 3)])
			expect(wrapper.find('[data-testid="attention-when"]').text()).toBe('')
			const noField = await mountList([withRecord('2026-12-01T11:00:00')], {
				whenField: '',
			})
			expect(noField.find('[data-testid="attention-when"]').text()).toBe('')
		})

		it("reads a source's own whenField and whenPrecision day (REQ-ATT-WHEN-SOURCE-001)", async () => {
			const wrapper = await mountList([
				item('pipelinq', 'Pipelinq', 'info', 1, {
					key: 'a',
					id: 'a',
					whenField: 'startAt',
					record: { id: 'a', startAt: '2026-12-01T11:00:00' },
				}),
				item('pipelinq', 'Pipelinq', 'warning', 1, {
					key: 'b',
					id: 'b',
					whenField: 'slaDeadline',
					whenPrecision: 'day',
					record: { id: 'b', slaDeadline: '2026-12-01T17:00:00' },
				}),
			])
			const whens = wrapper
				.findAll('[data-testid="attention-when"]')
				.map((w) => w.text())
			expect(whens).toEqual(['11:00', 'today'])
		})

		it('orders the rows by their when date only with order when (REQ-ATT-ORDER-WHEN-001)', async () => {
			const rows = [
				withRecord('2026-12-03', { key: 'late', id: 'late', title: 'Late' }),
				item('dossiq', 'Dossiq', 'info', 1, {
					key: 'none',
					id: 'none',
					title: 'Undated',
				}),
				withRecord('2026-12-01T11:00:00', {
					key: 'early',
					id: 'early',
					title: 'Early',
				}),
			]
			const ordered = await mountList(rows, { order: 'when' })
			expect(
				ordered
					.findAll('.attention-widget__title')
					.map((t) => t.text().replace(/^[^:]*: /, '')),
			).toEqual(['Early', 'Late', 'Undated'])
			const ranked = await mountList(rows)
			expect(
				ranked
					.findAll('.attention-widget__title')
					.map((t) => t.text().replace(/^[^:]*: /, '')),
			).toEqual(['Late', 'Undated', 'Early'])
		})

		it("asks the feed to leave the apps' own sources out only with appSources false (REQ-ATT-WIDGET-ONLY-001)", async () => {
			await mountList([], { appSources: false })
			expect(loadAttentionFeed).toHaveBeenLastCalledWith(
				expect.objectContaining({ appSources: false }),
			)
			await mountList([])
			expect(loadAttentionFeed.mock.calls.at(-1)[0]).not.toHaveProperty(
				'appSources',
			)
		})

		it('keeps the old rows without the option', async () => {
			const wrapper = await mountWith(
				feed([withRecord('2026-12-01T11:00:00')]),
			)
			expect(wrapper.find('.attention-widget__row').exists()).toBe(false)
			expect(wrapper.find('.attention-widget__action').exists()).toBe(true)
		})
	})
})

describe('AttentionWidget rows layout (LpStart "Today first")', () => {
	const feed = {
		items: [
			item('dossiq', 'dossiq', 'error', 1),
			item('pipelinq', 'pipelinq', 'warning', 1),
		],
		failedApps: [],
		sourceCount: 2,
	}

	it('draws a mark, the text, the app chip and the action in one row, without a filter', async () => {
		const wrapper = await mountWith(feed, {
			title: 'Today first',
			layout: 'rows',
			limit: 3,
		})
		expect(wrapper.find('.attention-widget').classes()).toContain(
			'attention-widget--rows',
		)
		expect(wrapper.findComponent({ name: 'WidgetRowFilter' }).exists()).toBe(
			false,
		)
		const row = wrapper.findAll('.attention-widget__item')[0]
		const parts = row.element.children
		expect(Array.from(parts).map((el) => el.className)).toEqual([
			'attention-widget__mark',
			'attention-widget__text',
			'attention-widget__app',
			'attention-widget__action',
		])
		expect(row.find('.attention-widget__mark').attributes('aria-hidden')).toBe(
			'true',
		)
	})

	it('draws no mark without the option', async () => {
		const wrapper = await mountWith(feed, { layout: 'columns' })
		expect(wrapper.find('.attention-widget__mark').exists()).toBe(false)
		expect(wrapper.find('.attention-widget').classes()).not.toContain(
			'attention-widget--rows',
		)
	})
})
