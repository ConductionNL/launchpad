/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Vitest unit tests for `Views.onGridLayoutChange`: the grid's layout reports
 * are stored in edit mode only (view-mode-keeps-the-layout). The method runs on
 * a plain host object, as the sibling Views method specs do.
 *
 * @spec openspec/changes/view-mode-keeps-the-layout/specs/grid-layout/spec.md#requirement-viewing-a-dashboard-stores-no-layout
 */

import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../../utils/logger.js', () => ({
	logger: { error: vi.fn(), warn: vi.fn(), info: vi.fn(), debug: vi.fn() },
}))
vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showSuccess: vi.fn() }))

let Views

const placements = [
	{ id: 32, gridX: 0, gridY: 0, gridWidth: 12, gridHeight: 2 },
	{ id: 37, gridX: 8, gridY: 8, gridWidth: 4, gridHeight: 7 },
]

/**
 * A host with the given edit state and a doubled store action.
 *
 * @param {boolean} isEditMode Whether the dashboard is in edit mode
 * @return {object} The host
 */
function makeHost(isEditMode) {
	const host = { isEditMode, updatePlacements: vi.fn().mockResolvedValue() }
	host.onGridLayoutChange = Views.methods.onGridLayoutChange.bind(host)
	return host
}

beforeEach(async () => {
	setActivePinia(createPinia())
	Views = (await import('../Views.vue')).default
})

describe('Views grid layout reports', () => {
	it('stores nothing when the grid reports a layout outside edit mode', () => {
		const host = makeHost(false)
		expect(host.onGridLayoutChange(placements)).toBeUndefined()
		expect(host.updatePlacements).not.toHaveBeenCalled()
	})

	it('stores the reported layout in edit mode', async () => {
		const host = makeHost(true)
		await host.onGridLayoutChange(placements)
		expect(host.updatePlacements).toHaveBeenCalledWith(placements)
	})

	it('wires the grid layout event to the edit-mode guard, not to the store action', async () => {
		const fs = await import('node:fs')
		const path = await import('node:path')
		const source = fs.readFileSync(path.resolve(__dirname, '../Views.vue'), 'utf8')
		expect(source).toContain('@layoutChange="onGridLayoutChange"')
		expect(source).not.toContain('@layoutChange="updatePlacements"')
	})
})
