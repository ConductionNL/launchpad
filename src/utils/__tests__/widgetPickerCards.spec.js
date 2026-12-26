/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The widget picker's cards, kinds and counts (widget-picker-board-sync).
 *
 * @spec openspec/specs/widgets/spec.md
 */

import { describe, expect, it } from 'vitest'
import { listWidgetTypes } from '../../constants/widgetRegistry.js'
import {
	assistantOnlyCards,
	countByKind,
	filterCards,
	isLegacyWidget,
	kindLabel,
	kindOfType,
	KINDS,
	pickerCards,
	roleAllows,
	sectionHint,
	sectionLabel,
	typeLine,
	typeSynonyms,
} from '../widgetPickerCards.js'

const t = (_app, text) => text

const INPUT = {
	customTypes: [
		{ type: 'pie-chart', title: 'Pie chart' },
		{ type: 'graph', title: 'Graph' },
		{ type: 'clock', title: 'Clock' },
		{ type: 'iframe', title: 'Embedded page' },
		{ type: 'people', title: 'People' },
		{ type: 'container', title: 'Container' },
		{ type: 'work-packages', title: 'My work packages' },
	],
	catalogueApps: [
		{
			uuid: 'z1',
			name: 'Case system',
			description: 'Cases for the front office',
			icon: '/z.svg',
			iconType: 'url',
		},
	],
	discoveredApps: [{ appId: 'deck', name: 'Deck', icon: '/deck.svg' }],
	widgets: [
		{ id: 'notes', title: 'Notes', itemApiVersions: [1, 2] },
		{ id: 'oldie', title: 'Old widget', itemApiVersions: [] },
	],
	allowedWidgets: null,
	placedWidgetIds: ['notes'],
	placedAppIds: ['deck'],
}

describe('widget picker kinds', () => {
	// add-widget-dialog-with-miniatures REQ-WDG-041: Layout sits after Tiles and links.
	it('lists the kinds of the board in order, with their labels, without Office', () => {
		expect(KINDS).toEqual([
			'all',
			'content',
			'tiles',
			'layout',
			'people',
			'data',
			'apps',
		])
		expect(KINDS.map((kind) => kindLabel(kind, t))).toEqual([
			'All',
			'Content',
			'Tiles and links',
			'Layout',
			'People',
			'Data and charts',
			'From other apps',
		])
		expect(kindLabel('unknown', t)).toBe('unknown')
	})

	it('puts each type in one kind, content when it names none', () => {
		expect(['pie-chart', 'graph', 'stat', 'table'].map(kindOfType)).toEqual([
			'data',
			'data',
			'data',
			'data',
		])
		expect(['tile', 'link'].map(kindOfType)).toEqual(['tiles', 'tiles'])
		// Container groups other widgets: Layout, no longer Tiles and links.
		expect(kindOfType('container')).toBe('layout')
		expect(kindOfType('people')).toBe('people')
		expect(kindOfType('assigned-cases')).toBe('apps')
		expect(
			['clock', 'iframe', 'section-heading', 'something-new'].map(kindOfType),
		).toEqual(['content', 'content', 'content', 'content'])
	})

	it('names the three sections and gives every type one line', () => {
		expect(
			['launchpad', 'tiles', 'apps', 'x'].map((id) => sectionLabel(id, t)),
		).toEqual([
			'Widgets from Launchpad',
			'App tiles',
			'From other Nextcloud apps',
			'x',
		])
		// Board LpChooseWidget writes a line under the Launchpad and other-apps sections.
		expect(
			['launchpad', 'tiles', 'apps'].map((id) => sectionHint(id, t)),
		).toEqual([
			"With the widget's icon and a miniature as it lands on the dashboard",
			'',
			"Widgets another app provides, drawn with that app's data",
		])
		expect(typeLine('pie-chart', t)).toBe('Shares of a whole as a pie.')
		expect(typeLine('iframe', t)).toBe('A page from another site.')
		expect(typeLine('brand-new', t)).toBe('A Launchpad widget.')
	})

	it('gives every type the picker offers its own line, never the placeholder (#3483)', () => {
		const placeholder = listWidgetTypes().filter(
			(type) => typeLine(type, t) === 'A Launchpad widget.',
		)
		expect(placeholder).toEqual([])
		expect(typeLine('week-strip', t)).toBe(
			'This week day by day, with what falls on each day.',
		)
	})
})

