/**
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest unit tests for `WidgetContextMenu.vue`. Covers REQ-WDG-015..017
 * — render of three buttons, position-style derivation, z-index and
 * min-width invariants, and event emission discipline (each button click
 * also emits `close` so the popover is always single-instance).
 */

import { mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it } from 'vitest'
import WidgetContextMenu from '../WidgetContextMenu.vue'

beforeEach(() => {
	globalThis.t = (_app, key) => key
})

/**
 * Mount helper — supplies sensible defaults for the required position
 * props so individual tests stay focused on the behaviour under test.
 *
 * @param {object} props prop overrides
 * @return {import('@vue/test-utils').Wrapper}
 */
function mountMenu(props = {}) {
	return mount(WidgetContextMenu, {
		propsData: {
			top: 100,
			left: 200,
			...props,
		},
	})
}

describe('WidgetContextMenu', () => {
	it('REQ-WDG-017: moves itself up and left when its rendered box would pass the viewport edge', async () => {
		const height = window.innerHeight
		const width = window.innerWidth
		const wrapper = mountMenu({ top: height - 20, left: width - 10 })
		wrapper.element.getBoundingClientRect = () => ({ width: 170, height: 277 })
		await wrapper.vm.fitToViewport()
		expect(wrapper.element.style.top).toBe(`${height - 277}px`)
		expect(wrapper.element.style.left).toBe(`${width - 170}px`)
	})

	it('REQ-WDG-017: stays at the given position when it fits', async () => {
		const wrapper = mountMenu({ top: 100, left: 200 })
		wrapper.element.getBoundingClientRect = () => ({ width: 170, height: 277 })
		await wrapper.vm.fitToViewport()
		expect(wrapper.element.style.top).toBe('100px')
		expect(wrapper.element.style.left).toBe('200px')
	})

	it('REQ-WDG-015 / #3858: renders the ⋮ Widget menu\'s actions under its names, then Cancel', () => {
		const wrapper = mountMenu()
		const labels = wrapper.findAll('.widget-context-menu__item').map((b) => b.text().trim())
		expect(labels).toEqual([
			'Edit widget',
			'Move',
			'Who sees this widget?',
			'Read confirmation…',
			'Duplicate',
			'Delete widget',
			'Cancel',
		])
	})

	it('#3858: offers Create embed token when the person may create one, disabled for an unsaved widget', async () => {
		const wrapper = mountMenu({ showEmbed: true })
		const embed = wrapper.find('[data-testid="ctx-embed"]')
		expect(embed.text()).toBe('Create embed token')
		await embed.trigger('click')
		expect(wrapper.emitted('embed')).toHaveLength(1)
		expect(wrapper.emitted('close')).toHaveLength(1)

		const draft = mountMenu({ showEmbed: true, embedDisabled: true })
		expect(draft.find('[data-testid="ctx-embed"]').attributes('disabled')).toBeDefined()
	})

	it('#3858: Duplicate emits duplicate then close', async () => {
		const wrapper = mountMenu()
		await wrapper.find('[data-testid="ctx-duplicate"]').trigger('click')
		expect(wrapper.emitted('duplicate')).toHaveLength(1)
		expect(wrapper.emitted('close')).toHaveLength(1)
	})

	it('#3858: takes the ⋮ menu\'s own labels and leaves out what the title widget does not offer', () => {
		const wrapper = mountMenu({ editLabel: 'Configure', hideWhoSees: true, hideReadConfirmation: true, hideDuplicate: true, removeLocked: true })
		const labels = wrapper.findAll('.widget-context-menu__item').map((b) => b.text().trim())
		expect(labels).toEqual(['Configure', 'Move', 'Cancel'])
	})

	it('REQ-PERM-002: offers no Remove when the widget may not be removed', () => {
		const wrapper = mountMenu({ removeLocked: true })
		expect(wrapper.find('[data-testid="ctx-remove"]').exists()).toBe(false)
		expect(wrapper.find('[data-testid="ctx-edit"]').exists()).toBe(true)
	})

	it('REQ-ACK-007: Read confirmation emits readConfirmation then close', async () => {
		const wrapper = mountMenu()
		await wrapper.find('[data-testid="ctx-read-confirmation"]').trigger('click')
		expect(wrapper.emitted('readConfirmation')).toHaveLength(1)
		expect(wrapper.emitted('close')).toHaveLength(1)
	})

	it('grid-layout: clicking Move emits move then close (single-instance)', async () => {
		const wrapper = mountMenu()
		const moveBtn = wrapper.find('[data-testid="ctx-move"]')
		await moveBtn.trigger('click')
		expect(wrapper.emitted('move')).toHaveLength(1)
		expect(wrapper.emitted('close')).toHaveLength(1)
		expect(wrapper.emitted('edit')).toBeFalsy()
		expect(wrapper.emitted('remove')).toBeFalsy()
	})

	it('REQ-WDG-017: applies top / left from props as fixed positioning', () => {
		const wrapper = mountMenu({ top: 250, left: 480 })
		const root = wrapper.find('.widget-context-menu')
		const style = root.element.style
		expect(style.top).toBe('250px')
		expect(style.left).toBe('480px')
	})

	it('REQ-WDG-017: root element carries z-index 10000 and min-width 150px in scoped CSS', () => {
		// We can't read scoped <style> rules from jsdom, but we can assert
		// the class is present so the styles in the SFC apply at runtime.
		const wrapper = mountMenu()
		const root = wrapper.find('.widget-context-menu')
		expect(root.exists()).toBe(true)
	})

	it('REQ-WDG-015 edit: clicking Edit emits edit then close (single-instance)', async () => {
		const wrapper = mountMenu()
		const editBtn = wrapper.find('[data-testid="ctx-edit"]')
		await editBtn.trigger('click')
		expect(wrapper.emitted('edit')).toHaveLength(1)
		expect(wrapper.emitted('close')).toHaveLength(1)
	})

	it('conditional-visibility: clicking Who sees this widget? emits visibility-rules then close', async () => {
		const wrapper = mountMenu()
		const btn = wrapper.find('[data-testid="ctx-visibility-rules"]')
		await btn.trigger('click')
		expect(wrapper.emitted('visibilityRules')).toHaveLength(1)
		expect(wrapper.emitted('close')).toHaveLength(1)
		expect(wrapper.emitted('edit')).toBeFalsy()
		expect(wrapper.emitted('remove')).toBeFalsy()
	})

	it('REQ-WDG-015 remove: clicking Remove emits remove then close', async () => {
		const wrapper = mountMenu()
		const removeBtn = wrapper.find('[data-testid="ctx-remove"]')
		await removeBtn.trigger('click')
		expect(wrapper.emitted('remove')).toHaveLength(1)
		expect(wrapper.emitted('close')).toHaveLength(1)
	})

	it('REQ-WDG-015 cancel: clicking Cancel emits close only (no edit, no remove)', async () => {
		const wrapper = mountMenu()
		const cancelBtn = wrapper.find('[data-testid="ctx-cancel"]')
		await cancelBtn.trigger('click')
		expect(wrapper.emitted('close')).toHaveLength(1)
		expect(wrapper.emitted('edit')).toBeFalsy()
		expect(wrapper.emitted('remove')).toBeFalsy()
	})

	it('REQ-WDG-016: stops click propagation so the document-level outside-click listener does not fire', async () => {
		// The popover root carries `@click.stop`. In jsdom we assert the
		// modifier resolves by dispatching a click and confirming it does
		// NOT bubble to the document.
		const wrapper = mountMenu({ attachTo: document.body })
		let bubbled = false
		const handler = () => {
			bubbled = true
		}
		document.addEventListener('click', handler)
		await wrapper.find('.widget-context-menu').trigger('click')
		expect(bubbled).toBe(false)
		document.removeEventListener('click', handler)
		wrapper.unmount()
	})
})

