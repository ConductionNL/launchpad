/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * "Remove widget?" as board LpWidgetVerwijderen draws it: the dashboard as
 * kicker, the question per kind, the draft note, Cancel and a red Remove; a
 * container lists its tiles and says how many go with it (REQ-WDG-015).
 */

import { mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', () => ({
	t: (_app, key, params) => (params ? key.replace(/\{(\w+)\}/g, (_m, name) => String(params[name])) : key),
	n: (_app, one, many, count) => (count === 1 ? one : many).replace('%n', String(count)),
	translate: (_app, key) => key,
}))

const stubs = {
	CnDialog: {
		name: 'CnDialog',
		props: ['name', 'kicker', 'size'],
		emits: ['closing'],
		template: '<div class="cn-dialog-stub"><span class="kicker">{{ kicker }}</span><h2>{{ name }}</h2><slot /><div class="footer"><slot name="actions" /></div></div>',
	},
	NcButton: {
		props: ['variant'],
		emits: ['click'],
		template: '<button :data-variant="variant" @click="$emit(\'click\')"><slot /></button>',
	},
}

let WidgetRemoveDialog

beforeEach(async () => {
	globalThis.t = (_app, key, params) => (params ? key.replace(/\{(\w+)\}/g, (_m, name) => String(params[name])) : key)
	WidgetRemoveDialog = (await import('../WidgetRemoveDialog.vue')).default
})

function mountDialog(confirmation, props = {}) {
	return mount(WidgetRemoveDialog, {
		propsData: { open: true, confirmation, dashboardName: 'My workspace', ...props },
		stubs,
	})
}

describe('WidgetRemoveDialog', () => {
	it('asks about a widget with the dashboard as kicker and a red Remove', () => {
		const wrapper = mountDialog({ kind: 'widget', title: 'Weer Utrecht', rows: [], count: 0 })

		expect(wrapper.find('.kicker').text()).toBe('My workspace')
		expect(wrapper.find('h2').text()).toBe('Remove widget?')
		expect(wrapper.find('[data-testid="widget-remove-what"]').text()).toBe('The widget Weer Utrecht leaves My workspace, with its own settings.')
		expect(wrapper.find('[data-testid="widget-remove-undo"]').text()).toContain('after that, use Dashboard settings, tab Versions.')
		const confirm = wrapper.find('[data-testid="widget-remove-confirm"]')
		expect(confirm.text()).toBe('Remove')
		expect(confirm.attributes('data-variant')).toBe('error')
		expect(wrapper.find('[data-testid="widget-remove-rows"]').exists()).toBe(false)
	})

	it('asks about a tile in its own words', () => {
		const wrapper = mountDialog({ kind: 'tile', title: 'TOPdesk', rows: [], count: 0 })

		expect(wrapper.find('h2').text()).toBe('Remove tile?')
		expect(wrapper.find('[data-testid="widget-remove-what"]').text()).toBe('The tile TOPdesk leaves My workspace. The app itself stays reachable from the app menu and All apps.')
		expect(wrapper.find('[data-testid="widget-remove-undo"]').text()).toBe('This is a change in your draft. Until you save, Cancel in the edit bar brings the tile back.')
	})

	it('lists a container\'s tiles by row and names the count on the button', () => {
		const wrapper = mountDialog({
			kind: 'container',
			title: 'Werkapps',
			rows: [{ row: 1, titles: ['Zaaksysteem', 'Outlook web'] }, { row: 2, titles: ['Declaraties'] }],
			count: 3,
		})

		expect(wrapper.find('h2').text()).toBe('Remove container?')
		expect(wrapper.find('[data-testid="widget-remove-what"]').text()).toBe('The container Werkapps holds 3 tiles. They go with it.')
		const rows = wrapper.findAll('.widget-remove__row')
		expect(rows).toHaveLength(2)
		expect(rows.at(0).text()).toContain('Zaaksysteem, Outlook web')
		expect(rows.at(0).text()).toContain('row 1')
		expect(wrapper.find('[data-testid="widget-remove-undo"]').text()).toBe('Want to keep the tiles? Drag them out of the container first.')
		expect(wrapper.find('[data-testid="widget-remove-confirm"]').text()).toBe('Remove with 3 tiles')
	})

	it('says an empty container holds no tiles and keeps a plain Remove', () => {
		const wrapper = mountDialog({ kind: 'container', title: 'Leeg', rows: [], count: 0 }, { dashboardName: '' })

		expect(wrapper.find('[data-testid="widget-remove-what"]').text()).toBe('The container Leeg leaves this dashboard. It holds no tiles.')
		expect(wrapper.find('[data-testid="widget-remove-confirm"]').text()).toBe('Remove')
	})

	it('emits confirm on Remove and close on Cancel and on the shell closing', async () => {
		const wrapper = mountDialog({ kind: 'widget', title: 'Klok', rows: [], count: 0 })

		await wrapper.find('[data-testid="widget-remove-confirm"]').trigger('click')
		await wrapper.find('[data-testid="widget-remove-cancel"]').trigger('click')
		wrapper.findComponent({ name: 'CnDialog' }).vm.$emit('closing')

		expect(wrapper.emitted('confirm')).toHaveLength(1)
		expect(wrapper.emitted('close')).toHaveLength(2)
	})

	it('draws nothing while closed', () => {
		const wrapper = mountDialog({ kind: 'widget', title: 'Klok', rows: [], count: 0 }, { open: false })

		expect(wrapper.find('.cn-dialog-stub').exists()).toBe(false)
	})
})
