/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The adapter between CnWidgetPicker and the workspace (adopt-shared-widget-gallery D1):
 * every shared picker event maps onto the workspace event the old window emitted.
 *
 * @spec openspec/specs/widgets/spec.md
 */

import { describe, expect, it } from 'vitest'
import {
	opensTileForm,
	sharedPickerCard,
	toPickerEvents,
} from '../addWidgetPickerAdapter.js'
import { assistantOnlyCards, pickerCards } from '../widgetPickerCards.js'

const t = (_app, text) => text
const cards = pickerCards(
	{
		customTypes: [
			{ type: 'text', title: 'Text', icon: 'FormatText' },
			{ type: 'tile', title: 'App or link tile' },
			{ type: 'iframe', title: 'Embedded page' },
		],
		widgets: [
			{
				id: 'calendar',
				title: 'Calendar',
				iconUrl: '/cal.svg',
				itemApiVersions: [1],
			},
		],
		allowedWidgets: ['text', 'tile', 'calendar'],
	},
	t,
)
const byKey = (key) => cards.find((card) => card.key === key)
const spot = { x: 6, y: 2, w: 4, h: 3, makeRoom: false }

describe('sharedPickerCard (REQ-WDG-071)', () => {
	it('keys the shared card by the launchpad key and keeps the add path', () => {
		const shared = sharedPickerCard(byKey('type:text'))
		expect(shared.type).toBe('type:text')
		expect(shared.icon).toBe('FormatText')
		expect(shared.action).toEqual({ event: 'addCustom', arg: 'text' })
		expect(shared.testid).toBe('widget-picker-type-text')
		expect(shared.launchpadMiniature).toEqual({ type: 'text' })
		expect(shared.opensForm).toBe(false)
	})

	it('draws a Nextcloud widget with its image', () => {
		const shared = sharedPickerCard(byKey('widget:calendar'))
		expect(shared.iconUrl).toBe('/cal.svg')
		expect(shared.icon).toBe('')
	})

	it('lets the App or link tile and an assistant catalogue card open the tile form', () => {
		expect(sharedPickerCard(byKey('type:tile')).opensForm).toBe(true)
		const [catalogue] = assistantOnlyCards(
			{ catalogueApps: [{ uuid: 'z1', name: 'Case system' }] },
			t,
		)
		expect(opensTileForm(catalogue)).toBe(true)
	})

	it('keeps a card the role may not add unavailable with its reason', () => {
		expect(sharedPickerCard(byKey('type:iframe')).unavailable).toEqual({
			reason: 'Not allowed for your role',
		})
	})
})

describe('toPickerEvents (adopt-shared-widget-gallery D1)', () => {
	it('add: a Launchpad type goes to addCustom after its spot, and the window stays', () => {
		expect(
			toPickerEvents({ type: 'add', card: byKey('type:text'), spot }),
		).toEqual([
			['spot', spot],
			['addCustom', 'text'],
		])
	})

	it('add: a Nextcloud widget goes to add and closes the window', () => {
		expect(
			toPickerEvents({ type: 'add', card: byKey('widget:calendar'), spot }),
		).toEqual([['spot', spot], ['add', 'calendar'], ['close']])
	})

	it('add after a drop keeps the window open', () => {
		expect(
			toPickerEvents({
				type: 'add',
				card: byKey('widget:calendar'),
				spot,
				keepOpen: true,
			}),
		).toEqual([
			['spot', spot],
			['add', 'calendar'],
		])
	})

	it('add without a spot (the assistant) leaves the spot to the workspace', () => {
		expect(
			toPickerEvents({ type: 'add', card: byKey('type:text'), spot: null }),
		).toEqual([['addCustom', 'text']])
	})

	it('add does nothing for a refused card or the tile form card', () => {
		expect(
			toPickerEvents({ type: 'add', card: byKey('type:iframe'), spot }),
		).toEqual([])
		expect(
			toPickerEvents({ type: 'add', card: byKey('type:tile'), spot }),
		).toEqual([])
	})

	it('drag-start by mouse is dragCard, by keyboard chooseSpot with its start', () => {
		const card = byKey('type:text')
		const size = { w: 4, h: 2 }
		expect(
			toPickerEvents({ type: 'drag-start', card, size, keyboard: false }),
		).toEqual([['dragCard', { card, title: 'Text', size }]])
		expect(
			toPickerEvents({
				type: 'drag-start',
				card,
				size,
				keyboard: true,
				start: { x: 1, y: 2 },
			}),
		).toEqual([
			['chooseSpot', { card, title: 'Text', size, start: { x: 1, y: 2 } }],
		])
	})

	it('drag-end is dragEnd, and after a keyboard placement also drops the outline', () => {
		expect(toPickerEvents({ type: 'drag-end', keyboard: false })).toEqual([
			['dragEnd'],
		])
		expect(toPickerEvents({ type: 'drag-end', keyboard: true })).toEqual([
			['dragEnd'],
			['trayOpen'],
		])
	})

	it('card-form loads the tile form lists', () => {
		expect(
			toPickerEvents({ type: 'card-form', card: byKey('type:tile') }),
		).toEqual([['tileForm']])
	})
})
