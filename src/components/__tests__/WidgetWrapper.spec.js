/**
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest unit tests for `WidgetWrapper.vue` covering the shared edit cog
 * (shown only in edit mode) and that per-widget custom header colours
 * (styleConfig.headerStyle) are forwarded to CnWidgetWrapper via styleConfig
 * (CnWidgetWrapper applies them natively — no per-app CSS-var workaround).
 */

import { shallowMount } from '@vue/test-utils'
import { beforeEach, describe, expect, it } from 'vitest'
import WidgetWrapper, { sameDestination } from '../WidgetWrapper.vue'

beforeEach(() => {
	globalThis.t = (_app, key) => key
})

function mountWrapper(placement, editMode = false) {
	return shallowMount(WidgetWrapper, {
		propsData: { placement, widget: { title: 'Widget' }, editMode },
		mocks: { t: (_app, key) => key },
	})
}

describe('WidgetWrapper — custom header style', () => {
	it('forwards styleConfig (incl headerStyle) to CnWidgetWrapper', () => {
		const headerStyle = { backgroundColor: '#123456', textColor: '#abcdef' }
		const wrapper = mountWrapper({
			id: 1,
			widgetId: 'data',
			showTitle: true,
			styleConfig: { headerStyle },
		})
		// The wrapper passes the placement's styleConfig straight through; the
		// shared CnWidgetWrapper applies headerStyle natively (no CSS-var hack).
		expect(wrapper.vm.styleConfig.headerStyle).toEqual(headerStyle)
		const cn = wrapper.find('.launchpad-widget__wrapper')
		expect(cn.attributes('style') || '').not.toContain('--lp-header')
		expect(cn.classes()).not.toContain(
			'launchpad-widget__wrapper--custom-header',
		)
	})

	it('defaults styleConfig to an empty object when none is set', () => {
		const wrapper = mountWrapper({
			id: 2,
			widgetId: 'data',
			showTitle: true,
			styleConfig: {},
		})
		expect(wrapper.vm.styleConfig).toEqual({})
		const cn = wrapper.find('.launchpad-widget__wrapper')
		expect(cn.attributes('style') || '').not.toContain('--lp-header')
	})
})

describe('WidgetWrapper — showHeader (showTitle round-trip)', () => {
	// `showTitle` persists to the DB as an integer/string, so the header
	// decision must treat 0 / '0' / false / '' as "off" — a strict `!== false`
	// check wrongly kept the header for a stored 0 (the generic "Widget" title).
	it.each([
		[false, false],
		[0, false],
		['0', false],
		['', false],
		[true, true],
		[1, true],
		['1', true],
		[undefined, true],
		[null, true],
	])('showTitle=%p → showHeader=%p', (showTitle, expected) => {
		const wrapper = mountWrapper({
			id: 9,
			widgetId: 'data',
			showTitle,
			styleConfig: {},
		})
		expect(wrapper.vm.showHeader).toBe(expected)
	})
})

describe('WidgetWrapper — edit cog', () => {
	it('renders the shared edit cog only in edit mode, the reader menu otherwise', () => {
		const placement = { id: 3, widgetId: 'data', styleConfig: {} }
		const reading = mountWrapper(placement, false)
		expect(reading.find('.launchpad-widget__cog').exists()).toBe(true)
		expect(reading.find('.launchpad-widget__cog').classes()).toContain(
			'launchpad-widget__cog--reader',
		)
		expect(
			mountWrapper(placement, true).find('.launchpad-widget__cog').exists(),
		).toBe(true)
	})

	it('hands the edit mode to the renderer and opens the editor on its edit request', async () => {
		const placement = { id: 4, widgetId: 'menu', styleConfig: {} }
		const wrapper = shallowMount(WidgetWrapper, {
			propsData: { placement, widget: { title: 'Widget' }, editMode: true },
			mocks: { t: (_app, key) => key },
			global: {
				stubs: {
					CnWidgetWrapper: { template: '<div><slot /></div>' },
					// The real LazyMount: edit mode mounts the renderer at once.
					LazyMount: false,
					// The real boundary passes the renderer through (REQ-WDG-046).
					WidgetErrorBoundary: false,
					WidgetMenuActionsRelay: false,
				},
			},
		})
		const renderer = wrapper.findComponent({ name: 'WidgetRenderer' })
		expect(renderer.props('editMode')).toBe(true)
		renderer.vm.$emit('editRequest')
		await wrapper.vm.$nextTick()
		expect(wrapper.emitted('edit')).toEqual([[placement]])
	})
})

