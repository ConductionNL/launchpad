/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A layout the grid reports outside edit mode is its own measuring, not an
 * arrangement: it is not saved.
 *
 * @spec openspec/changes/view-mode-layout-not-saved/specs/grid-layout/spec.md
 */

import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showSuccess: vi.fn() }))

let Views

beforeEach(async () => {
	Views = (await import('../Views.vue')).default
})

describe('Views grid layout change', () => {
	it("listens to nothing the read view's grid reports, so nothing is saved", () => {
		const host = {
			isEditMode: false,
			onEditPageChange: vi.fn(),
			onEditHistory: vi.fn(),
		}
		expect(Views.computed.gridListeners.call(host)).toEqual({})
	})

	it('hands what the grid reports in edit mode to the page editor, as before', () => {
		const host = {
			isEditMode: true,
			onEditPageChange: vi.fn(),
			onEditHistory: vi.fn(),
			onEditCellContextMenu: vi.fn(),
		}
		const listeners = Views.computed.gridListeners.call(host)
		expect(listeners.change).toBe(host.onEditPageChange)
		expect(listeners.history).toBe(host.onEditHistory)
	})

	it('has no layout-change handler left: edit mode saves through the page editor', () => {
		expect(Views.methods.onGridLayoutChange).toBeUndefined()
		const source = readFileSync(join(__dirname, '../Views.vue'), 'utf8')
		expect(source).not.toContain('layoutChange:')
	})
})
