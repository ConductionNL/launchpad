/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The pie chart and graph presets (chart-presets REQ-CHARTP-001..003): the
 * donut's total in its centre, bars and a line in one graph, and a source
 * that is a register query or entered values.
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', async (importOriginal) => ({
	...(await importOriginal()),
	translate: (_app, text) => text,
}))

import { loadLazyComponent } from '@conduction/nextcloud-vue'
import ChartHost, {
	isMixedSeries,
	withDonutTotal,
	withOtherSlice,
} from '../ChartHost.vue'
import ChartSourceChoice from '../ChartSourceChoice.vue'
import ChartSourceForm, { kindOf } from '../ChartSourceForm.vue'
import {
	getDefaultContent,
	getWidgetTypeEntry,
} from '../../../../constants/widgetRegistry.js'

const CnChartWidget = {
	name: 'CnChartWidget',
	props: [
		'type',
		'dataSource',
		'options',
		'series',
		'labels',
		'categories',
		'legendValues',
		'legendPosition',
		'colorMap',
		'barListFilter',
		'barListTotal',
		'footnote',
		'endpointSource',
		'valueFormat',
		'barMax',
		'barNorm',
		'barListAvatars',
		'barListWeighted',
		'referenceLines',
		'emptyAction',
		'widgetId',
		'selectable',
	],
	template: '<div />',
}
const CnChartWidgetForm = {
	name: 'CnChartWidgetForm',
	props: ['value'],
	emits: ['update:content'],
	methods: { validate: () => ['Choose a register'] },
	template: '<div class="register-form" />',
}
const stubs = {
	CnChartWidget,
	CnChartWidgetForm,
	NcCheckboxRadioSwitch: true,
	NcSelect: true,
	NcTextField: true,
	NcButton: true,
	Delete: true,
}

/**
 * Mount the host.
 *
 * @param {object} content The content.
 * @return {object} The chart stub.
 */
function chartOf(content) {
	return mount(ChartHost, {
		props: { content, placement: { id: 1 } },
		global: { stubs },
	}).getComponent(CnChartWidget)
}

describe('chart presets', () => {
	it('registers a pie chart and a graph on the chart host with the one source form', async () => {
		expect(
			await loadLazyComponent(getWidgetTypeEntry('pie-chart').renderer),
		).toBe(ChartHost)
		expect(await loadLazyComponent(getWidgetTypeEntry('graph').renderer)).toBe(
			ChartHost,
		)
		expect(await loadLazyComponent(getWidgetTypeEntry('pie-chart').form)).toBe(
			ChartSourceForm,
		)
		expect(await loadLazyComponent(getWidgetTypeEntry('graph').form)).toBe(
			ChartSourceForm,
		)
		expect(kindOf({ chartKind: 'donut' })).toBe('pie')
		expect(kindOf({ chartKind: 'bar' })).toBe('graph')
		expect(getDefaultContent('pie-chart')).toMatchObject({
			chartKind: 'donut',
			showTotal: true,
			legendValues: true,
		})
		expect(getDefaultContent('graph')).toMatchObject({
			chartKind: 'bar',
			dataSource: { bucket: { interval: 'month' } },
		})
	})

	it('writes the donut total in the centre and keeps the legend settings', () => {
		const chart = chartOf({
			...getDefaultContent('pie-chart'),
			source: 'manual',
			labels: ['In behandeling', 'Wacht op advies'],
			series: [138, 46],
		})
		expect(chart.props('type')).toBe('donut')
		expect(chart.props('dataSource')).toBeNull()
		expect(chart.props('labels')).toEqual(['In behandeling', 'Wacht op advies'])
		expect(chart.props('options').plotOptions.pie.donut.labels.total).toEqual({
			show: true,
			label: 'Total',
		})
		expect(chart.props('legendValues')).toBe(true)
		expect(chart.props('legendPosition')).toBe('right')
	})

	it('draws bars and a line in one chart from entered series', () => {
		const content = {
			chartKind: 'bar',
			source: 'manual',
			categories: ['apr', 'mei'],
			series: [
				{ name: 'Aanvragen', type: 'column', data: [112, 98] },
				{ name: 'Besluiten', type: 'line', data: [95, 104] },
			],
		}
		expect(isMixedSeries(content)).toBe(true)
		expect(chartOf(content).props('type')).toBe('line')
		expect(isMixedSeries({ ...content, source: 'register' })).toBe(false)
	})

	it("keeps the author's own donut options", () => {
		expect(
			withDonutTotal(
				{
					plotOptions: {
						pie: {
							donut: {
								size: '60%',
								labels: { total: { label: 'Totaal' } },
							},
						},
					},
				},
				'Total',
			).plotOptions.pie.donut,
		).toEqual({
			size: '60%',
			labels: { show: true, total: { show: true, label: 'Totaal' } },
		})
	})
})

