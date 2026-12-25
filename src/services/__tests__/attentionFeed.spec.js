/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The attention feed's rules (openspec/specs/attention-feed REQ-ATT-003..005):
 * tokens, the one filter behind both the count and the link, the comparison,
 * the ranking, and what a failure becomes.
 *
 * The sources are the declarations the proposal asks dossiq, pipelinq,
 * decidiq and learniq to ship, in the shape AttentionSourceService returns.
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { resetCalendarEvents } from '../calendarEventsRequest.js'

const get = vi.fn()
vi.mock('@nextcloud/axios', () => ({ default: { get: (...args) => get(...args) } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => `/index.php${path}` }))

import {
	actionPath,
	checkSource,
	countPath,
	expandToRecords,
	filterPairs,
	loadAttentionFeed,
	needsAttention,
	orderByWhen,
	rank,
	recordLine,
	resolveToken,
	whenDate,
	widgetSource,
} from '../attentionFeed.js'

// Monday 5 October 2026, 14:30 local time.
const ctx = { userId: 'pieter', now: new Date(2026, 9, 5, 14, 30, 0) }

const dossiq = {
	appId: 'dossiq',
	appName: 'Dossiq',
	id: 'cases-past-deadline',
	title: 'Cases past their deadline',
	reason: '{value} of your cases are past their deadline or end today.',
	severity: 'error',
	source: {
		register: 'dossiq',
		schema: 'case',
		filter: {
			assignee: '@me',
			isFinalStatus: false,
			statusHiddenInLists: false,
			isDraft: false,
			'deadline[lt]': '@today+1d',
		},
	},
	op: 'gt',
	value: 0,
	action: { label: 'Open these cases', path: '/apps/dossiq/cases' },
}
const pipelinq = {
	appId: 'pipelinq',
	appName: 'Pipelinq',
	id: 'tickets-past-deadline',
	title: 'Tickets past their deadline',
	reason: '{value} of your tickets in progress are past their deadline or end today.',
	severity: 'error',
	source: {
		register: 'pipelinq',
		schema: 'ticket',
		filter: {
			assignee: '@me',
			status: 'in_progress',
			'slaDeadline[lt]': '@today+1d',
		},
	},
	op: 'gt',
	value: 0,
	action: { label: 'Open these tickets', path: '/apps/pipelinq/tickets' },
}
const decidiq = {
	appId: 'decidiq',
	appName: 'Decidiq',
	id: 'decisions-open-for-voting',
	title: 'Decisions wait for the vote',
	reason: '{value} decisions are open for voting.',
	severity: 'warning',
	source: {
		register: 'decidiq',
		schema: 'decision',
		filter: { lifecycle: 'voting' },
	},
	op: 'gt',
	value: 0,
	action: { label: 'Open these decisions', path: '/apps/decidiq/decisions' },
}

/** Split `a=b&c=d` into decoded pairs. */
function pairsOf(url) {
	const query = url.includes('?') ? url.slice(url.indexOf('?') + 1) : ''
	return query === ''
		? []
		: query.split('&').map((part) => part.split('=').map(decodeURIComponent))
}

/** Answer each OpenRegister count by register, or reject. */
function answerCounts(byRegister) {
	get.mockImplementation((url) => {
		if (url.endsWith('/api/attention/sources')) {
			return Promise.resolve({ data: byRegister.__sources })
		}
		const register = /\/api\/objects\/([^/]+)\//.exec(url)[1]
		const answer = byRegister[register]
		return answer instanceof Error
			? Promise.reject(answer)
			: Promise.resolve({ data: answer })
	})
}

beforeEach(() => {
	resetCalendarEvents()
	get.mockReset()
})

