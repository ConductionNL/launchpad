/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-CLOCK-004: a digital clock can carry its caption inside the card and
 * hide its seconds, as LpDemoKcc draws "Nu · Europe/Amsterdam" over 10:47.
 *
 * @spec openspec/specs/clock-weather-widgets/spec.md
 */

import { setLanguage, setLocale } from '@nextcloud/l10n'
import { mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import ClockWidget from '../ClockWidget.vue'
import ClockWidgetForm from '../ClockWidgetForm.vue'

beforeEach(() => {
	globalThis.t = (_app, key, vars) =>
		vars ? key.replace(/\{(\w+)\}/g, (_, n) => vars[n]) : key
	vi.useFakeTimers()
	vi.setSystemTime(new Date('2024-06-15T13:05:09Z'))
})

afterEach(() => {
	vi.useRealTimers()
	setLocale('en_US')
	setLanguage('en')
})

const mountClock = (content) => mount(ClockWidget, { propsData: { content } })

describe('ClockWidget — REQ-CLOCK-004 caption and seconds', () => {
	it('draws the caption with the timezone and the time without seconds', () => {
		const wrapper = mountClock({
			style: 'digital',
			hourFormat: '24h',
			timezone: 'Europe/Amsterdam',
			caption: 'Nu',
			showSeconds: false,
		})
		expect(wrapper.find('.clock-widget__caption').text()).toBe(
			'Nu · Europe/Amsterdam',
		)
		expect(wrapper.find('.clock-widget__time').text()).toBe('15:05')
	})

	it('keeps the seconds and draws no caption by default', () => {
		const wrapper = mountClock({
			style: 'digital',
			hourFormat: '24h',
			timezone: 'Europe/Amsterdam',
		})
		expect(wrapper.find('.clock-widget__caption').exists()).toBe(false)
		expect(wrapper.find('.clock-widget__time').text()).toBe('15:05:09')
	})

	it('draws a blank caption as no caption', () => {
		const wrapper = mountClock({
			style: 'digital',
			timezone: 'Europe/Amsterdam',
			caption: '  ',
		})
		expect(wrapper.find('.clock-widget__caption').exists()).toBe(false)
	})
})

describe('ClockWidgetForm — REQ-CLOCK-004 caption and seconds', () => {
	const mountForm = (content) =>
		mount(ClockWidgetForm, { propsData: { editingWidget: { content } } })

	it('keeps a plain digital clock in its REQ-CLOCK-002 shape', () => {
		const wrapper = mountForm({
			style: 'digital',
			hourFormat: '24h',
			timezone: 'Europe/Amsterdam',
			showDate: true,
		})
		expect(wrapper.vm.assembledContent).toEqual({
			style: 'digital',
			hourFormat: '24h',
			timezone: 'Europe/Amsterdam',
			showDate: true,
		})
	})

	it('persists a caption and hidden seconds', () => {
		const wrapper = mountForm({
			style: 'digital',
			hourFormat: '24h',
			timezone: 'Europe/Amsterdam',
			showDate: true,
		})
		wrapper.vm.updateField('showSeconds', false)
		wrapper.vm.updateField('caption', ' Nu ')
		const emitted = wrapper.emitted('update:content')
		expect(emitted[emitted.length - 1][0]).toEqual({
			style: 'digital',
			hourFormat: '24h',
			timezone: 'Europe/Amsterdam',
			showDate: true,
			showSeconds: false,
			caption: 'Nu',
		})
	})
})
