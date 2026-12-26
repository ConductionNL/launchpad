/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A people placement with `content.avatarShape: 'hex'` draws its initials in
 * pointy-top hexagons and its status as a chip (board conduction/LpToday
 * "Team"): the wrapper marks it launchpad-widget--people-hex. Without the
 * option nothing changes.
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
const HEX = 'launchpad-widget--people-hex'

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

describe('a people placement that draws hexagon initials', () => {
	it('marks a people placement with avatarShape hex', () => {
		expect(
			mountPlacement({
				id: 1,
				widgetId: 'people',
				content: { layout: 'list', avatarShape: 'hex' },
			}).classes(),
		).toContain(HEX)
	})

	it('keeps the round badge without the option, or with any other value', () => {
		expect(
			mountPlacement({
				id: 2,
				widgetId: 'people',
				content: { layout: 'list' },
			}).classes(),
		).not.toContain(HEX)
		expect(
			mountPlacement({
				id: 3,
				widgetId: 'people',
				content: { avatarShape: 'square' },
			}).classes(),
		).not.toContain(HEX)
	})

	it('leaves other widgets alone', () => {
		expect(
			mountPlacement({
				id: 4,
				widgetId: 'text',
				content: { avatarShape: 'hex' },
			}).classes(),
		).not.toContain(HEX)
	})
})