describe('ChartSourceForm', () => {
	it('emits the register query with the preset keys', () => {
		const wrapper = mount(ChartSourceForm, {
			props: { value: getDefaultContent('pie-chart') },
			global: { stubs },
		})
		wrapper
			.getComponent(CnChartWidgetForm)
			.vm.$emit('update:content', {
				chartKind: 'donut',
				dataSource: {
					register: 'dossiq',
					schema: 'case',
					groupBy: { field: 'status' },
				},
			})
		expect(wrapper.emitted('update:content').at(-1)[0]).toMatchObject({
			source: 'register',
			chartKind: 'donut',
			showTotal: true,
			dataSource: {
				register: 'dossiq',
				schema: 'case',
				groupBy: { field: 'status' },
			},
		})
		expect(wrapper.vm.validate()).toEqual(['Choose a register'])
	})

	it('builds a pie chart from entered slices with their colours', async () => {
		const wrapper = mount(ChartSourceForm, {
			props: { value: getDefaultContent('pie-chart') },
			global: { stubs },
		})
		wrapper.vm.setSource('manual')
		expect(wrapper.vm.validate()).toEqual([
			'Enter at least one value with a label',
		])
		wrapper.vm.setSlice(0, {
			label: 'In behandeling',
			value: 138,
			colour: '#3669a5',
		})
		wrapper.vm.addSlice()
		wrapper.vm.setSlice(1, { label: 'Wacht op aanvrager', value: 74 })
		const content = wrapper.emitted('update:content').at(-1)[0]
		expect(content).toMatchObject({
			source: 'manual',
			labels: ['In behandeling', 'Wacht op aanvrager'],
			series: [138, 74],
			colorMap: { 'In behandeling': '#3669a5' },
		})
		expect(content.dataSource).toBeUndefined()
		expect(wrapper.vm.validate()).toEqual([])
	})

	it('builds a graph from axis labels and named series', () => {
		const wrapper = mount(ChartSourceForm, {
			props: { value: getDefaultContent('graph') },
			global: { stubs },
		})
		wrapper.vm.setSource('manual')
		expect(wrapper.vm.validate()).toHaveLength(1)
		wrapper.vm.setCategories('apr, mei, jun')
		wrapper.vm.setLine(0, { name: 'Aanvragen', valuesText: '112, 98, 130' })
		wrapper.vm.addLine()
		wrapper.vm.setLine(1, {
			name: 'Besluiten',
			type: 'line',
			valuesText: '95, x, 118',
		})
		expect(wrapper.emitted('update:content').at(-1)[0]).toMatchObject({
			source: 'manual',
			categories: ['apr', 'mei', 'jun'],
			series: [
				{ name: 'Aanvragen', type: 'column', data: [112, 98, 130] },
				{ name: 'Besluiten', type: 'line', data: [95, 0, 118] },
			],
		})
		expect(wrapper.vm.validate()).toEqual([])
	})

	it('reopens entered values from the placement', () => {
		const wrapper = mount(ChartSourceForm, {
			props: {
				editingWidget: {
					content: {
						chartKind: 'donut',
						source: 'manual',
						labels: ['A'],
						series: [3],
						colorMap: { A: 'red' },
					},
				},
			},
			global: { stubs },
		})
		expect(wrapper.vm.slices).toEqual([{ label: 'A', value: 3, colour: 'red' }])
	})

	it('draws a bar list as a filter list with its total and caption (REQ-CHARTP-004)', () => {
		const chart = chartOf({
			chartKind: 'bar-list',
			barListFilter: true,
			barListTotal: 'Totaal {total} meldingen',
			footnote: 'Klik op een provincie.',
			dataSource: {
				register: 'r',
				schema: 's',
				groupBy: { field: 'provincieCode' },
			},
		})
		expect(chart.props('barListFilter')).toBe(true)
		expect(chart.props('barListTotal')).toBe('Totaal {total} meldingen')
		expect(chart.props('footnote')).toBe('Klik op een provincie.')
	})

	it('draws a bar list from an endpoint against a norm (REQ-TLS-001)', () => {
		const endpointSource = {
			url: '/apps/x/api/metrics',
			responsePath: 'rows',
			labelsPath: 'title',
			series: [{ path: 'hours', scale: 0.125 }],
		}
		const chart = chartOf({
			chartKind: 'bar-list',
			endpointSource,
			valueFormat: { name: 'number', decimals: 1 },
			barNorm: { value: 5 },
		})
		expect(chart.props('endpointSource')).toEqual(endpointSource)
		expect(chart.props('valueFormat')).toEqual({ name: 'number', decimals: 1 })
		expect(chart.props('barNorm')).toEqual({ value: 5 })
	})

	it('hands the commercial options (weighted bar, target lines, empty action) through', () => {
		const barListWeighted = { factorsPath: 'stages', label: 'gewogen {value}' }
		const referenceLines = [
			{ label: 'Doel', values: { '2026-11': 40000, '2026-12': 45000 } },
		]
		const emptyAction = { label: 'Nieuwe lead', route: '/apps/pipelinq/leads' }
		const chart = chartOf({
			chartKind: 'bar-list',
			barListWeighted,
			referenceLines,
			emptyAction,
		})
		expect(chart.props('barListWeighted')).toEqual(barListWeighted)
		expect(chart.props('referenceLines')).toEqual(referenceLines)
		expect(chart.props('emptyAction')).toEqual(emptyAction)
		const bare = chartOf({ chartKind: 'bar-list' })
		expect([
			bare.props('barListWeighted'),
			bare.props('referenceLines'),
			bare.props('emptyAction'),
		]).toEqual([undefined, undefined, undefined])
	})

	it('hands content.barListAvatars through to the bar list', () => {
		expect(
			chartOf({ chartKind: 'bar-list', barListAvatars: true }).props(
				'barListAvatars',
			),
		).toBe(true)
		expect(
			chartOf({ chartKind: 'bar-list' }).props('barListAvatars'),
		).toBeUndefined()
	})
})