describe('pickerCards', () => {
	it('makes one card per offer, in section order, without an App tiles section (REQ-WDG-042 removed)', () => {
		const cards = pickerCards(INPUT, t)
		expect(cards.map((card) => card.section)).toEqual([
			'launchpad',
			'launchpad',
			'launchpad',
			'launchpad',
			'launchpad',
			'launchpad',
			'launchpad',
			'apps',
			'apps',
		])
		expect(
			cards.some(
				(card) =>
					card.key === 'own-tile'
					|| card.key.startsWith('catalogue:')
					|| card.key.startsWith('app:'),
			),
		).toBe(false)
		expect(
			cards.some(
				(card) => card.key === 'office-pack' || card.kind === 'office',
			),
		).toBe(false)
		expect(typeLine('tile', t)).toBe('One app or web address as a tile.')
		// add-widget-dialog-with-miniatures REQ-WDG-048: what each card's miniature draws.
		expect(cards.find((card) => card.key === 'type:clock').miniature).toEqual({
			type: 'clock',
		})
		expect(cards.find((card) => card.key === 'widget:notes').miniature).toEqual({
			ncWidget: {
				iconUrl: '',
				iconClass: '',
				title: 'Notes',
				placeholder: null,
			},
		})
		// REQ-WDG-048: another app's widget carries the placeholder shape it declares.
		const declared = pickerCards(
			{
				...INPUT,
				widgets: [
					{
						id: 'deck',
						title: 'Upcoming cards',
						placeholder: { shape: 'lines', count: 2 },
					},
				],
			},
			t,
		)
		expect(
			declared.find((card) => card.key === 'widget:deck').miniature.ncWidget,
		).toMatchObject({
			title: 'Upcoming cards',
			placeholder: { shape: 'lines', count: 2 },
		})
	})

	it('greys out what the role may not add, as the server decides it', () => {
		const cards = pickerCards(
			{ ...INPUT, allowedWidgets: ['clock', 'notes'] },
			t,
		)
		const disabled = Object.fromEntries(
			cards.map((card) => [card.key, card.disabled]),
		)
		expect(disabled['type:clock']).toBe(false)
		expect(disabled['type:iframe']).toBe(true)
		expect(disabled['widget:notes']).toBe(false)
		expect(disabled['widget:oldie']).toBe(true)
	})

	it('offers nothing when it is given nothing', () => {
		expect(pickerCards({}, t).map((card) => card.key)).toEqual([])
	})
})

describe('counting and filtering', () => {
	const cards = pickerCards(INPUT, t)

	it('counts the cards of each kind, and every card under All', () => {
		expect(countByKind(cards)).toEqual({
			all: 9,
			content: 2,
			tiles: 0,
			layout: 1,
			people: 1,
			data: 2,
			apps: 3,
		})
	})

	it('filters to the chosen kind, and searches within it by title or line', () => {
		expect(filterCards(cards, 'data', '').map((card) => card.title)).toEqual([
			'Pie chart',
			'Graph',
		])
		expect(filterCards(cards, 'data', 'PIE').map((card) => card.title)).toEqual([
			'Pie chart',
		])
		expect(
			filterCards(cards, 'layout', 'group').map((card) => card.title),
		).toEqual(['Container'])
		expect(filterCards(cards, 'all', 'clock').map((card) => card.title)).toEqual(
			['Clock'],
		)
		expect(filterCards(cards, 'people', 'clock')).toEqual([])
	})

	it('finds the layout widgets that replaced the multi-tile when searching for tiles', () => {
		expect(typeSynonyms('tile', t)).toEqual(['Tiles'])
		expect(typeSynonyms('container', t)).toEqual(['Tiles'])
		expect(typeSynonyms('tabs', t)).toEqual(['Tiles'])
		expect(typeSynonyms('clock', t)).toEqual([])
		const layout = pickerCards(
			{
				customTypes: [
					{ type: 'tabs', title: 'Tabs' },
					{ type: 'clock', title: 'Clock' },
				],
			},
			t,
		)
		expect(layout.find((card) => card.key === 'type:tabs').synonyms).toEqual([
			'Tiles',
		])
		expect(filterCards(layout, 'all', 'tiles').map((card) => card.key)).toEqual([
			'type:tabs',
		])
	})
})

describe('role and older widgets', () => {
	it('allows everything without a list, and only what the list names with one', () => {
		expect(roleAllows('iframe', null)).toBe(true)
		expect(roleAllows('iframe', undefined)).toBe(true)
		expect(roleAllows('iframe', [])).toBe(false)
		expect(roleAllows('iframe', ['iframe'])).toBe(true)
	})

	it('calls a widget older only when it says it has no item API', () => {
		expect(isLegacyWidget({ itemApiVersions: [] })).toBe(true)
		expect(isLegacyWidget({ itemApiVersions: [1] })).toBe(false)
		expect(isLegacyWidget({})).toBe(false)
		expect(isLegacyWidget(null)).toBe(false)
	})
})

