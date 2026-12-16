/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CONT-010 Add widget here: in edit mode, on a container the page can
 * fill, an empty container shows the empty state with the action and a
 * filled one the action in its header; outside edit mode, for an app list
 * and for a container nested in another (no page handler) nothing shows.
 *
 * @spec openspec/specs/container-widget/spec.md#requirement-req-cont-010-add-widget-here
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import ContainerWidget from '../ContainerWidget.vue'

const filled = {
	title: 'Werk',
	placements: [
		{
			id: 1,
			type: 'label',
			content: { text: 'Hi' },
			gridX: 0,
			gridY: 0,
			gridWidth: 2,
			gridHeight: 2,
		},
	],
}

function mountContainer(props) {
	return mount(ContainerWidget, { props: { placement: { id: 7 }, ...props } })
}

describe('ContainerWidget — REQ-CONT-010 Add widget here', () => {
	it('an empty container in edit mode says so and offers Add widget here', async () => {
		const wrapper = mountContainer({
			content: { title: 'Werk' },
			editMode: true,
			addable: true,
		})
		expect(wrapper.find('[data-testid="container-empty"]').text()).toContain(
			'Nothing in this container yet.',
		)
		await wrapper
			.find('[data-testid="container-add-here-empty"]')
			.trigger('click')
		expect(wrapper.emitted('addChild')).toHaveLength(1)
		expect(wrapper.find('[data-testid="container-add-here"]').exists()).toBe(
			false,
		)
	})

	it('an empty tab says the tab is empty, not a container (#4206)', () => {
		const wrapper = mountContainer({
			content: { title: 'Tab 1' },
			editMode: true,
			addable: true,
			inTab: true,
		})
		expect(wrapper.find('[data-testid="container-empty"]').text()).toContain(
			'Nothing in this tab yet.',
		)
		expect(wrapper.find('[data-testid="container-empty"]').text()).not.toContain(
			'container',
		)
	})

	it('a filled container offers it in its header', async () => {
		const wrapper = mountContainer({
			content: filled,
			editMode: true,
			addable: true,
		})
		expect(wrapper.find('[data-testid="container-empty"]').exists()).toBe(false)
		await wrapper.find('[data-testid="container-add-here"]').trigger('click')
		expect(wrapper.emitted('addChild')).toHaveLength(1)
	})

	it('shows nothing outside edit mode', () => {
		const wrapper = mountContainer({
			content: { title: 'Werk' },
			editMode: false,
			addable: false,
		})
		expect(wrapper.find('[data-testid="container-empty"]').exists()).toBe(false)
		expect(wrapper.find('[data-testid="container-add-here"]').exists()).toBe(
			false,
		)
	})

	it('shows nothing for a container the page cannot fill (nested in another)', () => {
		const wrapper = mountContainer({
			content: { title: 'Werk' },
			editMode: true,
		})
		expect(wrapper.find('[data-testid="container-empty"]').exists()).toBe(false)
	})

	it('shows nothing for an app list, whose tiles are drawn per viewer', () => {
		const wrapper = mountContainer({
			content: { title: 'Apps', appList: { source: 'appMenu' } },
			editMode: true,
			addable: true,
		})
		expect(wrapper.find('[data-testid="container-empty"]').exists()).toBe(false)
	})
})
