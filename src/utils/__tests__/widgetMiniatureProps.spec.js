/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An Add widget card's miniature is the shared CnWidgetMiniature
 * (adopt-shared-widget-gallery REQ-WDG-073): launchpad hands it the type,
 * the registry entry with launchpad's sample content, the sample props and
 * another app's widget frame. The frame itself is tested in nextcloud-vue.
 *
 * @spec openspec/specs/widgets/spec.md#requirement-add-widget-is-the-shared-widget-picker-req-wdg-071
 */

import { CnWidgetMiniature } from '@conduction/nextcloud-vue'
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { SAMPLE_PROPS } from '../../constants/widgetSamples.js'
import { miniatureProps } from '../widgetMiniatureProps.js'

const Renderer = {
	name: 'SampleRenderer',
	props: ['content', 'placement', 'preview', 'editMode'],
	template: '<div>{{ content.text }}</div>',
}
const entries = {
	label: { renderer: Renderer, sampleContent: { text: 'From the registry' } },
	plain: { renderer: Renderer },
}
const entryOf = (type) => entries[type] || null

afterEach(() => {
	vi.unstubAllGlobals()
})

describe('miniatureProps', () => {
	it('names the type on the card and keeps the card icon as the fallback', () => {
		const props = miniatureProps(
			{ icon: 'TextBox', launchpadMiniature: { type: 'label' } },
			entryOf,
		)
		expect(props.card).toEqual({
			type: 'label',
			miniature: 'label',
			icon: 'TextBox',
		})
		expect(props.entry.renderer).toBe(Renderer)
		expect(props.entry.sampleContent).toEqual({ text: 'From the registry' })
		expect(props.content).toBeNull()
		expect(props.ncWidget).toBeNull()
	})

	it('gives a type without sample content no sample, so the card shows its icon', () => {
		const props = miniatureProps(
			{ launchpadMiniature: { type: 'plain' } },
			entryOf,
		)
		expect(props.entry.sampleContent).toBeNull()
	})

	it("passes the office pack content and another app's widget through", () => {
		const ncWidget = {
			iconUrl: '/apps/deck/img/deck.svg',
			title: 'Upcoming cards',
		}
		expect(
			miniatureProps(
				{ launchpadMiniature: { type: 'label', content: { text: 'Pack' } } },
				entryOf,
			).content,
		).toEqual({ text: 'Pack' })
		const props = miniatureProps({ launchpadMiniature: { ncWidget } }, entryOf)
		expect(props.ncWidget).toBe(ncWidget)
		expect(props.card.type).toBe('')
		expect(props.entry).toBeNull()
	})

	it('hands the people widget its sample data source', () => {
		expect(
			miniatureProps({ launchpadMiniature: { type: 'people' } }, () => null)
				.sampleProps,
		).toBe(SAMPLE_PROPS.people)
		expect(miniatureProps({}, entryOf)).toMatchObject({
			card: { type: '' },
			entry: null,
			sampleProps: null,
		})
	})

	it('draws the sample through the shared miniature with preview', async () => {
		vi.stubGlobal('IntersectionObserver', undefined)
		const wrapper = mount(CnWidgetMiniature, {
			props: miniatureProps(
				{ launchpadMiniature: { type: 'label' } },
				entryOf,
			),
		})
		await flushPromises()
		expect(wrapper.text()).toContain('From the registry')
		expect(wrapper.findComponent(Renderer).props('preview')).toBe(true)
		expect(wrapper.attributes('aria-hidden')).toBe('true')
	})

	it("draws another app's widget frame through the shared miniature", () => {
		const wrapper = mount(CnWidgetMiniature, {
			props: miniatureProps(
				{
					launchpadMiniature: {
						ncWidget: {
							iconUrl: '',
							title: 'Weather',
							placeholder: { shape: 'counter', count: 1 },
						},
					},
				},
				entryOf,
			),
		})
		expect(wrapper.find('.cn-widget-miniature__nc-title').text()).toBe('Weather')
		expect(wrapper.find('.cn-widget-placeholder').attributes('data-shape')).toBe(
			'counter',
		)
	})
})
