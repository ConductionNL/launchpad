/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The status-list widget (board LpManagement's Compliance and Security and
 * access cards): rows with a note line and a coloured value pill, a link
 * under the rows, written in the widget settings.
 *
 * @spec openspec/specs/status-list-widget/spec.md
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import StatusListWidget, { statusRows } from '../StatusListWidget.vue'
import StatusListWidgetForm from '../StatusListWidgetForm.vue'

const ROWS = [
	{
		label: 'Woo requests on time',
		note: '41 of 46 within the term',
		value: '89%',
		tone: 'bad',
	},
	{
		label: 'Data breaches this quarter',
		note: 'reported within 72 hours',
		value: '1',
		tone: 'neutral',
	},
]

describe('statusRows', () => {
	it('keeps rows with a label, reads values as text and an unknown tone as neutral', () => {
		expect(
			statusRows([
				{ label: ' MFA ', value: 96, tone: 'ok' },
				{ label: '' },
				null,
				{ label: 'x', tone: 'purple' },
			]),
		).toEqual([
			{ label: 'MFA', note: '', value: '96', tone: 'ok' },
			{ label: 'x', note: '', value: '', tone: 'neutral' },
		])
		expect(statusRows(undefined)).toEqual([])
	})
})

describe('StatusListWidget', () => {
	it('draws each row with its note and its value in a pill of its tone, and the link under the rows', () => {
		const wrapper = mount(StatusListWidget, {
			props: {
				content: {
					rows: ROWS,
					link: {
						label: 'Open the register',
						href: '/apps/openregister/',
					},
				},
			},
		})
		const rows = wrapper.findAll('[data-testid="status-list-row"]')
		expect(rows).toHaveLength(2)
		expect(rows[0].text()).toContain('Woo requests on time')
		expect(rows[0].text()).toContain('41 of 46 within the term')
		const pills = wrapper.findAll('[data-testid="status-list-pill"]')
		expect(
			pills.map((pill) => [pill.text(), pill.attributes('data-tone')]),
		).toEqual([
			['89%', 'bad'],
			['1', 'neutral'],
		])
		expect(
			wrapper.get('[data-testid="status-list-link"]').attributes('href'),
		).toBe('/apps/openregister/')
	})

	it('says how to fill it when it has no rows, and shows no link without an address', () => {
		const wrapper = mount(StatusListWidget, {
			props: { content: { rows: [], link: { label: 'Open' } } },
		})
		expect(wrapper.findAll('[data-testid="status-list-row"]')).toHaveLength(0)
		expect(wrapper.text()).toContain('No rows yet')
		expect(wrapper.find('[data-testid="status-list-link"]').exists()).toBe(false)
	})
})

describe('StatusListWidgetForm', () => {
	it('edits, adds and removes rows and emits only rows with a label', async () => {
		const wrapper = mount(StatusListWidgetForm, {
			props: { editingWidget: { content: { rows: ROWS } } },
		})
		expect(wrapper.findAll('[data-testid="status-list-form-row"]')).toHaveLength(
			2,
		)
		expect(wrapper.vm.validate()).toEqual([])

		wrapper.vm.change(0, { tone: 'warn' })
		wrapper.vm.add()
		let content = wrapper.emitted('update:content').at(-1)[0]
		expect(content.rows).toHaveLength(2)
		expect(content.rows[0]).toMatchObject({
			label: 'Woo requests on time',
			tone: 'warn',
		})
		expect(content.link).toBeUndefined()

		wrapper.vm.remove(0)
		wrapper.vm.remove(0)
		content = wrapper.emitted('update:content').at(-1)[0]
		expect(content.rows).toEqual([])
		// A list without rows can still be placed; it says how to fill it.
		expect(wrapper.vm.validate()).toEqual([])
	})

	it('keeps the link only with a text and an address', () => {
		const wrapper = mount(StatusListWidgetForm, {
			props: {
				editingWidget: {
					content: {
						rows: ROWS,
						link: { label: 'See accounts', href: '/settings/users' },
					},
				},
			},
		})
		expect(wrapper.emitted('update:content')[0][0].link).toEqual({
			label: 'See accounts',
			href: '/settings/users',
		})
	})
})
