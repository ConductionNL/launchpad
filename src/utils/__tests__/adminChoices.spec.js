/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin dialogs' pickers (#3467): options from what exists, a stored id
 * that is gone kept by its id, and comma-separated lists read as options.
 */

import { describe, expect, it, vi } from 'vitest'

const getVisibilityGroups = vi.fn()
vi.mock('../../services/api.js', () => ({
	api: { getVisibilityGroups: (...args) => getVisibilityGroups(...args) },
}))

const { choiceOption, choiceOptions, csvIds, csvOptions, loadGroupChoices } =
	await import('../adminChoices.js')

describe('adminChoices', () => {
	it('reads the groups by display name, the id when it has none', async () => {
		getVisibilityGroups.mockResolvedValueOnce({
			data: {
				groups: [
					{ id: 'hr', displayName: 'HR team' },
					{ id: 'ops' },
					{ displayName: 'no id' },
				],
			},
		})
		expect(await loadGroupChoices()).toEqual([
			{ id: 'hr', name: 'HR team' },
			{ id: 'ops', name: 'ops' },
		])
	})

	it('answers no groups when the request fails or the answer is odd', async () => {
		getVisibilityGroups.mockRejectedValueOnce(new Error('403'))
		expect(await loadGroupChoices()).toEqual([])
		getVisibilityGroups.mockResolvedValueOnce({ data: {} })
		expect(await loadGroupChoices()).toEqual([])
	})

	it('keeps a chosen id the items do not hold, once, after the items', () => {
		const items = [
			{ id: 'a', name: 'Agenda' },
			{ id: 'a', name: 'Again' },
			{ id: '' },
		]
		expect(choiceOptions(items, 'gone')).toEqual([
			{ id: 'a', label: 'Agenda' },
			{ id: 'gone', label: 'gone' },
		])
		expect(choiceOptions(items, ['a', 'x', 'x', ''])).toEqual([
			{ id: 'a', label: 'Agenda' },
			{ id: 'x', label: 'x' },
		])
		expect(choiceOptions(null)).toEqual([])
	})

	it('finds an option by id and reads comma-separated ids', () => {
		const options = [
			{ id: 'a', label: 'A' },
			{ id: 'b', label: 'B' },
		]
		expect(choiceOption(options, 'b')).toEqual({ id: 'b', label: 'B' })
		expect(choiceOption(options, 'z')).toBeNull()
		expect(csvIds(' b, ,a ,')).toEqual(['b', 'a'])
		expect(csvIds(undefined)).toEqual([])
		expect(csvOptions(options, 'b,z,a').map((o) => o.id)).toEqual(['b', 'a'])
	})
})