describe('resolveToken', () => {
	it('resolves every token the contract names', () => {
		expect(resolveToken('@me', ctx)).toBe('pieter')
		expect(resolveToken('@today', ctx)).toBe('2026-10-05')
		expect(resolveToken('@today+1d', ctx)).toBe('2026-10-06')
		expect(resolveToken('@today-7d', ctx)).toBe('2026-09-28')
		expect(resolveToken('@today+30d', ctx)).toBe('2026-11-04')
		expect(resolveToken('@monthStart', ctx)).toBe('2026-10-01')
		expect(resolveToken('@quarterStart', ctx)).toBe('2026-10-01')
		expect(resolveToken('@yearStart', ctx)).toBe('2026-01-01')
		expect(resolveToken('@now', ctx)).toBe(ctx.now.toISOString())
	})

	it('leaves everything that is not a token alone', () => {
		expect(resolveToken('in_progress', ctx)).toBe('in_progress')
		expect(resolveToken(false, ctx)).toBe(false)
		expect(resolveToken(3, ctx)).toBe(3)
		expect(resolveToken('mail@example.org', ctx)).toBe('mail@example.org')
	})

	it('throws on a token it does not know, and on @me without a user', () => {
		expect(() => resolveToken('@manager', ctx)).toThrow('unknown token @manager')
		expect(() => resolveToken('@today+1w', ctx)).toThrow('unknown token')
		expect(() => resolveToken('@me', { userId: '', now: ctx.now })).toThrow(
			'@me needs a signed-in user',
		)
	})
})

describe('the count and the link', () => {
	it('the count and the link carry the same filter', () => {
		const count = countPath(dossiq, ctx)
		const link = actionPath(dossiq)

		expect(count).toBe(
			'/apps/openregister/api/objects/dossiq/case'
				+ '?assignee=pieter&isFinalStatus=false&statusHiddenInLists=false&isDraft=false&deadline[lt]=2026-10-06&_limit=1',
		)
		expect(link).toBe(
			'/apps/dossiq/cases'
				+ '?assignee=@me&isFinalStatus=false&statusHiddenInLists=false&isDraft=false&deadline[lt]=@today%2B1d',
		)

		// The serialised addresses, compared: same keys in the same order,
		// and each link value resolves to the count's value. This is the
		// check all four app lanes had to add after a live defect.
		const countPairs = pairsOf(count).filter(([key]) => key !== '_limit')
		const linkPairs = pairsOf(link)
		expect(linkPairs.map(([key]) => key)).toEqual(countPairs.map(([key]) => key))
		expect(
			linkPairs.map(([, value]) => String(resolveToken(value, ctx))),
		).toEqual(countPairs.map(([, value]) => value))
	})

	it('holds for every declaration the apps are asked to ship', () => {
		for (const source of [dossiq, pipelinq, decidiq]) {
			const countPairs = pairsOf(countPath(source, ctx)).filter(
				([key]) => key !== '_limit',
			)
			const linkPairs = pairsOf(actionPath(source))
			expect(
				linkPairs.map(([key]) => key),
				source.appId,
			).toEqual(Object.keys(source.source.filter))
			expect(
				linkPairs.map(([, value]) => String(resolveToken(value, ctx))),
				source.appId,
			).toEqual(countPairs.map(([, value]) => value))
		}
	})

	it('writes a list as repeated key[] pairs in both', () => {
		const source = {
			...decidiq,
			source: {
				register: 'decidiq',
				schema: 'governance-commitment',
				filter: { lifecycle: ['open', 'in-execution'] },
			},
		}

		expect(filterPairs(source.source.filter)).toEqual([
			['lifecycle[]', 'open'],
			['lifecycle[]', 'in-execution'],
		])
		expect(countPath(source, ctx)).toContain(
			'?lifecycle[]=open&lifecycle[]=in-execution&_limit=1',
		)
		expect(actionPath(source)).toBe(
			'/apps/decidiq/decisions?lifecycle[]=open&lifecycle[]=in-execution',
		)
	})

	it('links to the bare path when there is no filter', () => {
		const source = {
			...decidiq,
			source: { register: 'decidiq', schema: 'decision', filter: {} },
		}

		expect(actionPath(source)).toBe('/apps/decidiq/decisions')
		expect(countPath(source, ctx)).toBe(
			'/apps/openregister/api/objects/decidiq/decision?_limit=1',
		)
	})

	it('encodes a value that could break out of the query', () => {
		const source = {
			...decidiq,
			source: { register: 'r', schema: 's', filter: { title: 'a&b=c #d' } },
		}

		expect(actionPath(source)).toBe(
			'/apps/decidiq/decisions?title=a%26b%3Dc%20%23d',
		)
		expect(pairsOf(countPath(source, ctx))).toEqual([
			['title', 'a&b=c #d'],
			['_limit', '1'],
		])
	})
})