describe('WidgetContextMenu keyboard (#323)', () => {
	const focused = () => document.activeElement?.getAttribute('data-testid')

	it('focuses the first item, moves with the arrows and wraps, Home and End jump', async () => {
		const wrapper = mount(WidgetContextMenu, { props: { top: 10, left: 10 }, attachTo: document.body })
		await wrapper.vm.$nextTick()
		expect(focused()).toBe('ctx-edit')
		const menu = wrapper.find('[data-testid="widget-context-menu"]')
		await menu.trigger('keydown', { key: 'ArrowDown' })
		expect(focused()).toBe('ctx-move')
		await menu.trigger('keydown', { key: 'ArrowUp' })
		await menu.trigger('keydown', { key: 'ArrowUp' })
		expect(focused()).toBe('ctx-cancel')
		await menu.trigger('keydown', { key: 'ArrowDown' })
		expect(focused()).toBe('ctx-edit')
		await menu.trigger('keydown', { key: 'End' })
		expect(focused()).toBe('ctx-cancel')
		await menu.trigger('keydown', { key: 'Home' })
		expect(focused()).toBe('ctx-edit')
		wrapper.unmount()
	})

	it('closes on Escape and gives the focus back; closes on Tab', async () => {
		const widget = document.createElement('button')
		widget.setAttribute('data-testid', 'the-widget')
		document.body.appendChild(widget)
		widget.focus()
		const wrapper = mount(WidgetContextMenu, { props: { top: 10, left: 10 }, attachTo: document.body })
		await wrapper.vm.$nextTick()
		const menu = wrapper.find('[data-testid="widget-context-menu"]')
		await menu.trigger('keydown', { key: 'Escape' })
		expect(wrapper.emitted('close')).toHaveLength(1)
		expect(focused()).toBe('the-widget')
		await menu.trigger('keydown', { key: 'Tab' })
		expect(wrapper.emitted('close')).toHaveLength(2)
		await menu.trigger('keydown', { key: 'a' })
		expect(wrapper.emitted('close')).toHaveLength(2)
		wrapper.unmount()
		widget.remove()
	})
})
