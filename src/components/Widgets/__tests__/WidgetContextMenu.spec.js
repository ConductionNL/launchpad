/*!
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest unit tests for `WidgetContextMenu.vue`. Covers REQ-WDG-015..017:
 * the actions it hands to the kit's CnContextMenu (#3857), their names and
 * order (#3858), event discipline (each item also emits `close`), the cursor
 * position handed over through the kit's CSS variables, and the focus going
 * back to the widget on a dismissal (#323). The menu itself (NcActions:
 * arrows, Escape) is the kit's and is driven live in
 * tests/e2e/widget-context-menu.spec.ts.
 */

import {
	CTX_MENU_CSS_VAR_X,
	CTX_MENU_CSS_VAR_Y,
	CTX_MENU_DATA_ATTR,
} from '@conduction/nextcloud-vue'
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it } from 'vitest'
import WidgetContextMenu from '../WidgetContextMenu.vue'

/** CnContextMenu stand-in: renders its items and can be closed like NcActions. */
const CnContextMenuStub = {
	name: 'CnContextMenu',
	props: { open: { type: Boolean, default: false } },
	emits: ['update:open', 'close'],
	template: '<div class="cn-context-menu-stub" :data-open="open"><slot /></div>',
}

/** NcActionButton stand-in: a button that emits click unless disabled. */
const NcActionButtonStub = {
	name: 'NcActionButton',
	props: {
		disabled: { type: Boolean, default: false },
		closeAfterClick: { type: Boolean, default: false },
	},
	emits: ['click'],
	template:
		'<button type="button" class="nc-action-stub" :disabled="disabled" @click="$emit(\'click\', $event)"><slot /></button>',
}

beforeEach(() => {
	globalThis.t = (_app, key) => key
})

afterEach(() => {
	document.documentElement.style.removeProperty(CTX_MENU_CSS_VAR_X)
	document.documentElement.style.removeProperty(CTX_MENU_CSS_VAR_Y)
	document.documentElement.removeAttribute(CTX_MENU_DATA_ATTR)
})

/**
 * Mount helper with the kit's menu stubbed.
 *
 * @param {object} props prop overrides
 * @param {object} [options] extra mount options
 * @return {import('@vue/test-utils').VueWrapper}
 */
function mountMenu(props = {}, options = {}) {
	return mount(WidgetContextMenu, {
		props: { top: 100, left: 200, ...props },
		global: {
			stubs: {
				CnContextMenu: CnContextMenuStub,
				NcActionButton: NcActionButtonStub,
			},
		},
		...options,
	})
}

/**
 * @param {import('@vue/test-utils').VueWrapper} wrapper the menu
 * @return {Array<string>} the item labels, in order
 */
function labels(wrapper) {
	return wrapper.findAll('.nc-action-stub').map((b) => b.text().trim())
}

