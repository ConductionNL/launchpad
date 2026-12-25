/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md
 */

import { describe, expect, it } from 'vitest'
import {
	fillPath,
	footerLine,
	footerTotals,
	formatFigure,
	nextStepText,
	pickNextSteps,
	rowLinkPath,
	wantsNewTab,
	weightOf,
	withQuery,
} from '../objectListExtras.js'

const nbsp = (text) => text.replace(/\u00a0/g, ' ')

const pipeline = {
	id: 'p-1',
	stages: [
		{ name: 'Aanvraag ontvangen', probability: 10 },
		{ name: 'Intake', probability: 30 },
		{ name: 'Offerte', probability: 50 },
		{ name: 'Akkoord en inrichting', probability: 90 },
	],
}

// The four open leads of pipelinq's conduction example set.
const leads = [
	{
		id: 'l-1',
		title: 'Uitbreiding met Decidiq',
		stage: 'Offerte',
		value: 24000,
		pipeline,
	},
	{
		id: 'l-2',
		title: 'Learniq voor 640 medewerkers',
		stage: 'Intake',
		value: 18500,
		pipeline,
	},
	{
		id: 'l-3',
		title: 'Filinq naast OpenCatalogi',
		stage: 'Aanvraag ontvangen',
		value: 9800,
		pipeline,
	},
	{
		id: 'l-4',
		title: 'Dossiq naar 120 gebruikers',
		stage: 'Akkoord en inrichting',
		value: 6400,
		pipeline,
	},
]

const weight = {
	relation: 'pipeline',
	list: 'stages',
	match: { name: 'stage' },
	field: 'probability',
	scale: 100,
}
const euro = { style: 'currency', currency: 'EUR', decimals: 0 }

describe('footer sum (REQ-WDG-075, -079, -080)', () => {
	it('sums the field and weighs it by the stage probability of the pipeline', () => {
		const totals = footerTotals(leads, { field: 'value', weight, roundTo: 100 })
		expect(totals).toEqual({ sum: 58700, weighted: 24300 })
	})

	it('keeps the weighted sum exact without roundTo and leaves it out without a weight', () => {
		expect(footerTotals(leads, { field: 'value', weight }).weighted).toBeCloseTo(
			24290,
		)
		expect(footerTotals(leads, { field: 'value' })).toEqual({
			sum: 58700,
			weighted: null,
		})
	})

	it('counts a record without a weight as zero and skips one without a value', () => {
		const rows = [
			...leads,
			{ id: 'l-5', stage: 'Onbekend', value: 1000, pipeline },
			{ id: 'l-6', stage: 'Offerte', pipeline },
		]
		expect(footerTotals(rows, { field: 'value', weight, roundTo: 100 })).toEqual(
			{ sum: 59700, weighted: 24300 },
		)
	})

	it('reads a weight on the record or on the relation itself', () => {
		expect(
			weightOf({ probability: 40 }, { field: 'probability', scale: 100 }),
		).toBe(0.4)
		expect(
			weightOf(
				{ stage: { probability: '25' } },
				{ relation: 'stage', field: 'probability' },
			),
		).toBe(25)
		expect(weightOf({ stage: 'Offerte', pipeline: 'p-1' }, weight)).toBe(0)
		expect(weightOf({}, {})).toBe(0)
	})

	it("writes the line in the reader's locale", () => {
		const totals = { sum: 58700, weighted: 24300 }
		expect(
			nbsp(footerLine('Open: {sum} · gewogen {weighted}', totals, euro, 'nl')),
		).toBe('Open: € 58.700 · gewogen € 24.300')
		expect(
			footerLine('Open: {sum} · weighted {weighted}', totals, euro, 'en'),
		).toBe('Open: €58,700 · weighted €24,300')
		expect(
			footerLine(
				'{sum} items',
				{ sum: 1234.5, weighted: null },
				{ decimals: 1 },
				'en',
			),
		).toBe('1,234.5 items')
		expect(
			footerLine(
				'Open: {sum} · {weighted}',
				{ sum: 5, weighted: null },
				undefined,
				'en',
			),
		).toBe('Open: 5 · {weighted}')
		expect(footerLine('', totals, euro, 'nl')).toBe('')
	})

	it('falls back to the runtime locale on a tag Intl refuses', () => {
		expect(formatFigure(5, undefined, 'not a locale!')).toBe('5')
	})
})

