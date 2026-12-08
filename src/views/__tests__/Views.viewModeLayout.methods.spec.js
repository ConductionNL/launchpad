/**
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
	const placements = [{ id: 1, gridX: 0, gridY: 0, gridWidth: 4, gridHeight: 3 }]

	it('saves nothing outside edit mode', () => {
		const host = { isEditMode: false, updatePlacements: vi.fn() }
		Views.methods.onGridLayoutChange.call(host, placements)
		expect(host.updatePlacements).not.toHaveBeenCalled()
	})

	it('saves the reported layout while editing', () => {
		const host = { isEditMode: true, updatePlacements: vi.fn() }
		Views.methods.onGridLayoutChange.call(host, placements)
		expect(host.updatePlacements).toHaveBeenCalledWith(placements)
	})

	it('routes the grid event through the gate', () => {
		const source = readFileSync(join(__dirname, '../Views.vue'), 'utf8')
		expect(source).toContain('layoutChange: this.onGridLayoutChange')
	})
})