describe('needsAttention', () => {
	it('compares with every operator', () => {
		expect(needsAttention(1, 'gt', 0)).toBe(true)
		expect(needsAttention(0, 'gt', 0)).toBe(false)
		expect(needsAttention(0, 'gte', 0)).toBe(true)
		expect(needsAttention(2, 'lt', 3)).toBe(true)
		expect(needsAttention(3, 'lt', 3)).toBe(false)
		expect(needsAttention(3, 'lte', 3)).toBe(true)
		expect(needsAttention(3, 'eq', 3)).toBe(true)
		expect(needsAttention(3, 'neq', 3)).toBe(false)
		expect(() => needsAttention(1, 'contains', 0)).toThrow('unknown operator')
	})
})

describe('rank', () => {
	it('ranks by severity, then count, then app', () => {
		const entry = (appName, severity, count, id = 'x') => ({
			appName,
			severity,
			count,
			id,
		})
		const ranked = rank([
			entry('Decidiq', 'warning', 2),
			entry('Learniq', 'info', 99),
			entry('Dossiq', 'error', 3),
			entry('Pipelinq', 'error', 5),
			entry('Alpha', 'warning', 2),
			entry('Alpha', 'warning', 2, 'a'),
		])

		expect(ranked.map((e) => `${e.appName}/${e.id}`)).toEqual([
			'Pipelinq/x',
			'Dossiq/x',
			'Alpha/a',
			'Alpha/x',
			'Decidiq/x',
			'Learniq/x',
		])
	})
})

describe('checkSource', () => {
	it('fills the count into the reason and links into the app', async () => {
		get.mockResolvedValue({ data: { total: 3, results: [{}] } })

		const entry = await checkSource(dossiq, ctx)

		expect(get).toHaveBeenCalledTimes(1)
		expect(get.mock.calls[0][0]).toBe(`/index.php${countPath(dossiq, ctx)}`)
		expect(entry).toMatchObject({
			key: 'dossiq/cases-past-deadline',
			failed: false,
			count: 3,
			attention: true,
			reason: '3 of your cases are past their deadline or end today.',
			actionLabel: 'Open these cases',
			href: `/index.php${actionPath(dossiq)}`,
		})
	})

	it('a zero is checked and needs no attention', async () => {
		get.mockResolvedValue({ data: { total: 0, results: [] } })

		expect(await checkSource(dossiq, ctx)).toMatchObject({
			failed: false,
			count: 0,
			attention: false,
		})
	})

	it.each([
		[
			'a server error',
			() => Promise.reject(new Error('Request failed with status code 500')),
		],
		[
			'no access',
			() => Promise.reject(new Error('Request failed with status code 403')),
		],
		[
			'an answer without a total',
			() => Promise.resolve({ data: { results: [] } }),
		],
		[
			'a total that is not a number',
			() => Promise.resolve({ data: { total: '3' } }),
		],
		['an empty answer', () => Promise.resolve({ data: null })],
	])('%s is a failure, never a zero', async (_name, answer) => {
		get.mockImplementation(answer)

		const entry = await checkSource(dossiq, ctx)

		expect(entry.failed).toBe(true)
		expect(entry).not.toHaveProperty('count')
		expect(entry).not.toHaveProperty('attention')
	})

	it('an unknown token fails the source and sends nothing', async () => {
		const source = {
			...dossiq,
			source: { ...dossiq.source, filter: { owner: '@manager' } },
		}

		const entry = await checkSource(source, ctx)

		expect(get).not.toHaveBeenCalled()
		expect(entry.failed).toBe(true)
		expect(entry.error).toContain('@manager')
	})
})

