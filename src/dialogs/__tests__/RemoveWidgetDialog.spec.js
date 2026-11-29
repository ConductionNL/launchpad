/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The question before a widget, a tile or a container leaves the dashboard
 * (board LpWidgetVerwijderen): the text says what goes with it, Remove
 * answers true, Cancel and closing answer false.
 *
 * @spec openspec/specs/dashboards/spec.md
 */
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import RemoveWidgetDialog from '../RemoveWidgetDialog.vue'

const stubs = {
	CnDialog: {
		name: 'CnDialog',
		props: ['name', 'kicker', 'variant'],
		emits: ['update:open'],
		template: '<div><slot /><slot name="actions" /></div>',
	},
	NcButton: { emits: ['click'], template: '<button @click="$emit(\'click\')"><slot /></button>' },
}

/**
 * @param {object} props The dialog's props.
 * @return {object} The mounted dialog.
 */
function mountDialog(props) {
	return mount(RemoveWidgetDialog, { props, global: { stubs } })
}

describe('RemoveWidgetDialog', () => {
	it('asks "Remove widget?" with the dashboard as kicker and says its settings go too', () => {
		const wrapper = mountDialog({ kind: 'widget', name: 'Weather Utrecht', dashboardName: 'My workplace' })
		const dialog = wrapper.findComponent({ name: 'CnDialog' })
		expect(dialog.props('name')).toBe('Remove widget?')
		expect(dialog.props('kicker')).toBe('My workplace')
		expect(dialog.props('variant')).toBe('danger')
		expect(wrapper.get('[data-testid="remove-widget-message"]').text()).toBe('The widget Weather Utrecht disappears from My workplace, with its own settings.')
		expect(wrapper.get('[data-testid="remove-widget-confirm"]').text()).toBe('Remove')
		expect(wrapper.find('[data-testid="remove-widget-tiles"]').exists()).toBe(false)
	})

	it('asks "Remove tile?" and says the app stays reachable', () => {
		const wrapper = mountDialog({ kind: 'tile', name: 'TOPdesk', dashboardName: 'My workplace' })
		expect(wrapper.findComponent({ name: 'CnDialog' }).props('name')).toBe('Remove tile?')
		expect(wrapper.get('[data-testid="remove-widget-message"]').text()).toContain('The tile TOPdesk disappears from My workplace.')
	})

	it('asks "Remove container?", lists its tiles and counts them on the button', () => {
		const wrapper = mountDialog({ kind: 'container', name: 'Work apps', tiles: ['Case system', 'Outlook web', 'TOPdesk'] })
		expect(wrapper.findComponent({ name: 'CnDialog' }).props('name')).toBe('Remove container?')
		expect(wrapper.get('[data-testid="remove-widget-message"]').text()).toBe('The container Work apps holds 3 tiles. They disappear with it.')
		expect(wrapper.findAll('[data-testid="remove-widget-tiles"] li').map((item) => item.text())).toEqual(['Case system', 'Outlook web', 'TOPdesk'])
		expect(wrapper.get('[data-testid="remove-widget-confirm"]').text()).toBe('Remove with 3 tiles')
		expect(wrapper.text()).toContain('Drag them out of the container first.')
	})

	it('answers true on Remove and false on Cancel and on closing', async () => {
		const wrapper = mountDialog({ kind: 'widget', name: 'Clock' })
		await wrapper.get('[data-testid="remove-widget-confirm"]').trigger('click')
		await wrapper.get('[data-testid="remove-widget-cancel"]').trigger('click')
		wrapper.findComponent({ name: 'CnDialog' }).vm.$emit('update:open', false)
		expect(wrapper.emitted('choose')).toEqual([[true], [false], [false]])
	})
})
