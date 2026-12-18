/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * TodayFirstWidgetForm: the card's title and its number of lines.
 *
 * @spec openspec/changes/conduction-dashboard-seed/specs/today-first-widget/spec.md#requirement-req-tfw-005-the-widget-is-configuration
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', async (importOriginal) => ({
	...(await importOriginal()),
	translate: (_app, text) => text,
}))

import TodayFirstWidgetForm from '../TodayFirstWidgetForm.vue'

const STUBS = { NcSelect: true, NcTextField: true, NcCheckboxRadioSwitch: true }

describe('TodayFirstWidgetForm', () => {
	it('starts from the placement it edits', () => {
		const wrapper = mount(TodayFirstWidgetForm, {
			props: {
				editingWidget: {
					content: { limit: 5, firstTitle: 'Vandaag eerst' },
				},
			},
			global: { stubs: STUBS },
		})
		expect(wrapper.vm.limit).toBe(5)
		expect(wrapper.vm.firstTitle).toBe('Vandaag eerst')
	})

	it('keeps the counts, actions and sources it does not show', () => {
		const content = {
			limit: 3,
			firstTitle: '',
			sources: [{ id: 'meetings' }],
			actions: [{ label: 'Go', href: '/apps/x/' }],
		}
		const wrapper = mount(TodayFirstWidgetForm, {
			props: { editingWidget: { content } },
			global: { stubs: STUBS },
		})
		wrapper.vm.update({ limit: 4 })
		expect(wrapper.emitted('update:content')[0][0]).toEqual({
			...content,
			limit: 4,
		})
	})

	it('sends both settings, a limit outside 1 to 5 as 3', () => {
		const wrapper = mount(TodayFirstWidgetForm, { global: { stubs: STUBS } })
		wrapper.vm.update({ limit: 9 })
		wrapper.vm.update({ firstTitle: 'First today' })
		expect(wrapper.emitted('update:content')).toEqual([
			[{ limit: 3, firstTitle: '' }],
			[{ limit: 3, firstTitle: 'First today' }],
		])
		expect(wrapper.vm.validate()).toEqual([])
	})

	it('switches the hex wave on and keeps the emblem', () => {
		const wrapper = mount(TodayFirstWidgetForm, {
			props: { editingWidget: { content: { limit: 3, hexWave: false } } },
			global: { stubs: STUBS },
		})
		expect(wrapper.vm.hexWave).toBe(false)
		wrapper.vm.update({ hexWave: true })
		expect(wrapper.emitted('update:content')[0][0]).toMatchObject({
			hexWave: true,
			hexWaveEmblem: '/apps/launchpad/img/conduction-logo-white.svg',
		})
		wrapper.vm.update({ hexWaveEmblem: '/apps/launchpad/img/x.svg' })
		expect(wrapper.emitted('update:content')[1][0].hexWaveEmblem).toBe(
			'/apps/launchpad/img/x.svg',
		)
	})

	it('round-trips the hex wave setting of the placement', () => {
		const wrapper = mount(TodayFirstWidgetForm, {
			props: {
				editingWidget: {
					content: {
						hexWave: true,
						hexWaveEmblem: '/apps/launchpad/img/a.svg',
					},
				},
			},
			global: { stubs: STUBS },
		})
		wrapper.vm.update({ limit: 2 })
		expect(wrapper.emitted('update:content')[0][0]).toMatchObject({
			hexWave: true,
			hexWaveEmblem: '/apps/launchpad/img/a.svg',
			limit: 2,
		})
	})

	it('leaves the hex wave keys out until they are set or changed', () => {
		const wrapper = mount(TodayFirstWidgetForm, { global: { stubs: STUBS } })
		wrapper.vm.update({ limit: 2 })
		expect(wrapper.emitted('update:content')[0][0]).not.toHaveProperty('hexWave')
	})
})