describe('loadAttentionFeed', () => {
	it('merges the apps, ranks them and uses the user the endpoint names', async () => {
		answerCounts({
			__sources: {
				userId: 'pieter',
				sources: [decidiq, dossiq, pipelinq],
				invalid: [],
			},
			dossiq: { total: 3 },
			pipelinq: { total: 5 },
			decidiq: { total: 2 },
		})

		const feed = await loadAttentionFeed({ now: ctx.now })

		expect(get.mock.calls[0][0]).toBe(
			'/index.php/apps/launchpad/api/attention/sources',
		)
		expect(feed.items.map((item) => item.appId)).toEqual([
			'pipelinq',
			'dossiq',
			'decidiq',
		])
		expect(feed.failedApps).toEqual([])
		expect(feed.sourceCount).toBe(3)
		// widget-subscriptions: the pairs read, so a widget can follow them.
		expect(feed.read).toEqual(
			[decidiq, dossiq, pipelinq].map((s) => ({
				register: s.source.register,
				schema: s.source.schema,
			})),
		)
		const dossiqCall = get.mock.calls
			.map(([url]) => url)
			.find((url) => url.includes('/objects/dossiq/'))
		expect(dossiqCall).toContain('assignee=pieter')
	})

	it('names a failed app and an invalid declaration, and keeps the others', async () => {
		answerCounts({
			__sources: {
				userId: 'pieter',
				sources: [dossiq, pipelinq],
				invalid: [
					{
						appId: 'learniq',
						appName: 'Learniq',
						message: 'item "late": ...',
					},
				],
			},
			dossiq: new Error('Request failed with status code 500'),
			pipelinq: { total: 5 },
		})

		const feed = await loadAttentionFeed({ now: ctx.now })

		expect(feed.items.map((item) => item.appId)).toEqual(['pipelinq'])
		expect(feed.failedApps).toEqual(['Dossiq', 'Learniq'])
		expect(feed.sourceCount).toBe(3)
	})

	it('reports no sources as no sources', async () => {
		answerCounts({ __sources: { userId: 'pieter', sources: [], invalid: [] } })

		expect(await loadAttentionFeed({ now: ctx.now })).toEqual({
			items: [],
			failedApps: [],
			sourceCount: 0,
			read: [],
		})
	})

	it("leaves the apps' own sources out with appSources false (REQ-ATT-WIDGET-ONLY-001)", async () => {
		answerCounts({
			__sources: {
				userId: 'pieter',
				sources: [dossiq],
				invalid: [{ appId: 'learniq', appName: 'Learniq', message: 'x' }],
			},
			pipelinq: { total: 5 },
		})
		const own = {
			...pipelinq,
			appId: 'pipelinq',
			id: 'tickets-today',
			title: 'Vandaag',
			reason: '{value}',
			action: { label: 'Open', path: '/tickets' },
		}

		const feed = await loadAttentionFeed({
			now: ctx.now,
			sources: [own],
			appSources: false,
		})

		expect(feed.items.map((item) => item.id)).toEqual(['tickets-today'])
		expect(feed.failedApps).toEqual([])
		expect(feed.sourceCount).toBe(1)
		expect(
			get.mock.calls.some(([url]) => url.includes('/objects/dossiq/')),
		).toBe(false)
	})

	it('rejects when the sources endpoint itself fails', async () => {
		get.mockRejectedValue(new Error('Request failed with status code 500'))

		await expect(loadAttentionFeed()).rejects.toThrow('500')
	})
})

describe('expandToRecords (LpToday one card per record)', () => {
	const entry = {
		key: 'dossiq/late',
		id: 'late',
		appId: 'dossiq',
		appName: 'dossiq',
		title: 'Cases past their deadline',
		severity: 'error',
		count: 2,
		itemPath: '/apps/dossiq/cases',
		schema: 'case',
	}

	it('makes one item per listed record, named by it, with the source title as reason and a link to it', () => {
		const items = expandToRecords(
			[
				{
					...entry,
					objects: [
						{ id: 'a1', title: 'Parking permit Stationsstraat 3' },
						{ id: 'b2', title: 'Parking permit Kerkstraat 12' },
					],
				},
			],
			(schema) => `Open ${schema}`,
		)
		expect(items.map((i) => [i.title, i.reason, i.actionLabel, i.href])).toEqual(
			[
				[
					'Parking permit Stationsstraat 3',
					'Cases past their deadline',
					'Open case',
					'/index.php/apps/dossiq/cases/a1',
				],
				[
					'Parking permit Kerkstraat 12',
					'Cases past their deadline',
					'Open case',
					'/index.php/apps/dossiq/cases/b2',
				],
			],
		)
		expect(new Set(items.map((i) => i.key)).size).toBe(2)
	})

	it("names each card's action by the source when the source names one (REQ-ATT-007)", () => {
		const items = expandToRecords(
			[
				{
					...entry,
					actionLabel: 'Zaak openen',
					objects: [
						{ id: 'a1', title: 'A' },
						{ id: 'b2', title: 'B' },
					],
				},
			],
			(schema) => `Open ${schema}`,
		)
		expect(items.map((i) => i.actionLabel)).toEqual([
			'Zaak openen',
			'Zaak openen',
		])
	})

	it('keeps a source that listed no records as one item', () => {
		expect(expandToRecords([{ ...entry, objects: [] }], () => 'Open')).toEqual([
			{ ...entry, objects: [] },
		])
	})
	it("writes each card's reason from the source's recordReason when it sets one (REQ-ATT-RECORD-REASON-001)", () => {
		const items = expandToRecords(
			[
				{
					...entry,
					recordReason: '{identifier} · due {deadline|longdate}',
					objects: [
						{
							id: 'a1',
							title: 'A',
							identifier: 'HR-1',
							deadline: '2026-12-03T12:00:00',
						},
						{ id: 'b2', title: 'B' },
					],
				},
			],
			() => 'Open',
		)
		expect(items[0].reason).toMatch(/^HR-1 · due (3 December|December 3)$/)
		// A record that fills none of the tokens keeps the source's title.
		expect(items[1].reason).toBe('Cases past their deadline')
	})
})

