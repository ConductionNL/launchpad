/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The export status shows a run's or a delivery's status as an icon with its
 * name beside it, so the meaning never rests on colour alone: each status has
 * a tone, an icon and a label, and an empty status reads "Not run yet".
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import ExportStatus from '../ExportStatus.vue'

vi.mock('@nextcloud/l10n', () => ({ t: (_app, text) => text }))

const cases = [
	['success', 'Succeeded', 'success', 'check-circle-icon'],
	['partial', 'Partly failed', 'warning', 'alert-circle-icon'],
	['retrying', 'Waiting for a retry', 'warning', 'progress-clock-icon'],
	['failed', 'Failed', 'error', 'close-circle-icon'],
	['failed-permanent', 'Failed for good', 'error', 'close-circle-icon'],
	['running', 'Running', 'neutral', 'progress-clock-icon'],
	['pending', 'Waiting', 'neutral', 'progress-clock-icon'],
	['', 'Not run yet', 'neutral', 'minus-circle-outline-icon'],
]

describe('ExportStatus', () => {
	it.each(cases)(
		'%j reads "%s" with the %s tone and the %s',
		(status, label, tone, icon) => {
			const wrapper = mount(ExportStatus, { props: { status } })

			expect(wrapper.text()).toBe(label)
			expect(wrapper.classes()).toContain(`export-status--${tone}`)
			expect(wrapper.attributes('data-status')).toBe(status || 'none')
			expect(wrapper.find('.material-design-icon').classes()).toContain(icon)
		},
	)

	it('hides the icon from assistive technology, the label carries the meaning', () => {
		const wrapper = mount(ExportStatus, { props: { status: 'failed' } })

		expect(wrapper.find('.material-design-icon').attributes('aria-hidden')).toBe(
			'true',
		)
		expect(wrapper.text()).toBe('Failed')
	})

	it('treats an unknown status as not run yet', () => {
		const wrapper = mount(ExportStatus, { props: { status: 'archived' } })

		expect(wrapper.text()).toBe('Not run yet')
		expect(wrapper.classes()).toContain('export-status--neutral')
	})
})
