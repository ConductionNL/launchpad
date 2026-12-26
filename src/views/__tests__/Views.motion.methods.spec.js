/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The cards of a dashboard enter in reading order outside edit mode; the
 * title and the hero are in place at once. Run against the real Views
 * computed property and method on a stand-in host.
 *
 * @spec openspec/changes/conduction-dashboard-seed/specs/dashboard-motion/spec.md#requirement-req-mot-001-cards-enter-once-in-reading-order
 */

import { beforeAll, describe, expect, it, vi } from 'vitest'

vi.mock('../../utils/logger.js', () => ({
	logger: { debug: vi.fn(), info: vi.fn(), warn: vi.fn(), error: vi.fn() },
}))

let Views

beforeAll(async () => {
	Views = (await import('../Views.vue')).default
})

const LAYOUT = [
	{ id: 'title', widgetId: 'title', gridX: 0, gridY: 0 },
	{ id: 'hero', widgetId: 'today-first', gridX: 0, gridY: 1 },
	{ id: 'cases', widgetId: 'stat', gridX: 0, gridY: 5 },
	{ id: 'tickets', widgetId: 'stat', gridX: 6, gridY: 5 },
	{ id: 'leads', widgetId: 'object-list', gridX: 0, gridY: 13 },
]

describe('Views card entrance', () => {
	it('gives each card its step in reading order and the hero none', () => {
		const host = { isEditMode: false, gridLayout: LAYOUT }
		host.entranceStepById = Views.computed.entranceStepById.call(host)
		const style = (id) => Views.methods.motionStyle.call(host, { id })
		expect(style('cases')).toEqual({ '--lp-motion-step': '0' })
		expect(style('tickets')).toEqual({ '--lp-motion-step': '1' })
		expect(style('leads')).toEqual({ '--lp-motion-step': '2' })
		expect(style('hero')).toEqual({ animation: 'none' })
	})

	it('lets nothing enter in edit mode', () => {
		const host = { isEditMode: true, gridLayout: LAYOUT }
		expect(Views.computed.entranceStepById.call(host).size).toBe(0)
	})
})
