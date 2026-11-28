/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Every widget card in the picker shows its own icon (board LpWidgetKiezen).
 *
 * @spec openspec/specs/widgets/spec.md#requirement-the-widget-picker-as-lpwidgetkiezen-draws-it-req-wdg-040
 */

import { describe, expect, it } from 'vitest'
import { getWidgetTypeEntry, listWidgetTypes } from '../../constants/widgetRegistry.js'
import { pickerCards } from '../../utils/widgetPickerCards.js'
import { PICKER_ICON_NAMES, pickerIconFor } from '../widgetPickerIcons.js'

const t = (_app, text) => text

describe('widget picker icons', () => {
	it('turns a registry icon name into its component', () => {
		const icon = pickerIconFor('WeatherPartlyCloudy')
		expect(icon).toBeTruthy()
		expect(icon.name).toBe('WeatherPartlyCloudyIcon')
	})

	it('answers null for an empty or unknown name, so the picker draws its generic icon', () => {
		expect(pickerIconFor('')).toBeNull()
		expect(pickerIconFor(undefined)).toBeNull()
		expect(pickerIconFor('NoSuchIconAnywhere')).toBeNull()
		expect(pickerIconFor('toString')).toBeNull()
	})

	it('knows the icon of every widget type the picker offers', () => {
		const missing = listWidgetTypes()
			.map((type) => getWidgetTypeEntry(type)?.icon)
			.filter((name) => typeof name === 'string' && name !== '' && !PICKER_ICON_NAMES.includes(name))
		expect([...new Set(missing)]).toEqual([])
	})

	it('a Launchpad widget card carries its type icon name', () => {
		const cards = pickerCards({ customTypes: [{ type: 'weather', title: 'Weather', icon: 'WeatherPartlyCloudy' }, { type: 'text', title: 'Text' }] }, t)
		expect(cards.find((card) => card.key === 'type:weather').icon).toEqual({ kind: 'type', name: 'WeatherPartlyCloudy' })
		expect(cards.find((card) => card.key === 'type:text').icon).toEqual({ kind: 'type', name: '' })
	})
})