describe('WidgetWrapper — the card link (LpToday "Agenda openen")', () => {
	it('hands content.headerLink to the card, for its footer', () => {
		const wrapper = mountWrapper({
			id: 2,
			widgetId: 'calendar',
			showTitle: true,
			content: {
				headerLink: {
					label: 'Open agenda',
					href: '/index.php/apps/calendar/',
				},
			},
		})
		expect(wrapper.vm.headerLink).toEqual({
			label: 'Open agenda',
			href: '/index.php/apps/calendar/',
			placement: 'footer',
		})
	})

	it("hands the label in the reader's language when it holds one per language", () => {
		const wrapper = mountWrapper({
			id: 5,
			widgetId: 'calendar',
			showTitle: true,
			content: {
				headerLink: {
					label: { nl: 'Open agenda', en: 'Open calendar' },
					href: '/index.php/apps/calendar/',
				},
			},
		})
		expect(wrapper.vm.headerLink).toEqual({
			label: 'Open calendar',
			href: '/index.php/apps/calendar/',
			placement: 'footer',
		})
	})

	// @spec openspec/changes/object-list-totals-next-step-links/specs/object-list-host/spec.md#requirement-a-widgets-header-link-can-carry-query-parameters-req-wdg-078
	it("appends the link's query parameters to its href", () => {
		const wrapper = mountWrapper({
			id: 9,
			widgetId: 'object-list',
			showTitle: true,
			content: {
				headerLink: {
					label: 'Pijplijn Uitbreidingen',
					href: '/index.php/apps/pipelinq/pipeline',
					query: { pipeline: 'uitbreidingen-bij-klanten' },
					placement: 'header',
				},
			},
		})
		expect(wrapper.vm.headerLink).toEqual({
			label: 'Pijplijn Uitbreidingen',
			href: '/index.php/apps/pipelinq/pipeline?pipeline=uitbreidingen-bij-klanten',
			// 'header' is the library's 'actions' spot, right of the title.
			placement: 'actions',
		})
	})

	it("hands the link's lead text in the reader's language, and none when it is empty", () => {
		const wrapper = mountWrapper({
			id: 7,
			widgetId: 'people',
			showTitle: true,
			content: {
				headerLink: {
					label: 'weekstart om 09:30 in kamer 3.08',
					href: '/index.php/apps/calendar/',
					placement: 'header',
					lead: {
						nl: 'Ruud Hofstede is teamleider · ',
						en: 'Ruud Hofstede is team lead · ',
					},
				},
			},
		})
		expect(wrapper.vm.headerLink.lead).toBe('Ruud Hofstede is team lead · ')
		const none = mountWrapper({
			id: 8,
			widgetId: 'people',
			showTitle: true,
			content: { headerLink: { label: 'x', href: '/x', lead: '' } },
		})
		expect(none.vm.headerLink).toEqual({
			label: 'x',
			href: '/x',
			placement: 'footer',
		})
	})

	it('puts the link where content.headerLink.placement says', () => {
		// The library's name for each spot: 'header' (right of the title) is its 'actions'.
		for (const [placement, spot] of [
			['header', 'actions'],
			['title', 'title'],
			['footer', 'footer'],
		]) {
			const wrapper = mountWrapper({
				id: 6,
				widgetId: 'calendar',
				showTitle: true,
				content: {
					headerLink: {
						label: 'Open agenda',
						href: '/index.php/apps/calendar/',
						placement,
					},
				},
			})
			expect(wrapper.vm.headerLink.placement).toBe(spot)
		}
	})

	it('keeps a placement named like an object member in the footer', () => {
		const wrapper = mountWrapper({
			id: 8,
			widgetId: 'calendar',
			showTitle: true,
			content: {
				headerLink: {
					label: 'Open agenda',
					href: '/index.php/apps/calendar/',
					placement: 'toString',
				},
			},
		})
		expect(wrapper.vm.headerLink.placement).toBe('footer')
	})

	it('keeps the link in the footer for an unknown placement', () => {
		const wrapper = mountWrapper({
			id: 7,
			widgetId: 'calendar',
			showTitle: true,
			content: {
				headerLink: {
					label: 'Open agenda',
					href: '/index.php/apps/calendar/',
					placement: 'sideways',
				},
			},
		})
		expect(wrapper.vm.headerLink.placement).toBe('footer')
	})

	it('hands none without a label or a link', () => {
		for (const headerLink of [
			undefined,
			{ label: 'Open agenda' },
			{ href: '/x' },
			{ label: '', href: '/x' },
		]) {
			const wrapper = mountWrapper({
				id: 3,
				widgetId: 'calendar',
				showTitle: true,
				content: { headerLink },
			})
			expect(wrapper.vm.headerLink).toBeNull()
		}
	})
})

