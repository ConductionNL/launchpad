/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/action-authorization/spec.md
 */

import { describe, expect, it } from 'vitest'
import {
	ACTION_LABELS,
	applyLabel,
	labelState,
	presentIds,
} from '../actionLabels.js'

describe('actionLabels', () => {
	it('lists the seven drawn rows of board LpAdminRoles in order', () => {
		expect(ACTION_LABELS.map((label) => label.key)).toEqual([
			'create-dashboard',
			'share-dashboard',
			'create-public-link',
			'add-widgets',
			'edit-layout',
			'manage-templates',
			'manage-announcements',
		])
	})

	it('keeps only the ids the matrix knows', () => {
		const addWidgets = ACTION_LABELS.find((label) => label.key === 'add-widgets')
		expect(
			presentIds(addWidgets, ['widget.add-widget', 'dashboard.list']),
		).toEqual(['widget.add-widget'])
	})

	it('reads all, some or none for a group', () => {
		const matrix = { a: ['admin', '@all'], b: ['admin'] }
		expect(labelState(matrix, ['a'], '@all')).toBe('all')
		expect(labelState(matrix, ['a', 'b'], '@all')).toBe('some')
		expect(labelState(matrix, ['b'], '@all')).toBe('none')
		expect(labelState(matrix, [], '@all')).toBe('none')
	})

	it('ticks and unticks every id of a row together, leaving other groups alone', () => {
		const matrix = { a: ['admin', 'editors'], b: ['admin'], c: ['admin'] }
		const granted = applyLabel(matrix, ['a', 'b'], 'editors', true)
		expect(granted).toEqual({
			a: ['admin', 'editors'],
			b: ['admin', 'editors'],
			c: ['admin'],
		})
		expect(matrix.b).toEqual(['admin'])
		const revoked = applyLabel(granted, ['a', 'b'], 'editors', false)
		expect(revoked).toEqual({ a: ['admin'], b: ['admin'], c: ['admin'] })
	})
})
