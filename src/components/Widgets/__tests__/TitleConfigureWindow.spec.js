/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The title's Configure title window (board LpTitleWidget): 360 px, anchored
 * under the title with its right edge on the grid's, the subline choice, and
 * Cancel / Apply; Escape cancels.
 *
 * @spec openspec/specs/dashboard-title-widget/spec.md#requirement-the-subline-is-a-choice-per-dashboard-req-ttl-005
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import TitleConfigureWindow, {
	TITLE_WINDOW_WIDTH,
	titleWindowPosition,
} from '../TitleConfigureWindow.vue'

const TITLE = {
	id: 7,
	widgetId: 'title',
	content: {
		subline: 'greeting',
		greeting: true,
		showDate: true,
		showWeek: true,
		ground: true,
	},
}

function mountWindow(placement = TITLE) {
	return mount(TitleConfigureWindow, {
		props: {
			placement,
			anchor: { top: 80, bottom: 180, left: 28, right: 700 },
			grid: { left: 28, right: 1412 },
		},
		attachTo: document.body,
	})
}

describe('titleWindowPosition', () => {
	it("stands under the title with its right edge on the grid's right edge, as the board draws it", () => {
		expect(TITLE_WINDOW_WIDTH).toBe(360)
		expect(
			titleWindowPosition(
				{ top: 80, bottom: 180, left: 28, right: 700 },
				{ left: 28, right: 1412 },
				1440,
			),
		).toEqual({ top: 174, left: 1052 })
	})

	it("stays inside a narrow viewport and falls back to the title's own box", () => {
		expect(
			titleWindowPosition(
				{ top: 0, bottom: 120, left: 0, right: 390 },
				null,
				390,
			),
		).toEqual({ top: 114, left: 16 })
		expect(titleWindowPosition(null, null, 1440)).toEqual({
			top: 66,
			left: 1064,
		})
	})
})

describe('TitleConfigureWindow', () => {
	it('is a dialog titled Configure title holding the subline choice, Cancel and Apply', () => {
		const wrapper = mountWindow()
		const dialog = wrapper.get('[data-testid="title-configure-window"]')
		expect(dialog.attributes('role')).toBe('dialog')
		expect(dialog.text()).toContain('Configure title')
		expect(wrapper.find('[data-testid="title-widget-form"]').exists()).toBe(true)
		expect(dialog.attributes('style')).toContain('width: 360px')
		wrapper.unmount()
	})

	it('applies the chosen subline and cancels without a change', async () => {
		const wrapper = mountWindow()
		const radios = wrapper.findAll('input[type="radio"]')
		expect(radios).toHaveLength(3)
		await radios[2].setValue(true)
		await wrapper.get('[data-testid="title-configure-apply"]').trigger('click')
		expect(wrapper.emitted('apply')[0][0]).toMatchObject({ subline: 'none' })

		await wrapper.get('[data-testid="title-configure-cancel"]').trigger('click')
		await wrapper
			.get('[data-testid="title-configure-window"]')
			.trigger('keydown', { key: 'Escape' })
		expect(wrapper.emitted('cancel')).toHaveLength(2)
		wrapper.unmount()
	})
})
