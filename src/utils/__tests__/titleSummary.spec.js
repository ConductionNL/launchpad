/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-04-title-widget-summary/specs/dashboard-title-widget/spec.md#requirement-req-ttl-010-the-title-widget-can-say-a-sentence-with-live-counts
 */

import { describe, expect, it } from 'vitest'
import { countSource, summaryCounts, summaryText } from '../titleSummary.js'

const SUMMARY = {
	text: 'Vandaag {cases} op jouw naam en {deadlines} deze week af.',
	counts: [
		{
			name: 'cases',
			register: 'r',
			schema: 'case',
			filter: { assignee: '@me' },
			one: 'staat er {n} zaak',
			other: 'staan er {n} zaken',
		},
		{
			name: 'deadlines',
			register: 'r',
			schema: 'case',
			one: '{n} termijn loopt',
			other: '{n} termijnen lopen',
		},
	],
}

describe('titleSummary', () => {
	it('reads counts from a list and from a map keyed by name', () => {
		expect(summaryCounts(SUMMARY).map((c) => c.name)).toEqual([
			'cases',
			'deadlines',
		])
		expect(
			summaryCounts({
				text: 'x {a}',
				counts: { a: { register: 'r', schema: 's' } },
			}),
		).toEqual([
			{
				name: 'a',
				type: 'register',
				register: 'r',
				schema: 's',
				widgetId: '',
				limit: 0,
				filter: {},
				one: '',
				other: '',
			},
		])
	})

	it('reads a count from a Nextcloud dashboard widget, with the limit it asks for', () => {
		const [mail] = summaryCounts({
			text: '{mail}',
			counts: [
				{
					name: 'mail',
					type: 'nc-widget',
					widgetId: 'mail-unread',
					limit: 30,
				},
			],
		})
		expect(mail).toMatchObject({
			type: 'nc-widget',
			widgetId: 'mail-unread',
			limit: 30,
			register: '',
			schema: '',
		})
		expect(countSource(mail)).toEqual({
			type: 'nc-widget',
			widgetId: 'mail-unread',
			limit: 30,
		})
		expect(
			summaryCounts({
				text: '{mail}',
				counts: [{ name: 'mail', type: 'nc-widget' }],
			}),
		).toEqual([])
	})

	it('hands a register count to the counter as a register source', () => {
		const [cases] = summaryCounts(SUMMARY)
		expect(countSource(cases)).toEqual({
			type: 'register',
			register: 'r',
			schema: 'case',
			filter: { assignee: '@me' },
		})
	})

	it('skips counts without a register or schema, and a summary without text', () => {
		expect(
			summaryCounts({ text: 'x', counts: [{ name: 'a', register: 'r' }] }),
		).toEqual([])
		expect(summaryCounts({ counts: SUMMARY.counts })).toEqual([])
		expect(summaryCounts(null)).toEqual([])
	})

	it('writes each count in its one or other form', () => {
		expect(summaryText(SUMMARY, { cases: 7, deadlines: 1 }, 'nl')).toBe(
			'Vandaag staan er 7 zaken op jouw naam en 1 termijn loopt deze week af.',
		)
		expect(summaryText(SUMMARY, { cases: 1, deadlines: 0 }, 'nl')).toBe(
			'Vandaag staat er 1 zaak op jouw naam en 0 termijnen lopen deze week af.',
		)
	})

	it('writes the bare number when a count has no forms', () => {
		expect(
			summaryText(
				{
					text: '{a} open',
					counts: [{ name: 'a', register: 'r', schema: 's' }],
				},
				{ a: 3 },
			),
		).toBe('3 open')
	})

	it('says nothing until every count is read', () => {
		expect(summaryText(SUMMARY, null)).toBe('')
		expect(summaryText(SUMMARY, { cases: 7, deadlines: null })).toBe('')
		expect(summaryText(SUMMARY, { cases: 7 })).toBe('')
	})
})