// @spec openspec/specs/chart-presets/spec.md#requirement-a-pie-chart-is-a-donut-with-its-total-in-the-centre-req-chartp-001
describe('a pie chart folds what falls past its Top N into "Other" (#3739)', () => {
	const source = {
		register: 'r',
		schema: 's',
		groupBy: { field: 'stage', metric: 'count', limit: 8 },
	}

	it('turns the Other slice on for a donut or pie', () => {
		expect(withOtherSlice(source, 'donut').groupBy).toEqual({
			field: 'stage',
			metric: 'count',
			limit: 8,
			otherBucket: true,
		})
		expect(withOtherSlice(source, 'pie').groupBy.otherBucket).toBe(true)
		expect(source.groupBy.otherBucket).toBeUndefined()
	})

	it("keeps a source's own choice", () => {
		const own = { ...source, groupBy: { ...source.groupBy, otherBucket: false } }
		expect(withOtherSlice(own, 'donut')).toBe(own)
	})

	it('leaves other chart types and ungrouped or missing sources alone', () => {
		expect(withOtherSlice(source, 'bar')).toBe(source)
		const ungrouped = { register: 'r', schema: 's' }
		expect(withOtherSlice(ungrouped, 'donut')).toBe(ungrouped)
		expect(withOtherSlice(null, 'donut')).toBeNull()
	})

	it('reaches the chart for a pie-chart placement', () => {
		expect(
			chartOf({
				chartKind: 'donut',
				source: 'register',
				dataSource: source,
			}).props('dataSource').groupBy.otherBucket,
		).toBe(true)
	})
})

// @spec openspec/specs/chart-presets/spec.md#requirement-a-chart-reads-a-register-query-or-entered-values-req-chartp-003
describe('one Data source section and one period explanation (#3738, #3735)', () => {
	const slotted = {
		...stubs,
		CnChartWidgetForm: {
			...CnChartWidgetForm,
			props: ['value', 'periodHint'],
			template:
				'<div class="register-form"><h4>Data source</h4><slot name="source" /></div>',
		},
	}

	it("puts the source choice in the kit form's Data source section and hides its date-chip line", () => {
		const wrapper = mount(ChartSourceForm, {
			props: { value: getDefaultContent('graph') },
			global: { stubs: slotted },
		})
		const form = wrapper.getComponent(slotted.CnChartWidgetForm)
		expect(form.props('periodHint')).toBe('')
		expect(form.findComponent(ChartSourceChoice).exists()).toBe(true)
		expect(
			wrapper.findAll('h4').filter((h) => h.text() === 'Data source'),
		).toHaveLength(1)
		expect(wrapper.find('legend').exists()).toBe(false)
	})

	it('draws the choice under one Data source heading for entered values', async () => {
		const wrapper = mount(ChartSourceForm, {
			props: { value: getDefaultContent('pie-chart') },
			global: { stubs: slotted },
		})
		wrapper.vm.setSource('manual')
		await wrapper.vm.$nextTick()
		expect(wrapper.findComponent(slotted.CnChartWidgetForm).exists()).toBe(false)
		expect(
			wrapper.findAll('h4').filter((h) => h.text() === 'Data source'),
		).toHaveLength(1)
		expect(wrapper.findAllComponents(ChartSourceChoice)).toHaveLength(1)
		expect(wrapper.find('[data-testid="chart-source-slice"]').exists()).toBe(
			true,
		)
	})

	it('switches the source from the choice', async () => {
		const wrapper = mount(ChartSourceForm, {
			props: { value: getDefaultContent('graph') },
			global: { stubs: slotted },
		})
		wrapper
			.getComponent(ChartSourceChoice)
			.vm.$emit('update:modelValue', 'manual')
		await wrapper.vm.$nextTick()
		expect(wrapper.vm.source).toBe('manual')
		expect(wrapper.find('[data-testid="chart-source-series"]').exists()).toBe(
			true,
		)
	})
})