describe('recordLine (REQ-ATT-RECORD-REASON-001)', () => {
	it('is carried by a widget source only when it is set', () => {
		const base = {
			appId: 'dossiq',
			id: 'due',
			title: 'Due',
			reason: '{value} due',
			source: { register: 'dossiq', schema: 'case' },
			action: { label: 'Open', path: '/cases' },
		}
		expect(
			widgetSource({ ...base, recordReason: '{identifier}' }).recordReason,
		).toBe('{identifier}')
		expect(widgetSource(base)).not.toHaveProperty('recordReason')
	})

	it('fills fields, nested fields and long dates', () => {
		expect(
			recordLine(
				'{identifier} · {step.name} · {deadline|longdate}',
				{
					identifier: 'HR-7',
					step: { name: 'Check' },
					deadline: '2026-12-03T10:00:00',
				},
				'nl-NL',
			),
		).toBe('HR-7 · Check · 3 december')
	})

	it('reads as none without a template or with an empty result', () => {
		expect(recordLine('', { a: 1 })).toBe('')
		expect(recordLine(undefined, { a: 1 })).toBe('')
		expect(recordLine('{missing}', { a: 1 })).toBe('')
		expect(recordLine('{when|longdate}', { when: 'not a date' })).toBe('')
	})

	it('writes no object as text', () => {
		expect(recordLine('{step}', { step: { name: 'x' } })).toBe('')
	})
})

describe('countPath with records', () => {
	it('asks for as many records as the cards can show', () => {
		const source = { source: { register: 'dossiq', schema: 'case', filter: {} } }
		expect(countPath(source, { perSource: 3 })).toContain('_limit=3')
		expect(countPath(source, {})).toContain('_limit=1')
	})
})