describe('assistantOnlyCards (REQ-WDG-045)', () => {
	const t = (_app, text) => text

	it('turns each catalogue app into a card the assistant may propose, which opens the tile form with it', () => {
		const app = { uuid: 'c-1', name: 'Case system', description: 'Cases' }
		const [entry] = assistantOnlyCards({ catalogueApps: [app] }, t)
		expect(entry.key).toBe('catalogue:c-1')
		expect(entry.title).toBe('Case system')
		expect(entry.line).toBe('Cases')
		expect(entry.disabled).toBe(false)
		expect(entry.action).toEqual({ event: 'tileForm', arg: app })
	})

	it('skips entries without a uuid or a name, and disables them when the role may not add tiles', () => {
		const cards = assistantOnlyCards(
			{
				catalogueApps: [
					{ name: 'No id' },
					{ uuid: 'x' },
					{ uuid: 'c-2', name: 'Mail' },
				],
				allowedWidgets: ['notes'],
			},
			t,
		)
		expect(cards.map((entry) => entry.key)).toEqual(['catalogue:c-2'])
		expect(cards[0].disabled).toBe(true)
		expect(cards[0].line).toBe('One app or web address as a tile.')
	})

	it('is not part of the cards the picker draws', () => {
		const drawn = pickerCards(
			{ catalogueApps: [{ uuid: 'c-1', name: 'Case system' }] },
			t,
		)
		expect(drawn.some((entry) => entry.key.startsWith('catalogue:'))).toBe(false)
	})
})

// adopt-shared-widget-gallery task 1: the fields nextcloud-vue's CnWidgetPicker reads.
describe('the shared picker card shape (REQ-WDG-071)', () => {
	const cards = pickerCards(
		{ ...INPUT, allowedWidgets: ['pie-chart', 'graph', 'notes', 'oldie'] },
		t,
	)
	const byKey = (key) => cards.find((card) => card.key === key)

	it('gives a Launchpad type the source custom and its default size', () => {
		const pie = byKey('type:pie-chart')
		expect(pie.source).toBe('custom')
		expect(pie.size.w).toBeGreaterThan(0)
		expect(pie.size.h).toBeGreaterThan(0)
		expect(pie.unavailable).toBeNull()
	})

	it('gives a Nextcloud widget the source widget', () => {
		expect(byKey('widget:notes').source).toBe('widget')
		expect(byKey('widget:notes').size).toEqual(
			expect.objectContaining({
				w: expect.any(Number),
				h: expect.any(Number),
			}),
		)
	})

	it('gives a catalogue app the source catalogue', () => {
		const [app] = assistantOnlyCards({ catalogueApps: INPUT.catalogueApps }, t)
		expect(app.source).toBe('catalogue')
	})

	it('says why the role may not add a card', () => {
		expect(byKey('type:clock').unavailable).toEqual({
			reason: 'Not allowed for your role',
		})
		expect(byKey('type:clock').disabled).toBe(true)
	})

	it('turns the older widget label into the badge, after Already added', () => {
		expect(byKey('widget:oldie').badge).toBe('Older widget type')
		expect(byKey('widget:notes').badge).toBe('Already added')
	})

	it('keeps both labels on an older widget that is already added (#3785)', () => {
		const both = pickerCards(
			{ ...INPUT, placedWidgetIds: ['notes', 'oldie'] },
			t,
		)
		const oldie = both.find((card) => card.key === 'widget:oldie')
		expect(oldie.badges).toEqual(['Already added', 'Older widget type'])
		// The single badge a library without `badges` draws.
		expect(oldie.badge).toBe('Already added')
		expect(byKey('widget:oldie').badges).toEqual(['Older widget type'])
		expect(byKey('widget:notes').badges).toEqual(['Already added'])
		expect(byKey('type:pie-chart').badges).toEqual([])
	})

	it('sizes a card by the grid it lands on', () => {
		const narrow = pickerCards({ ...INPUT, columns: 4 }, t).find(
			(card) => card.key === 'type:pie-chart',
		)
		expect(narrow.size.w).toBeLessThanOrEqual(4)
	})
})

// #3781
describe('widget picker cards with the legacy widget bridge off', () => {
	it('leaves older-type widgets out, and keeps them while the bridge is on', () => {
		const ids = (input) =>
			pickerCards(input, t)
				.filter((card) => card.section === 'apps')
				.map((card) => card.key)
		expect(ids({ ...INPUT, legacyBridge: false })).toEqual(['widget:notes'])
		expect(ids(INPUT)).toEqual(
			expect.arrayContaining(['widget:notes', 'widget:oldie']),
		)
	})
})
