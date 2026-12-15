/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * TileEditorBlock: the tile form's footer goes into the host window's
 * footer when one is named (#3497), else it stays under the form.
 */

import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'
import { h } from 'vue'
import TileEditorBlock from '../TileEditorBlock.vue'

const slots = {
	default: () => h('div', { class: 'form' }, 'form'),
	actions: () => h('div', { class: 'actions' }, 'Cancel Save'),
}

afterEach(() => {
	document.body.innerHTML = ''
})

describe('TileEditorBlock', () => {
	it('draws the actions under the form without a footer to go to', () => {
		const wrapper = mount(TileEditorBlock, { slots, attachTo: document.body })
		expect(wrapper.find('.form').exists()).toBe(true)
		expect(wrapper.find('.actions').exists()).toBe(true)
	})

	it('draws the actions in the named footer (#3497)', async () => {
		const footer = document.createElement('div')
		footer.id = 'host-footer'
		document.body.appendChild(footer)
		const wrapper = mount(TileEditorBlock, {
			props: { actionsTo: '#host-footer' },
			slots,
			attachTo: document.body,
		})
		await flushPromises()
		expect(wrapper.find('.form').exists()).toBe(true)
		expect(footer.querySelector('.actions')).not.toBeNull()
		expect(wrapper.element.querySelector('.actions')).toBeNull()
	})
})
