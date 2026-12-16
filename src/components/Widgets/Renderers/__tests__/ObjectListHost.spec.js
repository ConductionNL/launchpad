/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md
 */

import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { inject } from 'vue'
import ObjectListHost from '../ObjectListHost.vue'

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (path, params = {}) =>
		`/index.php${path.replace(/\{(\w+)\}/g, (m, k) => params[k])}`,
}))
vi.mock('../../../../utils/readerDateLocale.js', () => ({
	readerDateLocale: () => 'nl',
}))
vi.mock('@conduction/nextcloud-vue/src/utils/resolveFilterTokens.js', () => ({
	resolveFilterTokens: (filter) =>
		JSON.parse(JSON.stringify(filter).replace(/"@me"/g, '"noor"')),
	dropOptionalUnresolved: (filter) => filter,
	hasUnresolvedTokens: (filter) => JSON.stringify(filter).includes('"@workspace'),
}))
// The library list as a stub: it draws each row's cells through the
// injected formatters, as CnCellRenderer does, and clicks a row on demand.
vi.mock('@conduction/nextcloud-vue', () => ({
	CnObjectListWidget: {
		name: 'CnObjectListWidget',
		props: ['content', 'rows'],
		emits: ['row-click', 'row-aux-click'],
		setup() {
			return { formatters: inject('cnFormatters', {}) }
		},
		template: `<div class="cn-list">
			<div v-for="row in (rows || [])" :key="row.id" class="cn-row" @click="$emit('row-click', row, $event)">
				<span v-for="col in content.columns" :key="col.key" :class="'cell-' + col.key">{{ col.formatter ? formatters[col.formatter](undefined, row, {}, col.formatterOptions) : row[col.key] }}</span>
			</div>
			<a v-for="link in (content.footerLinks || [])" :key="link.label" class="cn-footer-link">{{ link.label }}</a>
		</div>`,
	},
}))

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
const tasks = [
	{
		id: 't-1',
		leadId: 'l-1',
		subject: 'Offerte Decidiq versturen',
		status: 'open',
		deadline: '2026-12-15T17:00:00',
	},
	{
		id: 't-2',
		leadId: 'l-3',
		subject: 'Hoeksche Waard terugbellen over Filinq',
		status: 'open',
		preferredTimeSlot: 'Deze week',
	},
]

const content = {
	register: 'pipelinq',
	schema: 'lead',
	filter: { assignee: '@me', status: ['open'] },
	limit: 2,
	columns: [
		{ key: 'title', label: 'Lead' },
		{
			key: 'nextStep',
			label: 'Volgende stap',
			type: 'next-step',
			nextStep: {
				register: 'pipelinq',
				schema: 'crmTask',
				relation: 'leadId',
				title: 'subject',
				date: 'deadline',
				dateFallback: 'preferredTimeSlot',
				open: { status: ['open', 'in_progress'] },
				emptyLabel: 'Geen stap',
			},
		},
	],
	rowLink: { app: 'pipelinq', path: '/leads/{id}' },
	footerSum: {
		text: 'Open: {sum} · gewogen {weighted}',
		field: 'value',
		format: { style: 'currency', currency: 'EUR', decimals: 0 },
		roundTo: 100,
		weight: {
			relation: 'pipeline',
			list: 'stages',
			match: { name: 'stage' },
			field: 'probability',
			scale: 100,
		},
	},
	footerLinks: [
		{ label: 'Alle leads', href: '/index.php/apps/pipelinq/leads' },
		{ label: 'Beheer', route: 'admin' },
	],
}

beforeEach(() => {
	axios.get.mockReset()
	axios.get.mockImplementation((url) =>
		Promise.resolve({
			data: { results: url.endsWith('/crmTask') ? tasks : leads },
		}),
	)
})

afterEach(() => {
	vi.restoreAllMocks()
})