describe('WidgetContextMenu', () => {
	it("#3857: is drawn by the kit's CnContextMenu, opened once mounted", async () => {
		const wrapper = mountMenu()
		const menu = wrapper.findComponent({ name: 'CnContextMenu' })
		expect(menu.exists()).toBe(true)
		await flushPromises()
		expect(menu.props('open')).toBe(true)
		expect(menu.classes()).toContain('widget-context-menu')
	})

	it("REQ-WDG-015 / #3858: offers the ⋮ Widget menu's actions under its names, then Cancel", () => {
		expect(labels(mountMenu())).toEqual([
			'Edit widget',
			'Move',
			'Who sees this widget?',
			'Read confirmation…',
			'Duplicate',
			'Remove widget',
			'Cancel',
		])
	})

	it("#3857: Remove carries the kit's destructive class, nothing else does", () => {
		const wrapper = mountMenu()
		const destructive = wrapper.findAll('.cn-row-action--destructive')
		expect(destructive).toHaveLength(1)
		expect(destructive[0].attributes('data-testid')).toBe('ctx-remove')
	})

	it('#3858: offers Create embed token when the person may create one, disabled for an unsaved widget', async () => {
		const wrapper = mountMenu({ showEmbed: true })
		const embed = wrapper.find('[data-testid="ctx-embed"]')
		expect(embed.text()).toBe('Create embed token')
		await embed.trigger('click')
		expect(wrapper.emitted('embed')).toHaveLength(1)
		expect(wrapper.emitted('close')).toHaveLength(1)

		const draft = mountMenu({ showEmbed: true, embedDisabled: true })
		expect(
			draft.find('[data-testid="ctx-embed"]').attributes('disabled'),
		).toBeDefined()
	})

	it("#3858: takes the ⋮ menu's own labels and leaves out what the title widget does not offer", () => {
		const wrapper = mountMenu({
			editLabel: 'Configure',
			hideWhoSees: true,
			hideReadConfirmation: true,
			hideDuplicate: true,
			removeLocked: true,
		})
		expect(labels(wrapper)).toEqual(['Configure', 'Move', 'Cancel'])
	})

	it('REQ-PERM-002: offers no Remove when the widget may not be removed', () => {
		const wrapper = mountMenu({ removeLocked: true })
		expect(wrapper.find('[data-testid="ctx-remove"]').exists()).toBe(false)
		expect(wrapper.find('[data-testid="ctx-edit"]').exists()).toBe(true)
	})

	it.each([
		['ctx-edit', 'edit'],
		['ctx-move', 'move'],
		['ctx-visibility-rules', 'visibilityRules'],
		['ctx-read-confirmation', 'readConfirmation'],
		['ctx-duplicate', 'duplicate'],
		['ctx-remove', 'remove'],
	])(
		'REQ-WDG-015: %s emits %s then close (single-instance)',
		async (testId, event) => {
			const wrapper = mountMenu()
			await wrapper.find(`[data-testid="${testId}"]`).trigger('click')
			expect(wrapper.emitted(event)).toHaveLength(1)
			expect(wrapper.emitted('close')).toHaveLength(1)
			// The kit closing its menu after the click is not a second close.
			wrapper.findComponent({ name: 'CnContextMenu' }).vm.$emit('close')
			expect(wrapper.emitted('close')).toHaveLength(1)
		},
	)

	it('REQ-WDG-015 cancel: Cancel emits close only', async () => {
		const wrapper = mountMenu()
		await wrapper.find('[data-testid="ctx-cancel"]').trigger('click')
		expect(wrapper.emitted('close')).toHaveLength(1)
		expect(wrapper.emitted('edit')).toBeUndefined()
		expect(wrapper.emitted('remove')).toBeUndefined()
	})

	it("REQ-WDG-017: hands top / left to the kit's cursor variables and follows them", async () => {
		const wrapper = mountMenu({ top: 120, left: 340 })
		const root = document.documentElement
		expect(root.style.getPropertyValue(CTX_MENU_CSS_VAR_X)).toBe('340px')
		expect(root.style.getPropertyValue(CTX_MENU_CSS_VAR_Y)).toBe('120px')
		expect(root.hasAttribute(CTX_MENU_DATA_ATTR)).toBe(true)
		await wrapper.setProps({ top: 10, left: 20 })
		expect(root.style.getPropertyValue(CTX_MENU_CSS_VAR_X)).toBe('20px')
		expect(root.style.getPropertyValue(CTX_MENU_CSS_VAR_Y)).toBe('10px')
		wrapper.unmount()
		expect(root.hasAttribute(CTX_MENU_DATA_ATTR)).toBe(false)
	})
})

describe('WidgetContextMenu focus (#323, #3857)', () => {
	it('a dismissal (Escape or a press outside) emits close and gives the focus back to the widget', async () => {
		const widget = document.createElement('div')
		widget.tabIndex = 0
		document.body.appendChild(widget)
		widget.focus()
		const wrapper = mountMenu({}, { attachTo: document.body })
		widget.blur()
		wrapper.findComponent({ name: 'CnContextMenu' }).vm.$emit('close')
		expect(wrapper.emitted('close')).toHaveLength(1)
		await new Promise((resolve) => setTimeout(resolve, 5))
		expect(document.activeElement).toBe(widget)
		wrapper.unmount()
		widget.remove()
	})

	it('Cancel gives the focus back to the widget too', async () => {
		const widget = document.createElement('button')
		document.body.appendChild(widget)
		widget.focus()
		const wrapper = mountMenu({}, { attachTo: document.body })
		widget.blur()
		await wrapper.find('[data-testid="ctx-cancel"]').trigger('click')
		await new Promise((resolve) => setTimeout(resolve, 5))
		expect(document.activeElement).toBe(widget)
		wrapper.unmount()
		widget.remove()
	})
})
