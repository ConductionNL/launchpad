/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A time-bucket chart with one line per value of a field (`seriesField`) or
 * per named field (`seriesFields`): the shared chart form edits them, and the
 * launchpad chart form stores them on the source and hands them back when
 * the widget is opened again (ConductionNL/launchpad#5309).
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', async (importOriginal) => ({
	...(await importOriginal()),
	translate: (_app, text) => text,
}))
vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn() } }))

import ChartSourceForm from '../ChartSourceForm.vue'
import { getDefaultContent } from '../../../../constants/widgetRegistry.js'

const CnChartWidgetForm = {
	name: 'CnChartWidgetForm',
	props: ['value'],
	emits: ['update:content'],
	template: '<div />',
}

const stubs = {
	CnChartWidgetForm,
	PeriodFieldSelect: true,
	NcCheckboxRadioSwitch: true,
	NcSelect: true,
	NcTextField: true,
	NcButton: true,
	Delete: true,
}

const perAccount = {
	register: 'hydra',
	schema: 'usage-snapshot',
	bucket: {
		field: 'measuredAt',
		interval: 'hour',
		metric: 'avg',
		metricField: 'weekPercent',
		seriesField: 'account',
	},
}

const perField = {
	register: 'hydra',
	schema: 'fleet-stats',
	bucket: {
		field: 'measuredAt',
		interval: 'hour',
		metric: 'avg',
		seriesFields: ['prsOpen', 'prsApproved'],
	},
}

describe('a bucket chart with a line per value or per field', () => {
	it('stores the series field the shared form chose', async () => {
		const wrapper = mount(ChartSourceForm, {
			props: { value: getDefaultContent('graph') },
			global: { stubs },
		})
		wrapper.getComponent(CnChartWidgetForm).vm.$emit('update:content', {
			chartKind: 'line',
			dataSource: perAccount,
		})
		await wrapper.vm.$nextTick()

		const saved = wrapper.emitted('update:content').at(-1)[0]
		expect(saved.source).toBe('register')
		expect(saved.dataSource.bucket.seriesField).toBe('account')
		expect(saved.dataSource.bucket.metricField).toBe('weekPercent')
	})

	it('keeps a list of series fields', async () => {
		const wrapper = mount(ChartSourceForm, {
			props: { value: getDefaultContent('graph') },
			global: { stubs },
		})
		wrapper.getComponent(CnChartWidgetForm).vm.$emit('update:content', {
			chartKind: 'line',
			dataSource: perField,
		})
		await wrapper.vm.$nextTick()

		expect(
			wrapper.emitted('update:content').at(-1)[0].dataSource.bucket
				.seriesFields,
		).toEqual(['prsOpen', 'prsApproved'])
	})

	it('hands both back to the shared form when the widget is opened again', () => {
		for (const dataSource of [perAccount, perField]) {
			const content = {
				...getDefaultContent('graph'),
				source: 'register',
				chartKind: 'line',
				dataSource,
			}
			const wrapper = mount(ChartSourceForm, {
				props: { editingWidget: { content } },
				global: { stubs },
			})
			expect(
				wrapper.getComponent(CnChartWidgetForm).props('value').dataSource
					.bucket,
			).toEqual(dataSource.bucket)
		}
	})

	it('leaves a single-series bucket chart as it was', async () => {
		const single = { ...perAccount, bucket: { ...perAccount.bucket } }
		delete single.bucket.seriesField
		const wrapper = mount(ChartSourceForm, {
			props: { value: getDefaultContent('graph') },
			global: { stubs },
		})
		wrapper
			.getComponent(CnChartWidgetForm)
			.vm.$emit('update:content', { chartKind: 'line', dataSource: single })
		await wrapper.vm.$nextTick()

		const bucket = wrapper.emitted('update:content').at(-1)[0].dataSource.bucket
		expect(bucket).toEqual(single.bucket)
		expect(bucket).not.toHaveProperty('seriesField')
		expect(bucket).not.toHaveProperty('seriesFields')
	})
})