describe('next step (REQ-WDG-076, -081)', () => {
	const config = {
		relation: 'leadId',
		title: 'subject',
		date: 'deadline',
		dateFallback: 'preferredTimeSlot',
		open: { status: ['open', 'in_progress'] },
	}
	const tasks = [
		{
			id: 't-0',
			leadId: 'l-1',
			subject: 'Intake Decidiq',
			status: 'completed',
			deadline: '2026-12-10T10:00:00',
		},
		{
			id: 't-1',
			leadId: 'l-1',
			subject: 'Demo Decidiq',
			status: 'open',
			deadline: '2026-12-22T10:00:00',
		},
		{
			id: 't-2',
			leadId: 'l-1',
			subject: 'Offerte Decidiq versturen',
			status: 'open',
			deadline: '2026-12-15T17:00:00',
		},
		{
			id: 't-3',
			leadId: 'l-3',
			subject: 'Hoeksche Waard terugbellen over Filinq',
			status: 'open',
			preferredTimeSlot: 'Deze week',
		},
		{
			id: 't-4',
			leadId: { id: 'l-4' },
			subject: 'Inrichting plannen',
			status: 'in_progress',
			deadline: '2027-01-06T12:00:00',
		},
		{ id: 't-5', leadId: '', subject: 'Zonder lead', status: 'open' },
	]

	it('picks the earliest open task per lead, dated before undated', () => {
		const picked = pickNextSteps(
			[
				{
					id: 't-6',
					leadId: 'l-3',
					subject: 'Later',
					status: 'open',
					deadline: '2027-02-01T09:00:00',
				},
				...tasks,
			],
			config,
		)
		expect(picked.get('l-1').id).toBe('t-2')
		expect(picked.get('l-3').id).toBe('t-6')
		expect(picked.get('l-4').id).toBe('t-4')
		expect(picked.has('l-2')).toBe(false)
	})

	it('writes title and short date, or the fallback without a date', () => {
		const picked = pickNextSteps(tasks, config)
		expect(nextStepText(picked.get('l-1'), config, 'nl')).toBe(
			'Offerte Decidiq versturen · di 15 dec',
		)
		expect(nextStepText(picked.get('l-1'), config, 'en-GB')).toBe(
			'Offerte Decidiq versturen · Tue 15 Dec',
		)
		expect(nextStepText(picked.get('l-3'), config, 'nl')).toBe(
			'Hoeksche Waard terugbellen over Filinq · Deze week',
		)
		expect(nextStepText({ subject: 'Bellen' }, { title: 'subject' }, 'nl')).toBe(
			'Bellen',
		)
		expect(nextStepText(null, config, 'nl')).toBe('')
	})

	it('treats every record as open without an open map', () => {
		expect(
			pickNextSteps(tasks, { relation: 'leadId', date: 'deadline' }).get('l-1')
				.id,
		).toBe('t-0')
	})
})

describe('row link (REQ-WDG-077)', () => {
	it('fills the path from the row, encoded', () => {
		expect(
			rowLinkPath({ app: 'pipelinq', path: '/leads/{id}' }, { id: 'l-1' }),
		).toBe('/apps/pipelinq/leads/l-1')
		expect(
			rowLinkPath(
				{ app: 'pipelinq', path: '/leads/{id}' },
				{ '@self': { id: 'l-9' } },
			),
		).toBe('/apps/pipelinq/leads/l-9')
		expect(
			rowLinkPath(
				{ app: 'pipelinq', path: 'clients/{client.id}?tab={tab}' },
				{ client: { id: 'c 1' }, tab: 'a&b' },
			),
		).toBe('/apps/pipelinq/clients/c%201?tab=a%26b')
	})

	it('opens nothing for an unfilled token or an odd app id', () => {
		expect(
			rowLinkPath(
				{ app: 'pipelinq', path: '/leads/{missing}' },
				{ id: 'l-1' },
			),
		).toBeNull()
		expect(rowLinkPath({ app: '../evil', path: '/x' }, { id: 'l-1' })).toBeNull()
		expect(rowLinkPath(null, { id: 'l-1' })).toBeNull()
		expect(fillPath('', {})).toBeNull()
	})

	it('knows a click that asks for a new tab', () => {
		expect(wantsNewTab({ ctrlKey: true })).toBe(true)
		expect(wantsNewTab({ button: 1 })).toBe(true)
		expect(wantsNewTab({ type: 'auxclick' })).toBe(true)
		expect(wantsNewTab({ button: 0 })).toBe(false)
		expect(wantsNewTab(undefined)).toBe(false)
	})
})

describe('header link query (REQ-WDG-078)', () => {
	it('appends the parameters, after & when there is a query already, before the hash', () => {
		expect(
			withQuery('/index.php/apps/pipelinq/pipeline', {
				pipeline: 'uitbreidingen-bij-klanten',
			}),
		).toBe(
			'/index.php/apps/pipelinq/pipeline?pipeline=uitbreidingen-bij-klanten',
		)
		expect(withQuery('/x?a=1#top', { b: 'c d', empty: '', none: null })).toBe(
			'/x?a=1&b=c%20d#top',
		)
		expect(withQuery('/x', {})).toBe('/x')
		expect(withQuery('/x', undefined)).toBe('/x')
	})
})
