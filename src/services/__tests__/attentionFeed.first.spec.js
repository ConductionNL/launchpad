/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The "Vandaag eerst" pick (`content.order: "first"`): overdue and due-today
 * tasks first, then tickets waiting on you, then today's agenda, then tasks
 * due later (soonest first), at most the widget's limit; an undated open task
 * only fills what is left, oldest first.
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const get = vi.fn()
vi.mock('@nextcloud/axios', () => ({ default: { get: (...args) => get(...args) } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => `/index.php${path}` }))

import {
	expandToRecords,
	loadAttentionFeed,
	orderFirst,
	widgetSource,
} from '../attentionFeed.js'

// Monday 14 December 2026, 17:30 local time.
const now = new Date(2026, 11, 14, 17, 30, 0)

const tasks = {
	appId: 'tasks',
	appName: 'Taken',
	id: 'tasks-due',
	title: 'Taak',
	reason: '{value} open taken',
	recordTitle: '{title}',
	severity: 'warning',
	source: {
		register: 'tasks',
		schema: 'nc-task',
		filter: { status: ['needs-action', 'in-process'] },
	},
	action: { label: 'Taak openen', path: '/' },
	recordPath: '/',
	dueField: 'dueDate',
	whenField: 'dueDate',
	perSource: 100,
}
const tickets = {
	appId: 'pipelinq',
	appName: 'Pipelinq',
	id: 'tickets-waiting',
	title: 'Klantticket wacht op jou',
	reason: '{value} klanttickets wachten op jou',
	severity: 'warning',
	source: { register: 'pipelinq', schema: 'ticket', filter: { assignee: '@me' } },
	action: { label: 'Ticket openen', path: '/tickets' },
	whenField: 'slaDeadline',
}
const agenda = {
	kind: 'calendar',
	appName: 'Agenda',
	id: 'meetings-today',
	title: 'Afspraak vandaag',
	reason: '{value} afspraken vandaag',
	action: { label: 'Agenda openen', path: '/' },
}

const task = (id, dueDate, extra = {}) => ({ id, title: id, dueDate, ...extra })
function item(source, record, position) {
	return {
		key: `${source}/${record.id}`,
		id: `${source}/${record.id}`,
		severity: 'warning',
		position,
		record,
		...(source === 'tasks-due' ? { dueField: 'dueDate' } : {}),
	}
}

describe('orderFirst', () => {
	it('puts overdue, then due today, then the other sources in their declared order', () => {
		const items = [
			item('meetings-today', { id: 'm1', start: '2026-12-14T18:00:00' }, 2),
			item('tickets-waiting', { id: 't1' }, 1),
			item('tasks-due', task('today', '2026-12-14'), 0),
			item('tasks-due', task('overdue', '2026-12-13'), 0),
		]
		expect(orderFirst(items, now).map((entry) => entry.record.id)).toEqual([
			'overdue',
			'today',
			't1',
			'm1',
		])
	})

	it('marks an overdue task urgent and lists a task due on a later day after it', () => {
		const items = [
			item('tasks-due', task('later', '2026-12-20'), 0),
			item('tasks-due', task('overdue', '2026-12-01'), 0),
		]
		const picked = orderFirst(items, now)
		expect(picked.map((entry) => entry.record.id)).toEqual(['overdue', 'later'])
		expect(picked[0].severity).toBe('error')
		expect(items[1].severity).toBe('warning')
	})

	it('lists a task due tomorrow after the other sources and before an undated one (Refs Ruben 20 Dec)', () => {
		const items = [
			item(
				'tasks-due',
				task('undated', null, { created: '2026-11-01T09:00:00Z' }),
				0,
			),
			item('tasks-due', task('next-week', '2026-12-21'), 0),
			item('tasks-due', task('tomorrow', '2026-12-15T13:00:00'), 0),
			item('tickets-waiting', { id: 't1' }, 1),
		]
		expect(orderFirst(items, now).map((entry) => entry.record.id)).toEqual([
			't1',
			'tomorrow',
			'next-week',
			'undated',
		])
	})

	it('lets an undated task fill what is left, oldest first, after every source', () => {
		const items = [
			item(
				'tasks-due',
				task('newer', null, { created: '2026-12-10T09:00:00Z' }),
				0,
			),
			item(
				'tasks-due',
				task('older', null, { created: '2026-11-01T09:00:00Z' }),
				0,
			),
			item('meetings-today', { id: 'm1', start: '2026-12-14T18:00:00' }, 2),
		]
		expect(orderFirst(items, now).map((entry) => entry.record.id)).toEqual([
			'm1',
			'older',
			'newer',
		])
	})

	it('is empty only when there is truly nothing', () => {
		expect(orderFirst([], now)).toEqual([])
		expect(
			orderFirst([item('tasks-due', task('later', '2027-01-04'), 0)], now).map(
				(entry) => entry.record.id,
			),
		).toEqual(['later'])
	})
})

describe('the pick through the feed', () => {
	beforeEach(() => {
		get.mockReset()
	})

	it('reads the task source past one page and keeps the declared order as tiers', async () => {
		get.mockImplementation((url) => {
			if (url.includes('/api/attention/sources')) {
				return Promise.resolve({ data: { userId: 'noor', sources: [] } })
			}
			if (url.includes('/tasks/nc-task')) {
				return Promise.resolve({
					data: {
						total: 3,
						results: [
							task('a', '2026-12-14'),
							task('b', '2026-12-12'),
							task('c', null),
						],
					},
				})
			}
			if (url.includes('/pipelinq/ticket')) {
				return Promise.resolve({
					data: { total: 1, results: [{ id: 't1', title: 'Ticket' }] },
				})
			}
			return Promise.reject(new Error(`unexpected ${url}`))
		})
		const feed = await loadAttentionFeed({
			now,
			perSource: 3,
			sources: [tasks, tickets],
			appSources: false,
		})
		const taskUrl = get.mock.calls
			.map(([url]) => url)
			.find((url) => url.includes('nc-task'))
		expect(taskUrl).toContain('_limit=100')
		const picked = orderFirst(
			expandToRecords(feed.items, () => 'Open'),
			now,
		)
		expect(picked.map((entry) => entry.record.id)).toEqual(['b', 'a', 't1', 'c'])
		expect(picked[0].href).toBe('/index.php/apps/tasks/')
	})
})

describe('widget source fields for the pick', () => {
	it('keeps dueField and caps perSource at 100', () => {
		const source = widgetSource({ ...tasks, perSource: 500 })
		expect(source.dueField).toBe('dueDate')
		expect(source.perSource).toBe(100)
		expect(source.recordPath).toBe('/apps/tasks/')
		expect(widgetSource({ ...tasks, perSource: 0 }).perSource).toBeUndefined()
		expect(
			widgetSource({ ...tasks, dueField: 'due date' }).dueField,
		).toBeUndefined()
		expect(widgetSource(agenda).kind).toBe('calendar')
	})
})
