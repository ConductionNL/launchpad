/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The widget's three-dot menu in edit mode holds "Who sees this widget?",
 * so the rules dialog is reachable by keyboard and not only by right-click
 * (conditional-visibility-editor REQ-CVUI-007, scenario "From the menu").
 *
 * @spec openspec/changes/archive/2026-11-24-visibility-dialog-board-sync/specs/conditional-visibility-editor/spec.md#requirement-the-dialog-is-in-the-widgets-menu-req-cvui-007
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import WidgetEditMenu from '../WidgetEditMenu.vue'

vi.mock('@conduction/nextcloud-vue', () => ({
	NcActions: {
		name: 'NcActions',
		props: ['ariaLabel'],
		template:
			'<div class="actions" role="menu"><slot name="icon" /><slot /></div>',
	},
	NcActionButton: {
		name: 'NcActionButton',
		emits: ['click'],
		template:
			'<button role="menuitem" @click="$emit(\'click\')"><slot /></button>',
	},
}))

/**
 * The menu, with Delete offered unless told otherwise.
 *
 * @param {object} props Prop overrides.
 * @return {object} the wrapper.
 */
function mountMenu(props = {}) {
	return mount(WidgetEditMenu, {
		props: { menuLabel: 'Widget menu', ...props },
		global: {
			stubs: {
				NcActionSeparator: { template: '<hr class="menu-separator" />' },
				DotsVertical: true,
				Pencil: true,
				Delete: true,
				AccountEye: true,
				CursorMove: true,
				CheckDecagramOutline: true,
			},
		},
	})
}

describe('WidgetEditMenu', () => {
	it('offers Edit widget, Who sees this widget?, Duplicate and Remove widget, in that order', () => {
		const items = mountMenu()
			.findAll('[role="menuitem"]')
			.map((item) => item.text())
		expect(items).toEqual([
			'Edit widget',
			'Who sees this widget?',
			'Duplicate',
			'Remove widget',
		])
	})

	it("#3858: with Move and Read confirmation on, offers the right-click menu's actions in its order", async () => {
		const wrapper = mountMenu({ showMove: true, showReadConfirmation: true })
		const items = wrapper.findAll('[role="menuitem"]').map((item) => item.text())
		expect(items).toEqual([
			'Edit widget',
			'Move',
			'Who sees this widget?',
			'Read confirmation…',
			'Duplicate',
			'Remove widget',
		])
		await wrapper.find('[data-testid="widget-move"]').trigger('click')
		await wrapper
			.find('[data-testid="widget-read-confirmation"]')
			.trigger('click')
		expect(wrapper.emitted('move')).toHaveLength(1)
		expect(wrapper.emitted('readConfirmation')).toHaveLength(1)
	})

	it('board LpEdit: Delete sits apart, below a separator, in the error style', () => {
		const wrapper = mountMenu()
		const html = wrapper.html()
		const separator = html.indexOf('menu-separator')
		const remove = html.indexOf('cn-widget-edit-cog-delete')
		expect(separator).toBeGreaterThan(-1)
		expect(separator).toBeLessThan(remove)
		expect(
			wrapper.find('[data-testid="cn-widget-edit-cog-delete"]').classes(),
		).toContain('widget-edit-menu__remove')
	})

	it('a locked widget shows neither Delete nor its separator', () => {
		const html = mountMenu({ removeLocked: true }).html()
		expect(html).not.toContain('menu-separator')
		expect(html).not.toContain('cn-widget-edit-cog-delete')
	})

	it('choosing Who sees this widget? asks for the dialog', async () => {
		const wrapper = mountMenu()
		await wrapper.find('[data-testid="widget-who-sees"]').trigger('click')
		expect(wrapper.emitted('whoSees')).toHaveLength(1)
		expect(wrapper.emitted('edit')).toBeUndefined()
	})

	it('passes Edit and Delete on, and leaves Delete out when removal is locked', async () => {
		const wrapper = mountMenu()
		await wrapper
			.find('[data-testid="cn-widget-edit-cog-edit"]')
			.trigger('click')
		await wrapper
			.find('[data-testid="cn-widget-edit-cog-delete"]')
			.trigger('click')
		expect(wrapper.emitted('edit')).toHaveLength(1)
		expect(wrapper.emitted('remove')).toHaveLength(1)
		expect(
			mountMenu({ removeLocked: true })
				.find('[data-testid="cn-widget-edit-cog-delete"]')
				.exists(),
		).toBe(false)
	})
})

describe('WidgetEditMenu for the title widget (REQ-TTL-003)', () => {
	it('holds Configure and the note only', () => {
		const menu = mountMenu({
			editLabel: 'Configure',
			removeLocked: true,
			hideDuplicate: true,
			showWhoSees: false,
			note: 'The title belongs to the dashboard.',
		})
		expect(menu.findAll('[role="menuitem"]').map((item) => item.text())).toEqual(
			['Configure'],
		)
		expect(menu.find('[data-testid="widget-menu-note"]').text()).toContain(
			'The title belongs to the dashboard.',
		)
	})
})
