/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest unit tests for `WidgetWrapper.vue` header and chrome decisions:
 * when the header shows (including the 0 / '0' showTitle round-trip),
 * which chrome variant and frame the card gets, the actions menu, the
 * acknowledgement gate, and the events its overlays emit.
 */

import { shallowMount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import WidgetWrapper from '../WidgetWrapper.vue'

beforeEach(() => {
	globalThis.t = (_app, key) => key
})

function mountWrapper(placement, props = {}) {
	return shallowMount(WidgetWrapper, {
		propsData: { placement, widget: { title: 'Widget' }, ...props },
		mocks: { t: (_app, key) => key },
	})
}

describe('WidgetWrapper — header visibility', () => {
	it('treats 0, "0", false and "" as hidden and an absent flag as shown', () => {
		const shown = (showTitle) =>
			mountWrapper({ id: 1, widgetId: 'data', showTitle }).vm.showHeader
		expect(shown(undefined)).toBe(true)
		expect(shown(null)).toBe(true)
		expect(shown(true)).toBe(true)
		expect(shown(1)).toBe(true)
		expect(shown('1')).toBe(true)
		expect(shown(false)).toBe(false)
		expect(shown(0)).toBe(false)
		expect(shown('0')).toBe(false)
		expect(shown('')).toBe(false)
	})

	it('never shows a header on a tile or an NC widget, which paint their own', () => {
		expect(
			mountWrapper({ id: 1, widgetId: 'tile-42', showTitle: true }).vm
				.showHeader,
		).toBe(false)
		expect(
			mountWrapper({ id: 1, widgetId: 'nc-widget', showTitle: true }).vm
				.showHeader,
		).toBe(false)
	})

	it('heads a titled menu with the card, with its title and Actions like other cards (#3498)', () => {
		const menu = mountWrapper({
			id: 1,
			widgetId: 'menu',
			showTitle: true,
			content: { title: 'Organisatiemenu', style: 'tree' },
		})
		expect(menu.vm.showHeader).toBe(true)
		expect(menu.vm.rendersOwnHeader).toBe(false)
		expect(menu.vm.widgetTitle).toBe('Organisatiemenu')
		expect(menu.vm.showReaderMenu).toBe(true)
		expect(menu.classes()).toContain('launchpad-widget--menu-titled')
		expect(menu.classes()).not.toContain('launchpad-widget--menu-title-unseen')

		const bar = mountWrapper({
			id: 1,
			widgetId: 'menu',
			showTitle: true,
			content: { title: 'Organisatiemenu', style: 'bar' },
		})
		expect(bar.vm.showHeader).toBe(true)
		expect(bar.classes()).toContain('launchpad-widget--menu-title-unseen')

		const custom = mountWrapper({
			id: 1,
			widgetId: 'menu',
			customTitle: 'Intranetmenu',
			showTitle: true,
			content: { title: 'Organisatiemenu', style: 'tree' },
		})
		expect(custom.vm.widgetTitle).toBe('Intranetmenu')
		const untitled = mountWrapper({
			id: 1,
			widgetId: 'menu',
			showTitle: true,
			content: { title: ' ', style: 'tree' },
		})
		expect(untitled.vm.showHeader).toBe(true)
		expect(untitled.classes()).not.toContain('launchpad-widget--menu-titled')
	})

	it('leaves a titled menu its own heading when the card title is off', () => {
		for (const style of ['tree', 'bar', 'mega']) {
			const menu = mountWrapper({
				id: 1,
				widgetId: 'menu',
				showTitle: false,
				content: { title: 'Organisatiemenu', style },
			})
			expect(menu.vm.showHeader).toBe(false)
			expect(menu.classes()).not.toContain('launchpad-widget--menu-titled')
			expect(menu.classes()).not.toContain(
				'launchpad-widget--menu-title-unseen',
			)
		}
	})

	it('shows a chromeless widget header only with a custom title', () => {
		expect(
			mountWrapper({ id: 1, widgetId: 'divider', showTitle: true }).vm
				.showHeader,
		).toBe(false)
		expect(
			mountWrapper({
				id: 1,
				widgetId: 'label',
				customTitle: 'Section',
				showTitle: true,
			}).vm.showHeader,
		).toBe(true)
		expect(
			mountWrapper({
				id: 1,
				widgetId: 'label',
				customTitle: 'Section',
				showTitle: 0,
			}).vm.showHeader,
		).toBe(false)
	})
})

describe('WidgetWrapper — chrome and frame', () => {
	it('marks a list card by its type, so its title hairline is there while it waits (REQ-FPS-003)', () => {
		for (const widgetId of [
			'files',
			'calendar',
			'announcements',
			'status-report',
			'nc-widget',
		]) {
			const wrapper = mountWrapper({ id: 1, widgetId })
			expect(wrapper.classes(), widgetId).toContain(
				'launchpad-widget--list-head',
			)
		}
		expect(mountWrapper({ id: 1, widgetId: 'data' }).classes()).not.toContain(
			'launchpad-widget--list-head',
		)
	})

	it('lets a placement turn the list head on or off with content.listHead', () => {
		const on = mountWrapper({
			id: 1,
			widgetId: 'object-list',
			content: { listHead: true },
		})
		expect(on.classes()).toContain('launchpad-widget--list-head')
		const off = mountWrapper({
			id: 2,
			widgetId: 'announcements',
			content: { listHead: false },
		})
		expect(off.classes()).not.toContain('launchpad-widget--list-head')
		const typed = mountWrapper({
			id: 3,
			widgetId: 'announcements',
			content: { listHead: 'yes' },
		})
		expect(typed.classes()).toContain('launchpad-widget--list-head')
	})

	it('gives cards the dashboard chrome and chromeless surfaces the default frame', () => {
		const card = mountWrapper({ id: 1, widgetId: 'data' }).vm
		expect([
			card.wrapperChrome,
			card.isChromelessFrame,
			card.isTileWidget,
		]).toEqual(['nc-dashboard', false, false])

		for (const widgetId of [
			'tile-7',
			'tile',
			'header',
			'label',
			'divider',
			'today-first',
		]) {
			const vm = mountWrapper({ id: 1, widgetId }).vm
			expect([vm.wrapperChrome, vm.isChromelessFrame], widgetId).toEqual([
				'default',
				true,
			])
		}
	})

	it('uses the widget icon and buttons when present', () => {
		const vm = mountWrapper(
			{ id: 1, widgetId: 'data' },
			{ widget: { iconUrl: '/i.svg', buttons: [{ text: 'Open' }] } },
		).vm
		expect(vm.widgetIconUrl).toBe('/i.svg')
		expect(vm.widgetButtons).toEqual([{ text: 'Open' }])
		const bare = mountWrapper({ id: 1, widgetId: 'data' }, { widget: null }).vm
		expect(bare.widgetIconUrl).toBe(null)
		expect(bare.widgetButtons).toEqual([])
	})

	it('shows the reader menu on every card in view mode unless the content opts out, and gives way to the three-dot menu in edit mode', () => {
		expect(mountWrapper({ id: 1, widgetId: 'data' }).vm.showReaderMenu).toBe(
			true,
		)
		expect(
			mountWrapper({
				id: 1,
				widgetId: 'data',
				content: { showActions: false },
			}).vm.showReaderMenu,
		).toBe(false)
		expect(
			mountWrapper({ id: 1, widgetId: 'data' }, { editMode: true }).vm
				.showReaderMenu,
		).toBe(false)
	})

	it('gives no tile a reader menu, whatever shape its placement has', () => {
		for (const placement of [
			{ id: 1, widgetId: 'tile' },
			{ id: 2, widgetId: 'tile-42' },
			{ id: 3, widgetId: 'app-tile' },
			{ id: 4, widgetId: 'mydash-tile', tileType: 'custom' },
		]) {
			expect(mountWrapper(placement).vm.showReaderMenu).toBe(false)
		}
	})

	it('gives the today-first hero no card menu, because the page More sits in its corner', () => {
		expect(
			mountWrapper({ id: 1, widgetId: 'today-first' }).vm.showReaderMenu,
		).toBe(false)
		expect(mountWrapper({ id: 1, widgetId: 'weather' }).vm.showReaderMenu).toBe(
			true,
		)
	})

	it('puts Upload in the title row of a compact Files card that allows uploads, and asks the widget', () => {
		const files = {
			id: 9,
			widgetId: 'files',
			content: { layout: 'compact', allowUpload: true },
		}
		const actions = mountWrapper(files).vm.headerActions
		expect(actions.map((a) => a.label)).toEqual(['Upload'])
		const heard = vi.fn()
		window.addEventListener('cn-files-widget:upload', heard)
		actions[0].run()
		window.removeEventListener('cn-files-widget:upload', heard)
		expect(heard.mock.calls[0][0].detail).toEqual({ placementId: 9 })

		expect(
			mountWrapper({ ...files, content: { layout: 'compact' } }).vm
				.headerActions,
		).toEqual([])
		expect(mountWrapper(files, { editMode: true }).vm.headerActions).toEqual([])
	})

	it('shows a drag grip in edit mode only (LpEdit)', () => {
		expect(
			mountWrapper({ id: 1, widgetId: 'data' })
				.find('[data-testid="widget-drag-grip"]')
				.exists(),
		).toBe(false)
		expect(
			mountWrapper({ id: 1, widgetId: 'data' }, { editMode: true })
				.find('[data-testid="widget-drag-grip"]')
				.exists(),
		).toBe(true)
	})

	it('offers removal unless the host locks it', () => {
		expect(mountWrapper({ id: 1, widgetId: 'data' }).vm.canRemove).toBe(true)
		expect(
			mountWrapper(
				{ id: 1, widgetId: 'data', isCompulsory: true },
				{ removeLocked: true },
			).vm.canRemove,
		).toBe(false)
	})

	it('tells the edit cog to leave Delete out when removal is locked', () => {
		const CogStub = {
			name: 'WidgetEditMenu',
			props: ['removeLocked'],
			template: '<div />',
		}
		const cog = (props) =>
			shallowMount(WidgetWrapper, {
				propsData: {
					placement: { id: 1, widgetId: 'data', isCompulsory: 1 },
					widget: { title: 'Widget' },
					editMode: true,
					...props,
				},
				mocks: { t: (_app, key) => key },
				global: { stubs: { WidgetEditMenu: CogStub } },
			}).findComponent(CogStub)
		expect(cog({}).props('removeLocked')).toBe(false)
		expect(cog({ removeLocked: true }).props('removeLocked')).toBe(true)
	})
})

describe('WidgetWrapper — acknowledgement gate', () => {
	it('gates only an owed, required acknowledgement outside edit mode', () => {
		const placement = { id: 3, widgetId: 'data', requiresAcknowledgement: '1' }
		expect(
			mountWrapper(placement, { outstandingAcknowledgement: true }).vm
				.showAcknowledgementGate,
		).toBe(true)
		expect(
			mountWrapper(placement, { outstandingAcknowledgement: false }).vm
				.showAcknowledgementGate,
		).toBe(false)
		expect(
			mountWrapper(placement, {
				outstandingAcknowledgement: true,
				editMode: true,
			}).vm.showAcknowledgementGate,
		).toBe(false)
		expect(
			mountWrapper(
				{ ...placement, requiresAcknowledgement: 0 },
				{ outstandingAcknowledgement: true },
			).vm.showAcknowledgementGate,
		).toBe(false)
	})

	it("re-emits the prompt's acknowledgement with the placement, from the card's foot row", async () => {
		const placement = { id: 3, widgetId: 'data', requiresAcknowledgement: 1 }
		const wrapper = shallowMount(WidgetWrapper, {
			propsData: {
				placement,
				widget: { title: 'Widget' },
				outstandingAcknowledgement: true,
			},
			mocks: { t: (_app, key) => key },
			global: {
				stubs: {
					CnWidgetWrapper: {
						name: 'CnWidgetWrapper',
						template:
							'<div><slot /><footer><slot name="footer" /></footer></div>',
					},
				},
			},
		})
		expect(
			wrapper
				.find('footer')
				.findComponent({ name: 'AcknowledgementPrompt' })
				.exists(),
		).toBe(true)
		const prompt = wrapper.findComponent({ name: 'AcknowledgementPrompt' })
		expect(prompt.exists()).toBe(true)
		prompt.vm.$emit('acknowledged')
		expect(wrapper.emitted('acknowledged')).toEqual([[placement]])
	})

	it("forwards the edit menu's edit, who-sees and remove with the placement and its id", () => {
		const placement = { id: 9, widgetId: 'data' }
		const wrapper = mountWrapper(placement, { editMode: true })
		const cog = wrapper.findComponent({ name: 'WidgetEditMenu' })
		expect(cog.exists()).toBe(true)
		cog.vm.$emit('edit')
		cog.vm.$emit('whoSees')
		cog.vm.$emit('remove')
		expect(wrapper.emitted('edit')).toEqual([[placement]])
		expect(wrapper.emitted('whoSees')).toEqual([[placement]])
		expect(wrapper.emitted('remove')).toEqual([[9]])
	})
})

describe('WidgetWrapper — a widget on the page ground', () => {
	it('drops the frame and body padding but keeps the title for styleConfig.surface "ground"', () => {
		const wrapper = mountWrapper({
			id: 1,
			widgetId: 'announcements',
			customTitle: 'Nieuws',
			styleConfig: { surface: 'ground' },
		})
		expect(wrapper.vm.onGround).toBe(true)
		expect(wrapper.classes()).toContain('launchpad-widget--ground')
		const card = wrapper.find('.launchpad-widget__wrapper')
		expect(card.attributes('borderless')).toBe('true')
		expect(card.attributes('flush')).toBe('true')
		expect(wrapper.vm.showHeader).toBe(true)
	})

	it('keeps the card frame without it', () => {
		const wrapper = mountWrapper({
			id: 1,
			widgetId: 'announcements',
			styleConfig: { surface: 'card' },
		})
		expect(wrapper.vm.onGround).toBe(false)
		expect(wrapper.classes()).not.toContain('launchpad-widget--ground')
	})
})

describe('WidgetWrapper — the action menu names the card the reader sees', () => {
	it('names a headerless stat card after its label, not its type', () => {
		const stat = mountWrapper({
			id: 1,
			widgetId: 'stat',
			showTitle: 0,
			content: { label: 'Leads' },
		})
		expect(stat.vm.showHeader).toBe(false)
		expect(stat.vm.menuName).toBe('Leads')
		expect(stat.vm.actionsMenuLabel).toBe('Actions for Leads')
	})

	it('names a section heading after its text', () => {
		const heading = mountWrapper({
			id: 1,
			widgetId: 'section-heading',
			showTitle: 0,
			content: { title: 'Voor jou' },
		})
		expect(heading.vm.actionsMenuLabel).toBe('Actions for Voor jou')
	})

	it('leaves the label to the card wrapper when the header shows a title', () => {
		const titled = mountWrapper({
			id: 1,
			widgetId: 'data',
			customTitle: 'Mijn taken',
			showTitle: true,
		})
		expect(titled.vm.showHeader).toBe(true)
		expect(titled.vm.actionsMenuLabel).toBe('')
		expect(titled.vm.menuName).toBe('Mijn taken')
	})
})

describe('WidgetWrapper — the region name of a headerless card', () => {
	it('names a stat card region after its label, not the widget type', () => {
		const titles = ['Omgevingen', 'Uren deze week'].map((label) => {
			const wrapper = mountWrapper({
				id: 1,
				widgetId: 'stat',
				showTitle: false,
				content: { label },
			})
			return wrapper.vm.wrapperTitle
		})
		expect(titles).toEqual(['Omgevingen', 'Uren deze week'])
	})

	it('keeps the header text as the title while the header shows', () => {
		const wrapper = mountWrapper({
			id: 1,
			widgetId: 'data',
			customTitle: 'Leads',
			showTitle: true,
			content: { label: 'Body label' },
		})
		expect(wrapper.vm.wrapperTitle).toBe('Leads')
	})

	it('falls back to the widget type when a headerless card names nothing', () => {
		const wrapper = mountWrapper({ id: 1, widgetId: 'data', showTitle: false })
		expect(wrapper.vm.wrapperTitle).toBe(wrapper.vm.widgetTitle)
	})
})