describe('widget sources (content.sources)', () => {
	const dueThisWeek = {
		appId: 'dossiq',
		appName: 'Dossiq',
		id: 'cases-due-this-week',
		title: 'Termijn deze week',
		reason: '{value} zaken met een termijn deze week.',
		severity: 'warning',
		source: {
			register: 'dossiq',
			schema: 'case',
			filter: {
				assignee: '@me',
				'deadline[gte]': '@today+1d',
				'deadline[lt]': '@today+8d',
			},
		},
		action: { label: 'Zaak openen', path: '/cases' },
	}

	it('gives a widget source the shape of a declared item, defaults filled in', () => {
		expect(widgetSource(dueThisWeek)).toEqual({
			appId: 'dossiq',
			appName: 'Dossiq',
			id: 'cases-due-this-week',
			title: 'Termijn deze week',
			reason: '{value} zaken met een termijn deze week.',
			severity: 'warning',
			source: dueThisWeek.source,
			op: 'gt',
			value: 0,
			action: { label: 'Zaak openen', path: '/apps/dossiq/cases' },
		})
		expect(widgetSource({ ...dueThisWeek, appName: undefined }).appName).toBe(
			'dossiq',
		)
	})

	it('accepts "/" as the action path: the app\'s own start page', () => {
		expect(
			widgetSource({
				...dueThisWeek,
				appId: 'tasks',
				action: { label: 'Taak openen', path: '/' },
			}).action.path,
		).toBe('/apps/tasks/')
		expect(() =>
			widgetSource({ ...dueThisWeek, action: { label: 'x', path: '' } }),
		).toThrow('action.path')
		expect(() =>
			widgetSource({ ...dueThisWeek, action: { label: 'x', path: '//' } }),
		).toThrow('action.path')
	})

	it('refuses a widget source that breaks a declaration rule', () => {
		expect(() => widgetSource({ ...dueThisWeek, appId: '../x' })).toThrow(
			'appId',
		)
		expect(() => widgetSource({ ...dueThisWeek, severity: 'loud' })).toThrow(
			'severity',
		)
		expect(() => widgetSource({ ...dueThisWeek, op: 'like' })).toThrow('op')
		expect(() =>
			widgetSource({
				...dueThisWeek,
				action: { label: 'x', path: '//evil.example' },
			}),
		).toThrow('action.path')
		expect(() =>
			widgetSource({
				...dueThisWeek,
				action: { label: 'x', path: '/a/../b' },
			}),
		).toThrow('action.path')
		expect(() =>
			widgetSource({
				...dueThisWeek,
				source: { ...dueThisWeek.source, filter: { deadline: { lt: 1 } } },
			}),
		).toThrow('filter')
		expect(() => widgetSource({ ...dueThisWeek, title: ' ' })).toThrow('title')
		expect(() => widgetSource(null)).toThrow('appId')
	})

	it('counts the widget sources after those of the apps, and names an invalid one as failed', async () => {
		answerCounts({
			__sources: { userId: 'pieter', sources: [pipelinq], invalid: [] },
			dossiq: {
				total: 2,
				results: [
					{ id: 'a1', title: 'Bestuurswissel' },
					{ id: 'b2', title: 'Inschrijving' },
				],
			},
			pipelinq: { total: 5 },
		})

		const feed = await loadAttentionFeed({
			now: ctx.now,
			perSource: 4,
			sources: [
				dueThisWeek,
				{
					...dueThisWeek,
					appId: 'learniq',
					appName: 'Learniq',
					severity: 'loud',
				},
			],
		})

		expect(feed.items.map((item) => item.key)).toEqual([
			'pipelinq/' + pipelinq.id,
			'dossiq/cases-due-this-week',
		])
		expect(feed.items[1].href).toBe(
			'/index.php/apps/dossiq/cases?assignee=@me&deadline[gte]=@today%2B1d&deadline[lt]=@today%2B8d',
		)
		expect(feed.items[1].objects).toHaveLength(2)
		expect(feed.failedApps).toEqual(['Learniq'])
		expect(feed.sourceCount).toBe(3)
		const call = get.mock.calls
			.map(([url]) => url)
			.find((url) => url.includes('/objects/dossiq/'))
		expect(call).toContain('assignee=pieter')
		expect(call).toContain('deadline[gte]=2026-10-06')
		expect(call).toContain('_limit=4')
	})

	it('changes nothing without widget sources', async () => {
		answerCounts({ __sources: { userId: 'pieter', sources: [], invalid: [] } })

		expect(
			await loadAttentionFeed({ now: ctx.now, sources: undefined }),
		).toEqual({ items: [], failedApps: [], sourceCount: 0, read: [] })
	})

	// @spec openspec/specs/attention-feed/spec.md#requirement-the-attention-widget-can-carry-its-own-sources
	it("counts the apps' declared sources only when the widget names none", async () => {
		answerCounts({
			__sources: { userId: 'pieter', sources: [pipelinq], invalid: [] },
			dossiq: { total: 2, results: [{ id: 'a1', title: 'Bestuurswissel' }] },
			pipelinq: { total: 5 },
		})

		const feed = await loadAttentionFeed({ now: ctx.now, perSource: 4 })

		expect(feed.items.map((item) => item.key)).toEqual([
			'pipelinq/' + pipelinq.id,
		])
		expect(feed.failedApps).toEqual([])
		expect(feed.sourceCount).toBe(1)
		expect(
			get.mock.calls.some(([url]) => url.includes('/objects/dossiq/')),
		).toBe(false)
	})
})