describe('ObjectListHost footer sum (REQ-WDG-075, -079, -080)', () => {
	it('closes the list with the sum of every matching record, weighted by stage', async () => {
		const wrapper = mount(ObjectListHost, { props: { content } })
		await flushPromises()

		const [url, { params }] = axios.get.mock.calls.find(([called]) =>
			called.endsWith('/lead'),
		)
		expect(url).toBe('/index.php/apps/openregister/api/objects/pipelinq/lead')
		expect(params).toMatchObject({
			assignee: 'noor',
			status: ['open'],
			_limit: 200,
			_extend: ['pipeline'],
		})
		expect(
			nbsp(wrapper.find('[data-testid="object-list-host-sum"]').text()),
		).toBe('Open: € 58.700 · gewogen € 24.300')
		expect(
			wrapper
				.findAll('[data-testid="object-list-host-link"]')
				.map((link) => [link.text(), link.attributes('href')]),
		).toEqual([['Alle leads', '/index.php/apps/pipelinq/leads']])
		// The route link stays with the library list; the plain one moved.
		expect(
			wrapper.findAll('.cn-footer-link').map((link) => link.text()),
		).toEqual(['Beheer'])
	})

	it('shows no line while a context token is unset or the read fails', async () => {
		const waiting = mount(ObjectListHost, {
			props: {
				content: { ...content, filter: { client: '@workspace.client' } },
			},
		})
		await flushPromises()
		expect(waiting.find('[data-testid="object-list-host-foot"]').exists()).toBe(
			false,
		)

		axios.get.mockRejectedValue(new Error('500'))
		const failed = mount(ObjectListHost, { props: { content } })
		await flushPromises()
		expect(failed.find('[data-testid="object-list-host-foot"]').exists()).toBe(
			false,
		)
	})

	it('renders the library list alone without footerSum', async () => {
		const plain = {
			register: 'pipelinq',
			schema: 'lead',
			columns: [{ key: 'title' }],
			footerLinks: [{ label: 'Alle leads', href: '/x' }],
		}
		const wrapper = mount(ObjectListHost, { props: { content: plain } })
		await flushPromises()
		expect(wrapper.find('.object-list-host').exists()).toBe(false)
		expect(
			wrapper.findComponent({ name: 'CnObjectListWidget' }).props('content'),
		).toEqual(plain)
		expect(axios.get).not.toHaveBeenCalled()
	})
})

describe('ObjectListHost next step (REQ-WDG-076, -081)', () => {
	it("reads the rows' next steps in one request and draws them", async () => {
		const wrapper = mount(ObjectListHost, {
			props: { content },
			attrs: { rows: leads },
		})
		const list = wrapper.findComponent({ name: 'CnObjectListWidget' })
		expect(list.props('content').columns[1]).toEqual({
			key: 'nextStep',
			label: 'Volgende stap',
			formatter: 'launchpad-next-step',
			formatterOptions: { column: 'nextStep' },
		})
		await flushPromises()
		await new Promise((resolve) => setTimeout(resolve, 0))
		await flushPromises()

		const taskCalls = axios.get.mock.calls.filter(([url]) =>
			url.endsWith('/crmTask'),
		)
		expect(taskCalls).toHaveLength(1)
		expect(taskCalls[0][1].params).toMatchObject({
			leadId: ['l-1', 'l-2', 'l-3', 'l-4'],
			status: ['open', 'in_progress'],
			'_order[deadline]': 'asc',
		})
		expect(wrapper.findAll('.cell-nextStep').map((cell) => cell.text())).toEqual(
			[
				'Offerte Decidiq versturen · di 15 dec',
				'Geen stap',
				'Hoeksche Waard terugbellen over Filinq · Deze week',
				'Geen stap',
			],
		)
	})
})

describe('ObjectListHost row link (REQ-WDG-077)', () => {
	it('opens the row in the other app, in a new tab on a modifier click', async () => {
		const assign = vi.fn()
		const open = vi.spyOn(window, 'open').mockImplementation(() => null)
		vi.stubGlobal('location', { ...window.location, assign })
		const wrapper = mount(ObjectListHost, {
			props: { content },
			attrs: { rows: leads },
		})
		const list = wrapper.findComponent({ name: 'CnObjectListWidget' })

		list.vm.$emit('row-click', leads[0], { button: 0 })
		expect(assign).toHaveBeenCalledWith('/index.php/apps/pipelinq/leads/l-1')
		list.vm.$emit('row-aux-click', leads[1], {
			type: 'auxclick',
			button: 1,
			preventDefault: () => {},
		})
		expect(open).toHaveBeenCalledWith(
			'/index.php/apps/pipelinq/leads/l-2',
			'_blank',
			'noopener',
		)

		const routed = mount(ObjectListHost, {
			props: { content: { ...content, rowRoute: 'lead-detail' } },
		})
		routed
			.findComponent({ name: 'CnObjectListWidget' })
			.vm.$emit('row-click', leads[0], { button: 0 })
		expect(assign).toHaveBeenCalledTimes(1)
		vi.unstubAllGlobals()
	})
})
