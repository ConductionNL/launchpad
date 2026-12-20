/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A menu placement with `content.linkRows: true` draws its links as rows with
 * a chevron (REQ-MENU-014, board LpDepartment): the wrapper marks it
 * launchpad-widget--menu-link-rows. Without the option nothing changes.
 *
 * @spec openspec/specs/menu-widget/spec.md#requirement-req-menu-014-a-menu-placement-can-draw-its-links-as-rows
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import WidgetWrapper from '../WidgetWrapper.vue'

vi.mock('@conduction/nextcloud-vue', async (importOriginal) => ({
	...(await importOriginal()),
	CnWidgetWrapper: { name: 'CnWidgetWrapper', template: '<div><slot /></div>' },
	NcActions: { name: 'NcActions', template: '<div><slot /></div>' },
	NcActionButton: {
		name: 'NcActionButton',
		template: '<button><slot /></button>',
	},
	CnActionsMenu: {
		name: 'CnActionsMenu',
		props: ['actionsMenuLabel', 'showRefresh', 'iconOnly'],
		emits: ['refresh'],
		template:
			'<div class="actions" :aria-label="actionsMenuLabel"><slot name="action-items" /></div>',
	},
}))

const stubs = {
	WidgetRenderer: true,
	AcknowledgementPrompt: true,
	WidgetEditMenu: true,
	LockOutline: true,
}
const ROWS = 'launchpad-widget--menu-link-rows'

/**
 * Mount a widget for a placement.
 *
 * @param {object} placement The placement.
 * @return {object} The wrapper.
 */
function mountPlacement(placement) {
	return mount(WidgetWrapper, {
		props: { placement },
		global: { stubs, mocks: { t: (_a, s) => s } },
	})
}

describe('a menu placement that draws its links as rows (REQ-MENU-014)', () => {
	it('marks a menu placement with linkRows true', () => {
		expect(
			mountPlacement({
				id: 1,
				widgetId: 'menu',
				content: { style: 'tree', linkRows: true },
			}).classes(),
		).toContain(ROWS)
	})

	it('keeps the flat list without the option, or with any other value', () => {
		expect(
			mountPlacement({
				id: 2,
				widgetId: 'menu',
				content: { style: 'tree' },
			}).classes(),
		).not.toContain(ROWS)
		expect(
			mountPlacement({
				id: 3,
				widgetId: 'menu',
				content: { linkRows: 'yes' },
			}).classes(),
		).not.toContain(ROWS)
	})

	it('leaves other widgets alone', () => {
		expect(
			mountPlacement({
				id: 4,
				widgetId: 'text',
				content: { linkRows: true },
			}).classes(),
		).not.toContain(ROWS)
	})
})