describe('record titles and when fields (REQ-ATT-RECORD-TITLE-001, REQ-ATT-WHEN-SOURCE-001)', () => {
	const base = {
		appId: 'pipelinq',
		id: 'appointments-today',
		title: 'Afspraken vandaag',
		reason: '{value} afspraken',
		source: {
			register: 'pipelinq',
			schema: 'appointmentBooking',
			filter: { assignee: '@me' },
		},
		action: { label: 'Afspraak openen', path: '/appointments' },
	}

	it('keeps recordTitle, a field-shaped whenField and whenPrecision day, and drops anything else', () => {
		const source = widgetSource({
			...base,
			recordTitle: '{subject}',
			whenField: 'startAt',
			whenPrecision: 'day',
		})
		expect(source).toMatchObject({
			recordTitle: '{subject}',
			whenField: 'startAt',
			whenPrecision: 'day',
		})
		const loose = widgetSource({
			...base,
			recordTitle: ' ',
			whenField: 'a b',
			whenPrecision: 'hour',
		})
		expect(loose).not.toHaveProperty('recordTitle')
		expect(loose).not.toHaveProperty('whenField')
		expect(loose).not.toHaveProperty('whenPrecision')
	})

	it("names a record by the source's recordTitle, else by its title", () => {
		const entry = {
			key: 'pipelinq/a',
			id: 'a',
			appId: 'pipelinq',
			appName: 'Pipelinq',
			title: 'Afspraken',
			severity: 'info',
			itemPath: '/apps/pipelinq/appointments',
			schema: 'appointmentBooking',
			recordTitle: 'Afspraak {location}: {subject}',
			whenField: 'startAt',
		}
		const [titled, plain] = expandToRecords(
			[
				{
					...entry,
					objects: [
						{ id: 'r1', location: 'balie 2', subject: 'inschrijving' },
					],
				},
				{
					...entry,
					recordTitle: '',
					objects: [{ id: 'r2', title: 'Eigen titel' }],
				},
			],
			() => 'Open',
		)
		expect(titled.title).toBe('Afspraak balie 2: inschrijving')
		expect(titled.whenField).toBe('startAt')
		expect(plain.title).toBe('Eigen titel')
	})

	it("links a record by the source's recordPath inside the app, else by the action path and id (REQ-ATT-RECORD-PATH-001)", () => {
		expect(
			widgetSource({ ...base, recordPath: '/clients/{customerId}' })
				.recordPath,
		).toBe('/apps/pipelinq/clients/{customerId}')
		expect(
			widgetSource({ ...base, recordPath: '//evil.example/{x}' }),
		).not.toHaveProperty('recordPath')
		expect(
			widgetSource({ ...base, recordPath: '/a/../{x}' }),
		).not.toHaveProperty('recordPath')
		const entry = {
			key: 'pipelinq/a',
			id: 'a',
			appId: 'pipelinq',
			appName: 'Pipelinq',
			title: 'Afspraken',
			severity: 'info',
			itemPath: '/apps/pipelinq/appointments',
			schema: 'appointmentBooking',
			recordPath: '/apps/pipelinq/clients/{customerId}',
		}
		const [linked, missing] = expandToRecords(
			[{ ...entry, objects: [{ id: 'r1', customerId: 'c 1' }, { id: 'r2' }] }],
			() => 'Open',
		)
		expect(linked.href).toBe('/index.php/apps/pipelinq/clients/c%201')
		expect(missing.href).toBe('/index.php/apps/pipelinq/appointments/r2')
	})

	it("orders items by their own or the widget's when date, undated last in their ranked order", () => {
		const items = [
			{ id: 'u1' },
			{ id: 'late', record: { deadline: '2026-12-03' } },
			{
				id: 'early',
				whenField: 'startAt',
				record: { startAt: '2026-12-01T11:00:00' },
			},
			{ id: 'u2', record: {} },
		]
		expect(orderByWhen(items, 'deadline').map((item) => item.id)).toEqual([
			'early',
			'late',
			'u1',
			'u2',
		])
		expect(
			whenDate({ record: { deadline: 'not a date' } }, 'deadline'),
		).toBeNull()
	})
})