describe("WidgetWrapper — the placement's title icon", () => {
	it('hands content.titleIcon to the card, left of the title', () => {
		const wrapper = mountWrapper({
			id: 8,
			widgetId: 'calendar',
			showTitle: true,
			content: { titleIcon: 'Calendar' },
		})
		expect(wrapper.vm.titleIcon).toBe('Calendar')
	})

	it('hands none without a titleIcon or with an empty one', () => {
		for (const content of [
			{},
			{ titleIcon: '' },
			{ titleIcon: '  ' },
			{ titleIcon: 7 },
		]) {
			const wrapper = mountWrapper({
				id: 9,
				widgetId: 'calendar',
				showTitle: true,
				content,
			})
			expect(wrapper.vm.titleIcon).toBeNull()
		}
	})
})

describe('WidgetWrapper — the card head as written', () => {
	it('shows the head texts as written when content.headerTextAsWritten is true', () => {
		const wrapper = mountWrapper({
			id: 10,
			widgetId: 'calendar',
			showTitle: true,
			customTitle: 'Mail',
			content: { headerTextAsWritten: true },
		})
		expect(typeof wrapper.vm.headerTranslate).toBe('function')
		expect(wrapper.vm.headerTranslate('Mail')).toBe('Mail')
	})

	it('leaves the head to the app catalogue otherwise', () => {
		for (const content of [
			{},
			{ headerTextAsWritten: false },
			{ headerTextAsWritten: 'yes' },
		]) {
			const wrapper = mountWrapper({
				id: 11,
				widgetId: 'calendar',
				showTitle: true,
				content,
			})
			expect(wrapper.vm.headerTranslate).toBeNull()
		}
	})
})

describe('WidgetWrapper — footer buttons and the Nextcloud widget header', () => {
	it('leaves out a footer button that leads where the header link does', () => {
		const wrapper = shallowMount(WidgetWrapper, {
			propsData: {
				placement: {
					id: 4,
					widgetId: 'calendar',
					showTitle: true,
					content: {
						headerLink: {
							label: 'Open agenda',
							href: '/index.php/apps/calendar/',
						},
					},
				},
				widget: {
					title: 'Agenda',
					buttons: [
						{
							text: 'Meer activiteiten',
							link: 'http://localhost:8080/apps/calendar',
						},
						{ text: 'Nieuw', link: '/apps/calendar/new' },
					],
				},
			},
			mocks: { t: (_app, key) => key },
		})
		expect(wrapper.vm.widgetButtons.map((b) => b.text)).toEqual(['Nieuw'])
	})

	it('keeps every footer button without a header link', () => {
		const wrapper = shallowMount(WidgetWrapper, {
			propsData: {
				placement: { id: 5, widgetId: 'calendar', showTitle: true },
				widget: { title: 'Agenda', buttons: [{ text: 'A', link: '/a' }] },
			},
			mocks: { t: (_app, key) => key },
		})
		expect(wrapper.vm.widgetButtons).toHaveLength(1)
	})

	it("leaves out the widget's own footer links while the widget is unavailable (#3781 recheck)", async () => {
		const wrapper = shallowMount(WidgetWrapper, {
			propsData: {
				placement: { id: 5, widgetId: 'teams', showTitle: true },
				widget: {
					title: 'Teams',
					buttons: [
						{ text: 'Show all teams', link: '/a' },
						{ text: 'Create a new team', link: '/b' },
					],
				},
			},
			mocks: { t: (_app, key) => key },
		})
		expect(wrapper.vm.widgetButtons).toHaveLength(2)
		await wrapper.setData({ unavailable: true })
		expect(wrapper.vm.widgetButtons).toEqual([])
	})

	it('lets the card title a Nextcloud widget that draws no header of its own', () => {
		const own = mountWrapper({
			id: 6,
			widgetId: 'nc-widget',
			showTitle: true,
			content: {},
		})
		expect(own.vm.showHeader).toBe(false)
		const titled = mountWrapper({
			id: 7,
			widgetId: 'nc-widget',
			showTitle: true,
			customTitle: 'Verder waar u was',
			content: { showHeader: false },
		})
		expect(titled.vm.showHeader).toBe(true)
	})
})

