/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A menu placement with `content.groupRows: true` draws its groups as headings
 * over indented links (REQ-MENU-015, board LpToday): the wrapper marks it
 * launchpad-widget--menu-group-rows. Without the option nothing changes.
 *
 * @spec openspec/specs/menu-widget/spec.md#requirement-req-menu-015-a-menu-placement-can-draw-its-groups-as-headings-over-indented-links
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
const ROWS = 'launchpad-widget--menu-group-rows'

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

describe('a menu placement that draws its groups as headings (REQ-MENU-015)', () => {
	it('marks a menu placement with groupRows true', () => {
		expect(
			mountPlacement({
				id: 1,
				widgetId: 'menu',
				content: { style: 'tree', groupRows: true },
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
				content: { groupRows: 'yes' },
			}).classes(),
		).not.toContain(ROWS)
	})

	it('leaves other widgets alone', () => {
		expect(
			mountPlacement({
				id: 4,
				widgetId: 'text',
				content: { groupRows: true },
			}).classes(),
		).not.toContain(ROWS)
	})
})