describe('calendar sources (REQ-ATT-CALENDAR-001)', () => {
	const session = {
		kind: 'calendar',
		appName: 'Agenda',
		id: 'instruction-sessions',
		title: 'Werkinstructie vandaag',
		reason: '{value} werkinstructies vandaag',
		recordTitle: '{title} lezen',
		recordReason: '{description}',
		titleContains: 'werkinstructie',
		action: { label: 'Agenda openen', path: '/' },
	}
	// Monday 5 October 2026, 08:30 local time.
	const morning = new Date(2026, 9, 5, 8, 30, 0)
	const events = [
		{
			uid: 'early',
			title: 'Werkinstructie vorige week',
			start: '2026-10-05T07:00:00',
			end: '2026-10-05T07:30:00',
		},
		{
			uid: 'weekstart',
			title: 'Weekstart team registratie',
			start: '2026-10-05T09:30:00',
			end: '2026-10-05T10:00:00',
		},
		{
			uid: 'ubo',
			title: 'Werkinstructie UBO-opgave 2.3',
			start: '2026-10-05T15:30:00',
			end: '2026-10-05T16:00:00',
			description: 'geldt vanaf 1 december',
		},
	]

	/**
	 * Answers the sources endpoint and the placement's calendar events.
	 *
	 * @param {object|Error} calendar The events answer, or the failure.
	 */
	function answerCalendar(calendar) {
		get.mockImplementation((url) => {
			if (url.endsWith('/api/attention/sources')) {
				return Promise.resolve({
					data: { userId: 'sanne', sources: [], invalid: [] },
				})
			}
			if (url.includes('/api/widgets/calendar/')) {
				return calendar instanceof Error
					? Promise.reject(calendar)
					: Promise.resolve({ data: calendar })
			}
			return Promise.reject(new Error(`unexpected ${url}`))
		})
	}

	it('gives a calendar source its defaults and refuses a broken one', () => {
		const source = widgetSource(session)
		expect(source).toMatchObject({
			kind: 'calendar',
			appId: 'calendar',
			appName: 'Agenda',
			whenField: 'start',
			from: '@now',
			to: '@today+1d',
			recordPath: '/apps/calendar',
			action: { label: 'Agenda openen', path: '/apps/calendar' },
		})
		expect(actionPath(source)).toBe('/apps/calendar')
		expect(() => widgetSource({ ...session, from: '2026-10-05' })).toThrow(
			'from',
		)
		expect(() => widgetSource({ ...session, titleContains: ' ' })).toThrow(
			'titleContains',
		)
		expect(() =>
			widgetSource({
				...session,
				action: { label: 'x', path: '//evil.example' },
			}),
		).toThrow('action.path')
	})

	it('lists the events still to come whose title matches, read through the placement', async () => {
		answerCalendar({ events })

		const feed = await loadAttentionFeed({
			now: morning,
			perSource: 4,
			appSources: false,
			sources: [session],
			placementId: 42,
		})
		const items = expandToRecords(feed.items, () => 'Open')

		expect(feed.failedApps).toEqual([])
		expect(items).toHaveLength(1)
		expect(items[0]).toMatchObject({
			title: 'Werkinstructie UBO-opgave 2.3 lezen',
			reason: 'geldt vanaf 1 december',
			href: '/index.php/apps/calendar',
			whenField: 'start',
		})
		expect(whenDate(items[0])?.getHours()).toBe(15)
		const [url, options] = get.mock.calls.find(([called]) =>
			called.includes('/api/widgets/calendar/'),
		)
		expect(url).toContain('/api/widgets/calendar/')
		expect(options.params.from).toBe(morning.toISOString())
		expect(options.params.to).toBe(new Date(2026, 9, 6).toISOString())
	})

	it('fails the source, never a zero, when the calendar cannot be read or the placement is unknown', async () => {
		answerCalendar(new Error('500'))
		let feed = await loadAttentionFeed({
			now: morning,
			appSources: false,
			sources: [session],
			placementId: 42,
		})
		expect(feed.items).toEqual([])
		expect(feed.failedApps).toEqual(['Agenda'])

		answerCalendar({ events })
		feed = await loadAttentionFeed({
			now: morning,
			appSources: false,
			sources: [session],
		})
		expect(feed.failedApps).toEqual(['Agenda'])
	})
})