describe('sameDestination', () => {
	it('compares the path, ignoring the host, /index.php and a trailing slash', () => {
		expect(
			sameDestination(
				'http://localhost:8080/apps/calendar',
				'/index.php/apps/calendar/',
			),
		).toBe(true)
		expect(sameDestination('/apps/calendar/new', '/apps/calendar')).toBe(false)
		expect(sameDestination(undefined, '/apps/calendar')).toBe(false)
	})
})

describe('WidgetWrapper — first screen (first-viewport-widgets)', () => {
	it('mounts a widget on the first screen at once and leaves one further down to the observer', () => {
		const top = mountWrapper({
			id: 20,
			widgetId: 'data',
			gridY: 0,
			styleConfig: {},
		})
		const below = mountWrapper({
			id: 21,
			widgetId: 'data',
			gridY: 500,
			styleConfig: {},
		})
		const unplaced = mountWrapper({ id: 22, widgetId: 'data', styleConfig: {} })
		expect(top.vm.mountsAtOnce).toBe(true)
		expect(below.vm.mountsAtOnce).toBe(false)
		expect(unplaced.vm.mountsAtOnce).toBe(false)
	})

	// @spec openspec/changes/widgets-below-first-screen-wait-for-view/tasks.md#task-2
	it('leaves a widget one screen below to the observer, which mounts it only when it is in view', () => {
		const rows = Math.floor((1.5 * window.innerHeight) / 68)
		const near = mountWrapper({
			id: 23,
			widgetId: 'data',
			gridY: rows,
			styleConfig: {},
		})
		const onScreen = mountWrapper({
			id: 24,
			widgetId: 'data',
			gridY: Math.floor((0.5 * window.innerHeight) / 68),
			styleConfig: {},
		})
		expect(near.vm.mountsAtOnce).toBe(false)
		expect(onScreen.vm.mountsAtOnce).toBe(true)
		expect(near.vm.contentRootMargin).toBe('0px')
	})
})

describe('WidgetWrapper — holdContent (REQ-TMPL-022)', () => {
	/**
	 * @param {boolean} holdContent Whether the page is still asking about the source.
	 * @return {object} The mounted wrapper.
	 */
	function mountHeld(holdContent) {
		return shallowMount(WidgetWrapper, {
			propsData: {
				placement: { id: 7, widgetId: 'stat', styleConfig: {} },
				widget: { title: 'Widget' },
				editMode: true,
				holdContent,
			},
			mocks: { t: (_app, key) => key },
			global: {
				stubs: {
					CnWidgetWrapper: { template: '<div><slot /></div>' },
					LazyMount: false,
					WidgetErrorBoundary: false,
					WidgetMenuActionsRelay: false,
				},
			},
		})
	}

	// @spec openspec/changes/archive/2026-12-04-hideable-widgets-read-with-the-question/tasks.md#task-1
	it('creates the widget while its source is being asked for, so it reads beside the question', () => {
		expect(
			mountHeld(true).findComponent({ name: 'WidgetRenderer' }).exists(),
		).toBe(true)
	})

	// @spec openspec/changes/archive/2026-12-04-hideable-widgets-read-with-the-question/tasks.md#task-1
	it('keeps the placeholder until the answer is in, even when the content has loaded', async () => {
		const wrapper = shallowMount(WidgetWrapper, {
			propsData: {
				placement: { id: 7, widgetId: 'stat', styleConfig: {} },
				widget: { title: 'Widget' },
				holdContent: true,
			},
			mocks: { t: (_app, key) => key },
			global: {
				stubs: {
					CnWidgetWrapper: {
						props: ['loading'],
						template:
							'<div :data-loading="String(loading)"><slot /></div>',
					},
					LazyMount: false,
					WidgetErrorBoundary: false,
					WidgetMenuActionsRelay: false,
				},
			},
		})
		const loading = () =>
			wrapper.find('[data-loading]').attributes('data-loading')
		wrapper.findComponent({ name: 'WidgetRenderer' }).vm.$emit('loaded')
		await wrapper.vm.$nextTick()
		expect(loading()).toBe('true')
		await wrapper.setProps({ holdContent: false })
		expect(loading()).toBe('false')
	})
})
