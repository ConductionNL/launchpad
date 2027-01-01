/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What a restore changes (board LpRestoreVersion): placements are matched on
 * id, then on what they show, since a restore writes new rows.
 *
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-restoring-asks-first-and-can-be-undone-req-versui-003
 */

import { describe, expect, it, vi } from 'vitest'
import { restoreChanges } from '../restoreChanges.js'

vi.mock('@nextcloud/l10n', () => ({
	translate: (_app, text) => text,
	t: (_app, text) => text,
}))

describe('restoreChanges', () => {
	it('names the widget that comes back, the one that disappears and the one with another width', () => {
		const version = [
			{
				id: 1,
				widgetId: 'notes',
				customTitle: 'Spending',
				gridX: 0,
				gridWidth: 4,
			},
			{
				id: 2,
				widgetId: 'chart',
				customTitle: 'Requests',
				gridX: 4,
				gridWidth: 6,
			},
		]
		const current = [
			{
				id: 2,
				widgetId: 'chart',
				customTitle: 'Requests',
				gridX: 0,
				gridWidth: 12,
			},
			{ id: 3, widgetId: 'notes', customTitle: 'Compliance', gridWidth: 4 },
		]
		expect(restoreChanges(version, current)).toEqual([
			{ kind: 'back', name: 'Spending' },
			{ kind: 'gone', name: 'Compliance' },
			{ kind: 'width', name: 'Requests', width: 6 },
		])
	})

	it('matches a widget written again under a new id by what it shows, and ignores a move', () => {
		const version = [
			{
				id: 1,
				widgetId: 'notes',
				customTitle: 'Team',
				gridX: 0,
				gridY: 0,
				gridWidth: 4,
			},
		]
		const current = [
			{
				id: 40,
				widgetId: 'notes',
				customTitle: 'Team',
				gridX: 4,
				gridY: 2,
				gridWidth: 4,
				updatedAt: 'now',
			},
		]
		expect(restoreChanges(version, current)).toEqual([])
	})

	it('reads an empty object and an empty list alike (PHP decodes {} to [])', () => {
		const version = [
			{
				id: 1,
				widgetId: 'label',
				styleConfig: {},
				content: { text: 'A', extra: {} },
			},
		]
		const current = [
			{
				id: 1,
				widgetId: 'label',
				styleConfig: [],
				content: { extra: [], text: 'A' },
			},
		]
		expect(restoreChanges(version, current)).toEqual([])
	})

	it('pairs two equal widgets one to one', () => {
		const one = { widgetId: 'clock', customTitle: 'Clock', gridWidth: 2 }
		expect(
			restoreChanges(
				[
					{ id: 1, ...one },
					{ id: 2, ...one },
				],
				[{ id: 9, ...one }],
			),
		).toEqual([{ kind: 'back', name: 'Clock' }])
	})

	it('treats a missing list as empty', () => {
		expect(restoreChanges(null, undefined)).toEqual([])
	})
})
